<?php
require_once '../config/database.php';

// Check if user is logged in and is a receptionist
if (!isLoggedIn() || !isReceptionist()) {
    $_SESSION['message'] = 'Access denied. Receptionist access required.';
    $_SESSION['message_type'] = 'error';
    redirect('../login.php');
}

// Get dashboard statistics
try {
    // Total rooms
    $stmt = $pdo->query("SELECT COUNT(*) as total_rooms FROM rooms");
    $total_rooms = $stmt->fetch()['total_rooms'];
    
    // Available rooms
    $stmt = $pdo->query("SELECT COUNT(*) as available_rooms FROM rooms WHERE status = 'available'");
    $available_rooms = $stmt->fetch()['available_rooms'];
    
    // Occupied rooms
    $stmt = $pdo->query("SELECT COUNT(*) as occupied_rooms FROM rooms WHERE status = 'occupied'");
    $occupied_rooms = $stmt->fetch()['occupied_rooms'];
    
    // Maintenance rooms
    $stmt = $pdo->query("SELECT COUNT(*) as maintenance_rooms FROM rooms WHERE status = 'maintenance'");
    $maintenance_rooms = $stmt->fetch()['maintenance_rooms'];
    
    // Today's check-ins
    $stmt = $pdo->query("SELECT COUNT(*) as checkins_today FROM reservations WHERE check_in_date = CURDATE() AND status = 'confirmed'");
    $checkins_today = $stmt->fetch()['checkins_today'];
    
    // Today's check-outs
    $stmt = $pdo->query("SELECT COUNT(*) as checkouts_today FROM reservations WHERE check_out_date = CURDATE() AND status = 'confirmed'");
    $checkouts_today = $stmt->fetch()['checkouts_today'];
    
    // Current reservations
    $stmt = $pdo->query("SELECT COUNT(*) as current_reservations FROM reservations WHERE status = 'confirmed' AND check_in_date <= CURDATE() AND check_out_date > CURDATE()");
    $current_reservations = $stmt->fetch()['current_reservations'];
    
    // Pending reservations
    $stmt = $pdo->query("SELECT COUNT(*) as pending_reservations FROM reservations WHERE status = 'pending'");
    $pending_reservations = $stmt->fetch()['pending_reservations'];
    
    // Room types summary
    $stmt = $pdo->query("
        SELECT rt.name, rt.base_price,
               COUNT(r.id) as total_rooms,
               SUM(CASE WHEN r.status = 'available' THEN 1 ELSE 0 END) as available,
               SUM(CASE WHEN r.status = 'occupied' THEN 1 ELSE 0 END) as occupied,
               SUM(CASE WHEN r.status = 'maintenance' THEN 1 ELSE 0 END) as maintenance
        FROM room_types rt
        LEFT JOIN rooms r ON rt.id = r.room_type_id
        GROUP BY rt.id, rt.name, rt.base_price
        ORDER BY rt.base_price ASC
    ");
    $room_types_summary = $stmt->fetchAll();
    
} catch (PDOException $e) {
    error_log("Receptionist dashboard error: " . $e->getMessage());
    $error = 'Unable to load dashboard data. Please try again.';
}

$page_title = 'Reception Dashboard';
ob_start();
?>

<section class="section">
    <div class="container">
        <h1 class="section-title">Reception Dashboard</h1>
        <p class="text-center">Welcome, <?php echo htmlspecialchars($_SESSION['user_name']); ?>!</p>
        
        <?php if (isset($error)): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php else: ?>
            
            <!-- Quick Actions -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 2rem;">
                <a href="book-for-customer.php" class="dashboard-card" style="background: #3498db; color: white; text-decoration: none;">
                    <h3>📅 Book for Customer</h3>
                    <p>Create new reservation</p>
                </a>
                <a href="manage-rooms.php" class="dashboard-card" style="background: #e74c3c; color: white; text-decoration: none;">
                    <h3>🏠 Manage Rooms</h3>
                    <p>Add/Remove/Update rooms</p>
                </a>
                <a href="reservations.php" class="dashboard-card" style="background: #f39c12; color: white; text-decoration: none;">
                    <h3>📋 All Reservations</h3>
                    <p>View and manage bookings</p>
                </a>
                <a href="room-status.php" class="dashboard-card" style="background: #27ae60; color: white; text-decoration: none;">
                    <h3>🔍 Room Status</h3>
                    <p>Real-time room overview</p>
                </a>
            </div>
            
            <!-- Statistics Overview -->
            <div class="stats-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 2rem;">
                <div class="stat-card">
                    <h3>Total Rooms</h3>
                    <div class="stat-number"><?php echo $total_rooms; ?></div>
                </div>
                <div class="stat-card">
                    <h3>Available</h3>
                    <div class="stat-number" style="color: #27ae60;"><?php echo $available_rooms; ?></div>
                </div>
                <div class="stat-card">
                    <h3>Occupied</h3>
                    <div class="stat-number" style="color: #e74c3c;"><?php echo $occupied_rooms; ?></div>
                </div>
                <div class="stat-card">
                    <h3>Maintenance</h3>
                    <div class="stat-number" style="color: #f39c12;"><?php echo $maintenance_rooms; ?></div>
                </div>
                <div class="stat-card">
                    <h3>Check-ins Today</h3>
                    <div class="stat-number" style="color: #3498db;"><?php echo $checkins_today; ?></div>
                </div>
                <div class="stat-card">
                    <h3>Check-outs Today</h3>
                    <div class="stat-number" style="color: #9b59b6;"><?php echo $checkouts_today; ?></div>
                </div>
                <div class="stat-card">
                    <h3>Current Guests</h3>
                    <div class="stat-number"><?php echo $current_reservations; ?></div>
                </div>
                <div class="stat-card">
                    <h3>Pending Bookings</h3>
                    <div class="stat-number" style="color: #f39c12;"><?php echo $pending_reservations; ?></div>
                </div>
            </div>
            
            <!-- Room Types Summary -->
            <div class="card" style="padding: 1.5rem;">
                <h3 style="margin-bottom: 1rem;">Room Types Summary</h3>
                <div class="table-responsive">
                    <table style="width: 100%; border-collapse: collapse;">
                        <thead>
                            <tr style="background-color: #f8f9fa;">
                                <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Room Type</th>
                                <th style="padding: 0.75rem; text-align: center; border-bottom: 2px solid #dee2e6;">Base Price</th>
                                <th style="padding: 0.75rem; text-align: center; border-bottom: 2px solid #dee2e6;">Total</th>
                                <th style="padding: 0.75rem; text-align: center; border-bottom: 2px solid #dee2e6;">Available</th>
                                <th style="padding: 0.75rem; text-align: center; border-bottom: 2px solid #dee2e6;">Occupied</th>
                                <th style="padding: 0.75rem; text-align: center; border-bottom: 2px solid #dee2e6;">Maintenance</th>
                                <th style="padding: 0.75rem; text-align: center; border-bottom: 2px solid #dee2e6;">Occupancy %</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($room_types_summary as $room_type): ?>
                                <?php 
                                $occupancy_rate = $room_type['total_rooms'] > 0 ? 
                                    round(($room_type['occupied'] / $room_type['total_rooms']) * 100, 1) : 0;
                                ?>
                                <tr>
                                    <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;">
                                        <strong><?php echo htmlspecialchars($room_type['name']); ?></strong>
                                    </td>
                                    <td style="padding: 0.75rem; text-align: center; border-bottom: 1px solid #dee2e6;">
                                        <?php echo formatCurrency($room_type['base_price']); ?>
                                    </td>
                                    <td style="padding: 0.75rem; text-align: center; border-bottom: 1px solid #dee2e6;">
                                        <?php echo $room_type['total_rooms']; ?>
                                    </td>
                                    <td style="padding: 0.75rem; text-align: center; border-bottom: 1px solid #dee2e6; color: #27ae60;">
                                        <?php echo $room_type['available']; ?>
                                    </td>
                                    <td style="padding: 0.75rem; text-align: center; border-bottom: 1px solid #dee2e6; color: #e74c3c;">
                                        <?php echo $room_type['occupied']; ?>
                                    </td>
                                    <td style="padding: 0.75rem; text-align: center; border-bottom: 1px solid #dee2e6; color: #f39c12;">
                                        <?php echo $room_type['maintenance']; ?>
                                    </td>
                                    <td style="padding: 0.75rem; text-align: center; border-bottom: 1px solid #dee2e6;">
                                        <span style="font-weight: bold; color: <?php echo $occupancy_rate > 80 ? '#e74c3c' : ($occupancy_rate > 60 ? '#f39c12' : '#27ae60'); ?>">
                                            <?php echo $occupancy_rate; ?>%
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
        <?php endif; ?>
    </div>
</section>

<style>
.dashboard-card {
    padding: 1.5rem;
    border-radius: 8px;
    text-align: center;
    transition: transform 0.2s;
    display: block;
}

.dashboard-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
}

.dashboard-card h3 {
    margin: 0 0 0.5rem 0;
    font-size: 1.1rem;
}

.dashboard-card p {
    margin: 0;
    font-size: 0.9rem;
    opacity: 0.9;
}

.stat-card {
    background: white;
    padding: 1.5rem;
    border-radius: 8px;
    text-align: center;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.stat-card h3 {
    margin: 0 0 0.5rem 0;
    font-size: 0.9rem;
    color: #6c757d;
    font-weight: 500;
}

.stat-number {
    font-size: 2rem;
    font-weight: bold;
    color: #2c3e50;
}

.card {
    background: white;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.table-responsive {
    overflow-x: auto;
}

@media (max-width: 768px) {
    .stats-grid {
        grid-template-columns: repeat(2, 1fr) !important;
    }
    
    .stat-number {
        font-size: 1.5rem;
    }
}
</style>

<?php
$content = ob_get_clean();
include '../includes/layout.php';
?>
