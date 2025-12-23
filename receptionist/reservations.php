<?php
require_once '../config/database.php';

// Check if user is logged in and is a receptionist
if (!isLoggedIn() || !isReceptionist()) {
    $_SESSION['message'] = 'Access denied. Receptionist access required.';
    $_SESSION['message_type'] = 'error';
    redirect('../login.php');
}

$error = '';
$success = '';

// Handle reservation status updates
if ($_POST && isset($_POST['update_status'])) {
    $reservation_id = (int)$_POST['reservation_id'];
    $new_status = $_POST['new_status'];
    
    try {
        $stmt = $pdo->prepare("UPDATE reservations SET status = ? WHERE id = ?");
        if ($stmt->execute([$new_status, $reservation_id])) {
            
            // If status changed to confirmed/cancelled, update room status
            if ($new_status === 'confirmed') {
                $stmt = $pdo->prepare("
                    UPDATE rooms r 
                    INNER JOIN reservations res ON r.id = res.room_id 
                    SET r.status = 'occupied' 
                    WHERE res.id = ? AND res.check_in_date <= CURDATE()
                ");
                $stmt->execute([$reservation_id]);
            } elseif ($new_status === 'cancelled') {
                $stmt = $pdo->prepare("
                    UPDATE rooms r 
                    INNER JOIN reservations res ON r.id = res.room_id 
                    SET r.status = 'available' 
                    WHERE res.id = ?
                ");
                $stmt->execute([$reservation_id]);
            }
            
            $success = "Reservation status updated successfully!";
        }
    } catch (PDOException $e) {
        $error = 'Failed to update reservation status. Please try again.';
    }
}

// Get filter parameters
$status_filter = $_GET['status'] ?? '';
$date_filter = $_GET['date'] ?? '';

// Build query with filters
$where_conditions = [];
$params = [];

if (!empty($status_filter)) {
    $where_conditions[] = "r.status = ?";
    $params[] = $status_filter;
}

if (!empty($date_filter)) {
    $where_conditions[] = "r.check_in_date = ?";
    $params[] = $date_filter;
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get all reservations
try {
    $sql = "
        SELECT r.*, 
               u.first_name, u.last_name, u.email, u.phone,
               rt.name as room_type_name, rt.base_price,
               rm.room_number,
               p.payment_method, p.payment_status, p.transaction_id
        FROM reservations r
        INNER JOIN users u ON r.user_id = u.id
        INNER JOIN rooms rm ON r.room_id = rm.id
        INNER JOIN room_types rt ON rm.room_type_id = rt.id
        LEFT JOIN payments p ON r.id = p.reservation_id
        $where_clause
        ORDER BY r.created_at DESC
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $reservations = $stmt->fetchAll();
    
    // Get status counts for filter buttons
    $stmt = $pdo->query("
        SELECT status, COUNT(*) as count 
        FROM reservations 
        GROUP BY status
    ");
    $status_counts = [];
    while ($row = $stmt->fetch()) {
        $status_counts[$row['status']] = $row['count'];
    }
    
} catch (PDOException $e) {
    $reservations = [];
    $error = 'Unable to load reservations data. Please try again.';
}

$page_title = 'Manage Reservations';
ob_start();
?>

<section class="section">
    <div class="container">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem;">
            <h1 class="section-title" style="margin: 0;">Manage Reservations</h1>
            <a href="dashboard.php" class="btn" style="background-color: #6c757d;">← Back to Dashboard</a>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <!-- Filters -->
        <div class="card" style="padding: 1rem; margin-bottom: 2rem;">
            <div style="display: flex; flex-wrap: wrap; gap: 1rem; align-items: center;">
                <div>
                    <strong>Filter by Status:</strong>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => ''])); ?>" 
                       class="filter-btn <?php echo empty($status_filter) ? 'active' : ''; ?>">
                        All (<?php echo array_sum($status_counts); ?>)
                    </a>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'pending'])); ?>" 
                       class="filter-btn <?php echo $status_filter === 'pending' ? 'active' : ''; ?>">
                        Pending (<?php echo $status_counts['pending'] ?? 0; ?>)
                    </a>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'confirmed'])); ?>" 
                       class="filter-btn <?php echo $status_filter === 'confirmed' ? 'active' : ''; ?>">
                        Confirmed (<?php echo $status_counts['confirmed'] ?? 0; ?>)
                    </a>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'cancelled'])); ?>" 
                       class="filter-btn <?php echo $status_filter === 'cancelled' ? 'active' : ''; ?>">
                        Cancelled (<?php echo $status_counts['cancelled'] ?? 0; ?>)
                    </a>
                    <a href="?<?php echo http_build_query(array_merge($_GET, ['status' => 'completed'])); ?>" 
                       class="filter-btn <?php echo $status_filter === 'completed' ? 'active' : ''; ?>">
                        Completed (<?php echo $status_counts['completed'] ?? 0; ?>)
                    </a>
                </div>
                
                <div style="margin-left: auto;">
                    <form method="GET" style="display: flex; gap: 0.5rem; align-items: center;">
                        <input type="hidden" name="status" value="<?php echo htmlspecialchars($status_filter); ?>">
                        <label for="date_filter">Check-in Date:</label>
                        <input type="date" id="date_filter" name="date" value="<?php echo htmlspecialchars($date_filter); ?>" 
                               onchange="this.form.submit()" style="padding: 0.25rem;">
                        <button type="submit" class="btn" style="padding: 0.25rem 0.5rem; font-size: 0.9rem;">Filter</button>
                    </form>
                </div>
            </div>
        </div>
        
        <!-- Reservations List -->
        <div class="card" style="padding: 1.5rem;">
            <h3 style="margin-bottom: 1rem;">
                Reservations (<?php echo count($reservations); ?> 
                <?php echo !empty($status_filter) ? "- " . ucfirst($status_filter) : ""; ?>)
            </h3>
            
            <?php if (empty($reservations)): ?>
                <p style="text-align: center; color: #6c757d; padding: 2rem;">No reservations found.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table style="width: 100%; border-collapse: collapse;">
                        <thead>
                            <tr style="background-color: #f8f9fa;">
                                <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">ID</th>
                                <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Guest</th>
                                <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Room</th>
                                <th style="padding: 0.75rem; text-align: center; border-bottom: 2px solid #dee2e6;">Dates</th>
                                <th style="padding: 0.75rem; text-align: center; border-bottom: 2px solid #dee2e6;">Guests</th>
                                <th style="padding: 0.75rem; text-align: center; border-bottom: 2px solid #dee2e6;">Amount</th>
                                <th style="padding: 0.75rem; text-align: center; border-bottom: 2px solid #dee2e6;">Status</th>
                                <th style="padding: 0.75rem; text-align: center; border-bottom: 2px solid #dee2e6;">Payment</th>
                                <th style="padding: 0.75rem; text-align: center; border-bottom: 2px solid #dee2e6;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($reservations as $reservation): ?>
                                <tr>
                                    <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;">
                                        <strong>#<?php echo $reservation['id']; ?></strong>
                                    </td>
                                    <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;">
                                        <div>
                                            <strong><?php echo htmlspecialchars($reservation['first_name'] . ' ' . $reservation['last_name']); ?></strong><br>
                                            <small><?php echo htmlspecialchars($reservation['email']); ?></small>
                                            <?php if ($reservation['phone']): ?>
                                                <br><small><?php echo htmlspecialchars($reservation['phone']); ?></small>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;">
                                        <div>
                                            <strong><?php echo htmlspecialchars($reservation['room_number']); ?></strong><br>
                                            <small><?php echo htmlspecialchars($reservation['room_type_name']); ?></small>
                                        </div>
                                    </td>
                                    <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6; text-align: center;">
                                        <div style="font-size: 0.9rem;">
                                            <?php echo date('M j', strtotime($reservation['check_in_date'])); ?> - 
                                            <?php echo date('M j, Y', strtotime($reservation['check_out_date'])); ?><br>
                                            <small style="color: #6c757d;">
                                                <?php 
                                                $nights = (strtotime($reservation['check_out_date']) - strtotime($reservation['check_in_date'])) / (60 * 60 * 24);
                                                echo $nights . ' night' . ($nights > 1 ? 's' : '');
                                                ?>
                                            </small>
                                        </div>
                                    </td>
                                    <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6; text-align: center;">
                                        <?php echo $reservation['guests']; ?>
                                    </td>
                                    <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6; text-align: center;">
                                        <strong><?php echo formatCurrency($reservation['total_amount']); ?></strong>
                                    </td>
                                    <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6; text-align: center;">
                                        <span class="status-badge status-<?php echo $reservation['status']; ?>">
                                            <?php echo ucfirst($reservation['status']); ?>
                                        </span>
                                    </td>
                                    <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6; text-align: center;">
                                        <?php if ($reservation['payment_status']): ?>
                                            <div style="font-size: 0.9rem;">
                                                <span class="status-badge status-<?php echo $reservation['payment_status']; ?>">
                                                    <?php echo ucfirst($reservation['payment_status']); ?>
                                                </span>
                                                <br><small><?php echo ucfirst(str_replace('_', ' ', $reservation['payment_method'] ?? '')); ?></small>
                                            </div>
                                        <?php else: ?>
                                            <span style="color: #6c757d;">No payment</span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6; text-align: center;">
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="reservation_id" value="<?php echo $reservation['id']; ?>">
                                            <select name="new_status" onchange="this.form.submit()" style="font-size: 0.8rem; padding: 0.25rem;">
                                                <option value="">Change Status</option>
                                                <option value="pending" <?php echo $reservation['status'] === 'pending' ? 'disabled' : ''; ?>>Pending</option>
                                                <option value="confirmed" <?php echo $reservation['status'] === 'confirmed' ? 'disabled' : ''; ?>>Confirmed</option>
                                                <option value="cancelled" <?php echo $reservation['status'] === 'cancelled' ? 'disabled' : ''; ?>>Cancelled</option>
                                                <option value="completed" <?php echo $reservation['status'] === 'completed' ? 'disabled' : ''; ?>>Completed</option>
                                            </select>
                                            <input type="hidden" name="update_status" value="1">
                                        </form>
                                    </td>
                                </tr>
                                <?php if ($reservation['special_requests']): ?>
                                    <tr style="background-color: #f8f9fa;">
                                        <td colspan="9" style="padding: 0.5rem 0.75rem; border-bottom: 1px solid #dee2e6; font-size: 0.9rem;">
                                            <strong>Special Requests:</strong> <?php echo htmlspecialchars($reservation['special_requests']); ?>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<style>
.filter-btn {
    display: inline-block;
    padding: 0.5rem 1rem;
    margin: 0 0.25rem;
    background: white;
    border: 1px solid #dee2e6;
    border-radius: 4px;
    text-decoration: none;
    color: #495057;
    font-size: 0.9rem;
}

.filter-btn:hover {
    background: #f8f9fa;
}

.filter-btn.active {
    background: #3498db;
    color: white;
    border-color: #3498db;
}

.status-badge {
    padding: 0.25rem 0.5rem;
    border-radius: 4px;
    font-size: 0.8rem;
    font-weight: bold;
}

.status-pending {
    background-color: #fff3cd;
    color: #856404;
}

.status-confirmed {
    background-color: #d4edda;
    color: #155724;
}

.status-cancelled {
    background-color: #f8d7da;
    color: #721c24;
}

.status-completed {
    background-color: #cce5ff;
    color: #004085;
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
    .filter-btn {
        font-size: 0.8rem;
        padding: 0.25rem 0.5rem;
    }
}
</style>

<?php
$content = ob_get_clean();
include '../includes/layout.php';
?>
