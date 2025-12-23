<?php
session_start();

// Destroy session and redirect
session_destroy();
session_start();
$_SESSION['message'] = 'You have been logged out successfully';
$_SESSION['message_type'] = 'info';

header('Location: index.php');
?>
