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

// Get room types for selection
try {
    $stmt = $pdo->query("SELECT * FROM room_types ORDER BY base_price ASC");
    $room_types = $stmt->fetchAll();
} catch (PDOException $e) {
    $room_types = [];
}

// Process booking form
if ($_POST) {
    $customer_name = sanitize($_POST['customer_name']);
    $customer_email = sanitize($_POST['customer_email']);
    $customer_phone = sanitize($_POST['customer_phone']);
    $room_type_id = (int)$_POST['room_type_id'];
    $check_in_date = $_POST['check_in_date'];
    $check_out_date = $_POST['check_out_date'];
    $guests = (int)$_POST['guests'];
    $special_requests = sanitize($_POST['special_requests']);
    $payment_method = $_POST['payment_method'];
    
    // Validation
    if (empty($customer_name) || empty($customer_email) || empty($room_type_id) || 
        empty($check_in_date) || empty($check_out_date) || empty($guests)) {
        $error = 'Please fill in all required fields';
    } elseif (!filter_var($customer_email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Please enter a valid email address';
    } elseif (strtotime($check_in_date) <= time()) {
        $error = 'Check-in date must be in the future';
    } elseif (strtotime($check_out_date) <= strtotime($check_in_date)) {
        $error = 'Check-out date must be after check-in date';
    } else {
        try {
            $pdo->beginTransaction();
            
            // Check if customer exists, if not create them
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$customer_email]);
            $customer = $stmt->fetch();
            
            if (!$customer) {
                // Create new customer account
                $temp_password = 'temp' . rand(1000, 9999);
                $hashed_password = password_hash($temp_password, PASSWORD_DEFAULT);
                
                $stmt = $pdo->prepare("INSERT INTO users (first_name, last_name, email, phone, password, role) VALUES (?, ?, ?, ?, ?, 'customer')");
                $name_parts = explode(' ', $customer_name, 2);
                $first_name = $name_parts[0];
                $last_name = isset($name_parts[1]) ? $name_parts[1] : '';
                
                $stmt->execute([$first_name, $last_name, $customer_email, $customer_phone, $hashed_password]);
                $customer_id = $pdo->lastInsertId();
            } else {
                $customer_id = $customer['id'];
            }
            
            // Get room type details
            $stmt = $pdo->prepare("SELECT * FROM room_types WHERE id = ?");
            $stmt->execute([$room_type_id]);
            $room_type = $stmt->fetch();
            
            if (!$room_type) {
                throw new Exception('Invalid room type selected');
            }
            
            if ($guests > $room_type['max_occupancy']) {
                throw new Exception('Number of guests exceeds room capacity');
            }
            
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
                throw new Exception('No rooms available for the selected dates');
            }
            
            // Calculate total amount
            $nights = (strtotime($check_out_date) - strtotime($check_in_date)) / (60 * 60 * 24);
            $total_amount = $nights * $room_type['base_price'];
            
            // Create reservation
            $stmt = $pdo->prepare("
                INSERT INTO reservations (user_id, room_id, check_in_date, check_out_date, guests, total_amount, special_requests, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, 'confirmed')
            ");
            
            $stmt->execute([
                $customer_id,
                $available_room['id'],
                $check_in_date,
                $check_out_date,
                $guests,
                $total_amount,
                $special_requests
            ]);
            
            $reservation_id = $pdo->lastInsertId();
            
            // Create payment record
            $transaction_id = 'REC' . time() . rand(1000, 9999);
            $stmt = $pdo->prepare("
                INSERT INTO payments (reservation_id, amount, payment_method, payment_status, transaction_id)
                VALUES (?, ?, ?, 'completed', ?)
            ");
            
            $stmt->execute([
                $reservation_id,
                $total_amount,
                $payment_method,
                $transaction_id
            ]);
            
            $pdo->commit();
            
            $success = "Booking created successfully! Confirmation ID: #$reservation_id. Customer: $customer_name ($customer_email)";
            
            // Clear form
            $_POST = [];
            
        } catch (Exception $e) {
            $pdo->rollBack();
            error_log("Receptionist booking error: " . $e->getMessage());
            $error = $e->getMessage();
        }
    }
}

$page_title = 'Book for Customer';
ob_start();
?>

