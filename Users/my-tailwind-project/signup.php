<?php
require_once __DIR__ . '/public-init.php';   // session + $db + helpers (csrf_ok, flash_set, ...)

if (!empty($_SESSION['user_id'])) { header('Location: home.php'); exit; }

$errors = [];
$old = ['full_name' => '', 'email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old['full_name'] = trim((string)($_POST['full_name'] ?? ''));
    $old['email']     = strtolower(trim((string)($_POST['email'] ?? '')));
    $password         = (string)($_POST['password'] ?? '');
    $confirm          = (string)($_POST['password_confirm'] ?? '');

    if (!csrf_ok()) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        if (mb_strlen($old['full_name']) < 2 || mb_strlen($old['full_name']) > 100) { $errors[] = 'Please enter your full name (2–100 characters).'; }
        if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || strlen($old['email']) > 190) { $errors[] = 'Please enter a valid email address.'; }
        if (strlen($password) < 8)                                   { $errors[] = 'Password must be at least 8 characters.'; }
        elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) { $errors[] = 'Password must include at least one letter and one number.'; }
        if ($password !== $confirm)                                  { $errors[] = 'The two passwords do not match.'; }
        if (empty($_POST['terms']))                                  { $errors[] = 'You must accept the Terms of Service and Privacy Policy.'; }

        if (!$errors) {
            if (!$db) {
                $errors[] = 'We could not reach the database. Please try again shortly.';
            } else {
                try {
                    $st = $db->prepare("SELECT 1 FROM users WHERE email = ? LIMIT 1");
                    $st->execute([$old['email']]);
                    if ($st->fetchColumn()) {
                        $errors[] = 'An account with that email already exists. Try logging in instead.';
                    } else {
                        // Public sign-ups are always "author" — never an admin role
                        $db->prepare("INSERT INTO users (full_name, email, password, role, is_active) VALUES (?, ?, ?, 'author', 1)")
                           ->execute([$old['full_name'], $old['email'], password_hash($password, PASSWORD_DEFAULT)]);
                        $newId = (int)$db->lastInsertId();

                        session_regenerate_id(true);             // log them straight in
                        $_SESSION['user_id']   = $newId;
                        $_SESSION['username']  = $old['full_name'];
                        $_SESSION['user_role'] = 'author';
                        flash_set('success', 'Welcome to The Saffron Thread, ' . explode(' ', $old['full_name'])[0] . '!');
                        header('Location: home.php');
                        exit;
                    }
                } catch (Throwable $e) {
                    $errors[] = ($e instanceof PDOException && $e->getCode() === '23000')
                        ? 'An account with that email already exists.'
                        : 'Something went wrong creating your account. Please try again.';
                }
            }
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
    <!-- <script src="https://cdn.jsdelivr.net/npm/@tail windcss/browser@4"></script> -->
    <link rel="stylesheet" href="./src/output.css">
    <title>Sign Up - The Saffron Thread</title>
    <style>
        body { font-family: 'DM Sans', sans-serif; }
        h1, h2, .font-display { font-family: 'Playfair Display', serif; }
    </style>
</head>
<body class="bg-[#F5EDE8] text-[#3d2518] min-h-screen">

    <div class="min-h-screen flex flex-col lg:flex-row">

        <!-- LEFT: Brand / image panel (hidden on small screens) -->
        <div class="hidden lg:flex lg:w-1/2 relative bg-[#5C3D2E] overflow-hidden">
            <img src="../../Project Assets/slideshow/Gâteau Marbré Chocolat-Vanille _ Recette Facile.jpg" alt=""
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
                        Weaving flavor into every meal.
                    </h2>
                    <p class="text-[#F5EDE8]/75 max-w-sm mb-6">
                        Create an account to save recipes, build your own collections, and share what you cook.
                    </p>
                    <ul class="space-y-3 text-sm text-[#F5EDE8]/85">
                        <li class="flex items-center gap-2"><i class="bi bi-check-circle-fill text-[#F4C430]"></i> Save your favorite recipes</li>
                        <li class="flex items-center gap-2"><i class="bi bi-check-circle-fill text-[#F4C430]"></i> Submit your own recipes</li>
                        <li class="flex items-center gap-2"><i class="bi bi-check-circle-fill text-[#F4C430]"></i> Get weekly cooking inspiration</li>
                    </ul>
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

                <h1 class="font-display text-3xl font-bold text-[#3d2518] mb-2">Create your account</h1>
                <p class="text-[#7a6258] mb-8">Join the table — it only takes a minute.</p>

                <?php if ($errors): ?>
                  <div class="flex items-start gap-2 bg-red-50 border border-red-200 text-red-600 text-sm rounded-xl px-4 py-3 mb-6">
                    <i class="bi bi-exclamation-circle mt-0.5"></i>
                    <ul class="space-y-1">
                      <?php foreach ($errors as $msg): ?><li><?= e($msg) ?></li><?php endforeach; ?>
                    </ul>
                  </div>
                <?php endif; ?>

                <form action="signup.php" method="POST" class="space-y-5">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">

                    <div>
                        <label for="full_name" class="block text-sm font-semibold text-[#3d2518] mb-1.5">Full Name</label>
                        <div class="relative">
                            <i class="bi bi-person absolute left-4 top-1/2 -translate-y-1/2 text-[#b09a8e]"></i>
                            <input type="text" name="full_name" id="full_name" required value="<?= e($old['full_name']) ?>" placeholder="e.g. Amara Smith"
                                   class="w-full pl-11 pr-4 py-3 rounded-xl border border-[#ecddd5] bg-[#F5EDE8] text-[#3d2518] placeholder-[#b09a8e] outline-none focus:border-[#F4C430] focus:ring-2 focus:ring-[#F4C430]/30 focus:bg-white transition-all">
                        </div>
                    </div>

                    <div>
                        <label for="email" class="block text-sm font-semibold text-[#3d2518] mb-1.5">Email Address</label>
                        <div class="relative">
                            <i class="bi bi-envelope absolute left-4 top-1/2 -translate-y-1/2 text-[#b09a8e]"></i>
                            <input type="email" name="email" id="email" required value="<?= e($old['email']) ?>" placeholder="you@example.com"
                                   class="w-full pl-11 pr-4 py-3 rounded-xl border border-[#ecddd5] bg-[#F5EDE8] text-[#3d2518] placeholder-[#b09a8e] outline-none focus:border-[#F4C430] focus:ring-2 focus:ring-[#F4C430]/30 focus:bg-white transition-all">
                        </div>
                    </div>

                    <div>
                        <label for="password" class="block text-sm font-semibold text-[#3d2518] mb-1.5">Password</label>
                        <div class="relative">
                            <i class="bi bi-lock absolute left-4 top-1/2 -translate-y-1/2 text-[#b09a8e]"></i>
                            <input type="password" name="password" id="password" required minlength="8" placeholder="At least 8 characters"
                                   class="w-full pl-11 pr-11 py-3 rounded-xl border border-[#ecddd5] bg-[#F5EDE8] text-[#3d2518] placeholder-[#b09a8e] outline-none focus:border-[#F4C430] focus:ring-2 focus:ring-[#F4C430]/30 focus:bg-white transition-all">
                            <button type="button" onclick="togglePw('password', this)"
                                    class="absolute right-4 top-1/2 -translate-y-1/2 text-[#b09a8e] hover:text-[#5C3D2E]">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div>
                        <label for="password_confirm" class="block text-sm font-semibold text-[#3d2518] mb-1.5">Confirm Password</label>
                        <div class="relative">
                            <i class="bi bi-lock-fill absolute left-4 top-1/2 -translate-y-1/2 text-[#b09a8e]"></i>
                            <input type="password" name="password_confirm" id="password_confirm" required minlength="8" placeholder="Re-enter your password"
                                   class="w-full pl-11 pr-4 py-3 rounded-xl border border-[#ecddd5] bg-[#F5EDE8] text-[#3d2518] placeholder-[#b09a8e] outline-none focus:border-[#F4C430] focus:ring-2 focus:ring-[#F4C430]/30 focus:bg-white transition-all">
                        </div>
                    </div>

                    <label class="flex items-start gap-2 text-sm text-[#7a6258] cursor-pointer">
                        <input type="checkbox" name="terms" required class="w-4 h-4 mt-0.5 rounded accent-[#F4C430]">
                        I agree to the <a href="terms.php" class="font-semibold text-[#5C3D2E] hover:text-[#F4C430]">Terms of Service</a> and <a href="privacy.php" class="font-semibold text-[#5C3D2E] hover:text-[#F4C430]">Privacy Policy</a>
                    </label>

                    <button type="submit"
                            class="w-full py-3.5 rounded-xl bg-[#5C3D2E] text-[#F4C430] font-semibold hover:bg-[#7a5240] hover:-translate-y-0.5 transition-all shadow-lg">
                        Create Account
                    </button>
                </form>

                <p class="text-center text-sm text-[#7a6258] mt-8">
                    Already have an account?
                    <a href="login.php" class="font-semibold text-[#5C3D2E] hover:text-[#F4C430]">Log in</a>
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