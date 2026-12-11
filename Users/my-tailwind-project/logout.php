<?php
require_once __DIR__ . '/public-init.php';

// Clear only the signed-in user's data, then destroy the session completely
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();

// Start a fresh session just to carry the goodbye message
session_start();
flash_set('success', 'You have been logged out. See you in the kitchen soon!');
header('Location: home.php');
exit;