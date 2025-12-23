<?php

require 'config/database.php';

// Redirect if already logged in
if (isLoggedIn()) {
    header('Location: index.php');
}
$SITE_NAME = "Grand Hodel";

$error = '';

if ($_POST) {
    $email = sanitize($_POST['email']);
    $password = $_POST['password'];
    
    if (empty($email) || empty($password)) {
        $error = 'Please enter both email and password';
    } else {
        try {
            $stmt = $pdo->prepare("SELECT id, first_name, last_name, email, password, role FROM users WHERE email = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch();
            
            if ($user && password_verify($password, $user['password'])) {
                // Login successful
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['user_name'] = $user['first_name'] . ' ' . $user['last_name'];
                $_SESSION['user_email'] = $user['email'];
                $_SESSION['user_role'] = $user['role'];
                
                $_SESSION['message'] = 'Welcome back, ' . $user['first_name'] . '!';
                $_SESSION['message_type'] = 'success';
                
                // Redirect to intended page or dashboard
                $redirect_url = $_GET['redirect'] ?? 'index.php';
                if ($user['role'] === 'admin') {
                    $redirect_url = 'admin/dashboard.php';
                } elseif ($user['role'] === 'receptionist') {
                    $redirect_url = 'receptionist/dashboard.php';
                }
                redirect($redirect_url);
            } else {
                $error = 'Invalid email or password';
            }
        } catch (PDOException $e) {
            $error = 'Login failed. Please try again.';
        }
    }
}

$page_title = 'Login';
ob_start();
?>

<section class="section">
    <div class="container">
        <div class="form-container">
            <h2 class="text-center mb-2">Welcome Back</h2>
            <p class="text-center mb-2">Sign in to your <?php echo $SITE_NAME; ?> account</p>
            
            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo $error; ?></div>
            <?php endif; ?>
            
            <form method="POST" data-validate>
                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" class="form-control" 
                           value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required>
                </div>
                
                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" class="form-control" required>
                </div>
                
                <button type="submit" class="btn" style="width: 100%; margin-top: 1rem;">Sign In</button>
            </form>
            
            <div class="text-center mt-2">
                <p>Don't have an account? <a href="register.php" style="color: #3498db;">Create one here</a></p>
            </div>
        </div>
    </div>
</section>

<?php
$content = ob_get_clean();
include 'includes/layout.php';
?>