<section class="section">
    <div class="container">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem;">
            <h1 class="section-title" style="margin: 0;">Book Room for Customer</h1>
            <a href="dashboard.php" class="btn" style="background-color: #6c757d;">← Back to Dashboard</a>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <div class="form-container" style="max-width: 800px;">
            <form method="POST" data-validate id="booking-form">
                <div class="form-row">
                    <div class="form-group">
                        <label>Customer Type *</label>
                        <div style="display: flex; gap: 1rem; margin-top: 0.5rem;">
                            <label style="display: flex; align-items: center; cursor: pointer;">
                                <input type="radio" name="customer_type" value="existing" style="margin-right: 0.5rem;" onchange="toggleCustomerFields()">
                                Existing Customer
                            </label>
                            <label style="display: flex; align-items: center; cursor: pointer;">
                                <input type="radio" name="customer_type" value="new" style="margin-right: 0.5rem;" onchange="toggleCustomerFields()" checked>
                                New Customer
                            </label>
                        </div>
                    </div>
                </div>

                <!-- Existing Customer Search -->
                <div id="existing-customer-section" style="display: none;">
                    <div class="form-group">
                        <label for="customer_search">Search Customer by Email *</label>
                        <input type="email" id="customer_search" name="customer_search" class="form-control" 
                               placeholder="Enter customer email to search">
                        <button type="button" onclick="searchCustomer()" class="btn" style="margin-top: 0.5rem; font-size: 0.9rem;">
                            Search Customer
                        </button>
                    </div>
                    <div id="customer-search-results"></div>
                </div>

                <!-- Customer Details -->
                <div id="customer-details-section">
                    <h4 style="margin: 1.5rem 0 1rem 0;">Customer Information</h4>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="customer_name">Full Name *</label>
                            <input type="text" id="customer_name" name="customer_name" class="form-control" 
                                   value="<?php echo htmlspecialchars($_POST['customer_name'] ?? ''); ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="customer_email">Email Address *</label>
                            <input type="email" id="customer_email" name="customer_email" class="form-control" 
                                   value="<?php echo htmlspecialchars($_POST['customer_email'] ?? ''); ?>" required>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="customer_phone">Phone Number</label>
                            <input type="tel" id="customer_phone" name="customer_phone" class="form-control" 
                                   value="<?php echo htmlspecialchars($_POST['customer_phone'] ?? ''); ?>">
                        </div>
                    </div>
                </div>

                <h4 style="margin: 1.5rem 0 1rem 0;">Booking Details</h4>
                <div class="form-row">
                    <div class="form-group">
                        <label for="check_in_date">Check-in Date *</label>
                        <input type="date" id="check_in_date" name="check_in_date" class="form-control" 
                               value="<?php echo htmlspecialchars($_POST['check_in_date'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="check_out_date">Check-out Date *</label>
                        <input type="date" id="check_out_date" name="check_out_date" class="form-control" 
                               value="<?php echo htmlspecialchars($_POST['check_out_date'] ?? ''); ?>" required>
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
                                        <?php echo (($_POST['room_type_id'] ?? '') == $room_type['id']) ? 'selected' : ''; ?>>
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
                                <option value="<?php echo $i; ?>" <?php echo (($_POST['guests'] ?? '') == $i) ? 'selected' : ''; ?>>
                                    <?php echo $i; ?> Guest<?php echo $i > 1 ? 's' : ''; ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="special_requests">Special Requests</label>
                    <textarea id="special_requests" name="special_requests" class="form-control" rows="3" 
                              placeholder="Any special requests or preferences"><?php echo htmlspecialchars($_POST['special_requests'] ?? ''); ?></textarea>
                </div>

                <div class="form-group">
                    <label for="payment_method">Payment Method *</label>
                    <select id="payment_method" name="payment_method" class="form-control" required>
                        <option value="">Select payment method</option>
                        <option value="cash" <?php echo (($_POST['payment_method'] ?? '') == 'cash') ? 'selected' : ''; ?>>Cash</option>
                        <option value="credit_card" <?php echo (($_POST['payment_method'] ?? '') == 'credit_card') ? 'selected' : ''; ?>>Credit Card</option>
                        <option value="debit_card" <?php echo (($_POST['payment_method'] ?? '') == 'debit_card') ? 'selected' : ''; ?>>Debit Card</option>
                        <option value="online" <?php echo (($_POST['payment_method'] ?? '') == 'online') ? 'selected' : ''; ?>>Online Banking</option>
                    </select>
                </div>
                
                <div id="booking-summary" style="background-color: #f8f9fa; padding: 1.5rem; border-radius: 8px; margin: 1.5rem 0;">
                    <h4 style="margin-bottom: 1rem; color: #2c3e50;">Booking Summary</h4>
                    <div id="summary-content">
                        <p>Please select dates and room type to see booking details</p>
                    </div>
                </div>
                
                <button type="submit" class="btn" style="width: 100%; padding: 1rem; font-size: 1.1rem;">
                    Create Booking
                </button>
            </form>
        </div>
                    <input type="tel" id="customer_phone" name="customer_phone" class="form-control" 
                           value="<?php echo htmlspecialchars($_POST['customer_phone'] ?? ''); ?>" 
                           placeholder="e.g., +1234567890">
                </div>
                
                <hr style="margin: 2rem 0;">
                <h3 style="margin-bottom: 1.5rem; color: #2c3e50;">Booking Details</h3>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="check_in_date">Check-in Date *</label>
                        <input type="date" id="check_in_date" name="check_in_date" class="form-control" 
                               value="<?php echo htmlspecialchars($_POST['check_in_date'] ?? ''); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="check_out_date">Check-out Date *</label>
                        <input type="date" id="check_out_date" name="check_out_date" class="form-control" 
                               value="<?php echo htmlspecialchars($_POST['check_out_date'] ?? ''); ?>" required>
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
                                        <?php echo (isset($_POST['room_type_id']) && $_POST['room_type_id'] == $room_type['id']) ? 'selected' : ''; ?>>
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
                                <option value="<?php echo $i; ?>" <?php echo (isset($_POST['guests']) && $_POST['guests'] == $i) ? 'selected' : ''; ?>>
                                    <?php echo $i; ?> Guest<?php echo $i > 1 ? 's' : ''; ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="payment_method">Payment Method *</label>
                    <select id="payment_method" name="payment_method" class="form-control" required>
                        <option value="">Select payment method</option>
                        <option value="cash" <?php echo (isset($_POST['payment_method']) && $_POST['payment_method'] == 'cash') ? 'selected' : ''; ?>>Cash</option>
                        <option value="credit_card" <?php echo (isset($_POST['payment_method']) && $_POST['payment_method'] == 'credit_card') ? 'selected' : ''; ?>>Credit Card</option>
                        <option value="debit_card" <?php echo (isset($_POST['payment_method']) && $_POST['payment_method'] == 'debit_card') ? 'selected' : ''; ?>>Debit Card</option>
                        <option value="online" <?php echo (isset($_POST['payment_method']) && $_POST['payment_method'] == 'online') ? 'selected' : ''; ?>>Online Transfer</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="special_requests">Special Requests</label>
                    <textarea id="special_requests" name="special_requests" class="form-control" rows="4" 
                              placeholder="Any special requests or preferences"><?php echo htmlspecialchars($_POST['special_requests'] ?? ''); ?></textarea>
                </div>
                
                <div id="booking-summary" style="background-color: #f8f9fa; padding: 1.5rem; border-radius: 8px; margin: 1.5rem 0;">
                    <h4 style="margin-bottom: 1rem; color: #2c3e50;">Booking Summary</h4>
                    <div id="summary-content">
                        <p>Please select dates and room type to see booking details</p>
                    </div>
                </div>
                
                <button type="submit" class="btn" style="width: 100%; padding: 1rem; font-size: 1.1rem;">
                    Create Booking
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
    
    // Set minimum date to today
    const today = new Date().toISOString().split('T')[0];
    checkInInput.min = today;
    
    checkInInput.addEventListener('change', function() {
        const checkIn = new Date(this.value);
        checkIn.setDate(checkIn.getDate() + 1);
        checkOutInput.min = checkIn.toISOString().split('T')[0];
    });
    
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

