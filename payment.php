<?php
require_once 'config/database.php';

// Check if user is logged in
if (!isLoggedIn()) {
    $_SESSION['message'] = 'Please login to continue';
    $_SESSION['message_type'] = 'info';
    redirect('login.php');
}

$error = '';
$success = '';

// Get booking details from session
if (!isset($_SESSION['pending_booking'])) {
    $_SESSION['message'] = 'No pending booking found';
    $_SESSION['message_type'] = 'error';
    redirect('booking.php');
}

$booking_data = $_SESSION['pending_booking'];

// Get room type details
try {
    $stmt = $pdo->prepare("SELECT * FROM room_types WHERE id = ?");
    $stmt->execute([$booking_data['room_type_id']]);
    $room_type = $stmt->fetch();
    
    if (!$room_type) {
        $_SESSION['message'] = 'Invalid room type';
        $_SESSION['message_type'] = 'error';
        redirect('booking.php');
    }
} catch (PDOException $e) {
    error_log("Payment page database error: " . $e->getMessage());
    $_SESSION['message'] = 'Unable to load room details. Please try again.';
    $_SESSION['message_type'] = 'error';
    redirect('booking.php');
}

// Process payment form
if ($_POST && isset($_POST['process_payment'])) {
    $payment_method = $_POST['payment_method'];
    $card_number = $_POST['card_number'] ?? '';
    $expiry_month = $_POST['expiry_month'] ?? '';
    $expiry_year = $_POST['expiry_year'] ?? '';
    $cvv = $_POST['cvv'] ?? '';
    $cardholder_name = $_POST['cardholder_name'] ?? '';
    $billing_address = $_POST['billing_address'] ?? '';
    
    // Basic validation
    if (empty($payment_method)) {
        $error = 'Please select a payment method';
    } elseif ($payment_method === 'credit_card' || $payment_method === 'debit_card') {
        if (empty($card_number) || empty($expiry_month) || empty($expiry_year) || empty($cvv) || empty($cardholder_name)) {
            $error = 'Please fill in all card details';
        } elseif (strlen($card_number) < 16) {
            $error = 'Please enter a valid card number';
        } elseif (strlen($cvv) < 3) {
            $error = 'Please enter a valid CVV';
        }
    }
    
    if (!$error) {
        try {
            // Start transaction
            $pdo->beginTransaction();
            
            // Find available room (double-check availability)
            $stmt = $pdo->prepare("
                SELECT r.id 
                FROM rooms r 
                WHERE r.room_type_id = ? 
                AND r.status = 'available'
                AND r.id NOT IN (
                    SELECT res.room_id 
                    FROM reservations res 
                    WHERE res.status NOT IN ('cancelled') 
                    AND (
                        (res.check_in_date <= ? AND res.check_out_date > ?) OR
                        (res.check_in_date < ? AND res.check_out_date >= ?) OR
                        (res.check_in_date >= ? AND res.check_out_date <= ?)
                    )
                )
                LIMIT 1
            ");
            $stmt->execute([
                $booking_data['room_type_id'],
                $booking_data['check_in_date'], $booking_data['check_in_date'],
                $booking_data['check_out_date'], $booking_data['check_out_date'],
                $booking_data['check_in_date'], $booking_data['check_out_date']
            ]);
            $available_room = $stmt->fetch();
            
            if (!$available_room) {
                throw new Exception('Room is no longer available');
            }
            
            // Create reservation
            $stmt = $pdo->prepare("
                INSERT INTO reservations (user_id, room_id, check_in_date, check_out_date, guests, total_amount, special_requests, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'confirmed')
            ");
            
            $stmt->execute([
                $_SESSION['user_id'],
                $available_room['id'],
                $booking_data['check_in_date'],
                $booking_data['check_out_date'],
                $booking_data['guests'],
                $booking_data['total_amount'],
                $booking_data['special_requests']
            ]);
            
            $reservation_id = $pdo->lastInsertId();
            
            // Simulate payment processing (always successful for dummy payment)
            $transaction_id = 'TXN' . time() . rand(1000, 9999);
            
            // Create payment record
            $stmt = $pdo->prepare("
                INSERT INTO payments (reservation_id, amount, payment_method, payment_status, transaction_id)
                VALUES (?, ?, ?, 'completed', ?)
            ");
            
            $stmt->execute([
                $reservation_id,
                $booking_data['total_amount'],
                $payment_method,
                $transaction_id
            ]);
            
            // Commit transaction
            $pdo->commit();
            
            // Clear pending booking from session
            unset($_SESSION['pending_booking']);
            
            // Set success message
            $_SESSION['message'] = 'Payment successful! Your reservation has been confirmed. Confirmation ID: ' . $reservation_id;
            $_SESSION['message_type'] = 'success';
            $_SESSION['last_reservation_id'] = $reservation_id;
            $_SESSION['transaction_id'] = $transaction_id;
            
            redirect('payment-success.php');
            
        } catch (Exception $e) {
            $pdo->rollBack();
            error_log("Payment processing error: " . $e->getMessage());
            $error = 'Payment failed. Please try again or contact support if the problem persists.';
        }
    }
}

$page_title = 'Payment';
ob_start();
?>

<section class="section">
    <div class="container">
        <h1 class="section-title">Complete Your Payment</h1>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <div style="display: grid; grid-template-columns: 1fr 400px; gap: 2rem; max-width: 1200px; margin: 0 auto;">
            <!-- Payment Form -->
            <div class="form-container">
                <h3 style="margin-bottom: 1.5rem; color: #2c3e50;">Payment Information</h3>
                
                <form method="POST" id="payment-form">
                    <div class="form-group">
                        <label>Payment Method *</label>
                        <div style="display: grid; gap: 0.5rem; margin-top: 0.5rem;">
                            <label style="display: flex; align-items: center; padding: 0.75rem; border: 2px solid #e1e5e9; border-radius: 8px; cursor: pointer;">
                                <input type="radio" name="payment_method" value="credit_card" required style="margin-right: 0.5rem;">
                                <span>💳 Credit Card</span>
                            </label>
                            <label style="display: flex; align-items: center; padding: 0.75rem; border: 2px solid #e1e5e9; border-radius: 8px; cursor: pointer;">
                                <input type="radio" name="payment_method" value="debit_card" required style="margin-right: 0.5rem;">
                                <span>💳 Debit Card</span>
                            </label>
                            <label style="display: flex; align-items: center; padding: 0.75rem; border: 2px solid #e1e5e9; border-radius: 8px; cursor: pointer;">
                                <input type="radio" name="payment_method" value="online" required style="margin-right: 0.5rem;">
                                <span>🌐 Online Banking</span>
                            </label>
                        </div>
                    </div>
                    
                    <div id="card-details" style="display: none;">
                        <div class="form-group">
                            <label for="card_number">Card Number *</label>
                            <input type="text" id="card_number" name="card_number" class="form-control" 
                                   placeholder="1234 5678 9012 3456" maxlength="19">
                        </div>
                        
                        <div class="form-row">
                            <div class="form-group">
                                <label for="expiry_month">Expiry Month *</label>
                                <select id="expiry_month" name="expiry_month" class="form-control">
                                    <option value="">Month</option>
                                    <?php for ($i = 1; $i <= 12; $i++): ?>
                                        <option value="<?php echo sprintf('%02d', $i); ?>"><?php echo sprintf('%02d', $i); ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="expiry_year">Expiry Year *</label>
                                <select id="expiry_year" name="expiry_year" class="form-control">
                                    <option value="">Year</option>
                                    <?php for ($i = date('Y'); $i <= date('Y') + 20; $i++): ?>
                                        <option value="<?php echo $i; ?>"><?php echo $i; ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="cvv">CVV *</label>
                                <input type="text" id="cvv" name="cvv" class="form-control" 
                                       placeholder="123" maxlength="4">
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="cardholder_name">Cardholder Name *</label>
                            <input type="text" id="cardholder_name" name="cardholder_name" class="form-control" 
                                   placeholder="John Doe">
                        </div>
                        
                        <div class="form-group">
                            <label for="billing_address">Billing Address</label>
                            <textarea id="billing_address" name="billing_address" class="form-control" rows="3" 
                                      placeholder="Enter your billing address"></textarea>
                        </div>
                    </div>
                    
                    <div style="background-color: #f8f9fa; padding: 1rem; border-radius: 8px; margin: 1.5rem 0;">
                        <p style="margin: 0; font-size: 0.9rem; color: #6c757d;">
                            🔒 This is a demo payment system. No real charges will be made. 
                            Use any dummy card details for testing.
                        </p>
                    </div>
                    
                    <button type="submit" name="process_payment" class="btn" 
                            style="width: 100%; padding: 1rem; font-size: 1.1rem;">
                        Process Payment - <?php echo formatCurrency($booking_data['total_amount']); ?>
                    </button>
                </form>
            </div>
            
            <!-- Booking Summary -->
            <div style="background-color: #f8f9fa; padding: 1.5rem; border-radius: 8px; height: fit-content;">
                <h4 style="margin-bottom: 1rem; color: #2c3e50;">Booking Summary</h4>
                
                <div style="display: grid; gap: 0.75rem;">
                    <div style="display: flex; justify-content: space-between;">
                        <span>Room Type:</span>
                        <span><strong><?php echo htmlspecialchars($room_type['name']); ?></strong></span>
                    </div>
                    <div style="display: flex; justify-content: space-between;">
                        <span>Check-in:</span>
                        <span><?php echo date('M j, Y', strtotime($booking_data['check_in_date'])); ?></span>
                    </div>
                    <div style="display: flex; justify-content: space-between;">
                        <span>Check-out:</span>
                        <span><?php echo date('M j, Y', strtotime($booking_data['check_out_date'])); ?></span>
                    </div>
                    <div style="display: flex; justify-content: space-between;">
                        <span>Nights:</span>
                        <span><?php echo $booking_data['nights']; ?></span>
                    </div>
                    <div style="display: flex; justify-content: space-between;">
                        <span>Guests:</span>
                        <span><?php echo $booking_data['guests']; ?></span>
                    </div>
                    <div style="display: flex; justify-content: space-between;">
                        <span>Rate per night:</span>
                        <span><?php echo formatCurrency($room_type['base_price']); ?></span>
                    </div>
                    
                    <?php if (!empty($booking_data['special_requests'])): ?>
                        <hr style="margin: 0.5rem 0;">
                        <div>
                            <span style="font-weight: bold;">Special Requests:</span>
                            <p style="margin: 0.25rem 0 0 0; font-size: 0.9rem; color: #6c757d;">
                                <?php echo htmlspecialchars($booking_data['special_requests']); ?>
                            </p>
                        </div>
                    <?php endif; ?>
                    
                    <hr style="margin: 0.5rem 0;">
                    <div style="display: flex; justify-content: space-between; font-weight: bold; font-size: 1.2rem; color: #e74c3c;">
                        <span>Total Amount:</span>
                        <span><?php echo formatCurrency($booking_data['total_amount']); ?></span>
                    </div>
                </div>
                
                <div style="margin-top: 1.5rem; padding-top: 1rem; border-top: 2px solid #dee2e6;">
                    <a href="booking.php" class="btn" style="width: 100%; text-align: center; background-color: #6c757d; margin-bottom: 0.5rem;">
                        ← Back to Booking
                    </a>
                    <form method="POST" action="booking.php" style="margin: 0;">
                        <input type="hidden" name="cancel_booking" value="1">
                        <button type="submit" class="btn" style="width: 100%; background-color: #dc3545;">
                            Cancel Booking
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const paymentMethods = document.querySelectorAll('input[name="payment_method"]');
    const cardDetails = document.getElementById('card-details');
    const cardInputs = cardDetails.querySelectorAll('input, select');
    
    paymentMethods.forEach(method => {
        method.addEventListener('change', function() {
            if (this.value === 'credit_card' || this.value === 'debit_card') {
                cardDetails.style.display = 'block';
                cardInputs.forEach(input => {
                    if (input.type !== 'textarea') {
                        input.required = true;
                    }
                });
            } else {
                cardDetails.style.display = 'none';
                cardInputs.forEach(input => {
                    input.required = false;
                });
            }
        });
        
        // Style selected payment method
        method.addEventListener('change', function() {
            paymentMethods.forEach(pm => {
                pm.closest('label').style.borderColor = '#e1e5e9';
                pm.closest('label').style.backgroundColor = 'white';
            });
            
            if (this.checked) {
                this.closest('label').style.borderColor = '#3498db';
                this.closest('label').style.backgroundColor = '#f8f9ff';
            }
        });
    });
    
    // Format card number
    const cardNumberInput = document.getElementById('card_number');
    if (cardNumberInput) {
        cardNumberInput.addEventListener('input', function() {
            let value = this.value.replace(/\s/g, '').replace(/[^0-9]/gi, '');
            let formattedValue = value.match(/.{1,4}/g)?.join(' ') || '';
            this.value = formattedValue;
        });
    }
    
    // Only allow numbers for CVV
    const cvvInput = document.getElementById('cvv');
    if (cvvInput) {
        cvvInput.addEventListener('input', function() {
            this.value = this.value.replace(/[^0-9]/g, '');
        });
    }
});
</script>

<?php
$content = ob_get_clean();
include 'includes/layout.php';
?>
