<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Determine the base path for assets and links
$base_path = '';
$current_dir = str_replace('\\', '/', dirname($_SERVER['PHP_SELF']));
if (strpos($current_dir, '/admin') !== false || strpos($current_dir, '/receptionist') !== false) {
    $base_path = '../';
}

// Always include database configuration if not already included
if (!isset($pdo)) {
    require_once $base_path . 'config/database.php';
}

function getPath($path) {
    global $base_path;
    return $base_path . $path;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($page_title) ? $page_title . ' - ' : ''; ?><?php echo SITE_NAME; ?></title>
    <link rel="stylesheet" href="<?php echo getPath('assets/css/style.css'); ?>">
    <link rel="icon" href="<?php echo getPath('assets/images/favicon.ico'); ?>" type="image/x-icon">
</head>
<body>    <header class="header">
        <nav class="nav-container">
            <a href="<?php echo getPath('index.php'); ?>" class="logo"><?php echo SITE_NAME; ?></a>
            
            <ul class="nav-menu">
                <li><a href="<?php echo getPath('index.php'); ?>">Home</a></li>
                <li><a href="<?php echo getPath('rooms.php'); ?>">Rooms</a></li>
                <li><a href="<?php echo getPath('booking.php'); ?>">Book Now</a></li>
                
                <?php if (isLoggedIn()): ?>
                    <?php if (isAdmin()): ?>
                        <li><a href="<?php echo getPath('admin/dashboard.php'); ?>">Admin</a></li>
                    <?php elseif (isReceptionist()): ?>
                        <li><a href="<?php echo getPath('receptionist/dashboard.php'); ?>">Reception</a></li>
                    <?php endif; ?>
                    <?php if (!isAdminOrReceptionist()): ?>
                        <li><a href="<?php echo getPath('my-bookings.php'); ?>">My Bookings</a></li>
                        <li><a href="<?php echo getPath('profile.php'); ?>">Profile</a></li>
                    <?php endif; ?>
                    <li><a href="<?php echo getPath('logout.php'); ?>">Logout</a></li>
                <?php else: ?>
                    <li><a href="<?php echo getPath('login.php'); ?>">Login</a></li>
                    <li><a href="<?php echo getPath('register.php'); ?>">Register</a></li>
                <?php endif; ?>
            </ul>
            
            <button id="mobile-menu-toggle" class="mobile-menu-toggle" style="display: none;">☰</button>
        </nav>
    </header>

    <main>
        <?php if (isset($_SESSION['message'])): ?>
            <div class="container">
                <div class="alert alert-<?php echo $_SESSION['message_type'] ?? 'info'; ?>">
                    <?php 
                    echo $_SESSION['message']; 
                    unset($_SESSION['message'], $_SESSION['message_type']);
                    ?>
                </div>
            </div>
        <?php endif; ?>
        
        <?php echo $content ?? ''; ?>
    </main>

    <footer class="footer">
        <div class="container">
            <p>&copy; <?php echo date('Y'); ?> <?php echo SITE_NAME; ?>. All rights reserved.</p>
        </div>
    </footer>

    <script src="<?php echo getPath('assets/js/main.js'); ?>"></script>
    <?php if (isset($extra_js)): ?>
        <?php echo $extra_js; ?>
    <?php endif; ?>
</body>
</html>