// Toggle between existing and new customer sections
function toggleCustomerFields() {
    const customerType = document.querySelector('input[name="customer_type"]:checked').value;
    const existingSection = document.getElementById('existing-customer-section');
    const detailsSection = document.getElementById('customer-details-section');
    
    if (customerType === 'existing') {
        existingSection.style.display = 'block';
        detailsSection.style.display = 'none';
        
        // Make search field required and customer details optional
        document.getElementById('customer_search').required = true;
        document.getElementById('customer_name').required = false;
        document.getElementById('customer_email').required = false;
    } else {
        existingSection.style.display = 'none';
        detailsSection.style.display = 'block';
        
        // Make customer details required and search optional
        document.getElementById('customer_search').required = false;
        document.getElementById('customer_name').required = true;
        document.getElementById('customer_email').required = true;
        
        // Clear search results
        document.getElementById('customer-search-results').innerHTML = '';
        
        // Clear readonly status
        document.getElementById('customer_name').readOnly = false;
        document.getElementById('customer_email').readOnly = false;
        document.getElementById('customer_phone').readOnly = false;
        
        // Remove existing customer note
        const existingNote = detailsSection.querySelector('.existing-customer-note');
        if (existingNote) {
            existingNote.remove();
        }
    }
}

// Search for existing customer
async function searchCustomer() {
    const email = document.getElementById('customer_search').value.trim();
    if (!email) {
        alert('Please enter an email address to search');
        return;
    }
    
    const resultsDiv = document.getElementById('customer-search-results');
    resultsDiv.innerHTML = '<p>Searching...</p>';
    
    try {
        const response = await fetch('search-customer.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
            },
            body: 'email=' + encodeURIComponent(email)
        });
        
        const data = await response.json();
        
        if (data.success) {
            const customer = data.customer;
            resultsDiv.innerHTML = `
                <div style="background: #d4edda; padding: 1rem; border-radius: 8px; margin-top: 1rem;">
                    <h5 style="margin: 0 0 0.5rem 0; color: #155724;">Customer Found</h5>
                    <p style="margin: 0.25rem 0;"><strong>Name:</strong> ${customer.first_name} ${customer.last_name}</p>
                    <p style="margin: 0.25rem 0;"><strong>Email:</strong> ${customer.email}</p>
                    <p style="margin: 0.25rem 0;"><strong>Phone:</strong> ${customer.phone || 'Not provided'}</p>
                    <p style="margin: 0.25rem 0;"><strong>Total Bookings:</strong> ${customer.total_bookings}</p>
                    <button type="button" onclick="selectCustomer('${customer.first_name} ${customer.last_name}', '${customer.email}', '${customer.phone || ''}')" 
                            class="btn" style="margin-top: 0.5rem; font-size: 0.9rem;">
                        Select This Customer
                    </button>
                </div>
            `;
        } else {
            resultsDiv.innerHTML = `
                <div style="background: #f8d7da; padding: 1rem; border-radius: 8px; margin-top: 1rem;">
                    <p style="margin: 0; color: #721c24;">${data.message}</p>
                    <button type="button" onclick="createNewCustomer('${email}')" 
                            class="btn" style="margin-top: 0.5rem; font-size: 0.9rem; background: #28a745;">
                        Create New Customer with this Email
                    </button>
                </div>
            `;
        }
    } catch (error) {
        resultsDiv.innerHTML = '<p style="color: #e74c3c;">Error searching for customer. Please try again.</p>';
    }
}

