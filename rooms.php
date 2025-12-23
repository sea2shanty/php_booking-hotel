<?php
require_once 'config/database.php';

// Get room type filter if provided
$room_type_filter = isset($_GET['type']) ? (int)$_GET['type'] : null;

try {
    $sql = "SELECT * FROM room_types";
    $params = [];
    
    if ($room_type_filter) {
        $sql .= " WHERE id = ?";
        $params[] = $room_type_filter;
    }
    
    $sql .= " ORDER BY base_price ASC";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $room_types = $stmt->fetchAll();
} catch (PDOException $e) {
    $room_types = [];
    $error = 'Unable to load rooms at the moment.';
}

$page_title = 'Our Rooms';
ob_start();
?>

<section class="section">
    <div class="container">
        <h1 class="section-title">Our Luxurious Rooms</h1>
        <p class="text-center mb-2" style="max-width: 600px; margin: 0 auto;">
            Choose from our carefully designed rooms and suites, each offering comfort, style, and modern amenities for an unforgettable stay.
        </p>
        
        <?php if (isset($error)): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php else: ?>
            <div class="rooms-grid">
                <?php foreach ($room_types as $room): ?>
                    <div class="room-card">
                        <img src="<?php echo $room['image_url'] ?: './assets/images/default-room.jpg'; ?>" 
                             alt="<?php echo htmlspecialchars($room['name']); ?>">
                        <div class="room-card-content">
                            <h3><?php echo htmlspecialchars($room['name']); ?></h3>
                            <p><?php echo htmlspecialchars($room['description']); ?></p>
                            <div class="room-price"><?php echo formatCurrency($room['base_price']); ?>/night</div>
                            
                            <?php if ($room['amenities']): ?>
                                <div class="room-amenities">
                                    <?php foreach (explode(',', $room['amenities']) as $amenity): ?>
                                        <span class="amenity-tag"><?php echo trim(htmlspecialchars($amenity)); ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            
                            <p><strong>Maximum Occupancy:</strong> <?php echo $room['max_occupancy']; ?> guests</p>
                            
                            <div style="margin-top: 1rem;">
                                <a href="booking.php?room_type=<?php echo $room['id']; ?>" class="btn">Book Now</a>
                                <a href="rooms.php?type=<?php echo $room['id']; ?>" class="btn btn-secondary">View Details</a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            
            <?php if (empty($room_types)): ?>
                <div class="text-center">
                    <p>No rooms available at the moment. Please check back later.</p>
                </div>
            <?php endif; ?>
        <?php endif; ?>
        
        <div class="text-center mt-2">
            <a href="booking.php" class="btn">Check Availability</a>
        </div>
    </div>
</section>

<!-- Room Features Section -->
<section class="section" style="background-color: white;">
    <div class="container">
        <h2 class="section-title">Room Features & Amenities</h2>
        
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 2rem; margin-top: 2rem;">
            <div class="text-center">
                <h4 style="color: #2c3e50; margin-bottom: 1rem;">🛏️ Comfort</h4>
                <p>Premium bedding, blackout curtains, and climate control for a perfect night's sleep.</p>
            </div>
            
            <div class="text-center">
                <h4 style="color: #2c3e50; margin-bottom: 1rem;">📱 Technology</h4>
                <p>High-speed WiFi, smart TV, USB charging ports, and Bluetooth speakers.</p>
            </div>
            
            <div class="text-center">
                <h4 style="color: #2c3e50; margin-bottom: 1rem;">🛁 Bathroom</h4>
                <p>Luxury toiletries, rainfall shower, heated floors, and plush towels.</p>
            </div>
            
            <div class="text-center">
                <h4 style="color: #2c3e50; margin-bottom: 1rem;">🍷 Refreshments</h4>
                <p>Mini bar, coffee maker, complimentary water, and 24/7 room service.</p>
            </div>
        </div>
    </div>
</section>

<?php
$content = ob_get_clean();
include 'includes/layout.php';
?>
