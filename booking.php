<?php
require_once 'config/database.php';

// Check if user is logged in
if (!isLoggedIn()) {
    $_SESSION['message'] = 'Please login to make a reservation';
    $_SESSION['message_type'] = 'info';
    redirect('login.php?redirect=booking.php' . ($_SERVER['QUERY_STRING'] ? '?' . $_SERVER['QUERY_STRING'] : ''));
}

$error = '';
$success = '';

// Get URL parameters
$room_type_id = isset($_GET['room_type']) ? (int)$_GET['room_type'] : null;
$check_in = isset($_GET['check_in']) ? $_GET['check_in'] : '';
$check_out = isset($_GET['check_out']) ? $_GET['check_out'] : '';
$guests = isset($_GET['guests']) ? (int)$_GET['guests'] : 1;

// Get room types for selection
try {
    $stmt = $pdo->query("SELECT * FROM room_types ORDER BY base_price ASC");
    $room_types = $stmt->fetchAll();
} catch (PDOException $e) {
    $room_types = [];
}

// Handle booking cancellation
if ($_POST && isset($_POST['cancel_booking'])) {
    unset($_SESSION['pending_booking']);
    $_SESSION['message'] = 'Booking cancelled';
    $_SESSION['message_type'] = 'info';
    redirect('booking.php');
}

// Process booking form
if ($_POST) {
    $room_type_id = (int)$_POST['room_type_id'];
    $check_in_date = $_POST['check_in_date'];
    $check_out_date = $_POST['check_out_date'];
    $guests = (int)$_POST['guests'];
    $special_requests = sanitize($_POST['special_requests']);
    
    // Validation
    if (empty($room_type_id) || empty($check_in_date) || empty($check_out_date) || empty($guests)) {
        $error = 'Please fill in all required fields';
    } elseif (strtotime($check_in_date) <= time()) {
        $error = 'Check-in date must be in the future';
    } elseif (strtotime($check_out_date) <= strtotime($check_in_date)) {
        $error = 'Check-out date must be after check-in date';
    } else {
        try {
            // Get room type details
            $stmt = $pdo->prepare("SELECT * FROM room_types WHERE id = ?");
            $stmt->execute([$room_type_id]);
            $room_type = $stmt->fetch();
            
            if (!$room_type) {
                $error = 'Invalid room type selected';
            } elseif ($guests > $room_type['max_occupancy']) {
                $error = 'Number of guests exceeds room capacity';
            } else {
                // Find available room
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
                    $room_type_id,
                    $check_in_date, $check_in_date,
                    $check_out_date, $check_out_date,
                    $check_in_date, $check_out_date
                ]);
                $available_room = $stmt->fetch();
                
                if (!$available_room) {
                    $error = 'No rooms available for the selected dates';
                } else {
                    // Calculate total amount
                    $nights = (strtotime($check_out_date) - strtotime($check_in_date)) / (60 * 60 * 24);
                    $total_amount = $nights * $room_type['base_price'];
                    
                    // Store booking data in session for payment processing
                    $_SESSION['pending_booking'] = [
                        'room_type_id' => $room_type_id,
                        'check_in_date' => $check_in_date,
                        'check_out_date' => $check_out_date,
                        'guests' => $guests,
                        'nights' => $nights,
                        'total_amount' => $total_amount,
                        'special_requests' => $special_requests
                    ];
                    
                    // Redirect to payment page
                    redirect('payment.php');
                }
            }
        } catch (PDOException $e) {
            $error = 'Database error occurred. Please try again.';
        }
    }
}

$page_title = 'Book Your Stay';
ob_start();
?>

