<?php
require_once 'config/database.php';

// Check if user is logged in
if (!isLoggedIn()) {
    $_SESSION['message'] = 'Please login to view this page';
    $_SESSION['message_type'] = 'info';
    redirect('login.php');
}

// Check if we have a successful payment in session
if (!isset($_SESSION['last_reservation_id'])) {
    $_SESSION['message'] = 'No payment confirmation found';
    $_SESSION['message_type'] = 'error';
    redirect('booking.php');
}

$reservation_id = $_SESSION['last_reservation_id'];
$transaction_id = $_SESSION['transaction_id'] ?? 'N/A';

// Get reservation details
try {
    // Get basic reservation info
    $stmt = $pdo->prepare("
        SELECT r.*, rm.room_number, rt.name as room_type_name, rt.base_price, 
               CONCAT(u.first_name, ' ', u.last_name) as user_name, u.email
        FROM reservations r
        JOIN rooms rm ON r.room_id = rm.id
        JOIN room_types rt ON rm.room_type_id = rt.id
        JOIN users u ON r.user_id = u.id
        WHERE r.id = ? AND r.user_id = ?
    ");
    $stmt->execute([$reservation_id, $_SESSION['user_id']]);
    $reservation = $stmt->fetch();
    
    if (!$reservation) {
        $_SESSION['message'] = 'Reservation not found';
        $_SESSION['message_type'] = 'error';
        redirect('my-bookings.php');
    }
    
    // Get payment details separately
    $stmt = $pdo->prepare("SELECT transaction_id, payment_method, amount as payment_amount FROM payments WHERE reservation_id = ?");
    $stmt->execute([$reservation_id]);
    $payment = $stmt->fetch();
    
    if ($payment) {
        $reservation['transaction_id'] = $payment['transaction_id'];
        $reservation['payment_method'] = $payment['payment_method'];
        $reservation['payment_amount'] = $payment['payment_amount'];
    }
    
} catch (PDOException $e) {
    error_log("Payment success page error: " . $e->getMessage());
    $_SESSION['message'] = 'Unable to load reservation details. Please contact support.';
    $_SESSION['message_type'] = 'error';
    redirect('my-bookings.php');
}

// Clear session variables
unset($_SESSION['last_reservation_id']);
unset($_SESSION['transaction_id']);

$page_title = 'Payment Successful';
ob_start();
?>

<section class="section">
    <div class="container" style="max-width: 800px;">
        <!-- Success Header -->
        <div style="text-align: center; margin-bottom: 2rem;">
            <div style="width: 80px; height: 80px; background-color: #27ae60; border-radius: 50%; 
                        display: flex; align-items: center; justify-content: center; margin: 0 auto 1rem;">
                <svg width="40" height="40" fill="white" viewBox="0 0 24 24">
                    <path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
            </div>
            <h1 style="color: #27ae60; margin-bottom: 0.5rem;">Payment Successful!</h1>
            <p style="color: #6c757d; font-size: 1.1rem;">Your reservation has been confirmed</p>
        </div>
        
        <!-- Reservation Details -->
        <div class="card" style="padding: 2rem; margin-bottom: 2rem;">
            <h3 style="margin-bottom: 1.5rem; color: #2c3e50; text-align: center;">Reservation Confirmation</h3>
            
            <div style="display: grid; gap: 1rem; margin-bottom: 2rem;">
                <div class="detail-row">
                    <span class="detail-label">Confirmation ID:</span>
                    <span class="detail-value" style="font-weight: bold; color: #e74c3c;">#<?php echo $reservation_id; ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Transaction ID:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($reservation['transaction_id'] ?? $transaction_id); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Guest Name:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($reservation['user_name']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Email:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($reservation['email']); ?></span>
                </div>
            </div>
            
            <hr style="margin: 1.5rem 0;">
            
            <div style="display: grid; gap: 1rem;">
                <div class="detail-row">
                    <span class="detail-label">Room Type:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($reservation['room_type_name']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Room Number:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($reservation['room_number']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Check-in Date:</span>
                    <span class="detail-value"><?php echo date('F j, Y', strtotime($reservation['check_in_date'])); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Check-out Date:</span>
                    <span class="detail-value"><?php echo date('F j, Y', strtotime($reservation['check_out_date'])); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Number of Guests:</span>
                    <span class="detail-value"><?php echo $reservation['guests']; ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Number of Nights:</span>
                    <span class="detail-value">
                        <?php 
                        $nights = (strtotime($reservation['check_out_date']) - strtotime($reservation['check_in_date'])) / (60 * 60 * 24);
                        echo $nights;
                        ?>
                    </span>
                </div>
                
                <?php if (!empty($reservation['special_requests'])): ?>
                    <div class="detail-row">
                        <span class="detail-label">Special Requests:</span>
                        <span class="detail-value"><?php echo htmlspecialchars($reservation['special_requests']); ?></span>
                    </div>
                <?php endif; ?>
            </div>
            
            <hr style="margin: 1.5rem 0;">
            
            <div style="display: grid; gap: 1rem;">
                <div class="detail-row">
                    <span class="detail-label">Payment Method:</span>
                    <span class="detail-value"><?php echo ucfirst(str_replace('_', ' ', $reservation['payment_method'])); ?></span>
                </div>
                <div class="detail-row" style="font-size: 1.2rem; font-weight: bold;">
                    <span class="detail-label">Total Amount Paid:</span>
                    <span class="detail-value" style="color: #27ae60;"><?php echo formatCurrency($reservation['total_amount']); ?></span>
                </div>
            </div>
        </div>
        
        <!-- Important Information -->
        <div class="card" style="padding: 1.5rem; background-color: #f8f9fa; margin-bottom: 2rem;">
            <h4 style="margin-bottom: 1rem; color: #2c3e50;">Important Information</h4>
            <ul style="margin: 0; padding-left: 1.5rem; color: #6c757d;">
                <li>Please arrive after 3:00 PM on your check-in date</li>
                <li>Check-out time is 11:00 AM</li>
                <li>A confirmation email has been sent to your registered email address</li>
                <li>Please bring a valid photo ID for check-in</li>
                <li>For any changes or cancellations, please contact us at least 24 hours in advance</li>
            </ul>
        </div>
        
        <!-- Action Buttons -->
        <div style="text-align: center;">
            <a href="my-bookings.php" class="btn" style="margin-right: 1rem;">
                View All Bookings
            </a>
            <a href="index.php" class="btn" style="background-color: #6c757d;">
                Return to Home
            </a>
        </div>
        
        <!-- Print Button -->
        <div style="text-align: center; margin-top: 1rem;">
            <button onclick="window.print()" class="btn" style="background-color: #17a2b8;">
                🖨️ Print Confirmation
            </button>
        </div>
    </div>
</section>

<style>
.detail-row {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    padding: 0.5rem 0;
    border-bottom: 1px solid #f1f3f4;
}

.detail-row:last-child {
    border-bottom: none;
}

.detail-label {
    font-weight: 500;
    color: #6c757d;
    min-width: 150px;
}

.detail-value {
    text-align: right;
    flex: 1;
}

@media print {
    .btn {
        display: none !important;
    }
    
    .section {
        padding: 1rem 0;
    }
    
    body {
        font-size: 12px;
    }
    
    .card {
        box-shadow: none !important;
        border: 1px solid #ddd;
    }
}

@media (max-width: 768px) {
    .detail-row {
        flex-direction: column;
        gap: 0.25rem;
    }
    
    .detail-label {
        min-width: auto;
    }
    
    .detail-value {
        text-align: left;
    }
}
</style>

<?php
$content = ob_get_clean();
include 'includes/layout.php';
?>
