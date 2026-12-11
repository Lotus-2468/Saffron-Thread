<?php
  if (session_status() === PHP_SESSION_NONE) { session_start(); }
  require_once "./includes/db.php";
  require_once "./includes/auth.php";           // redirects to login.php if not signed in

  // ─── Super admin only ───
  if (($_SESSION['admin_role'] ?? '') !== 'super_admin') {
    header('Location: dashboard.php');
    exit;
  }

  if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
  }

  // ─── Helpers ───
  if (!function_exists('e')) {
    function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
  }
  $allowedRoles = ['author', 'admin', 'super_admin'];       // = the `role` enum in the users table

  function roleLabel(string $r): string {
    return ['super_admin' => 'Super Admin', 'admin' => 'Admin', 'author' => 'Author'][$r] ?? ucfirst($r);
  }
  function roleBadgeClass(string $r): string {
    return ['super_admin' => 'badge-editor', 'admin' => 'badge-admin', 'author' => 'badge-contributor'][$r] ?? 'badge-admin';
  }
  function agoFromMinutes(int $m): string {
    if ($m < 1)    return 'Just now';
    if ($m < 60)   return $m . ' min ago';
    if ($m < 1440) return floor($m / 60) . ' hr ago';
    if ($m < 2880) return 'Yesterday';
    return floor($m / 1440) . ' days ago';
  }
  function csvSafe(string $v): string {          // stops spreadsheet formula injection
    return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
  }
  function flash_redirect(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    header('Location: users.php');
    exit;
  }

  // Saves an uploaded profile photo and returns the value for users.avatar_url (or null if none sent).
  function save_avatar(string $field, array &$errors): ?string {
    if (empty($_FILES[$field]['name'])) { return null; }
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK)   { $errors[] = 'There was a problem uploading the photo.'; return null; }
    if ($f['size'] > 2 * 1024 * 1024)    { $errors[] = 'Photo must be under 2MB.'; return null; }
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime  = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset($types[$mime]) || @getimagesize($f['tmp_name']) === false) {
      $errors[] = 'Photo must be a JPG, PNG or WEBP image.'; return null;
    }
    $dir = __DIR__ . '/uploads/avatars';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) { $errors[] = 'Could not create the upload folder.'; return null; }
    $name = bin2hex(random_bytes(16)) . '.' . $types[$mime];
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) { $errors[] = 'Could not save the photo.'; return null; }
    return 'uploads/avatars/' . $name;
  }
  function delete_avatar(?string $path): void {
    if (!$path || strpos($path, 'uploads/avatars/') !== 0) { return; }
    $full = __DIR__ . '/' . $path;
    if (is_file($full)) { @unlink($full); }
  }

  // ─── CSV export (GET ?export=csv) ───
  if (($_GET['export'] ?? '') === 'csv') {
    $rows = $db->query("SELECT full_name, email, role, is_active, created_at FROM users ORDER BY created_at ASC")
               ->fetchAll(PDO::FETCH_ASSOC);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="users-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");                // UTF-8 BOM so Excel shows accents correctly
    fputcsv($out, ['Name', 'Email', 'Role', 'Status', 'Joined'], ',', '"', '\\');
    foreach ($rows as $r) {
      fputcsv($out, [csvSafe($r['full_name']), csvSafe($r['email']), roleLabel($r['role']),
                     $r['is_active'] ? 'Active' : 'Suspended', $r['created_at']], ',', '"', '\\');
    }
    fclose($out);
    exit;
  }

  $errors    = [];
  $old       = ['user_id' => '', 'full_name' => '', 'email' => '', 'role' => 'author', 'bio' => '', 'is_active' => 1];  // sticky add/edit-form values
  $editRetry = null;                                                                                    // reopens the shared form in edit mode after an error

  $flash = $_SESSION['flash'] ?? null;
  unset($_SESSION['flash']);

  // ─── Handle POST ───
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
      http_response_code(403);
      die('Invalid request. Please go back, refresh the page and try again.');
    }

    $action = $_POST['action'] ?? '';

    // ── Add user ──
    if ($action === 'add') {
      $full_name = trim($_POST['full_name'] ?? '');
      $email     = trim($_POST['email'] ?? '');
      $password  = $_POST['password'] ?? '';
      $confirm   = $_POST['password_confirm'] ?? '';
      $role      = $_POST['role'] ?? 'author';
      $bio       = trim($_POST['bio'] ?? '');
      $is_active = isset($_POST['is_active']) ? 1 : 0;
      $old = compact('full_name', 'email', 'role', 'bio', 'is_active');
      $old['user_id'] = '';

      if (mb_strlen($full_name) < 2 || mb_strlen($full_name) > 100) {
        $errors[] = "Full name must be between 2 and 100 characters.";
      }
      if ($email === '') {
        $errors[] = "Email address is required.";
      } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
        $errors[] = "Please enter a valid email address.";
      } else {
        $chk = $db->prepare("SELECT user_id FROM users WHERE email = ?");
        $chk->execute([$email]);
        if ($chk->fetch()) { $errors[] = "A user with this email already exists."; }
      }
      if (strlen($password) < 8) {
        $errors[] = "Password must be at least 8 characters.";
      } elseif (strlen($password) > 72) {
        $errors[] = "Password must be 72 characters or fewer.";
      } elseif ($password !== $confirm) {
        $errors[] = "Password and confirmation do not match.";
      }
      if (!in_array($role, $allowedRoles, true)) { $errors[] = "Please choose a valid role."; }
      if (mb_strlen($bio) > 2000)               { $errors[] = "Bio must be 2000 characters or fewer."; }

      $avatar = null;
      if (!$errors) { $avatar = save_avatar('avatar', $errors); }   // only touch the disk once the rest is valid

      if (!$errors) {
        try {
          $ins = $db->prepare("
            INSERT INTO users (full_name, email, password, avatar_url, role, bio, is_active)
            VALUES (?, ?, ?, ?, ?, ?, ?)
          ");
          $ins->execute([$full_name, $email, password_hash($password, PASSWORD_DEFAULT), $avatar, $role, $bio, $is_active]);
          flash_redirect('success', "Account created for {$full_name}.");
        } catch (PDOException $ex) {
          delete_avatar($avatar);
          error_log('Create user failed: ' . $ex->getMessage());
          $errors[] = "Could not create the user. Please try again.";
        }
      } else {
        // Re-show the form in "add" mode with whatever was typed, same as categories.php does for its add errors.
        $editRetry = null;
      }
    }

    // ── Edit user ──
    elseif ($action === 'edit') {
      $user_id   = (int)($_POST['user_id'] ?? 0);
      $full_name = trim($_POST['full_name'] ?? '');
      $email     = trim($_POST['email'] ?? '');
      $role      = $_POST['role'] ?? '';
      $bio       = trim($_POST['bio'] ?? '');
      $is_active = isset($_POST['is_active']) ? 1 : 0;
      $newPass   = $_POST['new_password'] ?? '';
      $editRetry = compact('user_id', 'full_name', 'email', 'role', 'bio', 'is_active');

      $cur = $db->prepare("SELECT avatar_url FROM users WHERE user_id = ?");
      $cur->execute([$user_id]);
      $existing = $cur->fetch(PDO::FETCH_ASSOC);
      $editRetry['avatar_url'] = $existing['avatar_url'] ?? null;

      if (!$existing) { $errors[] = "That user no longer exists."; }
      if (mb_strlen($full_name) < 2 || mb_strlen($full_name) > 100) {
        $errors[] = "Full name must be between 2 and 100 characters.";
      }
      if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
        $errors[] = "A valid email address is required.";
      } elseif ($user_id > 0) {
        $chk = $db->prepare("SELECT user_id FROM users WHERE email = ? AND user_id <> ?");
        $chk->execute([$email, $user_id]);
        if ($chk->fetch()) { $errors[] = "Another user already uses this email."; }
      }
      if (!in_array($role, $allowedRoles, true)) { $errors[] = "Please choose a valid role."; }
      if (mb_strlen($bio) > 2000)               { $errors[] = "Bio must be 2000 characters or fewer."; }
      if ($newPass !== '' && (strlen($newPass) < 8 || strlen($newPass) > 72)) {
        $errors[] = "New password must be between 8 and 72 characters.";
      }

      $avatar = null;
      if (!$errors) { $avatar = save_avatar('avatar', $errors); }

      if (!$errors) {
        try {
          $sql    = "UPDATE users SET full_name = ?, email = ?, role = ?, bio = ?, is_active = ?";
          $params = [$full_name, $email, $role, $bio, $is_active];
          if ($newPass !== '') { $sql .= ", password = ?";   $params[] = password_hash($newPass, PASSWORD_DEFAULT); }
          if ($avatar !== null) { $sql .= ", avatar_url = ?"; $params[] = $avatar; }
          $sql .= " WHERE user_id = ?";
          $params[] = $user_id;
          $db->prepare($sql)->execute($params);

          if ($avatar !== null) { delete_avatar($existing['avatar_url']); }   // remove the replaced photo
          flash_redirect('success', "User \"{$full_name}\" updated.");
        } catch (PDOException $ex) {
          delete_avatar($avatar);
          error_log('Update user failed: ' . $ex->getMessage());
          $errors[] = "Could not update the user. Please try again.";
        }
      }
    }

    // ── Suspend / reactivate (toggle) ──
    elseif ($action === 'suspend') {
      $user_id = (int)($_POST['user_id'] ?? 0);
      $cur = $db->prepare("SELECT full_name, is_active FROM users WHERE user_id = ?");
      $cur->execute([$user_id]);
      if ($row = $cur->fetch(PDO::FETCH_ASSOC)) {
        $new = $row['is_active'] ? 0 : 1;
        $db->prepare("UPDATE users SET is_active = ? WHERE user_id = ?")->execute([$new, $user_id]);
        flash_redirect('success', $row['full_name'] . ($new ? ' has been reactivated.' : ' has been suspended.'));
      }
      flash_redirect('error', 'That user no longer exists.');
    }

    // ── Delete ──
    elseif ($action === 'delete') {
      $user_id = (int)($_POST['user_id'] ?? 0);
      try {
        $cur = $db->prepare("SELECT avatar_url FROM users WHERE user_id = ?");
        $cur->execute([$user_id]);
        $row = $cur->fetch(PDO::FETCH_ASSOC);

        $del = $db->prepare("DELETE FROM users WHERE user_id = ?");
        $del->execute([$user_id]);
        if ($del->rowCount()) {
          delete_avatar($row['avatar_url'] ?? null);
          flash_redirect('success', 'User deleted.');
        }
        flash_redirect('error', 'That user no longer exists.');
      } catch (PDOException $ex) {
        error_log('Delete user failed: ' . $ex->getMessage());
        $errors[] = "Could not delete the user.";
      }
    }
  }

  // ─── Load data for the page (runs on every request, not just POST) ───
  $users = $db->query("
    SELECT user_id, full_name, email, avatar_url, role, bio, is_active, created_at
    FROM users ORDER BY created_at DESC
  ")->fetchAll(PDO::FETCH_ASSOC);

  $counts = $db->query("SELECT COUNT(*) AS total, COALESCE(SUM(is_active = 1), 0) AS active_count FROM users")->fetch(PDO::FETCH_ASSOC);

  $recent = $db->query("
    SELECT full_name, role, TIMESTAMPDIFF(MINUTE, created_at, NOW()) AS mins_ago
    FROM users ORDER BY created_at DESC LIMIT 5
  ")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Users — Saffron Thread Admin</title>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link rel="stylesheet" href="./Assets/css/users.css">
  <link rel="shortcut icon" href="../Project Assets/favicon-thread.svg" type="image/x-icon">
  <style>
    .alert-box{display:flex;flex-direction:column;gap:0.3rem;padding:0.85rem 1rem;border-radius:10px;font-size:0.84rem;margin-bottom:1.25rem;line-height:1.5;}
    .alert-success-box{background:rgba(34,197,94,0.1);color:#15803d;border:1px solid rgba(34,197,94,0.25);}
    .alert-error-box{background:rgba(239,68,68,0.1);color:#dc2626;border:1px solid rgba(239,68,68,0.25);}
    .joined{font-size:0.8rem;color:var(--text-muted);white-space:nowrap;}
    #noMatchRow{display:none;}

    /* form controls (users.css has no general input styling) */
    .form-group label{display:block;font-size:0.8rem;font-weight:600;color:var(--bark-dark);margin-bottom:0.4rem;}
    .form-group input:not([type=checkbox]):not([type=file]),.form-group select,.form-group textarea{
      width:100%;padding:0.6rem 0.85rem;border:1.5px solid var(--cream-mid);border-radius:10px;background:var(--cream);
      font-family:'DM Sans',sans-serif;font-size:0.85rem;color:var(--bark-dark);outline:none;transition:border-color .2s,box-shadow .2s,background .2s;}
    .form-group textarea{resize:vertical;min-height:84px;}
    .form-group input:focus,.form-group select:focus,.form-group textarea:focus{border-color:var(--gold);box-shadow:0 0 0 3px rgba(244,196,48,0.12);background:#fff;}
    .form-group input[type=file]{width:100%;font-size:0.8rem;color:var(--text-sub);}
    .pw-wrap{position:relative;}
    .pw-wrap input{padding-right:2.5rem !important;}
    .pw-toggle{position:absolute;right:0.55rem;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--text-muted);padding:4px;}
    .pw-toggle:hover{color:var(--bark);}
    .input-hint a{color:var(--bark);font-weight:600;}
    .switch-row{display:flex;align-items:center;justify-content:space-between;gap:1rem;}
    .user-av{overflow:hidden;}
    .user-av img{width:100%;height:100%;object-fit:cover;display:block;}
    .current-avatar{display:flex;align-items:center;gap:.6rem;margin-bottom:.5rem;font-size:.78rem;color:var(--text-muted);}
    .current-avatar .user-av{width:36px;height:36px;font-size:.75rem;flex-shrink:0;}
  </style>
</head>
<body>

  <!-- SIDEBAR -->
  <?php include 'sidebar.php'; ?>

  <div class="layout">

    <!-- TOPBAR -->
    <header class="topbar">
      <button class="topbar-menu-btn" onclick="toggleSidebar()" aria-label="Open menu">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/>
        </svg>
      </button>
      <span class="topbar-title">Users</span>

      <div class="topbar-right">
        <div class="topbar-profile"><?= e(getInitials($_SESSION['admin_name'] ?? '')) ?></div>
      </div>
    </header>

    <!-- FILTER BAR -->
    <div class="cat-bar-nav">
      <span class="cat-nav-item active" onclick="filterRole(this,'all')">All Users</span>
      <span class="cat-nav-item" onclick="filterRole(this,'author')"><i class="bi bi-pencil-square"></i> Authors</span>
      <span class="cat-nav-item" onclick="filterRole(this,'active')"><i class="bi bi-circle-fill" style="font-size:0.5rem;color:var(--green);"></i> Active</span>
      <span class="cat-nav-item" onclick="filterRole(this,'suspended')"><i class="bi bi-slash-circle"></i> Suspended</span>
    </div>

    <div class="content">

      <!-- Page Header -->
      <div class="page-header">
        <div>
          <div class="breadcrumb"><a href="dashboard.php">Dashboard</a><i class="bi bi-chevron-right"></i><span>Users</span></div>
          <h1 class="page-title">Users</h1>
          <p class="page-sub"><?= (int)$counts['total'] ?> total · <?= (int)$counts['active_count'] ?> active · <?= (int)$counts['total'] - (int)$counts['active_count'] ?> suspended</p>
        </div>
        <div class="header-actions">
          <a href="users.php?export=csv" class="btn btn-ghost"><i class="bi bi-download"></i> Export</a>
        </div>
      </div>

      <!-- SUCCESS / ERRORS -->
      <?php if ($flash): ?>
        <div class="alert-box <?= $flash['type'] === 'success' ? 'alert-success-box' : 'alert-error-box' ?>">
          <div><i class="bi bi-<?= $flash['type'] === 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i> <?= e($flash['message']) ?></div>
        </div>
      <?php endif; ?>
      <?php if ($errors): ?>
        <div class="alert-box alert-error-box">
          <?php foreach ($errors as $error): ?>
            <div><i class="bi bi-exclamation-circle"></i> <?= e($error) ?></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <!-- Main Grid -->
      <div class="page-grid">

        <!-- LEFT: User Table -->
        <div>
          <div class="card">
            <div class="card-header">
              <div class="card-title"><i class="bi bi-people"></i> All Users</div>
              <div class="tb-search" style="max-width:220px;">
                <i class="bi bi-search"></i>
                <input type="text" id="userSearch" placeholder="Filter by name or email..." oninput="applyFilters()">
              </div>
            </div>

            <div style="overflow-x:auto;">
              <table class="user-table" id="userTable">
                <thead>
                  <tr>
                    <th>User</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Joined</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody id="userTableBody">
                  <?php foreach ($users as $u): ?>
                    <?php
                      $isActive = (int)$u['is_active'] === 1;
                      $editData = ['user_id' => (int)$u['user_id'], 'full_name' => $u['full_name'], 'email' => $u['email'],
                                   'role' => $u['role'], 'bio' => $u['bio'], 'is_active' => $isActive ? 1 : 0,
                                   'avatar_url' => $u['avatar_url']];
                    ?>
                    <tr data-name="<?= e(mb_strtolower($u['full_name'] . ' ' . $u['email'])) ?>"
                        data-role="<?= e($u['role']) ?>"
                        data-status="<?= $isActive ? 'active' : 'suspended' ?>">
                      <td>
                        <div class="user-cell">
                          <div class="user-av">
                            <?php if ($u['avatar_url']): ?>
                              <img src="<?= e($u['avatar_url']) ?>" alt="">
                            <?php else: ?>
                              <?= e(getInitials($u['full_name'])) ?>
                            <?php endif; ?>
                          </div>
                          <div>
                            <div class="user-name"><?= e($u['full_name']) ?></div>
                            <div class="user-email"><?= e($u['email']) ?></div>
                          </div>
                        </div>
                      </td>
                      <td><span class="badge <?= roleBadgeClass($u['role']) ?>"><?= e(roleLabel($u['role'])) ?></span></td>
                      <td><span class="badge <?= $isActive ? 'badge-active' : 'badge-suspended' ?>"><?= $isActive ? 'Active' : 'Suspended' ?></span></td>
                      <td><span class="joined"><?= e(date('M j, Y', strtotime($u['created_at']))) ?></span></td>
                      <td>
                        <div style="display:flex;gap:0.3rem;">
                          <button type="button" class="aib" title="Edit"
                                  onclick='startEdit(<?= json_encode($editData, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>
                            <i class="bi bi-pencil"></i>
                          </button>

                          <form method="POST" action="users.php" style="display:inline;">
                            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                            <input type="hidden" name="action" value="suspend">
                            <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
                            <button type="submit" class="aib suspend" title="<?= $isActive ? 'Suspend' : 'Reactivate' ?>">
                              <i class="bi bi-<?= $isActive ? 'slash-circle' : 'arrow-counterclockwise' ?>"></i>
                            </button>
                          </form>

                          <form method="POST" action="users.php" style="display:inline;"
                                onsubmit="return confirm('Delete this user? This cannot be undone.');">
                            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="user_id" value="<?= (int)$u['user_id'] ?>">
                            <button type="submit" class="aib del" title="Delete"><i class="bi bi-trash3"></i></button>
                          </form>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>

                  <?php if (!$users): ?>
                    <tr><td colspan="5" style="text-align:center;color:var(--text-muted);padding:1.5rem;">No users yet. Add the first one using the form.</td></tr>
                  <?php endif; ?>
                  <tr id="noMatchRow"><td colspan="5" style="text-align:center;color:var(--text-muted);padding:1.5rem;">No users match this filter.</td></tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- RIGHT COLUMN -->
        <div>

          <!-- Add / Edit User: one shared form, same pattern as categories.php's startEdit()/resetForm() -->
          <div class="card" id="formCard">
            <form action="users.php" method="POST" enctype="multipart/form-data" id="userForm" novalidate>
              <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
              <input type="hidden" name="action" id="formAction" value="add">
              <input type="hidden" name="user_id" id="formUserId" value="">

              <div class="card-header">
                <div class="card-title"><i class="bi bi-person-plus"></i> <span id="formTitle">Add User</span></div>
                <button type="button" class="btn btn-ghost btn-xs" id="cancelEditBtn" onclick="resetForm()" style="display:none;">Cancel</button>
              </div>
              <div class="card-body">

                <!-- Shown only in edit mode -->
                <div class="current-avatar" id="currentAvatarRow" style="display:none;">
                  <div class="user-av" id="editAvatarPreview"></div>
                  <span id="editAvatarLabel"></span>
                </div>

                <div class="form-group">
                  <label class="label-req" for="invName">Full Name</label>
                  <input type="text" name="full_name" id="invName" placeholder="e.g. Amara Smith" maxlength="100" autocomplete="off" value="<?= e($old['full_name']) ?>"/>
                </div>

                <div class="form-group">
                  <label class="label-req" for="invEmail">Email Address</label>
                  <input type="email" name="email" id="invEmail" placeholder="amara@example.com" maxlength="150" autocomplete="off" value="<?= e($old['email']) ?>"/>
                </div>

                <!-- Add mode: required password + confirm -->
                <div class="form-group" id="addPasswordGroup">
                  <label class="label-req" for="invPass">Password</label>
                  <div class="pw-wrap">
                    <input type="password" name="password" id="invPass" maxlength="72" autocomplete="new-password"/>
                    <button type="button" class="pw-toggle" onclick="togglePw('invPass', this)" aria-label="Show or hide password"><i class="bi bi-eye"></i></button>
                  </div>
                  <div class="input-hint">At least 8 characters. <a href="#" onclick="generatePw(); return false;">Generate one</a></div>
                </div>

                <div class="form-group" id="addPasswordConfirmGroup">
                  <label class="label-req" for="invPass2">Confirm Password</label>
                  <input type="password" name="password_confirm" id="invPass2" maxlength="72" autocomplete="new-password"/>
                </div>

                <!-- Edit mode: optional new password -->
                <div class="form-group" id="editPasswordGroup" style="display:none;">
                  <label for="editNewPass">New Password</label>
                  <div class="pw-wrap">
                    <input type="password" name="new_password" id="editNewPass" maxlength="72" autocomplete="new-password"/>
                    <button type="button" class="pw-toggle" onclick="togglePw('editNewPass', this)" aria-label="Show or hide password"><i class="bi bi-eye"></i></button>
                  </div>
                  <div class="input-hint">Leave blank to keep the current password.</div>
                </div>

                <div class="form-group">
                  <label class="label-req" for="invRole">Role</label>
                  <select name="role" id="invRole">
                    <?php foreach ($allowedRoles as $r): ?>
                      <option value="<?= e($r) ?>" <?= $old['role'] === $r ? 'selected' : '' ?>><?= e(roleLabel($r)) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <div class="input-hint">Authors submit recipes for approval. Signing in to this admin panel uses the Admins page (<code>admin.php</code>), not this table.</div>
                </div>

                <div class="form-group">
                  <label for="invBio">Bio</label>
                  <textarea name="bio" id="invBio" maxlength="2000" placeholder="A short introduction for this user's profile..."><?= e($old['bio']) ?></textarea>
                  <div class="input-hint">Optional.</div>
                </div>

                <div class="form-group">
                  <label for="invAvatar" id="avatarLabel">Profile Photo</label>
                  <input type="file" name="avatar" id="invAvatar" accept="image/jpeg,image/png,image/webp">
                  <div class="input-hint">JPG, PNG or WEBP, up to 2MB.</div>
                </div>

                <div class="form-group">
                  <div class="switch-row">
                    <div>
                      <label style="margin-bottom:2px;">Account Active</label>
                      <div style="font-size:0.72rem;color:var(--text-muted);">Allow this user to log in</div>
                    </div>
                    <label class="switch"><input type="checkbox" name="is_active" id="invActive" value="1" <?= $old['is_active'] ? 'checked' : '' ?>><span class="slider"></span></label>
                  </div>
                </div>

                <button type="submit" class="btn btn-gold" style="width:100%;justify-content:center;margin-top:0.5rem;">
                  <i class="bi bi-person-check"></i> <span id="submitBtnText">Create Account</span>
                </button>
              </div>
            </form>
          </div>

          <!-- Recently joined -->
          <div class="card">
            <div class="card-header">
              <div class="card-title"><i class="bi bi-activity"></i> Recently Joined</div>
            </div>
            <div class="card-body" style="padding:0.5rem 1.2rem;">
              <?php foreach ($recent as $r): ?>
                <div class="activity-item">
                  <div class="activity-dot green"></div>
                  <div>
                    <div class="activity-text"><strong><?= e($r['full_name']) ?></strong> joined as <?= e(roleLabel($r['role'])) ?></div>
                    <div class="activity-time"><?= e(agoFromMinutes((int)$r['mins_ago'])) ?></div>
                  </div>
                </div>
              <?php endforeach; ?>
              <?php if (!$recent): ?>
                <div class="activity-item"><div class="activity-text" style="color:var(--text-muted);">Nobody has joined yet.</div></div>
              <?php endif; ?>
            </div>
          </div>

        </div>
      </div>
    </div>
  </div>

  <script>
    function initialsOf(name) {
      return (name || '').trim().split(/\s+/).map(w => w[0]).slice(0, 2).join('').toUpperCase();
    }

    // ── Add/Edit shared-form mode switching — same pattern as categories.php's setMode()/startEdit()/resetForm() ──
    function setMode(edit) {
      document.getElementById('formAction').value = edit ? 'edit' : 'add';
      document.getElementById('formTitle').textContent = edit ? 'Edit User' : 'Add User';
      document.getElementById('submitBtnText').textContent = edit ? 'Save Changes' : 'Create Account';
      document.getElementById('cancelEditBtn').style.display = edit ? '' : 'none';
      document.getElementById('currentAvatarRow').style.display = edit ? 'flex' : 'none';
      document.getElementById('avatarLabel').textContent = edit ? 'Replace Profile Photo' : 'Profile Photo';

      // Add mode needs a required password+confirm; edit mode uses an optional "new password" field instead.
      document.getElementById('addPasswordGroup').style.display = edit ? 'none' : '';
      document.getElementById('addPasswordConfirmGroup').style.display = edit ? 'none' : '';
      document.getElementById('editPasswordGroup').style.display = edit ? '' : 'none';
      document.getElementById('invPass').required = !edit;
      document.getElementById('invPass2').required = !edit;
    }

    function startEdit(u) {
      setMode(true);
      document.getElementById('formUserId').value = u.user_id;
      document.getElementById('invName').value = u.full_name;
      document.getElementById('invEmail').value = u.email;
      document.getElementById('invRole').value = u.role;
      document.getElementById('invBio').value = u.bio || '';
      document.getElementById('invActive').checked = Number(u.is_active) === 1;
      document.getElementById('invPass').value = '';
      document.getElementById('invPass2').value = '';
      document.getElementById('editNewPass').value = '';
      document.getElementById('invAvatar').value = '';

      const av = document.getElementById('editAvatarPreview');
      av.innerHTML = '';
      if (u.avatar_url) {
        const img = document.createElement('img');
        img.src = u.avatar_url; img.alt = '';
        av.appendChild(img);
      } else {
        av.textContent = initialsOf(u.full_name);
      }
      document.getElementById('editAvatarLabel').textContent = u.full_name + ' · ' + u.email;

      document.getElementById('formCard').scrollIntoView({ behavior: 'smooth', block: 'start' });
      document.getElementById('invName').focus();
    }

    function resetForm() {
      setMode(false);
      document.getElementById('formUserId').value = '';
      document.getElementById('invName').value = '';
      document.getElementById('invEmail').value = '';
      document.getElementById('invPass').value = '';
      document.getElementById('invPass2').value = '';
      document.getElementById('editNewPass').value = '';
      document.getElementById('invRole').value = 'author';
      document.getElementById('invBio').value = '';
      document.getElementById('invAvatar').value = '';
      document.getElementById('invActive').checked = true;
    }

    // password helpers
    function togglePw(id, btn) {
      const input = document.getElementById(id);
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.querySelector('i').className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
    }
    function generatePw() {
      const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%';
      const buf = new Uint32Array(14);
      crypto.getRandomValues(buf);
      const pw = Array.from(buf, n => chars[n % chars.length]).join('');
      document.getElementById('invPass').value = pw;
      document.getElementById('invPass2').value = pw;
      document.getElementById('invPass').type = 'text';       // visible so it can be copied
      document.querySelector('#invPass').parentElement.querySelector('i').className = 'bi bi-eye-slash';
    }

    // live filtering: search box + role/status pills work together
    let filterKey = 'all';
    function applyFilters() {
      const q = document.getElementById('userSearch').value.trim().toLowerCase();
      const rows = document.querySelectorAll('#userTableBody tr[data-name]');
      let shown = 0;
      rows.forEach(row => {
        const byText = row.dataset.name.includes(q);
        const byKey = filterKey === 'all'
          || (filterKey === 'active' || filterKey === 'suspended' ? row.dataset.status === filterKey : row.dataset.role === filterKey);
        const ok = byText && byKey;
        row.style.display = ok ? '' : 'none';
        if (ok) shown++;
      });
      document.getElementById('noMatchRow').style.display = (rows.length > 0 && shown === 0) ? 'table-row' : 'none';
    }
    function filterRole(el, key) {
      document.querySelectorAll('.cat-nav-item').forEach(i => i.classList.remove('active'));
      el.classList.add('active');
      filterKey = key;
      applyFilters();
    }

    // Start in add mode so the required-password fields are correct on first load.
    setMode(false);

    <?php if ($editRetry): ?>
    startEdit(<?= json_encode($editRetry, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>);
    <?php endif; ?>
  </script>
</body>
</html>