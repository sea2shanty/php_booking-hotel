<?php
require_once '../config/database.php';

// Check if user is admin
if (!isLoggedIn() || !isAdmin()) {
    $_SESSION['message'] = 'Access denied. Admin privileges required.';
    $_SESSION['message_type'] = 'error';
    redirect('../login.php');
}

// Handle status updates
if (isset($_POST['update_status'])) {
    $reservation_id = (int)$_POST['reservation_id'];
    $new_status = $_POST['status'];
    
    $allowed_statuses = ['pending', 'confirmed', 'cancelled', 'completed'];
    
    if (in_array($new_status, $allowed_statuses)) {
        try {
            $stmt = $pdo->prepare("UPDATE reservations SET status = ? WHERE id = ?");
            if ($stmt->execute([$new_status, $reservation_id])) {
                $_SESSION['message'] = 'Reservation status updated successfully';
                $_SESSION['message_type'] = 'success';
            }
        } catch (PDOException $e) {
            $_SESSION['message'] = 'Error updating reservation status';
            $_SESSION['message_type'] = 'error';
        }
    }
    
    redirect('reservations.php');
}

// Get filters
$status_filter = $_GET['status'] ?? '';
$date_filter = $_GET['date'] ?? '';
$search = $_GET['search'] ?? '';

// Build query
$sql = "
    SELECT r.*, rt.name as room_type_name, rm.room_number, 
           CONCAT(u.first_name, ' ', u.last_name) as customer_name, u.email as customer_email
    FROM reservations r
    INNER JOIN rooms rm ON r.room_id = rm.id
    INNER JOIN room_types rt ON rm.room_type_id = rt.id
    INNER JOIN users u ON r.user_id = u.id
    WHERE 1=1
";

$params = [];

if ($status_filter) {
    $sql .= " AND r.status = ?";
    $params[] = $status_filter;
}

if ($date_filter) {
    $sql .= " AND DATE(r.check_in_date) = ?";
    $params[] = $date_filter;
}

if ($search) {
    $sql .= " AND (CONCAT(u.first_name, ' ', u.last_name) LIKE ? OR u.email LIKE ? OR r.id LIKE ?)";
    $search_param = "%$search%";
    $params[] = $search_param;
    $params[] = $search_param;
    $params[] = $search_param;
}

$sql .= " ORDER BY r.created_at DESC";

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $reservations = $stmt->fetchAll();
} catch (PDOException $e) {
    $reservations = [];
    $error = 'Unable to load reservations';
}

$page_title = 'Manage Reservations - Admin';
ob_start();
?>

<section class="section">
    <div class="container">
        <div class="d-flex justify-between align-center mb-2">
            <h1 class="section-title" style="margin: 0;">Manage Reservations</h1>
            <a href="dashboard.php" class="btn btn-secondary">Back to Dashboard</a>
        </div>
        
        <!-- Filters -->
        <div class="room-card mb-2">
            <div class="room-card-content">
                <h3 style="margin-bottom: 1rem;">Filter Reservations</h3>
                
                <form method="GET" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; align-items: end;">
                    <div class="form-group" style="margin: 0;">
                        <label for="status">Status</label>
                        <select name="status" id="status" class="form-control">
                            <option value="">All Statuses</option>
                            <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="confirmed" <?php echo $status_filter === 'confirmed' ? 'selected' : ''; ?>>Confirmed</option>
                            <option value="cancelled" <?php echo $status_filter === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                            <option value="completed" <?php echo $status_filter === 'completed' ? 'selected' : ''; ?>>Completed</option>
                        </select>
                    </div>
                    
                    <div class="form-group" style="margin: 0;">
                        <label for="date">Check-in Date</label>
                        <input type="date" name="date" id="date" class="form-control" value="<?php echo htmlspecialchars($date_filter); ?>">
                    </div>
                    
                    <div class="form-group" style="margin: 0;">
                        <label for="search">Search</label>
                        <input type="text" name="search" id="search" class="form-control" 
                               placeholder="Customer name, email, or ID" value="<?php echo htmlspecialchars($search); ?>">
                    </div>
                    
                    <div>
                        <button type="submit" class="btn">Filter</button>
                        <a href="reservations.php" class="btn btn-secondary" style="margin-left: 0.5rem;">Clear</a>
                    </div>
                </form>
            </div>
        </div>
        
        <?php if (isset($error)): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php elseif (empty($reservations)): ?>
            <div class="alert alert-info">No reservations found matching your criteria.</div>
        <?php else: ?>
            <div class="room-card">
                <div class="room-card-content">
                    <h3 style="margin-bottom: 1rem;">
                        Reservations (<?php echo count($reservations); ?> found)
                    </h3>
                    
                    <div style="overflow-x: auto;">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Customer</th>
                                    <th>Room</th>
                                    <th>Dates</th>
                                    <th>Guests</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                    <th>Booked</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($reservations as $reservation): ?>
                                    <tr>
                                        <td><strong>#<?php echo $reservation['id']; ?></strong></td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($reservation['customer_name']); ?></strong><br>
                                            <small><?php echo htmlspecialchars($reservation['customer_email']); ?></small>
                                        </td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($reservation['room_type_name']); ?></strong><br>
                                            <small>Room <?php echo $reservation['room_number']; ?></small>
                                        </td>
                                        <td>
                                            <strong>In:</strong> <?php echo formatDate($reservation['check_in_date']); ?><br>
                                            <strong>Out:</strong> <?php echo formatDate($reservation['check_out_date']); ?>
                                        </td>
                                        <td><?php echo $reservation['guests']; ?></td>
                                        <td><strong><?php echo formatCurrency($reservation['total_amount']); ?></strong></td>
                                        <td>
                                            <span class="status-badge status-<?php echo $reservation['status']; ?>">
                                                <?php echo ucfirst($reservation['status']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo formatDate($reservation['created_at']); ?></td>
                                        <td>
                                            <form method="POST" style="display: inline-block;">
                                                <input type="hidden" name="reservation_id" value="<?php echo $reservation['id']; ?>">
                                                <select name="status" class="form-control" style="font-size: 0.8rem; padding: 0.3rem;" 
                                                        onchange="this.form.submit()">
                                                    <option value="pending" <?php echo $reservation['status'] === 'pending' ? 'selected' : ''; ?>>Pending</option>
                                                    <option value="confirmed" <?php echo $reservation['status'] === 'confirmed' ? 'selected' : ''; ?>>Confirmed</option>
                                                    <option value="cancelled" <?php echo $reservation['status'] === 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                                    <option value="completed" <?php echo $reservation['status'] === 'completed' ? 'selected' : ''; ?>>Completed</option>
                                                </select>
                                                <input type="hidden" name="update_status" value="1">
                                            </form>
                                            <br>
                                            <a href="reservation-details.php?id=<?php echo $reservation['id']; ?>" 
                                               style="color: #3498db; text-decoration: none; font-size: 0.9rem;">View Details</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php
$content = ob_get_clean();
include '../includes/layout.php';
?>
