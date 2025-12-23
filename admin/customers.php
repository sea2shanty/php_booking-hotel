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

// Handle customer actions
if ($_POST) {
    if (isset($_POST['add_customer'])) {
        // Add new customer
        $first_name = sanitize($_POST['first_name']);
        $last_name = sanitize($_POST['last_name']);
        $email = sanitize($_POST['email']);
        $phone = sanitize($_POST['phone']);
        $password = $_POST['password'];
        
        if (empty($first_name) || empty($last_name) || empty($email) || empty($password)) {
            $error = 'Please fill in all required fields';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address';
        } else {
            try {
                // Check if email already exists
                $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
                $stmt->execute([$email]);
                if ($stmt->fetch()) {
                    $error = 'Email address already exists';
                } else {
                    // Create customer
                    $password_hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("
                        INSERT INTO users (first_name, last_name, email, phone, password, role) 
                        VALUES (?, ?, ?, ?, ?, 'customer')
                    ");
                    
                    if ($stmt->execute([$first_name, $last_name, $email, $phone, $password_hash])) {
                        $success = 'Customer added successfully';
                    } else {
                        $error = 'Failed to add customer';
                    }
                }
            } catch (PDOException $e) {
                error_log("Add customer error: " . $e->getMessage());
                $error = 'Database error occurred';
            }
        }
    } elseif (isset($_POST['delete_customer'])) {
        // Delete customer (only if no reservations)
        $customer_id = (int)$_POST['customer_id'];
        
        try {
            // Check if customer has any reservations
            $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM reservations WHERE user_id = ?");
            $stmt->execute([$customer_id]);
            $reservation_count = $stmt->fetch()['count'];
            
            if ($reservation_count > 0) {
                $error = 'Cannot delete customer with existing reservations';
            } else {
                $stmt = $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'customer'");
                if ($stmt->execute([$customer_id])) {
                    $success = 'Customer deleted successfully';
                } else {
                    $error = 'Failed to delete customer';
                }
            }
        } catch (PDOException $e) {
            error_log("Delete customer error: " . $e->getMessage());
            $error = 'Database error occurred';
        }
    } elseif (isset($_POST['update_customer'])) {
        // Update customer details
        $customer_id = (int)$_POST['customer_id'];
        $first_name = sanitize($_POST['first_name']);
        $last_name = sanitize($_POST['last_name']);
        $phone = sanitize($_POST['phone']);
        
        try {
            $stmt = $pdo->prepare("
                UPDATE users 
                SET first_name = ?, last_name = ?, phone = ? 
                WHERE id = ? AND role = 'customer'
            ");
            
            if ($stmt->execute([$first_name, $last_name, $phone, $customer_id])) {
                $success = 'Customer updated successfully';
            } else {
                $error = 'Failed to update customer';
            }
        } catch (PDOException $e) {
            error_log("Update customer error: " . $e->getMessage());
            $error = 'Database error occurred';
        }
    }
}

// Get search and filter parameters
$search = $_GET['search'] ?? '';
$sort = $_GET['sort'] ?? 'created_at';
$order = $_GET['order'] ?? 'DESC';

// Build query
$where_clause = "WHERE role = 'customer'";
$params = [];

if (!empty($search)) {
    $where_clause .= " AND (first_name LIKE ? OR last_name LIKE ? OR email LIKE ?)";
    $search_param = "%$search%";
    $params = [$search_param, $search_param, $search_param];
}

try {
    // Get customers with reservation count
    $sql = "
        SELECT u.*, 
               COUNT(r.id) as total_reservations,
               COALESCE(SUM(CASE WHEN r.status = 'confirmed' THEN r.total_amount ELSE 0 END), 0) as total_spent,
               MAX(r.created_at) as last_reservation_date
        FROM users u
        LEFT JOIN reservations r ON u.id = r.user_id
        $where_clause
        GROUP BY u.id
        ORDER BY $sort $order
    ";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $customers = $stmt->fetchAll();
    
    // Get total customer count
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM users WHERE role = 'customer'");
    $total_customers = $stmt->fetch()['count'];
    
} catch (PDOException $e) {
    error_log("Get customers error: " . $e->getMessage());
    $customers = [];
    $error = 'Unable to load customers data';
}

$page_title = 'Manage Customers - Admin';
ob_start();
?>

<section class="section">
    <div class="container">
        <div class="d-flex justify-between align-center mb-2">
            <h1 class="section-title" style="margin: 0;">Manage Customers</h1>
            <a href="dashboard.php" class="btn btn-secondary">Back to Dashboard</a>
        </div>
        
        <?php if ($error): ?>
            <div class="alert alert-error"><?php echo $error; ?></div>
        <?php endif; ?>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>
        
        <!-- Add New Customer -->
        <div class="room-card mb-2">
            <div class="room-card-content">
                <h3 style="margin-bottom: 1rem;">Add New Customer</h3>
                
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
                        <label for="password">Password *</label>
                        <input type="password" name="password" id="password" class="form-control" required>
                    </div>
                    
                    <div>
                        <button type="submit" name="add_customer" class="btn">Add Customer</button>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Search and Filter -->
        <div class="room-card mb-2">
            <div class="room-card-content">
                <form method="GET" style="display: grid; grid-template-columns: 1fr auto auto; gap: 1rem; align-items: end;">
                    <div class="form-group" style="margin: 0;">
                        <label for="search">Search Customers</label>
                        <input type="text" name="search" id="search" class="form-control" 
                               placeholder="Name or email" value="<?php echo htmlspecialchars($search); ?>">
                    </div>
                    
                    <button type="submit" class="btn">Search</button>
                    <a href="customers.php" class="btn btn-secondary">Clear</a>
                </form>
            </div>
        </div>
        
        <!-- Customers List -->
        <div class="room-card">
            <div class="room-card-content">
                <h3 style="margin-bottom: 1rem;">
                    All Customers (<?php echo count($customers); ?> found, <?php echo $total_customers; ?> total)
                </h3>
                
                <?php if (empty($customers)): ?>
                    <p style="text-align: center; color: #6c757d; padding: 2rem;">No customers found.</p>
                <?php else: ?>
                    <div style="overflow-x: auto;">
                        <table style="width: 100%; border-collapse: collapse;">
                            <thead>
                                <tr style="background-color: #f8f9fa;">
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">
                                        <a href="?search=<?php echo urlencode($search); ?>&sort=id&order=<?php echo $sort === 'id' && $order === 'ASC' ? 'DESC' : 'ASC'; ?>" 
                                           style="color: inherit; text-decoration: none;">
                                            ID <?php echo $sort === 'id' ? ($order === 'ASC' ? '↑' : '↓') : ''; ?>
                                        </a>
                                    </th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">
                                        <a href="?search=<?php echo urlencode($search); ?>&sort=first_name&order=<?php echo $sort === 'first_name' && $order === 'ASC' ? 'DESC' : 'ASC'; ?>" 
                                           style="color: inherit; text-decoration: none;">
                                            Name <?php echo $sort === 'first_name' ? ($order === 'ASC' ? '↑' : '↓') : ''; ?>
                                        </a>
                                    </th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Email</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Phone</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Reservations</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Total Spent</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Last Booking</th>
                                    <th style="padding: 0.75rem; text-align: left; border-bottom: 2px solid #dee2e6;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($customers as $customer): ?>
                                    <tr>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;">#<?php echo $customer['id']; ?></td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;">
                                            <?php echo htmlspecialchars($customer['first_name'] . ' ' . $customer['last_name']); ?>
                                        </td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;"><?php echo htmlspecialchars($customer['email']); ?></td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;"><?php echo htmlspecialchars($customer['phone'] ?: 'N/A'); ?></td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;"><?php echo $customer['total_reservations']; ?></td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;"><?php echo formatCurrency($customer['total_spent']); ?></td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;">
                                            <?php echo $customer['last_reservation_date'] ? formatDate($customer['last_reservation_date']) : 'Never'; ?>
                                        </td>
                                        <td style="padding: 0.75rem; border-bottom: 1px solid #dee2e6;">
                                            <button onclick="editCustomer(<?php echo $customer['id']; ?>, '<?php echo htmlspecialchars($customer['first_name']); ?>', '<?php echo htmlspecialchars($customer['last_name']); ?>', '<?php echo htmlspecialchars($customer['phone']); ?>')" 
                                                    class="btn" style="font-size: 0.8rem; padding: 0.25rem 0.5rem; margin-right: 0.25rem;">Edit</button>
                                            
                                            <?php if ($customer['total_reservations'] == 0): ?>
                                                <form method="POST" style="display: inline;" 
                                                      onsubmit="return confirm('Are you sure you want to delete this customer?');">
                                                    <input type="hidden" name="customer_id" value="<?php echo $customer['id']; ?>">
                                                    <button type="submit" name="delete_customer" class="btn" 
                                                            style="background-color: #e74c3c; font-size: 0.8rem; padding: 0.25rem 0.5rem;">Delete</button>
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

<!-- Edit Customer Modal -->
<div id="editModal" class="modal" onclick="closeEditModal()">
    <div class="modal-content" onclick="event.stopPropagation()">
        <span class="close" onclick="closeEditModal()">&times;</span>
        <h3>Edit Customer</h3>
        <form method="POST" id="editForm">
            <input type="hidden" name="customer_id" id="edit_customer_id">
            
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
            
            <button type="submit" name="update_customer" class="btn">Update Customer</button>
        </form>
    </div>
</div>

<style>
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
function editCustomer(id, firstName, lastName, phone) {
    document.getElementById('edit_customer_id').value = id;
    document.getElementById('edit_first_name').value = firstName;
    document.getElementById('edit_last_name').value = lastName;
    document.getElementById('edit_phone').value = phone || '';
    
    document.getElementById('editModal').style.display = 'block';
}

function closeEditModal() {
    document.getElementById('editModal').style.display = 'none';
}
</script>

<?php
$content = ob_get_clean();
include '../includes/layout.php';
?>