<section class="section">
    <div class="container">
        <h1 class="section-title">Book Your Perfect Stay</h1>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <div class="form-container" style="max-width: 800px;">
            <form method="POST" data-validate data-autosave id="booking-form">
                <div class="form-row">
                    <div class="form-group">
                        <label for="check_in_date">Check-in Date *</label>
                        <input type="date" id="check_in_date" name="check_in_date" class="form-control" 
                               value="<?php echo htmlspecialchars($check_in ?: ($_POST['check_in_date'] ?? '')); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="check_out_date">Check-out Date *</label>
                        <input type="date" id="check_out_date" name="check_out_date" class="form-control" 
                               value="<?php echo htmlspecialchars($check_out ?: ($_POST['check_out_date'] ?? '')); ?>" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="room_type_id">Room Type *</label>
                        <select id="room_type_id" name="room_type_id" class="form-control" required>
                            <option value="">Select a room type</option>
                            <?php foreach ($room_types as $room_type): ?>
                                <option value="<?php echo $room_type['id']; ?>" 
                                        data-price="<?php echo $room_type['base_price']; ?>"
                                        data-max-occupancy="<?php echo $room_type['max_occupancy']; ?>"
                                        <?php echo ($room_type_id == $room_type['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($room_type['name']); ?> - 
                                    <?php echo formatCurrency($room_type['base_price']); ?>/night
                                    (Max <?php echo $room_type['max_occupancy']; ?> guests)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="guests">Number of Guests *</label>
                        <select id="guests" name="guests" class="form-control" required>
                            <option value="">Select guests</option>
                            <?php for ($i = 1; $i <= 6; $i++): ?>
                                <option value="<?php echo $i; ?>" <?php echo ($guests == $i) ? 'selected' : ''; ?>>
                                    <?php echo $i; ?> Guest<?php echo $i > 1 ? 's' : ''; ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="special_requests">Special Requests</label>
                    <textarea id="special_requests" name="special_requests" class="form-control" rows="4" 
                              placeholder="Any special requests or preferences (early check-in, late check-out, accessibility needs, etc.)"><?php echo htmlspecialchars($_POST['special_requests'] ?? ''); ?></textarea>
                </div>
                
                <div id="booking-summary" style="background-color: #f8f9fa; padding: 1.5rem; border-radius: 8px; margin: 1.5rem 0;">
                    <h4 style="margin-bottom: 1rem; color: #2c3e50;">Booking Summary</h4>
                    <div id="summary-content">
                        <p>Please select dates and room type to see booking details</p>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>
                        <input type="checkbox" required style="margin-right: 0.5rem;">
                        I agree to the <a href="#" style="color: #3498db;">Terms and Conditions</a> and 
                        <a href="#" style="color: #3498db;">Privacy Policy</a>
                    </label>
                </div>
                
                <button type="submit" class="btn" style="width: 100%; padding: 1rem; font-size: 1.1rem;">
                    Continue to Payment →
                </button>
            </form>
        </div>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const checkInInput = document.getElementById('check_in_date');
    const checkOutInput = document.getElementById('check_out_date');
    const roomTypeSelect = document.getElementById('room_type_id');
    const guestsSelect = document.getElementById('guests');
    
    function updateBookingSummary() {
        const checkIn = checkInInput.value;
        const checkOut = checkOutInput.value;
        const roomTypeOption = roomTypeSelect.options[roomTypeSelect.selectedIndex];
        const guests = guestsSelect.value;
        
        const summaryContent = document.getElementById('summary-content');
        
        if (!checkIn || !checkOut || !roomTypeSelect.value) {
            summaryContent.innerHTML = '<p>Please select dates and room type to see booking details</p>';
            return;
        }
        
        const checkInDate = new Date(checkIn);
        const checkOutDate = new Date(checkOut);
        const nights = Math.ceil((checkOutDate - checkInDate) / (1000 * 60 * 60 * 24));
        const pricePerNight = parseFloat(roomTypeOption.dataset.price);
        const totalCost = nights * pricePerNight;
        
        summaryContent.innerHTML = `
            <div style="display: grid; gap: 0.5rem;">
                <div style="display: flex; justify-content: space-between;">
                    <span>Room Type:</span>
                    <span><strong>${roomTypeOption.text.split(' - ')[0]}</strong></span>
                </div>
                <div style="display: flex; justify-content: space-between;">
                    <span>Check-in:</span>
                    <span>${formatDate(checkIn)}</span>
                </div>
                <div style="display: flex; justify-content: space-between;">
                    <span>Check-out:</span>
                    <span>${formatDate(checkOut)}</span>
                </div>
                <div style="display: flex; justify-content: space-between;">
                    <span>Nights:</span>
                    <span>${nights}</span>
                </div>
                <div style="display: flex; justify-content: space-between;">
                    <span>Guests:</span>
                    <span>${guests}</span>
                </div>
                <div style="display: flex; justify-content: space-between;">
                    <span>Rate per night:</span>
                    <span>$${pricePerNight.toFixed(2)}</span>
                </div>
                <hr style="margin: 0.5rem 0;">
                <div style="display: flex; justify-content: space-between; font-weight: bold; font-size: 1.1rem; color: #e74c3c;">
                    <span>Total Cost:</span>
                    <span>$${totalCost.toFixed(2)}</span>
                </div>
            </div>
        `;
    }
    
    function formatDate(dateString) {
        const date = new Date(dateString);
        return date.toLocaleDateString('en-US', { 
            weekday: 'short', 
            year: 'numeric', 
            month: 'short', 
            day: 'numeric' 
        });
    }
    
    // Update summary when form fields change
    [checkInInput, checkOutInput, roomTypeSelect, guestsSelect].forEach(element => {
        element.addEventListener('change', updateBookingSummary);
    });
    
    // Initial update
    updateBookingSummary();
    
    // Validate guest capacity
    roomTypeSelect.addEventListener('change', function() {
        const maxOccupancy = parseInt(this.options[this.selectedIndex].dataset.maxOccupancy);
        const currentGuests = parseInt(guestsSelect.value);
        
        if (currentGuests > maxOccupancy) {
            guestsSelect.value = '';
            alert(`This room type can accommodate maximum ${maxOccupancy} guests. Please adjust your selection.`);
        }
    });
});
</script>

<?php
$content = ob_get_clean();
include 'includes/layout.php';
?>
