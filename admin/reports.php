<?php
require_once '../config/database.php';

// Check if user is admin
if (!isLoggedIn() || !isAdmin()) {
    $_SESSION['message'] = 'Access denied. Admin privileges required.';
    $_SESSION['message_type'] = 'error';
    redirect('../login.php');
}

$error = '';
$reports_data = [];

// Get date range parameters
$start_date = $_GET['start_date'] ?? date('Y-m-01'); // First day of current month
$end_date = $_GET['end_date'] ?? date('Y-m-t'); // Last day of current month
$report_type = $_GET['report_type'] ?? 'overview';

try {
    if ($report_type === 'overview') {
        // Revenue report
        $stmt = $pdo->prepare("
            SELECT 
                DATE(r.created_at) as date,
                COUNT(r.id) as total_bookings,
                SUM(r.total_amount) as total_revenue,
                AVG(r.total_amount) as avg_booking_value
            FROM reservations r
            WHERE DATE(r.created_at) BETWEEN ? AND ?
            AND r.status IN ('confirmed', 'completed')
            GROUP BY DATE(r.created_at)
            ORDER BY date ASC
        ");
        $stmt->execute([$start_date, $end_date]);
        $reports_data['daily_revenue'] = $stmt->fetchAll();
        
        // Room type performance
        $stmt = $pdo->prepare("
            SELECT 
                rt.name as room_type,
                COUNT(r.id) as total_bookings,
                SUM(r.total_amount) as total_revenue,
                AVG(r.total_amount) as avg_price
            FROM reservations r
            INNER JOIN rooms rm ON r.room_id = rm.id
            INNER JOIN room_types rt ON rm.room_type_id = rt.id
            WHERE DATE(r.created_at) BETWEEN ? AND ?
            AND r.status IN ('confirmed', 'completed')
            GROUP BY rt.id, rt.name
            ORDER BY total_revenue DESC
        ");
        $stmt->execute([$start_date, $end_date]);
        $reports_data['room_type_performance'] = $stmt->fetchAll();
        
        // Summary statistics
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(r.id) as total_reservations,
                SUM(r.total_amount) as total_revenue,
                AVG(r.total_amount) as avg_booking_value,
                COUNT(DISTINCT r.user_id) as unique_customers
            FROM reservations r
            WHERE DATE(r.created_at) BETWEEN ? AND ?
            AND r.status IN ('confirmed', 'completed')
        ");
        $stmt->execute([$start_date, $end_date]);
        $reports_data['summary'] = $stmt->fetch();
        
    } elseif ($report_type === 'customers') {
        // Customer report
        $stmt = $pdo->prepare("
            SELECT 
                u.id,
                CONCAT(u.first_name, ' ', u.last_name) as customer_name,
                u.email,
                COUNT(r.id) as total_bookings,
                SUM(r.total_amount) as total_spent,
                MAX(r.created_at) as last_booking_date,
                MIN(r.created_at) as first_booking_date
            FROM users u
            INNER JOIN reservations r ON u.id = r.user_id
            WHERE DATE(r.created_at) BETWEEN ? AND ?
            AND r.status IN ('confirmed', 'completed')
            AND u.role = 'customer'
            GROUP BY u.id
            ORDER BY total_spent DESC
            LIMIT 50
        ");
        $stmt->execute([$start_date, $end_date]);
        $reports_data['top_customers'] = $stmt->fetchAll();
        
    } elseif ($report_type === 'occupancy') {
        // Occupancy report
        $stmt = $pdo->prepare("
            SELECT 
                DATE(r.check_in_date) as date,
                COUNT(DISTINCT r.room_id) as occupied_rooms,
                (SELECT COUNT(*) FROM rooms) as total_rooms,
                ROUND((COUNT(DISTINCT r.room_id) / (SELECT COUNT(*) FROM rooms)) * 100, 2) as occupancy_rate
            FROM reservations r
            WHERE r.check_in_date BETWEEN ? AND ?
            AND r.status = 'confirmed'
            GROUP BY DATE(r.check_in_date)
            ORDER BY date ASC
        ");
        $stmt->execute([$start_date, $end_date]);
        $reports_data['occupancy'] = $stmt->fetchAll();
    }
    
} catch (PDOException $e) {
    error_log("Reports error: " . $e->getMessage());
    $error = 'Unable to generate reports. Please try again.';
}

$page_title = 'Reports - Admin';
ob_start();
?>

<section class="section">
    <div class="container">
        <div class="d-flex justify-between align-center mb-2">
            <h1 class="section-title" style="margin: 0;">Reports & Analytics</h1>
            <a href="dashboard.php" class="btn btn-secondary">Back to Dashboard</a>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <!-- Report Filters -->
        <div class="room-card mb-2">
            <div class="room-card-content">
                <h3 style="margin-bottom: 1rem;">Report Configuration</h3>
                
                <form method="GET" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; align-items: end;">
                    <div class="form-group" style="margin: 0;">
                        <label for="report_type">Report Type</label>
                        <select name="report_type" id="report_type" class="form-control">
                            <option value="overview" <?php echo $report_type === 'overview' ? 'selected' : ''; ?>>Revenue Overview</option>
                            <option value="customers" <?php echo $report_type === 'customers' ? 'selected' : ''; ?>>Top Customers</option>
                            <option value="occupancy" <?php echo $report_type === 'occupancy' ? 'selected' : ''; ?>>Occupancy Rate</option>
                        </select>
                    </div>
                    
                    <div class="form-group" style="margin: 0;">
                        <label for="start_date">Start Date</label>
                        <input type="date" name="start_date" id="start_date" class="form-control" value="<?php echo $start_date; ?>" required>
                    </div>
                    
                    <div class="form-group" style="margin: 0;">
                        <label for="end_date">End Date</label>
                        <input type="date" name="end_date" id="end_date" class="form-control" value="<?php echo $end_date; ?>" required>
                    </div>
                    
                    <button type="submit" class="btn">Generate Report</button>
                </form>
            </div>
        </div>
        
        <!-- Report Content -->
        <?php if ($report_type === 'overview' && !empty($reports_data)): ?>
            <!-- Summary Cards -->
            <?php if (isset($reports_data['summary'])): ?>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 2rem;">
                <div class="room-card" style="text-align: center;">
                    <div class="room-card-content">
                        <h3 style="color: #3498db; font-size: 2rem; margin-bottom: 0.5rem;"><?php echo $reports_data['summary']['total_reservations']; ?></h3>
                        <p style="margin: 0; font-weight: 600;">Total Reservations</p>
                    </div>
                </div>
                
                <div class="room-card" style="text-align: center;">
                    <div class="room-card-content">
                        <h3 style="color: #27ae60; font-size: 2rem; margin-bottom: 0.5rem;"><?php echo formatCurrency($reports_data['summary']['total_revenue']); ?></h3>
                        <p style="margin: 0; font-weight: 600;">Total Revenue</p>
                    </div>
                </div>
                
                <div class="room-card" style="text-align: center;">
                    <div class="room-card-content">
                        <h3 style="color: #e74c3c; font-size: 2rem; margin-bottom: 0.5rem;"><?php echo formatCurrency($reports_data['summary']['avg_booking_value']); ?></h3>
                        <p style="margin: 0; font-weight: 600;">Avg. Booking Value</p>
                    </div>
                </div>
                
                <div class="room-card" style="text-align: center;">
                    <div class="room-card-content">
                        <h3 style="color: #f39c12; font-size: 2rem; margin-bottom: 0.5rem;"><?php echo $reports_data['summary']['unique_customers']; ?></h3>
                        <p style="margin: 0; font-weight: 600;">Unique Customers</p>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Room Type Performance -->
            <?php if (!empty($reports_data['room_type_performance'])): ?>
            <div class="room-card mb-2">
                <div class="room-card-content">
                    <h3 style="margin-bottom: 1rem;">Room Type Performance</h3>
                    
                    <div style="overflow-x: auto;">
                        <table style="width: 100%; border-collapse: collapse;">
                            <thead>
                                <tr style="background-color: #f8f9fa;">
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Room Type</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Bookings</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Revenue</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Avg. Price</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($reports_data['room_type_performance'] as $room_type): ?>
                                    <tr>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6; font-weight: bold;">
                                            <?php echo htmlspecialchars($room_type['room_type']); ?>
                                        </td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;"><?php echo $room_type['total_bookings']; ?></td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;"><?php echo formatCurrency($room_type['total_revenue']); ?></td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;"><?php echo formatCurrency($room_type['avg_price']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Daily Revenue Chart -->
            <?php if (!empty($reports_data['daily_revenue'])): ?>
            <div class="room-card">
                <div class="room-card-content">
                    <h3 style="margin-bottom: 1rem;">Daily Revenue Trend</h3>
                    
                    <div style="overflow-x: auto;">
                        <table style="width: 100%; border-collapse: collapse;">
                            <thead>
                                <tr style="background-color: #f8f9fa;">
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Date</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Bookings</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Revenue</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Avg. Value</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($reports_data['daily_revenue'] as $day): ?>
                                    <tr>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;"><?php echo formatDate($day['date']); ?></td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;"><?php echo $day['total_bookings']; ?></td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;"><?php echo formatCurrency($day['total_revenue']); ?></td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;"><?php echo formatCurrency($day['avg_booking_value']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
        <?php elseif ($report_type === 'customers' && !empty($reports_data['top_customers'])): ?>
            <div class="room-card">
                <div class="room-card-content">
                    <h3 style="margin-bottom: 1rem;">Top Customers (<?php echo count($reports_data['top_customers']); ?> customers)</h3>
                    
                    <div style="overflow-x: auto;">
                        <table style="width: 100%; border-collapse: collapse;">
                            <thead>
                                <tr style="background-color: #f8f9fa;">
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Customer</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Email</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Bookings</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Total Spent</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">First Booking</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Last Booking</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($reports_data['top_customers'] as $customer): ?>
                                    <tr>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6; font-weight: bold;">
                                            <?php echo htmlspecialchars($customer['customer_name']); ?>
                                        </td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;"><?php echo htmlspecialchars($customer['email']); ?></td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;"><?php echo $customer['total_bookings']; ?></td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;"><?php echo formatCurrency($customer['total_spent']); ?></td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;"><?php echo formatDate($customer['first_booking_date']); ?></td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;"><?php echo formatDate($customer['last_booking_date']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            
        <?php elseif ($report_type === 'occupancy' && !empty($reports_data['occupancy'])): ?>
            <div class="room-card">
                <div class="room-card-content">
                    <h3 style="margin-bottom: 1rem;">Daily Occupancy Rate</h3>
                    
                    <div style="overflow-x: auto;">
                        <table style="width: 100%; border-collapse: collapse;">
                            <thead>
                                <tr style="background-color: #f8f9fa;">
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Date</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Occupied Rooms</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Total Rooms</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Occupancy Rate</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($reports_data['occupancy'] as $day): ?>
                                    <tr>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;"><?php echo formatDate($day['date']); ?></td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;"><?php echo $day['occupied_rooms']; ?></td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;"><?php echo $day['total_rooms']; ?></td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;">
                                            <span style="font-weight: bold; color: <?php echo $day['occupancy_rate'] > 80 ? '#27ae60' : ($day['occupancy_rate'] > 60 ? '#f39c12' : '#e74c3c'); ?>">
                                                <?php echo $day['occupancy_rate']; ?>%
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            
        <?php elseif (empty($reports_data) && !$error): ?>
            <div class="room-card">
                <div class="room-card-content">
                    <p style="text-align: center; color: #6c757d; padding: 2rem;">
                        No data available for the selected date range and report type.
                    </p>
                </div>
            </div>
        <?php endif; ?>
        
    </div>
</section>

<script>
// Set default date range to current month when page loads
document.addEventListener('DOMContentLoaded', function() {
    const startDateInput = document.getElementById('start_date');
    const endDateInput = document.getElementById('end_date');
    
    // Update end date minimum when start date changes
    startDateInput.addEventListener('change', function() {
        endDateInput.min = this.value;
    });
});
</script>

<?php
$content = ob_get_clean();
include '../includes/layout.php';
?>
