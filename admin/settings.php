<?php
  if (session_status() === PHP_SESSION_NONE) { session_start(); }
  require_once './includes/db.php';
  require_once './includes/auth.php';   // redirects to login.php if not signed in

  if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
  }

  function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

  function flash_redirect(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    header('Location: settings.php');
    exit;
  }

  $adminId = (int)$_SESSION['admin_id'];
  $isSuper = ($_SESSION['admin_role'] ?? '') === 'super_admin';
  $errors  = ['profile' => [], 'password' => [], 'site' => []];

  $flash = $_SESSION['flash'] ?? null;
  unset($_SESSION['flash']);

  // ── Current admin ──
  $stmt = $db->prepare("SELECT full_name, email FROM admins WHERE admin_id = ?");
  $stmt->execute([$adminId]);
  $me = $stmt->fetch();
  if (!$me) {                       // account was deleted while signed in
    session_destroy();
    header('Location: login.php');
    exit;
  }

  // ── Site settings (super admin only) ──
  $siteDefaults = [
    'site_name'        => 'The Saffron Thread',
    'tagline'          => 'Weaving flavor into every meal',
    'contact_email'    => '',
    'require_approval' => '1',
    'recipes_per_page' => '12',
  ];
  $site = $siteDefaults;
  $siteTableOk = true;
  if ($isSuper) {
    try {
      foreach ($db->query("SELECT setting_key, setting_value FROM site_settings") as $row) {
        if (array_key_exists($row['setting_key'], $siteDefaults)) {
          $site[$row['setting_key']] = (string)$row['setting_value'];
        }
      }
    } catch (PDOException $ex) {
      $siteTableOk = false;         // table not created yet: page still works, shows a notice
    }
  }

  // ── Handle form posts ──
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
      http_response_code(403);
      die('Invalid request. Please go back, refresh the page and try again.');
    }

    $action = $_POST['action'] ?? '';

    // 1) PROFILE
    if ($action === 'profile') {
      $name  = trim($_POST['full_name'] ?? '');
      $email = trim($_POST['email'] ?? '');
      $me['full_name'] = $name;
      $me['email']     = $email;

      if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
        $errors['profile'][] = 'Name must be between 2 and 100 characters.';
      }
      if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
        $errors['profile'][] = 'Please enter a valid email address.';
      } else {
        $chk = $db->prepare("SELECT admin_id FROM admins WHERE email = ? AND admin_id <> ?");
        $chk->execute([$email, $adminId]);
        if ($chk->fetch()) {
          $errors['profile'][] = 'That email address is already used by another admin.';
        }
      }

      if (!$errors['profile']) {
        $up = $db->prepare("UPDATE admins SET full_name = ?, email = ? WHERE admin_id = ?");
        $up->execute([$name, $email, $adminId]);
        $_SESSION['admin_name'] = $name;
        flash_redirect('success', 'Your profile has been updated.');
      }
    }

    // 2) PASSWORD
    if ($action === 'password') {
      $current = $_POST['current_password'] ?? '';
      $new     = $_POST['new_password'] ?? '';
      $confirm = $_POST['confirm_password'] ?? '';

      $pw = $db->prepare("SELECT password FROM admins WHERE admin_id = ?");
      $pw->execute([$adminId]);
      $hash = $pw->fetchColumn();

      if (!$hash || !password_verify($current, $hash)) {
        $errors['password'][] = 'Your current password is incorrect.';
      }
      if (strlen($new) < 8) {
        $errors['password'][] = 'New password must be at least 8 characters.';
      } elseif (strlen($new) > 72) {
        $errors['password'][] = 'New password must be 72 characters or fewer.';
      } elseif ($new !== $confirm) {
        $errors['password'][] = 'New password and confirmation do not match.';
      } elseif ($new === $current) {
        $errors['password'][] = 'New password must be different from your current one.';
      }

      if (!$errors['password']) {
        $up = $db->prepare("UPDATE admins SET password = ? WHERE admin_id = ?");
        $up->execute([password_hash($new, PASSWORD_DEFAULT), $adminId]);
        session_regenerate_id(true);
        flash_redirect('success', 'Your password has been changed.');
      }
    }

    // 3) SITE SETTINGS (super admin only)
    if ($action === 'site') {
      if (!$isSuper) {
        http_response_code(403);
        die('Only a Super Administrator can change site settings.');
      }

      $in = [
        'site_name'        => trim($_POST['site_name'] ?? ''),
        'tagline'          => trim($_POST['tagline'] ?? ''),
        'contact_email'    => trim($_POST['contact_email'] ?? ''),
        'require_approval' => isset($_POST['require_approval']) ? '1' : '0',
        'recipes_per_page' => trim($_POST['recipes_per_page'] ?? ''),
      ];
      $site = array_merge($site, $in);

      if (mb_strlen($in['site_name']) < 2 || mb_strlen($in['site_name']) > 80) {
        $errors['site'][] = 'Site name must be between 2 and 80 characters.';
      }
      if (mb_strlen($in['tagline']) > 160) {
        $errors['site'][] = 'Tagline must be 160 characters or fewer.';
      }
      if ($in['contact_email'] !== '' && !filter_var($in['contact_email'], FILTER_VALIDATE_EMAIL)) {
        $errors['site'][] = 'Contact email is not a valid email address.';
      }
      if (!ctype_digit($in['recipes_per_page']) || (int)$in['recipes_per_page'] < 6 || (int)$in['recipes_per_page'] > 48) {
        $errors['site'][] = 'Recipes per page must be a number between 6 and 48.';
      }

      if (!$errors['site']) {
        try {
          $db->beginTransaction();
          $up = $db->prepare(
            "INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
          );
          foreach ($in as $k => $v) { $up->execute([$k, $v]); }
          $db->commit();
          flash_redirect('success', 'Site settings saved.');
        } catch (PDOException $ex) {
          if ($db->inTransaction()) { $db->rollBack(); }
          error_log('Settings save failed: ' . $ex->getMessage());
          $errors['site'][] = 'Could not save site settings. Make sure the site_settings table exists (run sql/site_settings.sql).';
        }
      }
    }
  }

  $roleLabel = ($_SESSION['admin_role'] ?? '') === 'super_admin'
    ? 'Super Administrator'
    : ucwords(str_replace('_', ' ', $_SESSION['admin_role'] ?? 'admin'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Admin Panel - Settings</title>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link rel="shortcut icon" href="../Project Assets/favicon-thread.svg" type="image/x-icon">
  <link rel="stylesheet" href="./Assets/css/all.css">
  <link rel="stylesheet" href="./Assets/css/settings.css">
  <style>
    /* Settings page: builds on all.css (layout, topbar, card, btn) + sidebar.css */
    :root{--green:#22c55e;--green-dim:rgba(34,197,94,0.1);--red:#ef4444;--red-dim:rgba(239,68,68,0.1);--orange:#f97316;--orange-dim:rgba(249,115,22,0.1);}

    .layout{min-width:0;}
    .settings-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:1.25rem;align-items:start;margin-bottom:1.25rem;}
    .settings-grid > *, .settings-full{min-width:0;}
    .card-body{padding:1.4rem;}
    .card-title i{color:var(--gold);margin-right:0.4rem;}
    .role-pill{font-size:0.7rem;font-weight:600;background:var(--gold-dim);color:var(--bark);padding:3px 10px;border-radius:20px;}

    /* form */
    .form-group{margin-bottom:1.1rem;}
    .form-group label{display:block;font-size:0.8rem;font-weight:600;color:var(--bark-dark);margin-bottom:0.4rem;}
    .form-group input[type="text"],.form-group input[type="email"],.form-group input[type="password"],.form-group input[type="number"]{
      width:100%;padding:0.65rem 0.9rem;border:1.5px solid var(--cream-mid);border-radius:10px;background:var(--cream);
      font-family:'DM Sans',sans-serif;font-size:0.875rem;color:var(--bark-dark);outline:none;transition:border-color .2s,box-shadow .2s,background .2s;}
    .form-group input:focus{border-color:var(--gold);box-shadow:0 0 0 3px rgba(244,196,48,0.12);background:var(--white);}
    .form-group input:disabled{opacity:.55;cursor:not-allowed;}
    .input-hint{font-size:0.72rem;color:var(--text-muted);margin-top:0.35rem;}
    .form-row{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:1rem;}
    .pw-wrap{position:relative;}
    .pw-wrap input{padding-right:2.6rem !important;}
    .pw-toggle{position:absolute;right:0.6rem;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--text-muted);padding:4px;font-size:0.95rem;}
    .pw-toggle:hover{color:var(--bark);}
    .check-row{display:flex;align-items:flex-start;gap:0.7rem;padding:0.85rem 1rem;background:var(--cream);border:1px solid var(--cream-mid);border-radius:10px;cursor:pointer;}
    .check-row strong{display:block;font-size:0.84rem;color:var(--bark-dark);}
    .check-row span{font-size:0.75rem;color:var(--text-muted);}
    .check-row input{margin-top:3px;flex-shrink:0;}
    .form-actions{display:flex;justify-content:flex-end;gap:0.6rem;margin-top:1.25rem;}

    /* alerts */
    .alert{display:flex;align-items:flex-start;gap:0.6rem;padding:0.85rem 1rem;border-radius:10px;font-size:0.84rem;margin-bottom:1.1rem;line-height:1.5;}
    .alert i{font-size:1rem;margin-top:1px;flex-shrink:0;}
    .alert p + p{margin-top:0.2rem;}
    .alert-success{background:var(--green-dim);color:#15803d;border:1px solid rgba(34,197,94,0.25);}
    .alert-error{background:var(--red-dim);color:var(--red);border:1px solid rgba(239,68,68,0.25);}
    .alert-warn{background:var(--orange-dim);color:#c2410c;border:1px solid rgba(249,115,22,0.25);}
    .page-alert{margin-bottom:1.25rem;}

    /* mobile sidebar overlay */
    #sidebarOverlay{position:fixed;inset:0;background:rgba(61,37,24,0.5);z-index:90;opacity:0;pointer-events:none;transition:opacity .3s ease;}
    #sidebarOverlay.show{opacity:1;pointer-events:auto;}

    @media(max-width:900px){.settings-grid{grid-template-columns:minmax(0,1fr);}}
    @media(max-width:768px){
      .content{padding:1rem;}
      .topbar{padding:0 1rem;}
      .sidebar{height:100vh;height:100dvh;width:min(var(--sidebar-w),85vw);}
      .card-body{padding:1.1rem;}
    }
    @media(max-width:520px){
      .form-row{grid-template-columns:minmax(0,1fr);}
      .form-actions .btn{width:100%;justify-content:center;}
    }
  </style>
</head>
<body>

  <div id="sidebarOverlay"></div>

  <!-- SIDEBAR -->
  <?php include 'sidebar.php'; ?>

  <!-- LAYOUT -->
  <div class="layout">

    <!-- TOPBAR -->
    <header class="topbar">
      <button class="topbar-menu-btn" onclick="toggleSidebar()" aria-label="Open menu">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/>
        </svg>
      </button>
      <span class="topbar-title">Settings</span>
      <div class="topbar-right">
        <div class="topbar-profile"><?= e(getInitials($_SESSION['admin_name'] ?? '')) ?></div>
      </div>
    </header>

    <!-- CONTENT -->
    <div class="content">

      <div class="page-header">
        <div>
          <div class="breadcrumb">
            <a href="dashboard.php">Dashboard</a><i class="bi bi-chevron-right"></i><span>Settings</span>
          </div>
          <h1 class="page-title">Settings</h1>
          <p class="page-sub">Manage your account<?= $isSuper ? ' and the website' : '' ?>.</p>
        </div>
      </div>

      <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'error' ?> page-alert">
          <i class="bi bi-<?= $flash['type'] === 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i>
          <span><?= e($flash['message']) ?></span>
        </div>
      <?php endif; ?>

      <div class="settings-grid">

        <!-- PROFILE -->
        <section class="card">
          <div class="card-header">
            <div class="card-title"><i class="bi bi-person-circle"></i> My Profile</div>
            <span class="role-pill"><?= e($roleLabel) ?></span>
          </div>
          <form method="post" action="settings.php" class="card-body" novalidate>
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="action" value="profile">

            <?php if ($errors['profile']): ?>
              <div class="alert alert-error"><i class="bi bi-exclamation-circle"></i>
                <div><?php foreach ($errors['profile'] as $m): ?><p><?= e($m) ?></p><?php endforeach; ?></div>
              </div>
            <?php endif; ?>

            <div class="form-group">
              <label for="full_name">Full name</label>
              <input type="text" id="full_name" name="full_name" value="<?= e($me['full_name']) ?>" maxlength="100" autocomplete="name" required>
            </div>
            <div class="form-group">
              <label for="email">Email address</label>
              <input type="email" id="email" name="email" value="<?= e($me['email']) ?>" maxlength="150" autocomplete="email" required>
              <div class="input-hint">This is the email you use to sign in.</div>
            </div>
            <div class="form-actions">
              <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> Save Profile</button>
            </div>
          </form>
        </section>

        <!-- PASSWORD -->
        <section class="card">
          <div class="card-header">
            <div class="card-title"><i class="bi bi-shield-lock"></i> Change Password</div>
          </div>
          <form method="post" action="settings.php" class="card-body" novalidate>
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="action" value="password">

            <?php if ($errors['password']): ?>
              <div class="alert alert-error"><i class="bi bi-exclamation-circle"></i>
                <div><?php foreach ($errors['password'] as $m): ?><p><?= e($m) ?></p><?php endforeach; ?></div>
              </div>
            <?php endif; ?>

            <div class="form-group">
              <label for="current_password">Current password</label>
              <div class="pw-wrap">
                <input type="password" id="current_password" name="current_password" autocomplete="current-password" required>
                <button type="button" class="pw-toggle" aria-label="Show or hide password"><i class="bi bi-eye"></i></button>
              </div>
            </div>
            <div class="form-group">
              <label for="new_password">New password</label>
              <div class="pw-wrap">
                <input type="password" id="new_password" name="new_password" autocomplete="new-password" minlength="8" required>
                <button type="button" class="pw-toggle" aria-label="Show or hide password"><i class="bi bi-eye"></i></button>
              </div>
              <div class="input-hint">At least 8 characters.</div>
            </div>
            <div class="form-group">
              <label for="confirm_password">Confirm new password</label>
              <div class="pw-wrap">
                <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" required>
                <button type="button" class="pw-toggle" aria-label="Show or hide password"><i class="bi bi-eye"></i></button>
              </div>
            </div>
            <div class="form-actions">
              <button type="submit" class="btn btn-primary"><i class="bi bi-key"></i> Update Password</button>
            </div>
          </form>
        </section>
      </div>

      <!-- SITE SETTINGS (super admin only) -->
      <?php if ($isSuper): ?>
        <section class="card settings-full">
          <div class="card-header">
            <div class="card-title"><i class="bi bi-gear"></i> Site Settings</div>
          </div>
          <form method="post" action="settings.php" class="card-body" novalidate>
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="action" value="site">

            <?php if (!$siteTableOk): ?>
              <div class="alert alert-warn"><i class="bi bi-database-exclamation"></i>
                <span>The <strong>site_settings</strong> table doesn't exist yet. Run <strong>sql/site_settings.sql</strong> in phpMyAdmin (SQL tab), then refresh this page.</span>
              </div>
            <?php endif; ?>

            <?php if ($errors['site']): ?>
              <div class="alert alert-error"><i class="bi bi-exclamation-circle"></i>
                <div><?php foreach ($errors['site'] as $m): ?><p><?= e($m) ?></p><?php endforeach; ?></div>
              </div>
            <?php endif; ?>

            <div class="form-row">
              <div class="form-group">
                <label for="site_name">Site name</label>
                <input type="text" id="site_name" name="site_name" value="<?= e($site['site_name']) ?>" maxlength="80" required>
              </div>
              <div class="form-group">
                <label for="contact_email">Contact email</label>
                <input type="email" id="contact_email" name="contact_email" value="<?= e($site['contact_email']) ?>" maxlength="150" placeholder="hello@example.com">
              </div>
            </div>

            <div class="form-group">
              <label for="tagline">Tagline</label>
              <input type="text" id="tagline" name="tagline" value="<?= e($site['tagline']) ?>" maxlength="160">
              <div class="input-hint">Shown on the homepage. Up to 160 characters.</div>
            </div>

            <div class="form-row">
              <div class="form-group">
                <label for="recipes_per_page">Recipes per page</label>
                <input type="number" id="recipes_per_page" name="recipes_per_page" value="<?= e($site['recipes_per_page']) ?>" min="6" max="48" step="1">
                <div class="input-hint">Between 6 and 48.</div>
              </div>
              <div class="form-group">
                <label>Moderation</label>
                <label class="check-row">
                  <input type="checkbox" name="require_approval" value="1" <?= $site['require_approval'] === '1' ? 'checked' : '' ?>>
                  <div><strong>Require approval</strong><span>New recipes from contributors stay pending until an admin approves them.</span></div>
                </label>
              </div>
            </div>

            <div class="form-actions">
              <button type="submit" class="btn btn-primary" <?= $siteTableOk ? '' : 'disabled' ?>><i class="bi bi-check-lg"></i> Save Site Settings</button>
            </div>
          </form>
        </section>
      <?php endif; ?>

    </div><!-- /content -->
  </div><!-- /layout -->

  <script>
    const sidebarEl = document.getElementById('sidebar');
    const overlayEl = document.getElementById('sidebarOverlay');

    function closeSidebar() {
      sidebarEl.classList.remove('open');
      overlayEl.classList.remove('show');
    }
    function toggleSidebar() {
      const open = sidebarEl.classList.toggle('open');
      overlayEl.classList.toggle('show', open);
    }
    overlayEl.addEventListener('click', closeSidebar);
    document.addEventListener('keydown', e => { if (e.key === 'Escape') closeSidebar(); });
    window.addEventListener('resize', () => { if (window.innerWidth > 768) closeSidebar(); });

    document.querySelectorAll('.pw-toggle').forEach(btn => {
      btn.addEventListener('click', () => {
        const input = btn.parentElement.querySelector('input');
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.querySelector('i').className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
      });
    });
  </script>
</body>
</html>