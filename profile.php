<?php
require_once 'config/database.php';

// Check if user is logged in
if (!isLoggedIn()) {
    $_SESSION['message'] = 'Please login to view your profile';
    $_SESSION['message_type'] = 'info';
    redirect('login.php?redirect=profile.php');
}

$error = '';
$success = '';

// Handle profile update
if ($_POST) {
    $first_name = sanitize($_POST['first_name']);
    $last_name = sanitize($_POST['last_name']);
    $email = sanitize($_POST['email']);
    $phone = sanitize($_POST['phone']);
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Validation
    if (empty($first_name) || empty($last_name) || empty($email)) {
        $error = 'First name, last name, and email are required';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Invalid email format';
    } else {
        try {
            // Check if email is already taken by another user
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $stmt->execute([$email, $_SESSION['user_id']]);
            
            if ($stmt->rowCount() > 0) {
                $error = 'Email address is already in use by another account';
            } else {
                // Update basic info
                $update_fields = [];
                $update_params = [];
                
                if ($new_password) {
                    if (strlen($new_password) < 6) {
                        $error = 'New password must be at least 6 characters long';
                    } elseif ($new_password !== $confirm_password) {
                        $error = 'New passwords do not match';
                    } else {
                        // Verify current password
                        $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
                        $stmt->execute([$_SESSION['user_id']]);
                        $user = $stmt->fetch();
                        
                        if (!password_verify($current_password, $user['password'])) {
                            $error = 'Current password is incorrect';
                        } else {
                            $update_fields[] = 'password = ?';
                            $update_params[] = password_hash($new_password, PASSWORD_DEFAULT);
                        }
                    }
                }
                
                if (!$error) {
                    $update_fields[] = 'first_name = ?';
                    $update_fields[] = 'last_name = ?';
                    $update_fields[] = 'email = ?';
                    $update_fields[] = 'phone = ?';
                    
                    $update_params[] = $first_name;
                    $update_params[] = $last_name;
                    $update_params[] = $email;
                    $update_params[] = $phone;
                    $update_params[] = $_SESSION['user_id'];
                    
                    $sql = "UPDATE users SET " . implode(', ', $update_fields) . " WHERE id = ?";
                    $stmt = $pdo->prepare($sql);
                    
                    if ($stmt->execute($update_params)) {
                        // Update session data
                        $_SESSION['user_name'] = $first_name . ' ' . $last_name;
                        $_SESSION['user_email'] = $email;
                        
                        $success = 'Profile updated successfully';
                    } else {
                        $error = 'Failed to update profile';
                    }
                }
            }
        } catch (PDOException $e) {
            $error = 'Database error occurred';
        }
    }
}

// Get current user data
try {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
} catch (PDOException $e) {
    $error = 'Unable to load profile data';
    $user = [];
}

$page_title = 'My Profile';
ob_start();
?>

<section class="section">
    <div class="container">
        <h1 class="section-title">My Profile</h1>
        
        <div class="form-container" style="max-width: 600px;">
            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
            <?php endif; ?>
            
            <?php if ($user): ?>
                <form method="POST" data-validate>
                    <h3 style="margin-bottom: 1.5rem; color: #2c3e50;">Personal Information</h3>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="first_name">First Name *</label>
                            <input type="text" id="first_name" name="first_name" class="form-control" 
                                   value="<?php echo htmlspecialchars($user['first_name']); ?>" required>
                        </div>
                        <div class="form-group">
                            <label for="last_name">Last Name *</label>
                            <input type="text" id="last_name" name="last_name" class="form-control" 
                                   value="<?php echo htmlspecialchars($user['last_name']); ?>" required>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="email">Email Address *</label>
                        <input type="email" id="email" name="email" class="form-control" 
                               value="<?php echo htmlspecialchars($user['email']); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="phone">Phone Number</label>
                        <input type="tel" id="phone" name="phone" class="form-control" 
                               value="<?php echo htmlspecialchars($user['phone']); ?>" 
                               placeholder="e.g., +1234567890">
                    </div>
                    
                    <hr style="margin: 2rem 0;">
                    
                    <h3 style="margin-bottom: 1.5rem; color: #2c3e50;">Change Password</h3>
                    <p style="color: #666; margin-bottom: 1rem;">Leave blank if you don't want to change your password</p>
                    
                    <div class="form-group">
                        <label for="current_password">Current Password</label>
                        <input type="password" id="current_password" name="current_password" class="form-control">
                        <small style="color: #666;">Required only if changing password</small>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="new_password">New Password</label>
                            <input type="password" id="new_password" name="new_password" class="form-control">
                            <small style="color: #666;">Minimum 6 characters</small>
                        </div>
                        <div class="form-group">
                            <label for="confirm_password">Confirm New Password</label>
                            <input type="password" id="confirm_password" name="confirm_password" class="form-control">
                        </div>
                    </div>
                    
                    <button type="submit" class="btn" style="width: 100%; margin-top: 1rem;">
                        Update Profile
                    </button>
                </form>
                
                <div class="text-center mt-2">
                    <p><strong>Member since:</strong> <?php echo formatDate($user['created_at']); ?></p>
                </div>
            <?php endif; ?>
        </div>
        
        <div class="text-center mt-2">
            <a href="my-bookings.php" class="btn btn-secondary">View My Bookings</a>
            <a href="index.php" class="btn btn-secondary">Back to Home</a>
        </div>
    </div>
</section>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const newPasswordInput = document.getElementById('new_password');
    const currentPasswordInput = document.getElementById('current_password');
    
    // Require current password if new password is entered
    newPasswordInput.addEventListener('input', function() {
        if (this.value.length > 0) {
            currentPasswordInput.setAttribute('required', '');
        } else {
            currentPasswordInput.removeAttribute('required');
        }
    });
});
</script>

<?php
$content = ob_get_clean();
include 'includes/layout.php';
?>
