<?php
require_once '../config/database.php';

// Check if user is logged in and is a receptionist
if (!isLoggedIn() || !isReceptionist()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access denied']);
    exit;
}

header('Content-Type: application/json');

if ($_POST && isset($_POST['email'])) {
    $email = trim($_POST['email']);
    
    if (empty($email)) {
        echo json_encode(['success' => false, 'message' => 'Email address is required']);
        exit;
    }
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'Invalid email address format']);
        exit;
    }
    
    try {
        // Search for customer by email
        $stmt = $pdo->prepare("
            SELECT u.*, 
                   COUNT(r.id) as total_bookings,
                   MAX(r.created_at) as last_booking_date
            FROM users u 
            LEFT JOIN reservations r ON u.id = r.user_id 
            WHERE u.email = ? AND u.role = 'customer'
            GROUP BY u.id
        ");
        $stmt->execute([$email]);
        $customer = $stmt->fetch();
        
        if ($customer) {
            // Customer found
            echo json_encode([
                'success' => true,
                'customer' => [
                    'id' => $customer['id'],
                    'first_name' => $customer['first_name'],
                    'last_name' => $customer['last_name'],
                    'email' => $customer['email'],
                    'phone' => $customer['phone'],
                    'total_bookings' => $customer['total_bookings'],
                    'last_booking_date' => $customer['last_booking_date']
                ]
            ]);
        } else {
            // Customer not found
            echo json_encode([
                'success' => false,
                'message' => 'No customer found with this email address'
            ]);
        }
        
    } catch (PDOException $e) {
        error_log("Customer search error: " . $e->getMessage());
        echo json_encode([
            'success' => false,
            'message' => 'Database error occurred while searching for customer'
        ]);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
}
?>
