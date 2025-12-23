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

// Handle staff actions
if ($_POST) {
    if (isset($_POST['add_staff'])) {
        // Add new staff member (receptionist)
        $first_name = sanitize($_POST['first_name']);
        $last_name = sanitize($_POST['last_name']);
        $email = sanitize($_POST['email']);
        $phone = sanitize($_POST['phone']);
        $password = $_POST['password'];
        $role = $_POST['role'];
        
        if (empty($first_name) || empty($last_name) || empty($email) || empty($password) || empty($role)) {
            $error = 'Please fill in all required fields';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address';
        } elseif (!in_array($role, ['receptionist', 'admin'])) {
            $error = 'Invalid role selected';
        } else {
            try {
                // Check if email already exists
                $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
                $stmt->execute([$email]);
                if ($stmt->fetch()) {
                    $error = 'Email address already exists';
                } else {
                    // Create staff member
                    $password_hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("
                        INSERT INTO users (first_name, last_name, email, phone, password, role) 
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");
                    
                    if ($stmt->execute([$first_name, $last_name, $email, $phone, $password_hash, $role])) {
                        $success = ucfirst($role) . ' added successfully';
                    } else {
                        $error = 'Failed to add staff member';
                    }
                }
            } catch (PDOException $e) {
                error_log("Add staff error: " . $e->getMessage());
                $error = 'Database error occurred';
            }
        }
    } elseif (isset($_POST['delete_staff'])) {
        // Delete staff member
        $staff_id = (int)$_POST['staff_id'];
        
        try {
            $stmt = $pdo->prepare("DELETE FROM users WHERE id = ? AND role IN ('receptionist', 'admin') AND id != ?");
            if ($stmt->execute([$staff_id, $_SESSION['user_id']])) {
                if ($stmt->rowCount() > 0) {
                    $success = 'Staff member deleted successfully';
                } else {
                    $error = 'Cannot delete this staff member or staff member not found';
                }
            } else {
                $error = 'Failed to delete staff member';
            }
        } catch (PDOException $e) {
            error_log("Delete staff error: " . $e->getMessage());
            $error = 'Database error occurred';
        }
    } elseif (isset($_POST['update_staff'])) {
        // Update staff member details
        $staff_id = (int)$_POST['staff_id'];
        $first_name = sanitize($_POST['first_name']);
        $last_name = sanitize($_POST['last_name']);
        $phone = sanitize($_POST['phone']);
        $role = $_POST['role'];
        
        if (!in_array($role, ['receptionist', 'admin'])) {
            $error = 'Invalid role selected';
        } else {
            try {
                $stmt = $pdo->prepare("
                    UPDATE users 
                    SET first_name = ?, last_name = ?, phone = ?, role = ? 
                    WHERE id = ? AND role IN ('receptionist', 'admin')
                ");
                
                if ($stmt->execute([$first_name, $last_name, $phone, $role, $staff_id])) {
                    $success = 'Staff member updated successfully';
                } else {
                    $error = 'Failed to update staff member';
                }
            } catch (PDOException $e) {
                error_log("Update staff error: " . $e->getMessage());
                $error = 'Database error occurred';
            }
        }
    } elseif (isset($_POST['reset_password'])) {
        // Reset staff member password
        $staff_id = (int)$_POST['staff_id'];
        $new_password = $_POST['new_password'];
        
        if (empty($new_password) || strlen($new_password) < 6) {
            $error = 'Password must be at least 6 characters long';
        } else {
            try {
                $password_hash = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("
                    UPDATE users 
                    SET password = ? 
                    WHERE id = ? AND role IN ('receptionist', 'admin')
                ");
                
                if ($stmt->execute([$password_hash, $staff_id])) {
                    $success = 'Password reset successfully';
                } else {
                    $error = 'Failed to reset password';
                }
            } catch (PDOException $e) {
                error_log("Reset password error: " . $e->getMessage());
                $error = 'Database error occurred';
            }
        }
    }
}

// Get search and filter parameters
$search = $_GET['search'] ?? '';
$role_filter = $_GET['role'] ?? '';

// Build query
$where_clause = "WHERE role IN ('receptionist', 'admin')";
$params = [];

if (!empty($search)) {
    $where_clause .= " AND (first_name LIKE ? OR last_name LIKE ? OR email LIKE ?)";
    $search_param = "%$search%";
    $params = [$search_param, $search_param, $search_param];
}

if (!empty($role_filter)) {
    $where_clause .= " AND role = ?";
    $params[] = $role_filter;
}

try {
    // Get staff members
    $sql = "
        SELECT u.*, 
               (CASE WHEN u.id = ? THEN 1 ELSE 0 END) as is_current_user
        FROM users u
        $where_clause
        ORDER BY role ASC, first_name ASC
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge([$_SESSION['user_id']], $params));
    $staff_members = $stmt->fetchAll();
    
    // Get counts by role
    $stmt = $pdo->query("
        SELECT role, COUNT(*) as count 
        FROM users 
        WHERE role IN ('receptionist', 'admin') 
        GROUP BY role
    ");
    $role_counts = [];
    while ($row = $stmt->fetch()) {
        $role_counts[$row['role']] = $row['count'];
    }
    
} catch (PDOException $e) {
    error_log("Get staff error: " . $e->getMessage());
    $staff_members = [];
    $error = 'Unable to load staff data';
}

$page_title = 'Manage Staff - Admin';
ob_start();
?>

<section class="section">
    <div class="container">
        <div class="d-flex justify-between align-center mb-2">
            <h1 class="section-title" style="margin: 0;">Manage Staff</h1>
            <a href="dashboard.php" class="btn btn-secondary">Back to Dashboard</a>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <!-- Staff Statistics -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 2rem;">
            <div class="room-card" style="text-align: center;">
                <div class="room-card-content">
                    <h3 style="color: #3498db; font-size: 2rem; margin-bottom: 0.5rem;"><?php echo $role_counts['admin'] ?? 0; ?></h3>
                    <p style="margin: 0; font-weight: 600;">Administrators</p>
                </div>
            </div>
            
            <div class="room-card" style="text-align: center;">
                <div class="room-card-content">
                    <h3 style="color: #e74c3c; font-size: 2rem; margin-bottom: 0.5rem;"><?php echo $role_counts['receptionist'] ?? 0; ?></h3>
                    <p style="margin: 0; font-weight: 600;">Receptionists</p>
                </div>
            </div>
        </div>
        
        <!-- Add New Staff -->
        <div class="room-card mb-2">
            <div class="room-card-content">
                <h3 style="margin-bottom: 1rem;">Add New Staff Member</h3>
                
                <form method="POST" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; align-items: end;">
                    <div class="form-group" style="margin: 0;">
                        <label for="first_name">First Name *</label>
                        <input type="text" name="first_name" id="first_name" class="form-control" required>
                    </div>
                    
                    <div class="form-group" style="margin: 0;">
                        <label for="last_name">Last Name *</label>
                        <input type="text" name="last_name" id="last_name" class="form-control" required>
                    </div>
                    
                    <div class="form-group" style="margin: 0;">
                        <label for="email">Email *</label>
                        <input type="email" name="email" id="email" class="form-control" required>
                    </div>
                    
                    <div class="form-group" style="margin: 0;">
                        <label for="phone">Phone</label>
                        <input type="tel" name="phone" id="phone" class="form-control">
                    </div>
                    
                    <div class="form-group" style="margin: 0;">
                        <label for="role">Role *</label>
                        <select name="role" id="role" class="form-control" required>
                            <option value="">Select Role</option>
                            <option value="receptionist">Receptionist</option>
                            <option value="admin">Administrator</option>
                        </select>
                    </div>
                    
                    <div class="form-group" style="margin: 0;">
                        <label for="password">Password *</label>
                        <input type="password" name="password" id="password" class="form-control" required minlength="6">
                    </div>
                    
                    <div>
                        <button type="submit" name="add_staff" class="btn">Add Staff Member</button>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Search and Filter -->
        <div class="room-card mb-2">
            <div class="room-card-content">
                <form method="GET" style="display: grid; grid-template-columns: 1fr auto auto auto; gap: 1rem; align-items: end;">
                    <div class="form-group" style="margin: 0;">
                        <label for="search">Search Staff</label>
                        <input type="text" name="search" id="search" class="form-control" 
                               placeholder="Name or email" value="<?php echo htmlspecialchars($search); ?>">
                    </div>
                    
                    <div class="form-group" style="margin: 0;">
                        <label for="role">Filter by Role</label>
                        <select name="role" id="role" class="form-control">
                            <option value="">All Roles</option>
                            <option value="admin" <?php echo $role_filter === 'admin' ? 'selected' : ''; ?>>Administrator</option>
                            <option value="receptionist" <?php echo $role_filter === 'receptionist' ? 'selected' : ''; ?>>Receptionist</option>
                        </select>
                    </div>
                    
                    <button type="submit" class="btn">Filter</button>
                    <a href="staff.php" class="btn btn-secondary">Clear</a>
                </form>
            </div>
        </div>
        
        <!-- Staff List -->
        <div class="room-card">
            <div class="room-card-content">
                <h3 style="margin-bottom: 1rem;">
                    Staff Members (<?php echo count($staff_members); ?> found)
                </h3>
                
                <?php if (empty($staff_members)): ?>
                    <p style="text-align: center; color: #6c757d; padding: 2rem;">No staff members found.</p>
                <?php else: ?>
                    <div style="overflow-x: auto;">
                        <table style="width: 100%; border-collapse: collapse;">
                            <thead>
                                <tr style="background-color: #f8f9fa;">
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">ID</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Name</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Email</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Phone</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Role</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Created</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($staff_members as $staff): ?>
                                    <tr <?php echo $staff['is_current_user'] ? 'style="background-color: #e3f2fd;"' : ''; ?>>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;">
                                            #<?php echo $staff['id']; ?>
                                            <?php if ($staff['is_current_user']): ?>
                                                <span style="color: #2196f3; font-size: 0.8rem;">(You)</span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;">
                                            <?php echo htmlspecialchars($staff['first_name'] . ' ' . $staff['last_name']); ?>
                                        </td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;"><?php echo htmlspecialchars($staff['email']); ?></td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;"><?php echo htmlspecialchars($staff['phone'] ?: 'N/A'); ?></td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;">
                                            <span class="role-badge role-<?php echo $staff['role']; ?>">
                                                <?php echo ucfirst($staff['role']); ?>
                                            </span>
                                        </td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;"><?php echo formatDate($staff['created_at']); ?></td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;">
                                            <button onclick="editStaff(<?php echo $staff['id']; ?>, '<?php echo htmlspecialchars($staff['first_name']); ?>', '<?php echo htmlspecialchars($staff['last_name']); ?>', '<?php echo htmlspecialchars($staff['phone']); ?>', '<?php echo $staff['role']; ?>')" 
                                                    class="btn" style="font-size: 0.8rem; padding: 0.25rem 0.5rem; margin-right: 0.25rem;">Edit</button>
                                            
                                            <button onclick="resetPassword(<?php echo $staff['id']; ?>)" 
                                                    class="btn" style="background-color: #f39c12; font-size: 0.8rem; padding: 0.25rem 0.5rem; margin-right: 0.25rem;">Reset Password</button>
                                            
                                            <?php if (!$staff['is_current_user']): ?>
                                                <form method="POST" style="display: inline;" 
                                                      onsubmit="return confirm('Are you sure you want to delete this staff member?');">
                                                    <input type="hidden" name="staff_id" value="<?php echo $staff['id']; ?>">
                                                    <button type="submit" name="delete_staff" class="btn" 
                                                            style="background-color: #e74c3c; font-size: 0.8rem; padding: 0.25rem 0.5rem;">Delete</button>
                                                </form>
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

<!-- Edit Staff Modal -->
<div id="editModal" class="modal" onclick="closeEditModal()">
    <div class="modal-content" onclick="event.stopPropagation()">
        <span class="close" onclick="closeEditModal()">&times;</span>
        <h3>Edit Staff Member</h3>
        <form method="POST" id="editForm">
            <input type="hidden" name="staff_id" id="edit_staff_id">
            
            <div class="form-group">
                <label for="edit_first_name">First Name *</label>
                <input type="text" name="first_name" id="edit_first_name" class="form-control" required>
            </div>
            
            <div class="form-group">
                <label for="edit_last_name">Last Name *</label>
                <input type="text" name="last_name" id="edit_last_name" class="form-control" required>
            </div>
            
            <div class="form-group">
                <label for="edit_phone">Phone</label>
                <input type="tel" name="phone" id="edit_phone" class="form-control">
            </div>
            
            <div class="form-group">
                <label for="edit_role">Role *</label>
                <select name="role" id="edit_role" class="form-control" required>
                    <option value="receptionist">Receptionist</option>
                    <option value="admin">Administrator</option>
                </select>
            </div>
            
            <button type="submit" name="update_staff" class="btn">Update Staff Member</button>
        </form>
    </div>
</div>

<!-- Reset Password Modal -->
<div id="passwordModal" class="modal" onclick="closePasswordModal()">
    <div class="modal-content" onclick="event.stopPropagation()">
        <span class="close" onclick="closePasswordModal()">&times;</span>
        <h3>Reset Password</h3>
        <form method="POST" id="passwordForm">
            <input type="hidden" name="staff_id" id="password_staff_id">
            
            <div class="form-group">
                <label for="new_password">New Password *</label>
                <input type="password" name="new_password" id="new_password" class="form-control" required minlength="6">
                <small style="color: #6c757d;">Password must be at least 6 characters long</small>
            </div>
            
            <button type="submit" name="reset_password" class="btn">Reset Password</button>
        </form>
    </div>
</div>

<style>
.role-badge {
    padding: 0.25rem 0.5rem;
    border-radius: 4px;
    font-size: 0.8rem;
    font-weight: bold;
}

.role-admin {
    background-color: #d4edda;
    color: #155724;
}

.role-receptionist {
    background-color: #cce5ff;
    color: #004085;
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
</style>

<script>
function editStaff(id, firstName, lastName, phone, role) {
    document.getElementById('edit_staff_id').value = id;
    document.getElementById('edit_first_name').value = firstName;
    document.getElementById('edit_last_name').value = lastName;
    document.getElementById('edit_phone').value = phone || '';
    document.getElementById('edit_role').value = role;
    
    document.getElementById('editModal').style.display = 'block';
}

function closeEditModal() {
    document.getElementById('editModal').style.display = 'none';
}

function resetPassword(id) {
    document.getElementById('password_staff_id').value = id;
    document.getElementById('new_password').value = '';
    
    document.getElementById('passwordModal').style.display = 'block';
}

function closePasswordModal() {
    document.getElementById('passwordModal').style.display = 'none';
}
</script>

<?php
$content = ob_get_clean();
include '../includes/layout.php';
?>
