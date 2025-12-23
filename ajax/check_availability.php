<?php
require_once '../config/database.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$check_in_date = $_POST['check_in_date'] ?? '';
$check_out_date = $_POST['check_out_date'] ?? '';
$guests = (int)($_POST['guests'] ?? 1);

// Validation
if (empty($check_in_date) || empty($check_out_date)) {
    echo json_encode(['error' => 'Please provide both check-in and check-out dates']);
    exit;
}

if (strtotime($check_in_date) <= time()) {
    echo json_encode(['error' => 'Check-in date must be in the future']);
    exit;
}

if (strtotime($check_out_date) <= strtotime($check_in_date)) {
    echo json_encode(['error' => 'Check-out date must be after check-in date']);
    exit;
}

try {
    // Calculate number of nights
    $nights = (strtotime($check_out_date) - strtotime($check_in_date)) / (60 * 60 * 24);
    
    // Find available room types
    $stmt = $pdo->prepare("
        SELECT rt.*, 
               COUNT(r.id) as available_rooms,
               (rt.base_price * ?) as total_cost
        FROM room_types rt
        INNER JOIN rooms r ON rt.id = r.room_type_id
        WHERE rt.max_occupancy >= ?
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
        GROUP BY rt.id
        HAVING available_rooms > 0
        ORDER BY rt.base_price ASC
    ");
    
    $stmt->execute([
        $nights,
        $guests,
        $check_in_date, $check_in_date,
        $check_out_date, $check_out_date,
        $check_in_date, $check_out_date
    ]);
    
    $available_rooms = $stmt->fetchAll();
    
    echo json_encode([
        'success' => true,
        'rooms' => $available_rooms,
        'check_in' => $check_in_date,
        'check_out' => $check_out_date,
        'guests' => $guests,
        'nights' => $nights
    ]);
    
} catch (PDOException $e) {
    error_log("Check availability error: " . $e->getMessage());
    echo json_encode(['error' => 'Unable to check room availability. Please try again.']);
}
?>
