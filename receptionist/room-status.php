<?php
require_once '../config/database.php';

// Check if user is logged in and is a receptionist
if (!isLoggedIn() || !isReceptionist()) {
    $_SESSION['message'] = 'Access denied. Receptionist access required.';
    $_SESSION['message_type'] = 'error';
    redirect('../login.php');
}

// Get real-time room status
try {
    $stmt = $pdo->query("
        SELECT r.*, rt.name as room_type_name, rt.base_price,
               CASE 
                   WHEN res.id IS NOT NULL THEN 
                       CONCAT(u.first_name, ' ', u.last_name, ' (', res.check_in_date, ' - ', res.check_out_date, ')')
                   ELSE NULL
               END as current_guest,
               res.check_in_date, res.check_out_date, res.status as reservation_status
        FROM rooms r
        INNER JOIN room_types rt ON r.room_type_id = rt.id
        LEFT JOIN (
            SELECT * FROM reservations 
            WHERE status = 'confirmed' 
            AND check_in_date <= CURDATE() 
            AND check_out_date > CURDATE()
        ) res ON r.id = res.room_id
        LEFT JOIN users u ON res.user_id = u.id
        ORDER BY r.floor ASC, r.room_number ASC
    ");
    $rooms = $stmt->fetchAll();
    
    // Group rooms by floor
    $floors = [];
    foreach ($rooms as $room) {
        $floors[$room['floor']][] = $room;
    }
    
    // Get today's check-ins and check-outs
    $stmt = $pdo->query("
        SELECT r.*, rt.name as room_type_name, rm.room_number,
               u.first_name, u.last_name, u.email, u.phone,
               'checkin' as activity_type
        FROM reservations r
        INNER JOIN rooms rm ON r.room_id = rm.id
        INNER JOIN room_types rt ON rm.room_type_id = rt.id
        INNER JOIN users u ON r.user_id = u.id
        WHERE r.check_in_date = CURDATE() AND r.status = 'confirmed'
        
        UNION ALL
        
        SELECT r.*, rt.name as room_type_name, rm.room_number,
               u.first_name, u.last_name, u.email, u.phone,
               'checkout' as activity_type
        FROM reservations r
        INNER JOIN rooms rm ON r.room_id = rm.id
        INNER JOIN room_types rt ON rm.room_type_id = rt.id
        INNER JOIN users u ON r.user_id = u.id
        WHERE r.check_out_date = CURDATE() AND r.status = 'confirmed'
        
        ORDER BY activity_type DESC
    ");
    $daily_activities = $stmt->fetchAll();
    
} catch (PDOException $e) {
    $error = 'Unable to load room status data. Please try again.';
    $rooms = [];
    $floors = [];
    $daily_activities = [];
}

$page_title = 'Room Status';
ob_start();
?>

<section class="section">
    <div class="container">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem;">
            <h1 class="section-title" style="margin: 0;">Real-Time Room Status</h1>
            <div>
                <button onclick="location.reload()" class="btn" style="background-color: #17a2b8; margin-right: 0.5rem;">
                    🔄 Refresh
                </button>
                <a href="dashboard.php" class="btn" style="background-color: #6c757d;">← Back to Dashboard</a>
            </div>
        </div>
        
        <?php if (isset($error)): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php else: ?>
            
            <!-- Today's Activities -->
            <div class="card" style="padding: 1.5rem; margin-bottom: 2rem;">
                <h3 style="margin-bottom: 1rem;">Today's Activities (<?php echo date('M j, Y'); ?>)</h3>
                
                <?php if (empty($daily_activities)): ?>
                    <p style="color: #6c757d;">No check-ins or check-outs scheduled for today.</p>
                <?php else: ?>
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1rem;">
                        <div>
                            <h4 style="color: #27ae60;">📥 Check-ins</h4>
                            <?php 
                            $checkins = array_filter($daily_activities, function($activity) {
                                return $activity['activity_type'] === 'checkin';
                            });
                            ?>
                            <?php if (empty($checkins)): ?>
                                <p style="color: #6c757d; font-size: 0.9rem;">No check-ins today</p>
                            <?php else: ?>
                                <?php foreach ($checkins as $activity): ?>
                                    <div style="background: #f8f9fa; padding: 0.75rem; border-radius: 4px; margin-bottom: 0.5rem;">
                                        <strong>Room <?php echo htmlspecialchars($activity['room_number']); ?></strong> - 
                                        <?php echo htmlspecialchars($activity['room_type_name']); ?><br>
                                        <small><?php echo htmlspecialchars($activity['first_name'] . ' ' . $activity['last_name']); ?></small>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                        
                        <div>
                            <h4 style="color: #e74c3c;">📤 Check-outs</h4>
                            <?php 
                            $checkouts = array_filter($daily_activities, function($activity) {
                                return $activity['activity_type'] === 'checkout';
                            });
                            ?>
                            <?php if (empty($checkouts)): ?>
                                <p style="color: #6c757d; font-size: 0.9rem;">No check-outs today</p>
                            <?php else: ?>
                                <?php foreach ($checkouts as $activity): ?>
                                    <div style="background: #f8f9fa; padding: 0.75rem; border-radius: 4px; margin-bottom: 0.5rem;">
                                        <strong>Room <?php echo htmlspecialchars($activity['room_number']); ?></strong> - 
                                        <?php echo htmlspecialchars($activity['room_type_name']); ?><br>
                                        <small><?php echo htmlspecialchars($activity['first_name'] . ' ' . $activity['last_name']); ?></small>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Legend -->
            <div class="card" style="padding: 1rem; margin-bottom: 2rem;">
                <h4 style="margin-bottom: 0.5rem;">Status Legend</h4>
                <div style="display: flex; flex-wrap: wrap; gap: 1rem;">
                    <div style="display: flex; align-items: center; gap: 0.5rem;">
                        <div class="room-box room-available"></div>
                        <span>Available</span>
                    </div>
                    <div style="display: flex; align-items: center; gap: 0.5rem;">
                        <div class="room-box room-occupied"></div>
                        <span>Occupied</span>
                    </div>
                    <div style="display: flex; align-items: center; gap: 0.5rem;">
                        <div class="room-box room-maintenance"></div>
                        <span>Maintenance</span>
                    </div>
                </div>
            </div>
            
            <!-- Room Grid by Floor -->
            <?php foreach ($floors as $floor_number => $floor_rooms): ?>
                <div class="card" style="padding: 1.5rem; margin-bottom: 2rem;">
                    <h3 style="margin-bottom: 1rem;">
                        Floor <?php echo $floor_number; ?> 
                        <small style="color: #6c757d;">(<?php echo count($floor_rooms); ?> rooms)</small>
                    </h3>
                    
                    <div class="room-grid">
                        <?php foreach ($floor_rooms as $room): ?>
                            <div class="room-box room-<?php echo $room['status']; ?>" 
                                 title="<?php echo htmlspecialchars($room['room_number'] . ' - ' . $room['room_type_name'] . ' (' . formatCurrency($room['base_price']) . '/night)'); ?>"
                                 onclick="showRoomDetails('<?php echo $room['id']; ?>', '<?php echo htmlspecialchars($room['room_number']); ?>', '<?php echo htmlspecialchars($room['room_type_name']); ?>', '<?php echo $room['status']; ?>', <?php echo htmlspecialchars(json_encode($room['current_guest'])); ?>)">
                                
                                <div class="room-number"><?php echo htmlspecialchars($room['room_number']); ?></div>
                                <div class="room-type"><?php echo htmlspecialchars($room['room_type_name']); ?></div>
                                
                                <?php if ($room['current_guest']): ?>
                                    <div class="guest-info">
                                        <small><?php echo htmlspecialchars(explode(' (', $room['current_guest'])[0]); ?></small>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
            
        <?php endif; ?>
    </div>
</section>

<!-- Room Details Modal -->
<div id="roomModal" class="modal" onclick="closeModal()">
    <div class="modal-content" onclick="event.stopPropagation()">
        <span class="close" onclick="closeModal()">&times;</span>
        <h3 id="modalTitle">Room Details</h3>
        <div id="modalContent">
            <!-- Content will be populated by JavaScript -->
        </div>
    </div>
</div>

<style>
.room-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
    gap: 1rem;
}

.room-box {
    border: 2px solid;
    border-radius: 8px;
    padding: 1rem;
    text-align: center;
    cursor: pointer;
    transition: transform 0.2s, box-shadow 0.2s;
    min-height: 100px;
    display: flex;
    flex-direction: column;
    justify-content: center;
}

.room-box:hover {
    transform: translateY(-2px);
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
}

.room-available {
    background: #d4edda;
    border-color: #27ae60;
    color: #155724;
}

.room-occupied {
    background: #f8d7da;
    border-color: #e74c3c;
    color: #721c24;
}

.room-maintenance {
    background: #fff3cd;
    border-color: #f39c12;
    color: #856404;
}

.room-number {
    font-size: 1.2rem;
    font-weight: bold;
    margin-bottom: 0.25rem;
}

.room-type {
    font-size: 0.8rem;
    margin-bottom: 0.25rem;
}

.guest-info {
    margin-top: 0.25rem;
    font-size: 0.7rem;
}

.card {
    background: white;
    border-radius: 8px;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

/* Modal Styles */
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
    margin: 15% auto;
    padding: 2rem;
    border-radius: 8px;
    width: 80%;
    max-width: 500px;
    position: relative;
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

@media (max-width: 768px) {
    .room-grid {
        grid-template-columns: repeat(auto-fill, minmax(120px, 1fr));
    }
    
    .room-box {
        padding: 0.75rem;
        min-height: 80px;
    }
    
    .room-number {
        font-size: 1rem;
    }
    
    .room-type {
        font-size: 0.7rem;
    }
}
</style>

<script>
function showRoomDetails(roomId, roomNumber, roomType, status, currentGuest) {
    const modal = document.getElementById('roomModal');
    const title = document.getElementById('modalTitle');
    const content = document.getElementById('modalContent');
    
    title.textContent = `Room ${roomNumber} Details`;
    
    let statusColor = '#6c757d';
    let statusText = status;
    
    if (status === 'available') {
        statusColor = '#27ae60';
        statusText = 'Available';
    } else if (status === 'occupied') {
        statusColor = '#e74c3c';
        statusText = 'Occupied';
    } else if (status === 'maintenance') {
        statusColor = '#f39c12';
        statusText = 'Under Maintenance';
    }
    
    content.innerHTML = `
        <div style="margin-bottom: 1rem;">
            <p><strong>Room Number:</strong> ${roomNumber}</p>
            <p><strong>Room Type:</strong> ${roomType}</p>
            <p><strong>Status:</strong> <span style="color: ${statusColor}; font-weight: bold;">${statusText}</span></p>
            ${currentGuest ? `<p><strong>Current Guest:</strong> ${currentGuest}</p>` : ''}
        </div>
        <div style="display: flex; gap: 0.5rem;">
            <button onclick="changeRoomStatus(${roomId}, 'available')" class="btn" style="background: #27ae60; font-size: 0.9rem;">Set Available</button>
            <button onclick="changeRoomStatus(${roomId}, 'maintenance')" class="btn" style="background: #f39c12; font-size: 0.9rem;">Set Maintenance</button>
            <button onclick="closeModal()" class="btn" style="background: #6c757d; font-size: 0.9rem;">Close</button>
        </div>
    `;
    
    modal.style.display = 'block';
}

function closeModal() {
    document.getElementById('roomModal').style.display = 'none';
}

function changeRoomStatus(roomId, newStatus) {
    if (confirm(`Are you sure you want to change this room's status to ${newStatus}?`)) {
        // Create a form and submit it
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'manage-rooms.php';
        
        const roomIdInput = document.createElement('input');
        roomIdInput.type = 'hidden';
        roomIdInput.name = 'room_id';
        roomIdInput.value = roomId;
        
        const statusInput = document.createElement('input');
        statusInput.type = 'hidden';
        statusInput.name = 'new_status';
        statusInput.value = newStatus;
        
        const updateInput = document.createElement('input');
        updateInput.type = 'hidden';
        updateInput.name = 'update_room';
        updateInput.value = '1';
        
        form.appendChild(roomIdInput);
        form.appendChild(statusInput);
        form.appendChild(updateInput);
        
        document.body.appendChild(form);
        form.submit();
    }
}

// Auto-refresh every 30 seconds
setInterval(function() {
    location.reload();
}, 30000);
</script>

<?php
$content = ob_get_clean();
include '../includes/layout.php';
?>
