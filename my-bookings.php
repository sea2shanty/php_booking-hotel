<?php
require_once 'config/database.php';

// Check if user is logged in
if (!isLoggedIn()) {
    $_SESSION['message'] = 'Please login to view your bookings';
    $_SESSION['message_type'] = 'info';
    redirect('login.php?redirect=my-bookings.php');
}

// Handle booking cancellation
if (isset($_POST['cancel_booking'])) {
    $reservation_id = (int)$_POST['reservation_id'];
    
    try {
        // Verify the reservation belongs to the current user
        $stmt = $pdo->prepare("
            UPDATE reservations 
            SET status = 'cancelled' 
            WHERE id = ? AND user_id = ? AND status = 'pending' AND check_in_date > CURDATE()
        ");
        
        if ($stmt->execute([$reservation_id, $_SESSION['user_id']])) {
            if ($stmt->rowCount() > 0) {
                $_SESSION['message'] = 'Booking cancelled successfully';
                $_SESSION['message_type'] = 'success';
            } else {
                $_SESSION['message'] = 'Unable to cancel booking. It may have already been processed or the check-in date has passed.';
                $_SESSION['message_type'] = 'error';
            }
        }
    } catch (PDOException $e) {
        error_log("Cancel booking error: " . $e->getMessage());
        $_SESSION['message'] = 'Error cancelling booking. Please try again.';
        $_SESSION['message_type'] = 'error';
    }
    
    redirect('my-bookings.php');
}

// Get user's reservations
try {
    $stmt = $pdo->prepare("
        SELECT r.*, rt.name as room_type_name, rt.image_url, rm.room_number
        FROM reservations r
        INNER JOIN rooms rm ON r.room_id = rm.id
        INNER JOIN room_types rt ON rm.room_type_id = rt.id
        WHERE r.user_id = ?
        ORDER BY r.created_at DESC
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $reservations = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("My bookings page error: " . $e->getMessage());
    $reservations = [];
    $error = 'Unable to load your bookings at the moment. Please try again later.';
}

$page_title = 'My Bookings';
ob_start();
?>

<section class="section">
    <div class="container">
        <h1 class="section-title">My Bookings</h1>
        
        <?php if (isset($error)): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php elseif (empty($reservations)): ?>
            <div class="text-center">
                <div class="alert alert-info">
                    You don't have any bookings yet.
                </div>
                <a href="booking.php" class="btn">Make Your First Reservation</a>
            </div>
        <?php else: ?>
            <div style="display: grid; gap: 2rem;">
                <?php foreach ($reservations as $reservation): ?>
                    <div class="room-card" style="display: flex; flex-direction: row; max-width: none;">
                        <img src="<?php echo $reservation['image_url'] ?: './assets/images/default-room.jpg'; ?>" 
                             alt="<?php echo htmlspecialchars($reservation['room_type_name']); ?>"
                             style="width: 250px; height: auto; object-fit: cover;">
                        
                        <div class="room-card-content" style="flex: 1; display: flex; flex-direction: column;">
                            <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 1rem;">
                                <div>
                                    <h3><?php echo htmlspecialchars($reservation['room_type_name']); ?></h3>
                                    <p><strong>Room:</strong> <?php echo htmlspecialchars($reservation['room_number']); ?></p>
                                    <p><strong>Confirmation ID:</strong> #<?php echo $reservation['id']; ?></p>
                                </div>
                                <span class="status-badge status-<?php echo $reservation['status']; ?>">
                                    <?php echo ucfirst($reservation['status']); ?>
                                </span>
                            </div>
                            
                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 1rem;">
                                <div>
                                    <strong>Check-in:</strong><br>
                                    <?php echo formatDate($reservation['check_in_date']); ?>
                                </div>
                                <div>
                                    <strong>Check-out:</strong><br>
                                    <?php echo formatDate($reservation['check_out_date']); ?>
                                </div>
                                <div>
                                    <strong>Guests:</strong><br>
                                    <?php echo $reservation['guests']; ?>
                                </div>
                                <div>
                                    <strong>Total Amount:</strong><br>
                                    <?php echo formatCurrency($reservation['total_amount']); ?>
                                </div>
                            </div>
                            
                            <?php if ($reservation['special_requests']): ?>
                                <div style="margin-bottom: 1rem;">
                                    <strong>Special Requests:</strong><br>
                                    <em><?php echo htmlspecialchars($reservation['special_requests']); ?></em>
                                </div>
                            <?php endif; ?>
                            
                            <div style="margin-top: auto;">
                                <small style="color: #666;">
                                    Booked on: <?php echo formatDate($reservation['created_at']); ?>
                                </small>
                            </div>
                            
                            <?php if ($reservation['status'] === 'pending' && strtotime($reservation['check_in_date']) > time()): ?>
                                <div style="margin-top: 1rem;">
                                    <form method="POST" style="display: inline;" 
                                          onsubmit="return confirm('Are you sure you want to cancel this booking?');">
                                        <input type="hidden" name="reservation_id" value="<?php echo $reservation['id']; ?>">
                                        <button type="submit" name="cancel_booking" class="btn" 
                                                style="background-color: #e74c3c; font-size: 0.9rem; padding: 0.5rem 1rem;">
                                            Cancel Booking
                                        </button>
                                    </form>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        
        <div class="text-center mt-2">
            <a href="booking.php" class="btn">Make Another Reservation</a>
            <a href="index.php" class="btn btn-secondary">Back to Home</a>
        </div>
    </div>
</section>

<style>
@media (max-width: 768px) {
    .room-card {
        flex-direction: column !important;
    }
    
    .room-card img {
        width: 100% !important;
        height: 200px !important;
    }
}
</style>

<?php
$content = ob_get_clean();
include 'includes/layout.php';
?>
