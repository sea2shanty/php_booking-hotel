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

// Handle form submissions
if ($_POST) {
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
                $stmt = $pdo->prepare("INSERT INTO rooms (room_number, room_type_id, floor, status) VALUES (?, ?, ?, ?)");
                if ($stmt->execute([$room_number, $room_type_id, $floor, $status])) {
                    $success = "Room $room_number added successfully!";
                }
            } catch (PDOException $e) {
                if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                    $error = 'Room number already exists. Please choose a different room number.';
                } else {
                    $error = 'Failed to add room. Please try again.';
                }
            }
        }
    } elseif (isset($_POST['update_room'])) {
        // Update room status
        $room_id = (int)$_POST['room_id'];
        $new_status = $_POST['new_status'];
        
        try {
            $stmt = $pdo->prepare("UPDATE rooms SET status = ? WHERE id = ?");
            if ($stmt->execute([$new_status, $room_id])) {
                $success = "Room status updated successfully!";
            }
        } catch (PDOException $e) {
            $error = 'Failed to update room status. Please try again.';
        }
    } elseif (isset($_POST['delete_room'])) {
        // Delete room (only if no active reservations)
        $room_id = (int)$_POST['room_id'];
        
        try {
            // Check if room has active reservations
            $stmt = $pdo->prepare("
                SELECT COUNT(*) as count 
                FROM reservations 
                WHERE room_id = ? AND status IN ('confirmed', 'pending') AND check_out_date >= CURDATE()
            ");
            $stmt->execute([$room_id]);
            $active_reservations = $stmt->fetch()['count'];
            
            if ($active_reservations > 0) {
                $error = 'Cannot delete room with active reservations. Please wait until all reservations are completed.';
            } else {
                $stmt = $pdo->prepare("DELETE FROM rooms WHERE id = ?");
                if ($stmt->execute([$room_id])) {
                    $success = "Room deleted successfully!";
                }
            }
        } catch (PDOException $e) {
            $error = 'Failed to delete room. Please try again.';
        }
    }
}

// Get room types for dropdown
try {
    $stmt = $pdo->query("SELECT * FROM room_types ORDER BY name ASC");
    $room_types = $stmt->fetchAll();
} catch (PDOException $e) {
    $room_types = [];
}

