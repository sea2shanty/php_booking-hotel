<?php
require_once '../config/database.php';

// Check if user is admin
if (!isLoggedIn() || !isAdmin()) {
    $_SESSION['message'] = 'Access denied. Admin privileges required.';
    $_SESSION['message_type'] = 'error';
    redirect('../login.php');
}

$error = '';
$success = '';

// Handle room actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_room'])) {
        // Add new room
        $room_number = sanitize($_POST['room_number']);
        $room_type_id = (int)$_POST['room_type_id'];
        $floor = (int)$_POST['floor'];
        $status = $_POST['status'];
        
        if (empty($room_number) || empty($room_type_id) || empty($floor)) {
            $error = 'Please fill in all required fields';
        } else {
            try {
                // Check if room number already exists
                $stmt = $pdo->prepare("SELECT id FROM rooms WHERE room_number = ?");
                $stmt->execute([$room_number]);
                if ($stmt->fetch()) {
                    $error = 'Room number already exists';
                } else {
                    $stmt = $pdo->prepare("
                        INSERT INTO rooms (room_number, room_type_id, floor, status) 
                        VALUES (?, ?, ?, ?)
                    ");
                    
                    if ($stmt->execute([$room_number, $room_type_id, $floor, $status])) {
                        $success = 'Room added successfully';
                    } else {
                        $error = 'Failed to add room';
                    }
                }
            } catch (PDOException $e) {
                error_log("Add room error: " . $e->getMessage());
                $error = 'Database error occurred';
            }
        }
    } elseif (isset($_POST['delete_room'])) {
        // Delete room (only if no reservations)
        $room_id = (int)$_POST['room_id'];
        
        try {
            // Check if room has any reservations
            $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM reservations WHERE room_id = ?");
            $stmt->execute([$room_id]);
            $reservation_count = $stmt->fetch()['count'];
            
            if ($reservation_count > 0) {
                $error = 'Cannot delete room with existing reservations';
            } else {
                $stmt = $pdo->prepare("DELETE FROM rooms WHERE id = ?");
                if ($stmt->execute([$room_id])) {
                    $success = 'Room deleted successfully';
                } else {
                    $error = 'Failed to delete room';
                }
            }
        } catch (PDOException $e) {
            error_log("Delete room error: " . $e->getMessage());
            $error = 'Database error occurred';
        }
    } elseif (isset($_POST['update_room'])) {
        // Update room details
        $room_id = (int)$_POST['room_id'];
        $room_number = sanitize($_POST['room_number']);
        $room_type_id = (int)$_POST['room_type_id'];
        $floor = (int)$_POST['floor'];
        $status = $_POST['status'];
        
        try {
            // Check if room number already exists (excluding current room)
            $stmt = $pdo->prepare("SELECT id FROM rooms WHERE room_number = ? AND id != ?");
            $stmt->execute([$room_number, $room_id]);
            if ($stmt->fetch()) {
                $error = 'Room number already exists';
            } else {
                $stmt = $pdo->prepare("
                    UPDATE rooms 
                    SET room_number = ?, room_type_id = ?, floor = ?, status = ? 
                    WHERE id = ?
                ");
                
                if ($stmt->execute([$room_number, $room_type_id, $floor, $status, $room_id])) {
                    $success = 'Room updated successfully';
                } else {
                    $error = 'Failed to update room';
                }
            }
        } catch (PDOException $e) {
            error_log("Update room error: " . $e->getMessage());
            $error = 'Database error occurred';
        }
    } elseif (isset($_POST['add_room_type'])) {
        // Add new room type
        $name = sanitize($_POST['type_name']);
        $description = sanitize($_POST['description']);
        $base_price = (float)$_POST['base_price'];
        $max_occupancy = (int)$_POST['max_occupancy'];
        $amenities = sanitize($_POST['amenities']);
        $image_url = sanitize($_POST['image_url']);
        
        if (empty($name) || empty($base_price) || empty($max_occupancy)) {
            $error = 'Please fill in all required room type fields';
        } else {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO room_types (name, description, base_price, max_occupancy, amenities, image_url) 
                    VALUES (?, ?, ?, ?, ?, ?)
                ");
                
                if ($stmt->execute([$name, $description, $base_price, $max_occupancy, $amenities, $image_url])) {
                    $success = 'Room type added successfully';
                } else {
                    $error = 'Failed to add room type';
                }
            } catch (PDOException $e) {
                error_log("Add room type error: " . $e->getMessage());
                $error = 'Database error occurred';
            }
        }
    }
}

