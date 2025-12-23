<?php
require_once '../config/database.php';

// Check if user is admin
if (!isLoggedIn() || !isAdmin()) {
    $_SESSION['message'] = 'Access denied. Admin privileges required.';
    $_SESSION['message_type'] = 'error';
    redirect('../login.php');
}

// Get dashboard statistics
try {
    // Total reservations
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM reservations");
    $total_reservations = $stmt->fetch()['total'];
    
    // Today's check-ins
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM reservations WHERE check_in_date = CURDATE() AND status = 'confirmed'");
    $todays_checkins = $stmt->fetch()['total'];
    
    // Today's check-outs
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM reservations WHERE check_out_date = CURDATE() AND status = 'confirmed'");
    $todays_checkouts = $stmt->fetch()['total'];
    
    // Current occupancy
    $stmt = $pdo->query("
        SELECT COUNT(*) as occupied 
        FROM reservations 
        WHERE CURDATE() BETWEEN check_in_date AND check_out_date 
        AND status = 'confirmed'
    ");
    $occupied_rooms = $stmt->fetch()['occupied'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM rooms WHERE status = 'available'");
    $total_rooms = $stmt->fetch()['total'];
    
    // Revenue this month
    $stmt = $pdo->query("
        SELECT COALESCE(SUM(total_amount), 0) as revenue 
        FROM reservations 
        WHERE MONTH(created_at) = MONTH(CURDATE()) 
        AND YEAR(created_at) = YEAR(CURDATE())
        AND status IN ('confirmed', 'completed')
    ");
    $monthly_revenue = $stmt->fetch()['revenue'];
    
    // Recent reservations
    $stmt = $pdo->query("
        SELECT r.*, rt.name as room_type_name, rm.room_number, 
               CONCAT(u.first_name, ' ', u.last_name) as customer_name
        FROM reservations r
        INNER JOIN rooms rm ON r.room_id = rm.id
        INNER JOIN room_types rt ON rm.room_type_id = rt.id
        INNER JOIN users u ON r.user_id = u.id
        ORDER BY r.created_at DESC
        LIMIT 10
    ");
    $recent_reservations = $stmt->fetchAll();
    
} catch (PDOException $e) {
    $dashboard_error = 'Unable to load dashboard data';
}

$page_title = 'Admin Dashboard';
ob_start();
?>

<section class="section">
    <div class="container">
        <h1 class="section-title">Admin Dashboard</h1>
        
        <?php if (isset($dashboard_error)): ?>
            <div class="alert alert-error"><?php echo $dashboard_error; ?></div>
        <?php else: ?>
            <!-- Dashboard Stats -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 2rem; margin-bottom: 3rem;">
                <div class="room-card" style="text-align: center;">
                    <div class="room-card-content">
                        <h3 style="color: #3498db; font-size: 2.5rem; margin-bottom: 0.5rem;"><?php echo $total_reservations; ?></h3>
                        <p style="margin: 0; font-weight: 600;">Total Reservations</p>
                    </div>
                </div>
                
                <div class="room-card" style="text-align: center;">
                    <div class="room-card-content">
                        <h3 style="color: #e74c3c; font-size: 2.5rem; margin-bottom: 0.5rem;"><?php echo $todays_checkins; ?></h3>
                        <p style="margin: 0; font-weight: 600;">Today's Check-ins</p>
                    </div>
                </div>
                
                <div class="room-card" style="text-align: center;">
                    <div class="room-card-content">
                        <h3 style="color: #f39c12; font-size: 2.5rem; margin-bottom: 0.5rem;"><?php echo $todays_checkouts; ?></h3>
                        <p style="margin: 0; font-weight: 600;">Today's Check-outs</p>
                    </div>
                </div>
                
                <div class="room-card" style="text-align: center;">
                    <div class="room-card-content">
                        <h3 style="color: #27ae60; font-size: 2.5rem; margin-bottom: 0.5rem;"><?php echo $occupied_rooms; ?>/<?php echo $total_rooms; ?></h3>
                        <p style="margin: 0; font-weight: 600;">Room Occupancy</p>
                    </div>
                </div>
                
                <div class="room-card" style="text-align: center;">
                    <div class="room-card-content">
                        <h3 style="color: #8e44ad; font-size: 2.5rem; margin-bottom: 0.5rem;"><?php echo formatCurrency($monthly_revenue); ?></h3>
                        <p style="margin: 0; font-weight: 600;">This Month's Revenue</p>
                    </div>
                </div>
            </div>
            
            <!-- Quick Actions -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 3rem;">
                <a href="reservations.php" class="btn">Manage Reservations</a>
                <a href="rooms.php" class="btn btn-secondary">Manage Rooms</a>
                <a href="customers.php" class="btn btn-secondary">Manage Customers</a>
                <a href="staff.php" class="btn btn-secondary">Manage Staff</a>
                <a href="reports.php" class="btn btn-secondary">Generate Reports</a>
            </div>
            
            <!-- Recent Reservations -->
            <div class="room-card">
                <div class="room-card-content">
                    <h3 style="margin-bottom: 1.5rem;">Recent Reservations</h3>
                    
                    <?php if (empty($recent_reservations)): ?>
                        <p>No recent reservations found.</p>
                    <?php else: ?>
                        <div style="overflow-x: auto;">
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Customer</th>
                                        <th>Room</th>
                                        <th>Check-in</th>
                                        <th>Check-out</th>
                                        <th>Amount</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recent_reservations as $reservation): ?>
                                        <tr>
                                            <td>#<?php echo $reservation['id']; ?></td>
                                            <td><?php echo htmlspecialchars($reservation['customer_name']); ?></td>
                                            <td><?php echo htmlspecialchars($reservation['room_type_name']); ?> (<?php echo $reservation['room_number']; ?>)</td>
                                            <td><?php echo formatDate($reservation['check_in_date']); ?></td>
                                            <td><?php echo formatDate($reservation['check_out_date']); ?></td>
                                            <td><?php echo formatCurrency($reservation['total_amount']); ?></td>
                                            <td>
                                                <span class="status-badge status-<?php echo $reservation['status']; ?>">
                                                    <?php echo ucfirst($reservation['status']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <a href="reservation-details.php?id=<?php echo $reservation['id']; ?>" 
                                                   style="color: #3498db; text-decoration: none;">View</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <div class="text-center mt-1">
                            <a href="reservations.php" class="btn btn-secondary">View All Reservations</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php
$content = ob_get_clean();
include '../includes/layout.php';
?>
