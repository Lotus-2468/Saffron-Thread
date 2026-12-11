<?php
  if (session_status() === PHP_SESSION_NONE) { session_start(); }

  if (!function_exists('getInitials')) {
    function getInitials(string $fullName): string {
      $parts = preg_split('/\s+/', trim($fullName));
      $initials = strtoupper(($parts[0][0] ?? '') . ($parts[count($parts) - 1][0] ?? ''));
      return $initials ?: '?';
    }
  }

  // Which page are we on? Used to highlight the right link (no JS needed).
  $currentPage = strtolower(basename($_SERVER['SCRIPT_NAME'] ?? $_SERVER['PHP_SELF']));
  $navClass = function (string $file) use ($currentPage): string {
    return 'nav-link' . ($currentPage === strtolower($file) ? ' active' : '');
  };

  // Signed-in admin
  $sbName  = $_SESSION['admin_name'] ?? 'Admin';
  $sbRole  = $_SESSION['admin_role'] ?? 'admin';
  $sbLabel = $sbRole === 'super_admin' ? 'Super Administrator' : ucwords(str_replace('_', ' ', $sbRole));

  // Real pending count for the badge (hidden if the DB isn't reachable)
  $sbPending = 0;
  try {
    require_once __DIR__ . '/includes/db.php';
    $sbPending = (int)$db->query("SELECT COUNT(*) FROM recipes WHERE status = 'pending'")->fetchColumn();
  } catch (Throwable $e) {
    $sbPending = 0;
  }
?>
<!-- sidebar.php v2 | current page: <?= htmlspecialchars($currentPage) ?> -->
<link rel="shortcut icon" href="../Project Assets/favicon-thread.svg" type="image/x-icon">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<link rel="stylesheet" href="./Assets/css/sidebar.css">

<div id="sidebarOverlay"></div>

<aside class="sidebar" id="sidebar">
  <div class="sidebar-brand">
    <div><img src="../Project Assets/favicon-thread.svg" alt="" class="brand-icon"></div>
    <div>
      <div class="brand-name">Saffron Thread</div>
      <div class="brand-sub">Admin Panel</div>
    </div>
  </div>

  <nav class="sidebar-nav">
    <div class="nav-label">Main</div>
    <a href="dashboard.php" class="<?= $navClass('dashboard.php') ?>">
      <i class="bi bi-grid-1x2"></i> Dashboard
    </a>
    <a href="all-recipes.php" class="<?= $navClass('all-recipes.php') ?>">
      <i class="bi bi-journal-richtext"></i> All Recipes
    </a>
    <a href="create-recipe.php" class="<?= $navClass('create-recipe.php') ?>">
      <i class="bi bi-plus-circle"></i> Create Recipe
    </a>

    <div class="nav-label">Manage</div>
    <a href="categories.php" class="<?= $navClass('categories.php') ?>">
      <i class="bi bi-tags"></i> Categories
    </a>
    <a href="pending.php" class="<?= $navClass('pending.php') ?>">
      <i class="bi bi-clock-history"></i> Pending Approval
      <?php if ($sbPending > 0): ?><span class="nav-badge"><?= $sbPending ?></span><?php endif; ?>
    </a>
    <a href="users.php" class="<?= $navClass('users.php') ?>">
      <i class="bi bi-people"></i> Users
    </a>

    <div class="nav-label">Account</div>
    <a href="settings.php" class="<?= $navClass('settings.php') ?>">
      <i class="bi bi-gear"></i> Settings
    </a>
  </nav>

  <div class="sidebar-footer">
    <a href="logout.php" class="sidebar-logout">
      <i class="bi bi-box-arrow-left"></i> Logout
    </a>

    <div class="admin-profile">
      <a href="admin.php" class="nav-link">
        <div class="admin-avatar"><?= htmlspecialchars(getInitials($sbName)) ?></div>
        <div>
          <div class="admin-name"><?= htmlspecialchars($sbName) ?></div>
          <div class="admin-role"><?= htmlspecialchars($sbLabel) ?></div>
        </div>
      </a>
    </div>
  </div>
</aside>

<style>
  /* mobile menu overlay (kept here so it works even if sidebar.js doesn't load) */
  #sidebarOverlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,0.4);z-index:99;}
  #sidebarOverlay.visible{display:block;}
  @media (min-width:769px){#sidebarOverlay{display:none !important;}}
</style>
<script>
  // Self-contained mobile menu: opens/closes the sidebar even if sidebar.js is missing, cached or fails to load.
  (function () {
    var sb = document.getElementById('sidebar');
    var ov = document.getElementById('sidebarOverlay');
    if (!sb || !ov) return;
    function setOpen(open) { sb.classList.toggle('open', open); ov.classList.toggle('visible', open); }
    window.toggleSidebar = function () { setOpen(!sb.classList.contains('open')); };
    window.closeSidebar  = function () { setOpen(false); };
    ov.addEventListener('click', function () { setOpen(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setOpen(false); });
    window.addEventListener('resize', function () { if (window.innerWidth > 768) setOpen(false); });
  })();
</script>
<script src="./Assets/js/sidebar.js"></script>