// Get all rooms with their details
try {
    $stmt = $pdo->query("
        SELECT r.*, rt.name as room_type_name, rt.base_price,
               CASE 
                   WHEN res.id IS NOT NULL THEN CONCAT('Reserved until ', res.check_out_date)
                   ELSE 'No active reservation'
               END as reservation_status
        FROM rooms r
        INNER JOIN room_types rt ON r.room_type_id = rt.id
        LEFT JOIN (
            SELECT room_id, MIN(check_out_date) as check_out_date, MIN(id) as id
            FROM reservations 
            WHERE status IN ('confirmed', 'pending') AND check_out_date >= CURDATE()
            GROUP BY room_id
        ) res ON r.id = res.room_id
        ORDER BY r.floor ASC, r.room_number ASC
    ");
    $rooms = $stmt->fetchAll();
} catch (PDOException $e) {
    $rooms = [];
    $error = 'Unable to load rooms data. Please try again.';
}

$page_title = 'Manage Rooms';
ob_start();
?>

<section class="section">
    <div class="container">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem;">
            <h1 class="section-title" style="margin: 0;">Manage Rooms</h1>
            <a href="dashboard.php" class="btn" style="background-color: #6c757d;">← Back to Dashboard</a>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <!-- Add New Room Form -->
        <div class="card" style="padding: 1.5rem; margin-bottom: 2rem;">
            <h3 style="margin-bottom: 1rem;">Add New Room</h3>
            <form method="POST" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; align-items: end;">
                <div>
                    <label for="room_number">Room Number *</label>
                    <input type="text" id="room_number" name="room_number" class="form-control" 
                           placeholder="e.g., 101" required>
                </div>
                <div>
                    <label for="room_type_id">Room Type *</label>
                    <select id="room_type_id" name="room_type_id" class="form-control" required>
                        <option value="">Select room type</option>
                        <?php foreach ($room_types as $room_type): ?>
                            <option value="<?php echo $room_type['id']; ?>">
                                <?php echo htmlspecialchars($room_type['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="floor">Floor *</label>
                    <input type="number" id="floor" name="floor" class="form-control" 
                           min="1" max="50" placeholder="1" required>
                </div>
                <div>
                    <label for="status">Status</label>
                    <select id="status" name="status" class="form-control">
                        <option value="available">Available</option>
                        <option value="maintenance">Maintenance</option>
                    </select>
                </div>
                <button type="submit" name="add_room" class="btn">Add Room</button>
            </form>
        </div>
        
        <!-- Rooms List -->
        <div class="card" style="padding: 1.5rem;">
            <h3 style="margin-bottom: 1rem;">All Rooms (<?php echo count($rooms); ?> total)</h3>
            
            <?php if (empty($rooms)): ?>
                <p style="text-align: center; color: #6c757d; padding: 2rem;">No rooms found.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table style="width: 100%; border-collapse: collapse;">
                        <thead>
                            <tr style="background-color: #f8f9fa;">
                                <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Room</th>
                                <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Type</th>
                                <th style="padding: 0.75rem; text-align: center; border-bottom: 2px solid #dee2e6;">Floor</th>
                                <th style="padding: 0.75rem; text-align: center; border-bottom: 2px solid #dee2e6;">Price/Night</th>
                                <th style="padding: 0.75rem; text-align: center; border-bottom: 2px solid #dee2e6;">Status</th>
                                <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Reservation</th>
                                <th style="padding: 0.75rem; text-align: center; border-bottom: 2px solid #dee2e6;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rooms as $room): ?>
                                <tr>
                                    <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;">
                                        <strong><?php echo htmlspecialchars($room['room_number']); ?></strong>
                                    </td>
                                    <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;">
                                        <?php echo htmlspecialchars($room['room_type_name']); ?>
                                    </td>
                                    <td style="padding: 0.75rem; text-align: center; border-bottom: 1px solid #dee2e6;">
                                        <?php echo $room['floor']; ?>
                                    </td>
                                    <td style="padding: 0.75rem; text-align: center; border-bottom: 1px solid #dee2e6;">
                                        <?php echo formatCurrency($room['base_price']); ?>
                                    </td>
                                    <td style="padding: 0.75rem; text-align: center; border-bottom: 1px solid #dee2e6;">
                                        <span class="status-badge status-<?php echo $room['status']; ?>">
                                            <?php echo ucfirst($room['status']); ?>
                                        </span>
                                    </td>
                                    <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6; font-size: 0.9rem;">
                                        <?php echo htmlspecialchars($room['reservation_status']); ?>
                                    </td>
                                    <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;">
                                        <div style="display: flex; gap: 0.5rem; justify-content: center;">
                                            <!-- Status Update Form -->
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="room_id" value="<?php echo $room['id']; ?>">
                                                <select name="new_status" onchange="this.form.submit()" style="font-size: 0.8rem; padding: 0.25rem;">
                                                    <option value="">Change Status</option>
                                                    <option value="available" <?php echo $room['status'] === 'available' ? 'selected' : ''; ?>>Available</option>
                                                    <option value="occupied" <?php echo $room['status'] === 'occupied' ? 'selected' : ''; ?>>Occupied</option>
                                                    <option value="maintenance" <?php echo $room['status'] === 'maintenance' ? 'selected' : ''; ?>>Maintenance</option>
                                                </select>
                                                <input type="hidden" name="update_room" value="1">
                                            </form>
                                            
                                            <!-- Delete Form -->
                                            <form method="POST" style="display: inline;" 
                                                  onsubmit="return confirm('Are you sure you want to delete room <?php echo htmlspecialchars($room['room_number']); ?>?');">
                                                <input type="hidden" name="room_id" value="<?php echo $room['id']; ?>">
                                                <button type="submit" name="delete_room" 
                                                        style="background: #e74c3c; color: white; border: none; padding: 0.25rem 0.5rem; border-radius: 4px; font-size: 0.8rem; cursor: pointer;">
                                                    Delete
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
        
        <!-- Room Statistics -->
        <div class="stats-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-top: 2rem;">
            <?php
            $stats = [
                'available' => 0,
                'occupied' => 0,
                'maintenance' => 0
            ];
            foreach ($rooms as $room) {
                $stats[$room['status']]++;
            }
            ?>
            <div class="stat-card">
                <h3>Total Rooms</h3>
                <div class="stat-number"><?php echo count($rooms); ?></div>
            </div>
            <div class="stat-card">
                <h3>Available</h3>
                <div class="stat-number" style="color: #27ae60;"><?php echo $stats['available']; ?></div>
            </div>
            <div class="stat-card">
                <h3>Occupied</h3>
                <div class="stat-number" style="color: #e74c3c;"><?php echo $stats['occupied']; ?></div>
            </div>
            <div class="stat-card">
                <h3>Maintenance</h3>
                <div class="stat-number" style="color: #f39c12;"><?php echo $stats['maintenance']; ?></div>
            </div>
        </div>
    </div>
</section>

<style>
.status-badge {
    padding: 0.25rem 0.5rem;
    border-radius: 4px;
    font-size: 0.8rem;
    font-weight: bold;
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

.stat-card {
    background: white;
    padding: 1.5rem;
    border-radius: 8px;
    text-align: center;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.stat-card h3 {
    margin: 0 0 0.5rem 0;
    font-size: 0.9rem;
    color: #6c757d;
    font-weight: 500;
}

.stat-number {
    font-size: 2rem;
    font-weight: bold;
    color: #2c3e50;
}

.card {
    background: white;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.table-responsive {
    overflow-x: auto;
}

@media (max-width: 768px) {
    .stats-grid {
        grid-template-columns: repeat(2, 1fr) !important;
    }
    
    .stat-number {
        font-size: 1.5rem;
    }
}
</style>

<?php
$content = ob_get_clean();
include '../includes/layout.php';
?>
