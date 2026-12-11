<?php
require_once __DIR__ . '/public-init.php';   // session + $db + $adminUrl + helpers (csrf_ok, flash_set, ...)

// Already signed in (member OR admin)? Go to the public home page.
if (!empty($_SESSION['admin_id']) || !empty($_SESSION['user_id'])) { header('Location: home.php'); exit; }

// Where to send MEMBERS after login (whitelist — never trust a raw ?next=)
$allowedNext = ['home.php','recipes.php','all-recipes.php','about.php','contacts.php','newsletter.php','profile.php', 'submit-recipe.php'];
$nextGiven = isset($_POST['next']) || isset($_GET['next']);
$next = $_POST['next'] ?? $_GET['next'] ?? 'home.php';
if (!in_array($next, $allowedNext, true)) { $next = 'home.php'; $nextGiven = false; }

$error = '';
$email = '';

/** Check a password against a stored hash. Old plain-text passwords still work once, then are upgraded to a hash. */
function pw_ok(string $plain, string $stored, bool &$needsUpgrade): bool {
    $needsUpgrade = false;
    if (password_get_info($stored)['algo'] !== null) { return password_verify($plain, $stored); }
    if ($stored !== '' && hash_equals($stored, $plain)) { $needsUpgrade = true; return true; }   // legacy plain-text
    return false;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = strtolower(trim((string)($_POST['email'] ?? '')));
    $password = (string)($_POST['password'] ?? '');

    if (($_SESSION['login_lock_until'] ?? 0) > time()) {
        $error = 'Too many failed attempts. Please wait a minute and try again.';
    } elseif (!csrf_ok()) {
        $error = 'Your session expired. Please try again.';
    } elseif ($email === '' || $password === '') {
        $error = 'Please enter your email and password.';
    } elseif (!$db) {
        $error = 'We could not reach the database. Please try again shortly.';
    } else {
        try {
            // Look in BOTH tables: members (users) and admins
            $st = $db->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
            $st->execute([$email]);
            $member = $st->fetch(PDO::FETCH_ASSOC) ?: null;

            $st = $db->prepare('SELECT * FROM admins WHERE email = ? LIMIT 1');
            $st->execute([$email]);
            $admin = $st->fetch(PDO::FETCH_ASSOC) ?: null;

            $who = null; $upgrade = false;
            if ($member && pw_ok($password, (string)$member['password'], $upgrade))      { $who = 'member'; }
            elseif ($admin && pw_ok($password, (string)$admin['password'], $upgrade))    { $who = 'admin'; }
            elseif (!$member && !$admin) { password_hash($password, PASSWORD_DEFAULT); }   // same timing for unknown emails

            if (!$who) {
                $_SESSION['login_fails'] = ($_SESSION['login_fails'] ?? 0) + 1;
                if ($_SESSION['login_fails'] >= 5) { $_SESSION['login_lock_until'] = time() + 60; $_SESSION['login_fails'] = 0; }
                $error = 'Incorrect email or password.';
            } elseif ($who === 'member' && (int)$member['is_active'] !== 1) {
                $error = 'This account has been suspended. Please contact us if you think this is a mistake.';
            } else {
                session_regenerate_id(true);
                unset($_SESSION['login_fails'], $_SESSION['login_lock_until']);

                if ($who === 'admin') {
                    // Same session keys the admin panel (admin/includes/auth.php) uses
                    $_SESSION['admin_id']    = (int)$admin['admin_id'];
                    $_SESSION['admin_name']  = $admin['full_name'];
                    $_SESSION['admin_role']  = $admin['role'];
                    $_SESSION['admin_email'] = $admin['email'];
                    $_SESSION['username']    = $admin['full_name'];     // shown in the public header
                    $_SESSION['user_role']   = $admin['role'];
                    if ($upgrade || password_needs_rehash($admin['password'], PASSWORD_DEFAULT)) {
                        $db->prepare('UPDATE admins SET password = ? WHERE admin_id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $admin['admin_id']]);
                    }
                    $row = $admin; $dest = $next;      // admins land on the public site too (admin panel link is in the header)
                } else {
                    $_SESSION['user_id']   = (int)$member['user_id'];
                    $_SESSION['username']  = $member['full_name'];     // read by header.php
                    $_SESSION['user_role'] = $member['role'];
                    if ($upgrade || password_needs_rehash($member['password'], PASSWORD_DEFAULT)) {
                        $db->prepare('UPDATE users SET password = ? WHERE user_id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $member['user_id']]);
                    }
                    $row = $member; $dest = $next;
                }

                if (!empty($_POST['remember'])) {                // keep the session cookie for 30 days
                    setcookie(session_name(), session_id(), [
                        'expires' => time() + 60 * 60 * 24 * 30, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax',
                    ]);
                }
                flash_set('success', 'Welcome back, ' . explode(' ', trim($row['full_name']))[0] . '!');
                header('Location: ' . $dest);
                exit;
            }
        } catch (Throwable $e) {
            error_log('login.php: ' . $e->getMessage());
            $error = 'Something went wrong. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="../../Project Assets/favicon-thread.svg" type="image/x-icon">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <!-- <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script> -->
    <link rel="stylesheet" href="./src/output.css">
    <title>Log In - The Saffron Thread</title>
    <style>
        body { font-family: 'DM Sans', sans-serif; }
        h1, h2, .font-display { font-family: 'Playfair Display', serif; }
    </style>
</head>
<body class="bg-[#F5EDE8] text-[#3d2518] min-h-screen">

    <div class="min-h-screen flex flex-col lg:flex-row">

        <!-- LEFT: Brand / image panel (hidden on small screens) -->
        <div class="hidden lg:flex lg:w-1/2 relative bg-[#5C3D2E] overflow-hidden">
            <img src="../../Project Assets/slideshow/And just like that you have made the best smoky….jpg" alt=""
                 class="absolute inset-0 w-full h-full object-cover opacity-30">
            <div class="relative z-10 flex flex-col justify-between p-12 w-full">
                <a href="home.php" class="inline-flex items-center gap-3">
                    <div class="w-11 h-11 rounded-xl bg-[#F4C430] flex items-center justify-center">
                        <img src="../../Project Assets/favicon-thread.svg" alt="" class="w-6 h-6">
                    </div>
                    <div>
                        <div class="font-display text-lg font-bold text-[#F4C430]">Saffron Thread</div>
                        <div class="text-xs text-[#F5EDE8]/60">Recipes &amp; stories</div>
                    </div>
                </a>

                <div>
                    <h2 class="font-display text-3xl font-bold text-white leading-snug mb-4">
                        Welcome back to the kitchen.
                    </h2>
                    <p class="text-[#F5EDE8]/75 max-w-sm">
                        Pick up right where you left off — your saved recipes, your collections, your notes.
                    </p>
                </div>

                <p class="text-xs text-[#F5EDE8]/50">&copy; <?= date('Y') ?> The Saffron Thread. All rights reserved.</p>
            </div>
        </div>

        <!-- RIGHT: Form panel -->
        <div class="flex-1 flex items-center justify-center p-6 sm:p-10">
            <div class="w-full max-w-md">

                <!-- Mobile-only logo -->
                <a href="home.php" class="lg:hidden flex items-center gap-3 mb-10 justify-center">
                    <div class="w-10 h-10 rounded-xl bg-[#F4C430] flex items-center justify-center">
                        <img src="../../Project Assets/favicon-thread.svg" alt="" class="w-5 h-5">
                    </div>
                    <span class="font-display text-lg font-bold text-[#3d2518]">Saffron Thread</span>
                </a>

                <h1 class="font-display text-3xl font-bold text-[#3d2518] mb-2">Log in</h1>
                <p class="text-[#7a6258] mb-8">Good to see you again. Let's get cooking.</p>

                <?php if ($error !== ''): ?>
                  <div class="flex items-start gap-2 bg-red-50 border border-red-200 text-red-600 text-sm rounded-xl px-4 py-3 mb-6">
                    <i class="bi bi-exclamation-circle mt-0.5"></i>
                    <span><?= e($error) ?></span>
                  </div>
                <?php endif; ?>

                <form action="login.php" method="POST" class="space-y-5">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="next" value="<?= e($next) ?>">

                    <div>
                        <label for="email" class="block text-sm font-semibold text-[#3d2518] mb-1.5">Email Address</label>
                        <div class="relative">
                            <i class="bi bi-envelope absolute left-4 top-1/2 -translate-y-1/2 text-[#b09a8e]"></i>
                            <input type="email" name="email" id="email" required value="<?= e($email) ?>" placeholder="you@example.com"
                                   class="w-full pl-11 pr-4 py-3 rounded-xl border border-[#ecddd5] bg-[#F5EDE8] text-[#3d2518] placeholder-[#b09a8e] outline-none focus:border-[#F4C430] focus:ring-2 focus:ring-[#F4C430]/30 focus:bg-white transition-all">
                        </div>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <label for="password" class="block text-sm font-semibold text-[#3d2518]">Password</label>
                            <a href="forgot-password.php" class="text-xs font-semibold text-[#5C3D2E] hover:text-[#F4C430]">Forgot password?</a>
                        </div>
                        <div class="relative">
                            <i class="bi bi-lock absolute left-4 top-1/2 -translate-y-1/2 text-[#b09a8e]"></i>
                            <input type="password" name="password" id="password" required placeholder="••••••••"
                                   class="w-full pl-11 pr-11 py-3 rounded-xl border border-[#ecddd5] bg-[#F5EDE8] text-[#3d2518] placeholder-[#b09a8e] outline-none focus:border-[#F4C430] focus:ring-2 focus:ring-[#F4C430]/30 focus:bg-white transition-all">
                            <button type="button" onclick="togglePw('password', this)"
                                    class="absolute right-4 top-1/2 -translate-y-1/2 text-[#b09a8e] hover:text-[#5C3D2E]">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>

                    <label class="flex items-center gap-2 text-sm text-[#7a6258] cursor-pointer">
                        <input type="checkbox" name="remember" class="w-4 h-4 rounded accent-[#F4C430]">
                        Remember me
                    </label>

                    <button type="submit"
                            class="w-full py-3.5 rounded-xl bg-[#5C3D2E] text-[#F4C430] font-semibold hover:bg-[#7a5240] hover:-translate-y-0.5 transition-all shadow-lg">
                        Log In
                    </button>
                </form>

                <p class="text-center text-sm text-[#7a6258] mt-8">
                    Don't have an account?
                    <a href="signup.php" class="font-semibold text-[#5C3D2E] hover:text-[#F4C430]">Sign up for free</a>
                </p>
            </div>
        </div>
    </div>

    <script>
        function togglePw(id, btn) {
            const input = document.getElementById(id);
            const show  = input.type === 'password';
            input.type  = show ? 'text' : 'password';
            btn.querySelector('i').className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
        }
    </script>
</body>
</html>