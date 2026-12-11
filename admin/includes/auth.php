<?php
// Starts the session if the page hasn't already, so include order never matters.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function require_login(): void {
    if (empty($_SESSION['admin_id'])) {
        header('Location: login.php');
        exit;
    }
}

// Use on super-admin-only pages: require_role('super_admin');
function require_role(string $role): void {
    require_login();
    if (($_SESSION['admin_role'] ?? '') !== $role) {
        header('Location: dashboard.php');
        exit;
    }
}

// Including this file protects the page (same behaviour as before).
// login.php must NOT include it, or you'll get a redirect loop.
require_login();