// Get filter parameters
$status_filter = $_GET['status'] ?? '';
$floor_filter = $_GET['floor'] ?? '';
$type_filter = $_GET['type'] ?? '';

// Build query
$where_conditions = [];
$params = [];

if (!empty($status_filter)) {
    $where_conditions[] = "r.status = ?";
    $params[] = $status_filter;
}

if (!empty($floor_filter)) {
    $where_conditions[] = "r.floor = ?";
    $params[] = $floor_filter;
}

if (!empty($type_filter)) {
    $where_conditions[] = "r.room_type_id = ?";
    $params[] = $type_filter;
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

try {
    // Get room types for dropdowns (this query should work)
    $stmt = $pdo->query("SELECT * FROM room_types ORDER BY name ASC");
    $room_types = $stmt->fetchAll();
    
    // Debug: Check if we got room types
    if (empty($room_types)) {
        error_log("No room types found in database");
    }
    
    // SIMPLIFIED query to get rooms with max_occupancy
    $sql = "
        SELECT 
            r.*, 
            rt.name as room_type_name, 
            rt.base_price,
            rt.max_occupancy,
            COALESCE((
                SELECT COUNT(*) 
                FROM reservations 
                WHERE room_id = r.id
            ), 0) as total_reservations,
            r.status as occupancy_info
        FROM rooms r
        INNER JOIN room_types rt ON r.room_type_id = rt.id
        $where_clause
        ORDER BY r.floor ASC, CAST(r.room_number AS UNSIGNED) ASC
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rooms = $stmt->fetchAll();
    
    // Get room statistics
    $stmt = $pdo->query("
        SELECT 
            COUNT(*) as total_rooms,
            SUM(CASE WHEN status = 'available' THEN 1 ELSE 0 END) as available_rooms,
            SUM(CASE WHEN status = 'occupied' THEN 1 ELSE 0 END) as occupied_rooms,
            SUM(CASE WHEN status = 'maintenance' THEN 1 ELSE 0 END) as maintenance_rooms
        FROM rooms
    ");
    $room_stats = $stmt->fetch();
    
    if (!$room_stats) {
        $room_stats = [
            'total_rooms' => 0,
            'available_rooms' => 0,
            'occupied_rooms' => 0,
            'maintenance_rooms' => 0
        ];
    }
    
    // Get floors list
    $stmt = $pdo->query("SELECT DISTINCT floor FROM rooms WHERE floor IS NOT NULL ORDER BY floor ASC");
    $floors_result = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $floors = [];
    foreach ($floors_result as $row) {
        $floors[] = $row['floor'];
    }
    
} catch (PDOException $e) {
    error_log("Get rooms error: " . $e->getMessage());
    $rooms = [];
    $room_types = [];
    $room_stats = [
        'total_rooms' => 0,
        'available_rooms' => 0,
        'occupied_rooms' => 0,
        'maintenance_rooms' => 0
    ];
    $floors = [];
    $error = 'Unable to load rooms data. Please check database connection.';
}

$page_title = 'Manage Rooms - Admin';
ob_start();
?>

<section class="section">
    <div class="container">
        <div class="d-flex justify-between align-center mb-2">
            <h1 class="section-title" style="margin: 0;">Manage Rooms</h1>
            <a href="dashboard.php" class="btn btn-secondary">Back to Dashboard</a>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <!-- Room Statistics -->
        <?php if (isset($room_stats) && $room_stats['total_rooms'] > 0): ?>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 2rem;">
            <div class="room-card" style="text-align: center;">
                <div class="room-card-content">
                    <h3 style="color: #3498db; font-size: 2rem; margin-bottom: 0.5rem;"><?php echo $room_stats['total_rooms']; ?></h3>
                    <p style="margin: 0; font-weight: 600;">Total Rooms</p>
                </div>
            </div>
            
            <div class="room-card" style="text-align: center;">
                <div class="room-card-content">
                    <h3 style="color: #27ae60; font-size: 2rem; margin-bottom: 0.5rem;"><?php echo $room_stats['available_rooms']; ?></h3>
                    <p style="margin: 0; font-weight: 600;">Available</p>
                </div>
            </div>
            
            <div class="room-card" style="text-align: center;">
                <div class="room-card-content">
                    <h3 style="color: #e74c3c; font-size: 2rem; margin-bottom: 0.5rem;"><?php echo $room_stats['occupied_rooms']; ?></h3>
                    <p style="margin: 0; font-weight: 600;">Occupied</p>
                </div>
            </div>
            
            <div class="room-card" style="text-align: center;">
                <div class="room-card-content">
                    <h3 style="color: #f39c12; font-size: 2rem; margin-bottom: 0.5rem;"><?php echo $room_stats['maintenance_rooms']; ?></h3>
                    <p style="margin: 0; font-weight: 600;">Maintenance</p>
                </div>
            </div>
        </div>
        <?php elseif (isset($room_stats)): ?>
        <div class="alert alert-info" style="margin-bottom: 2rem;">
            <p>No rooms found in database. Add your first room.</p>
        </div>
        <?php endif; ?>
        
        <!-- Quick Actions -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 2rem;">
            <button onclick="showAddRoomModal()" class="btn">Add New Room</button>
            <button onclick="showAddRoomTypeModal()" class="btn btn-secondary">Add Room Type</button>
        </div>
        
        <!-- Filters -->
        <div class="room-card mb-2">
            <div class="room-card-content">
                <h3 style="margin-bottom: 1rem;">Filter Rooms</h3>
                <form method="GET" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 1rem; align-items: end;">
                    <div class="form-group" style="margin: 0;">
                        <label for="status">Status</label>
                        <select name="status" id="status" class="form-control">
                            <option value="">All Statuses</option>
                            <option value="available" <?php echo $status_filter === 'available' ? 'selected' : ''; ?>>Available</option>
                            <option value="occupied" <?php echo $status_filter === 'occupied' ? 'selected' : ''; ?>>Occupied</option>
                            <option value="maintenance" <?php echo $status_filter === 'maintenance' ? 'selected' : ''; ?>>Maintenance</option>
                        </select>
                    </div>
                    
                    <div class="form-group" style="margin: 0;">
                        <label for="floor">Floor</label>
                        <select name="floor" id="floor" class="form-control">
                            <option value="">All Floors</option>
                            <?php if (!empty($floors)): ?>
                                <?php foreach ($floors as $floor): ?>
                                    <option value="<?php echo $floor; ?>" <?php echo $floor_filter == $floor ? 'selected' : ''; ?>>
                                        Floor <?php echo $floor; ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <option value="">No data</option>
                            <?php endif; ?>
                        </select>
                    </div>
                    
                    <div class="form-group" style="margin: 0;">
                        <label for="type">Room Type</label>
                        <select name="type" id="type" class="form-control">
                            <option value="">All Types</option>
                            <?php if (!empty($room_types)): ?>
                                <?php foreach ($room_types as $type): ?>
                                    <option value="<?php echo $type['id']; ?>" <?php echo $type_filter == $type['id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($type['name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <option value="">No room types</option>
                            <?php endif; ?>
                        </select>
                    </div>
                    
                    <button type="submit" class="btn">Filter</button>
                    <a href="rooms.php" class="btn btn-secondary">Clear</a>
                </form>
            </div>
        </div>
        
        <!-- Rooms List -->
        <div class="room-card">
            <div class="room-card-content">
                <h3 style="margin-bottom: 1rem;">
                    Rooms (<?php echo count($rooms); ?> found)
                </h3>
                
                <?php if (empty($rooms)): ?>
                    <div style="text-align: center; padding: 3rem; background: #f8f9fa; border-radius: 8px;">
                        <p style="color: #6c757d; margin-bottom: 1.5rem; font-size: 1.1rem;">
                            <?php if (empty($room_types)): ?>
                                ❌ Please add room types first!
                            <?php else: ?>
                                📭 No rooms found
                            <?php endif; ?>
                        </p>
                        
                        <?php if (empty($room_types)): ?>
                            <button onclick="showAddRoomTypeModal()" class="btn btn-primary">
                                Add Room Type
                            </button>
                        <?php else: ?>
                            <button onclick="showAddRoomModal()" class="btn btn-primary">
                                Add First Room
                            </button>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div style="overflow-x: auto;">
                        <table style="width: 100%; border-collapse: collapse;">
                            <thead>
                                <tr style="background-color: #f8f9fa;">
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Room #</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Type</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Floor</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Price/Night</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Max Guests</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Status</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Occupancy</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Bookings</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($rooms as $room): ?>
                                    <tr>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6; font-weight: bold;">
                                            <?php echo htmlspecialchars($room['room_number']); ?>
                                        </td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;">
                                            <?php echo htmlspecialchars($room['room_type_name']); ?>
                                        </td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;">
                                            <?php echo $room['floor']; ?>
                                        </td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;">
                                            <?php echo formatCurrency($room['base_price']); ?>
                                        </td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;">
                                            <?php echo $room['max_occupancy']; ?> guests
                                        </td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;">
                                            <span class="status-badge status-<?php echo $room['status']; ?>">
                                                <?php echo ucfirst($room['status']); ?>
                                            </span>
                                        </td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6; font-size: 0.9rem;">
                                            <?php echo ucfirst($room['occupancy_info']); ?>
                                        </td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;">
                                            <?php echo $room['total_reservations']; ?>
                                        </td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;">
                                            <button onclick="editRoom(<?php echo $room['id']; ?>, '<?php echo htmlspecialchars($room['room_number']); ?>', <?php echo $room['room_type_id']; ?>, <?php echo $room['floor']; ?>, '<?php echo $room['status']; ?>')" 
                                                    class="btn" style="font-size: 0.8rem; padding: 0.25rem 0.5rem; margin-right: 0.25rem;">
                                                Edit
                                            </button>
                                            
                                            <?php if ($room['total_reservations'] == 0): ?>
                                                <form method="POST" style="display: inline;" 
                                                      onsubmit="return confirm('Are you sure you want to delete this room?');">
                                                    <input type="hidden" name="room_id" value="<?php echo $room['id']; ?>">
                                                    <button type="submit" name="delete_room" class="btn" 
                                                            style="background-color: #e74c3c; font-size: 0.8rem; padding: 0.25rem 0.5rem;">
                                                        Delete
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <span style="font-size: 0.8rem; color: #6c757d;">Has bookings</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<!-- Add Room Modal -->
<div id="addRoomModal" class="modal" onclick="closeAddRoomModal()">
    <div class="modal-content" onclick="event.stopPropagation()">
        <span class="close" onclick="closeAddRoomModal()">&times;</span>
        <h3>Add New Room</h3>
        <form method="POST">
            <div class="form-group">
                <label for="room_number">Room Number *</label>
                <input type="text" name="room_number" id="room_number" class="form-control" required>
            </div>
            
            <div class="form-group">
                <label for="room_type_id">Room Type *</label>
                <select name="room_type_id" id="room_type_id" class="form-control" required>
                    <option value="">Select Room Type</option>
                    <?php if (!empty($room_types)): ?>
                        <?php foreach ($room_types as $type): ?>
                            <option value="<?php echo $type['id']; ?>"><?php echo htmlspecialchars($type['name']); ?></option>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <option value="">No room types available</option>
                    <?php endif; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label for="floor">Floor *</label>
                <input type="number" name="floor" id="floor" class="form-control" required min="1" value="1">
            </div>
            
            <div class="form-group">
                <label for="status">Status *</label>
                <select name="status" id="status" class="form-control" required>
                    <option value="available">Available</option>
                    <option value="maintenance">Maintenance</option>
                </select>
            </div>
            
            <button type="submit" name="add_room" class="btn">Add Room</button>
        </form>
    </div>
</div>

<!-- Edit Room Modal -->
<div id="editRoomModal" class="modal" onclick="closeEditRoomModal()">
    <div class="modal-content" onclick="event.stopPropagation()">
        <span class="close" onclick="closeEditRoomModal()">&times;</span>
        <h3>Edit Room</h3>
        <form method="POST">
            <input type="hidden" name="room_id" id="edit_room_id">
            
            <div class="form-group">
                <label for="edit_room_number">Room Number *</label>
                <input type="text" name="room_number" id="edit_room_number" class="form-control" required>
            </div>
            
            <div class="form-group">
                <label for="edit_room_type_id">Room Type *</label>
                <select name="room_type_id" id="edit_room_type_id" class="form-control" required>
                    <?php if (!empty($room_types)): ?>
                        <?php foreach ($room_types as $type): ?>
                            <option value="<?php echo $type['id']; ?>"><?php echo htmlspecialchars($type['name']); ?></option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label for="edit_floor">Floor *</label>
                <input type="number" name="floor" id="edit_floor" class="form-control" required min="1">
            </div>
            
            <div class="form-group">
                <label for="edit_status">Status *</label>
                <select name="status" id="edit_status" class="form-control" required>
                    <option value="available">Available</option>
                    <option value="occupied">Occupied</option>
                    <option value="maintenance">Maintenance</option>
                </select>
            </div>
            
            <button type="submit" name="update_room" class="btn">Update Room</button>
        </form>
    </div>
</div>

<!-- Add Room Type Modal -->
<div id="addRoomTypeModal" class="modal" onclick="closeAddRoomTypeModal()">
    <div class="modal-content" onclick="event.stopPropagation()">
        <span class="close" onclick="closeAddRoomTypeModal()">&times;</span>
        <h3>Add New Room Type</h3>
        <form method="POST">
            <div class="form-group">
                <label for="type_name">Name *</label>
                <input type="text" name="type_name" id="type_name" class="form-control" required>
            </div>
            
            <div class="form-group">
                <label for="description">Description</label>
                <textarea name="description" id="description" class="form-control" rows="3"></textarea>
            </div>
            
            <div class="form-group">
                <label for="base_price">Base Price per Night *</label>
                <input type="number" name="base_price" id="base_price" class="form-control" required min="0" step="0.01">
            </div>
            
            <div class="form-group">
                <label for="max_occupancy">Max Occupancy *</label>
                <input type="number" name="max_occupancy" id="max_occupancy" class="form-control" required min="1" value="2">
            </div>
            
            <div class="form-group">
                <label for="amenities">Amenities</label>
                <textarea name="amenities" id="amenities" class="form-control" rows="2" placeholder="Wi-Fi, Air Conditioning, TV, etc."></textarea>
            </div>
            
            <div class="form-group">
                <label for="image_url">Image URL</label>
                <input type="url" name="image_url" id="image_url" class="form-control" placeholder="https://example.com/image.jpg">
            </div>
            
            <button type="submit" name="add_room_type" class="btn">Add Room Type</button>
        </form>
    </div>
</div>

<style>
.status-badge {
    padding: 0.25rem 0.5rem;
    border-radius: 4px;
    font-size: 0.8rem;
    font-weight: bold;
    display: inline-block;
}

.status-available {
    background-color: #d4edda;
    color: #155724;
}

.status-occupied {
    background-color: #f8d7da;
    color: #721c24;
}

.status-maintenance {
    background-color: #fff3cd;
    color: #856404;
}

.modal {
    display: none;
    position: fixed;
    z-index: 1000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0,0,0,0.5);
}

.modal-content {
    background-color: white;
    margin: 5% auto;
    padding: 2rem;
    border-radius: 8px;
    width: 80%;
    max-width: 500px;
    position: relative;
    max-height: 80vh;
    overflow-y: auto;
}

.close {
    color: #aaa;
    float: right;
    font-size: 28px;
    font-weight: bold;
    position: absolute;
    right: 1rem;
    top: 1rem;
    cursor: pointer;
}

.close:hover {
    color: black;
}

.alert {
    padding: 1rem;
    border-radius: 4px;
    margin-bottom: 1rem;
}

.alert-error {
    background-color: #f8d7da;
    color: #721c24;
    border: 1px solid #f5c6cb;
}

.alert-success {
    background-color: #d4edda;
    color: #155724;
    border: 1px solid #c3e6cb;
}

.alert-info {
    background-color: #d1ecf1;
    color: #0c5460;
    border: 1px solid #bee5eb;
}

.room-card {
    background: white;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
    margin-bottom: 1.5rem;
    overflow: hidden;
}

.room-card-content {
    padding: 1.5rem;
}

.btn {
    display: inline-block;
    padding: 0.5rem 1rem;
    background-color: #3498db;
    color: white;
    border: none;
    border-radius: 4px;
    cursor: pointer;
    text-decoration: none;
    font-size: 1rem;
}

.btn:hover {
    background-color: #2980b9;
}

.btn-secondary {
    background-color: #6c757d;
}

.btn-secondary:hover {
    background-color: #545b62;
}

.btn-primary {
    background-color: #007bff;
}

.btn-primary:hover {
    background-color: #0056b3;
}

.form-group {
    margin-bottom: 1rem;
}

.form-group label {
    display: block;
    margin-bottom: 0.5rem;
    font-weight: bold;
}

.form-control {
    width: 100%;
    padding: 0.5rem;
    border: 1px solid #ced4da;
    border-radius: 4px;
    box-sizing: border-box;
}

.d-flex {
    display: flex;
}

.justify-between {
    justify-content: space-between;
}

.align-center {
    align-items: center;
}

.mb-2 {
    margin-bottom: 2rem;
}
</style>

<script>
function showAddRoomModal() {
    document.getElementById('addRoomModal').style.display = 'block';
}

function closeAddRoomModal() {
    document.getElementById('addRoomModal').style.display = 'none';
}

function editRoom(id, roomNumber, roomTypeId, floor, status) {
    document.getElementById('edit_room_id').value = id;
    document.getElementById('edit_room_number').value = roomNumber;
    document.getElementById('edit_room_type_id').value = roomTypeId;
    document.getElementById('edit_floor').value = floor;
    document.getElementById('edit_status').value = status;
    
    document.getElementById('editRoomModal').style.display = 'block';
}

function closeEditRoomModal() {
    document.getElementById('editRoomModal').style.display = 'none';
}

function showAddRoomTypeModal() {
    document.getElementById('addRoomTypeModal').style.display = 'block';
}

function closeAddRoomTypeModal() {
    document.getElementById('addRoomTypeModal').style.display = 'none';
}

// Close modals when clicking outside
window.onclick = function(event) {
    const modals = document.getElementsByClassName('modal');
    for (let modal of modals) {
        if (event.target == modal) {
            modal.style.display = 'none';
        }
    }
}
</script>

<?php
$content = ob_get_clean();
include '../includes/layout.php';
?>