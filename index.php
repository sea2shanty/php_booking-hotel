<?php
$page_title = 'Welcome';
require 'config/database.php';
ob_start();
?>

<!-- Hero Section -->
<section class="hero">
    <div class="hero-content">
        <h1>Welcome to <?php echo SITE_NAME; ?></h1>
        <p>Experience luxury and comfort in the heart of the jungle</p>
        <a href="#availability-search" class="btn">Check Availability</a>
    </div>
</section>

<!-- Availability Search -->
<section class="section" id="availability-search">
    <div class="container">
        <h2 class="section-title">Find Your Perfect Room</h2>
        
        <div class="form-container">
            <form id="availability-search" data-validate>
                <div class="form-row">
                    <div class="form-group">
                        <label for="check_in_date">Check-in Date</label>
                        <input type="date" id="check_in_date" name="check_in_date" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="check_out_date">Check-out Date</label>
                        <input type="date" id="check_out_date" name="check_out_date" class="form-control" required>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="guests">Number of Guests</label>
                    <select id="guests" name="guests" class="form-control" required>
                        <option value="">Select guests</option>
                        <option value="1">1 Guest</option>
                        <option value="2">2 Guests</option>
                        <option value="3">3 Guests</option>
                        <option value="4">4 Guests</option>
                        <option value="5">5 Guests</option>
                        <option value="6">6 Guests</option>
                    </select>
                </div>
                
                <button type="submit" class="btn" style="width: 100%;">Search Available Rooms</button>
            </form>
        </div>
        
        <div id="search-results"></div>
    </div>
</section>

<!-- Featured Rooms -->
<section class="section">
    <div class="container">
        <h2 class="section-title">Our Featured Rooms</h2>
        
        <div class="rooms-grid">
            <?php
            try {
                $stmt = $pdo->query("SELECT * FROM room_types ORDER BY base_price ASC LIMIT 4");
                $room_types = $stmt->fetchAll();
                
                foreach ($room_types as $room):
            ?>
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
                        
                        <p><strong>Max Occupancy:</strong> <?php echo $room['max_occupancy']; ?> guests</p>
                        <a href="rooms.php?type=<?php echo $room['id']; ?>" class="btn">View Details</a>
                    </div>
                </div>
            <?php 
                endforeach;
            } catch (PDOException $e) {
                echo '<div class="alert alert-error">Unable to load rooms at the moment.</div>';
            }
            ?>
        </div>
        
        <div class="text-center mt-2">
            <a href="rooms.php" class="btn btn-secondary">View All Rooms</a>
        </div>
    </div>
</section>

<!-- About Section -->
<section class="section" style="background-color: white;">
    <div class="container">
        <div style="max-width: 800px; margin: 0 auto; text-align: center;">
            <h2 class="section-title">Why Choose <?php echo SITE_NAME; ?>?</h2>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 2rem; margin-top: 2rem;">
                <div>
                    <h3 style="color: #2c3e50; margin-bottom: 1rem;">Prime Location</h3>
                    <p>Located in the heart of the city with easy access to major attractions, shopping, and business districts.</p>
                </div>
                
                <div>
                    <h3 style="color: #2c3e50; margin-bottom: 1rem;">Luxury Amenities</h3>
                    <p>Enjoy premium amenities including free WiFi, 24/7 room service, fitness center, and concierge services.</p>
                </div>
                
                <div>
                    <h3 style="color: #2c3e50; margin-bottom: 1rem;">Exceptional Service</h3>
                    <p>Our dedicated staff ensures your stay is comfortable and memorable with personalized attention to detail.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<?php
$content = ob_get_clean();
include 'includes/layout.php';
?>