// Select existing customer
function selectCustomer(name, email, phone) {
    // Switch to new customer mode but with pre-filled data
    document.querySelector('input[name="customer_type"][value="new"]').checked = true;
    toggleCustomerFields();
    
    // Fill customer details
    document.getElementById('customer_name').value = name;
    document.getElementById('customer_email').value = email;
    document.getElementById('customer_phone').value = phone;
    
    // Make fields readonly to prevent editing
    document.getElementById('customer_name').readOnly = true;
    document.getElementById('customer_email').readOnly = true;
    document.getElementById('customer_phone').readOnly = true;
    
    // Add a note
    const detailsSection = document.getElementById('customer-details-section');
    const existingNote = detailsSection.querySelector('.existing-customer-note');
    if (!existingNote) {
        const note = document.createElement('div');
        note.className = 'existing-customer-note';
        note.innerHTML = '<p style="color: #28a745; font-size: 0.9rem; margin: 0.5rem 0;"><strong>✓ Existing customer selected</strong></p>';
        detailsSection.insertBefore(note, detailsSection.firstChild.nextSibling);
    }
}

// Create new customer with pre-filled email
function createNewCustomer(email) {
    document.querySelector('input[name="customer_type"][value="new"]').checked = true;
    toggleCustomerFields();
    
    document.getElementById('customer_email').value = email;
    document.getElementById('customer_name').focus();
}
</script>

<?php
$content = ob_get_clean();
include '../includes/layout.php';
?>
