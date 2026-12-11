<?php
  if (session_status() === PHP_SESSION_NONE) { session_start(); }
  require_once './includes/db.php';
  require_once './includes/auth.php';           // redirects to login.php if not signed in

  if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
  }

  // ─── Helpers ───
  if (!function_exists('e')) {
    function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
  }
  function fmtMinutes(int $m): string {
    if ($m <= 0) return '—';
    if ($m < 60) return $m . ' min';
    $h = intdiv($m, 60); $r = $m % 60;
    return $h . ' hr' . ($r ? ' ' . $r . ' min' : '');
  }
  function mins($value, string $unit): int { return (int)$value * ($unit === 'hours' ? 60 : 1); }
  function statusBadge(string $s): array {
    return ['published' => ['badge-approved', 'Published'],
            'pending'   => ['badge-pending',  'Pending'],
            'draft'     => ['badge-draft',    'Draft']][$s] ?? ['badge-draft', ucfirst($s)];
  }
  function csvSafe(string $v): string { return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v; }

  // Build a link that keeps the current filters but overrides some of them
  function qs(array $over = []): string {
    $base = $_GET; unset($base['export']);
    $p = array_merge($base, $over);
    foreach ($p as $k => $v) { if ($v === '' || $v === null || $v === 0 || $v === '0') unset($p[$k]); }
    if (isset($p['page']) && (int)$p['page'] <= 1) unset($p['page']);
    return 'all-recipes.php' . ($p ? '?' . http_build_query($p) : '');
  }
  function pageWindow(int $current, int $total): array {
    $out = [];
    for ($i = 1; $i <= $total; $i++) {
      if ($i === 1 || $i === $total || abs($i - $current) <= 1) { $out[] = $i; }
      elseif (end($out) !== '…') { $out[] = '…'; }
    }
    return $out;
  }
  // after an action, return to the same filtered/paged view
  function back_redirect(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    parse_str((string)($_POST['return'] ?? ''), $ret);
    $keep = [];
    foreach (['q', 'category', 'status', 'author', 'sort', 'page'] as $k) {
      if (isset($ret[$k]) && is_scalar($ret[$k]) && $ret[$k] !== '') { $keep[$k] = (string)$ret[$k]; }
    }
    header('Location: all-recipes.php' . ($keep ? '?' . http_build_query($keep) : ''));
    exit;
  }
  function clean_ids($ids): array {
    $ids = is_array($ids) ? $ids : [];
    return array_values(array_unique(array_filter(array_map('intval', $ids), fn($i) => $i > 0)));
  }
  function publish_recipes(PDO $db, array $ids): int {
    if (!$ids) return 0;
    $in = implode(',', array_fill(0, count($ids), '?'));
    $st = $db->prepare("UPDATE recipes SET status = 'published', published_at = COALESCE(published_at, NOW()) WHERE recipe_id IN ($in) AND status <> 'published'");
    $st->execute($ids);
    return $st->rowCount();
  }
  function unpublish_recipes(PDO $db, array $ids): int {
    if (!$ids) return 0;
    $in = implode(',', array_fill(0, count($ids), '?'));
    $st = $db->prepare("UPDATE recipes SET status = 'draft' WHERE recipe_id IN ($in) AND status = 'published'");
    $st->execute($ids);
    return $st->rowCount();
  }
  function delete_recipes(PDO $db, array $ids): int {
    if (!$ids) return 0;
    $in = implode(',', array_fill(0, count($ids), '?'));
    $sel = $db->prepare("SELECT cover_image FROM recipes WHERE recipe_id IN ($in)");
    $sel->execute($ids);
    $covers = $sel->fetchAll(PDO::FETCH_COLUMN);
    $del = $db->prepare("DELETE FROM recipes WHERE recipe_id IN ($in)");   // ingredients, steps, nutrition and comments go with it (ON DELETE CASCADE)
    $del->execute($ids);
    $n = $del->rowCount();
    foreach ($covers as $c) {
      if ($c) { $f = __DIR__ . '/uploads/' . basename($c); if (is_file($f)) { @unlink($f); } }
    }
    return $n;
  }

  // ─── Handle POST actions ───
  $errors = [];
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
      http_response_code(403);
      die('Invalid request. Please go back, refresh the page and try again.');
    }
    $action = $_POST['action'] ?? '';
    try {
      if ($action === 'publish' || $action === 'draft' || $action === 'delete') {
        $ids = clean_ids([$_POST['recipe_id'] ?? 0]);
        if ($action === 'publish')      { $n = publish_recipes($db, $ids);   back_redirect($n ? 'success' : 'error', $n ? 'Recipe published.' : 'Nothing changed.'); }
        elseif ($action === 'draft')    { $n = unpublish_recipes($db, $ids); back_redirect($n ? 'success' : 'error', $n ? 'Recipe moved back to draft.' : 'Nothing changed.'); }
        else                            { $n = delete_recipes($db, $ids);    back_redirect($n ? 'success' : 'error', $n ? 'Recipe deleted.' : 'That recipe no longer exists.'); }
      }
      if ($action === 'bulk_publish') {
        $n = publish_recipes($db, clean_ids($_POST['ids'] ?? []));
        back_redirect($n ? 'success' : 'error', $n ? "$n recipe" . ($n === 1 ? '' : 's') . ' published.' : 'Nothing changed.');
      }
      if ($action === 'bulk_delete') {
        $n = delete_recipes($db, clean_ids($_POST['ids'] ?? []));
        back_redirect($n ? 'success' : 'error', $n ? "$n recipe" . ($n === 1 ? '' : 's') . ' deleted.' : 'Nothing was deleted.');
      }
    } catch (Throwable $ex) {
      error_log('All-recipes action failed: ' . $ex->getMessage());
      $errors[] = 'Something went wrong. Nothing was changed. Please try again.';
    }
  }

  $flash = $_SESSION['flash'] ?? null;
  unset($_SESSION['flash']);

  // ─── Filters (GET) ───
  $q        = trim($_GET['q'] ?? '');
  $catId    = (int)($_GET['category'] ?? 0);
  $status   = in_array($_GET['status'] ?? '', ['published', 'pending', 'draft'], true) ? $_GET['status'] : '';
  $authorId = (int)($_GET['author'] ?? 0);
  $sort     = in_array($_GET['sort'] ?? 'newest', ['newest', 'oldest', 'az', 'za'], true) ? ($_GET['sort'] ?? 'newest') : 'newest';
  $orderBy  = ['newest' => 'r.created_at DESC, r.recipe_id DESC', 'oldest' => 'r.created_at ASC, r.recipe_id ASC',
               'az' => 'r.title ASC', 'za' => 'r.title DESC'][$sort];

  $where = []; $params = [];
  if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where[] = '(r.title LIKE ? OR r.short_description LIKE ? OR a.full_name LIKE ?)';
    array_push($params, $like, $like, $like);
  }
  if ($catId)    { $where[] = 'r.category_id = ?'; $params[] = $catId; }
  if ($status)   { $where[] = 'r.status = ?';      $params[] = $status; }
  if ($authorId) { $where[] = 'r.author_id = ?';   $params[] = $authorId; }
  $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

  $from = "FROM recipes r
           LEFT JOIN categories c ON c.category_id = r.category_id
           LEFT JOIN admins a     ON a.admin_id    = r.author_id";
  $cols = "r.recipe_id, r.title, r.short_description, r.cover_image, r.cover_image_alt, r.status, r.servings, r.difficulty, r.created_at,
           r.prep_time_value, r.prep_time_unit, r.cook_time_value, r.cook_time_unit,
           c.name AS category_name, c.icon AS category_icon, a.full_name AS author_name";

  // ─── CSV export (respects the current filters) ───
  if (($_GET['export'] ?? '') === 'csv') {
    $st = $db->prepare("SELECT $cols $from $whereSql ORDER BY $orderBy");
    $st->execute($params);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="recipes-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Title', 'Category', 'Author', 'Status', 'Prep', 'Cook', 'Servings', 'Difficulty', 'Created'], ',', '"', '\\');
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
      fputcsv($out, [csvSafe((string)$r['title']), (string)$r['category_name'], csvSafe((string)$r['author_name']), $r['status'],
                     fmtMinutes(mins($r['prep_time_value'], $r['prep_time_unit'])), fmtMinutes(mins($r['cook_time_value'], $r['cook_time_unit'])),
                     $r['servings'], $r['difficulty'], $r['created_at']], ',', '"', '\\');
    }
    fclose($out);
    exit;
  }

  // ─── Paging ───
  $perPage = 10;
  $cnt = $db->prepare("SELECT COUNT(*) $from $whereSql");
  $cnt->execute($params);
  $totalRows  = (int)$cnt->fetchColumn();
  $totalPages = max(1, (int)ceil($totalRows / $perPage));
  $page       = min(max(1, (int)($_GET['page'] ?? 1)), $totalPages);
  $offset     = ($page - 1) * $perPage;

  $st = $db->prepare("SELECT $cols $from $whereSql ORDER BY $orderBy LIMIT $perPage OFFSET $offset");
  $st->execute($params);
  $recipes = $st->fetchAll(PDO::FETCH_ASSOC);

  // ─── Lookups + stats (not affected by the filters) ───
  $categories = $db->query("SELECT category_id, name, icon FROM categories WHERE is_active = 1 ORDER BY sort_order, name")->fetchAll(PDO::FETCH_ASSOC);
  $authors    = $db->query("SELECT DISTINCT a.admin_id, a.full_name FROM admins a JOIN recipes r ON r.author_id = a.admin_id ORDER BY a.full_name")->fetchAll(PDO::FETCH_ASSOC);
  $stats = $db->query("
    SELECT COUNT(*) AS total,
           COALESCE(SUM(status = 'published'), 0) AS published,
           COALESCE(SUM(status = 'pending'), 0)   AS pending,
           COALESCE(SUM(status = 'draft'), 0)     AS drafts
    FROM recipes
  ")->fetch(PDO::FETCH_ASSOC);

  $filtersActive = ($q !== '' || $catId || $status || $authorId);
  $returnQs = http_build_query(array_filter(['q' => $q, 'category' => $catId, 'status' => $status, 'author' => $authorId, 'sort' => $sort !== 'newest' ? $sort : '', 'page' => $page > 1 ? $page : ''], fn($v) => $v !== '' && $v !== 0));

  // cover image: the form stores just the filename in /uploads next to this page
  function cover_html(array $r): string {
    if ($r['cover_image']) {
      return '<img src="uploads/' . e(basename($r['cover_image'])) . '" alt="' . e($r['cover_image_alt'] ?: $r['title']) . '" loading="lazy" onerror="imgFallback(this)">';
    }
    return '<i class="bi ' . e($r['category_icon'] ?: 'bi-journal-richtext') . '"></i>';
  }
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link rel="shortcut icon" href="../Project Assets/favicon-thread.svg" type="image/x-icon">
  <link rel="stylesheet" href="./Assets/css/all.css">
  <title>Admin Panel - All Recipes</title>
  <style>
    .alert-box{display:flex;flex-direction:column;gap:0.3rem;padding:0.85rem 1rem;border-radius:10px;font-size:0.84rem;margin-bottom:1.25rem;line-height:1.5;}
    .alert-success-box{background:rgba(34,197,94,0.1);color:#15803d;border:1px solid rgba(34,197,94,0.25);}
    .alert-error-box{background:rgba(239,68,68,0.1);color:#dc2626;border:1px solid rgba(239,68,68,0.25);}
    a.topbar-icon-btn,a.cat-nav-item,a.page-btn{text-decoration:none;}
    a.page-btn{display:inline-flex;align-items:center;justify-content:center;}
    .page-btn.disabled{opacity:.35;pointer-events:none;}
    .page-gap{display:flex;align-items:center;padding:0 4px;color:var(--text-muted);font-size:0.8rem;}

    /* images: always fill their frame so uploaded covers show properly */
    .recipe-img{overflow:hidden;color:var(--bark);}
    .recipe-img img{width:100%;height:100%;object-fit:cover;display:block;}
    .recipe-card-img{position:relative;overflow:hidden;color:var(--bark);font-size:2rem;}
    .recipe-card-img img{width:100%;height:100%;object-fit:cover;display:block;}
    .recipe-title-cell{font-weight:600;color:var(--bark-dark);}
    .recipe-card-title{font-family:'DM Sans',sans-serif;}

    .row-actions{display:flex;gap:0.3rem;}
    .row-actions form{display:inline;}
    .icon-btn.good:hover{background:rgba(34,197,94,0.1);border-color:#22c55e;color:#16a34a;}
    .icon-btn.warn:hover{background:rgba(249,115,22,0.1);border-color:#f97316;color:#ea580c;}
    .icon-btn.del:hover{background:rgba(239,68,68,0.1);border-color:#ef4444;color:#dc2626;}
    .row-check{width:16px;height:16px;accent-color:var(--bark);cursor:pointer;}
    .card-check{position:absolute;top:8px;left:8px;z-index:2;}
    .toolbar-filters .filter-select{max-width:170px;}
    .clear-link{font-size:0.8rem;color:var(--bark);font-weight:600;text-decoration:none;white-space:nowrap;}
  </style>
</head>
<body>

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
      <span class="topbar-title">All Recipes</span>
      <div class="topbar-right">
        <a href="pending.php" class="topbar-icon-btn" title="Pending approvals">
          <i class="bi bi-bell"></i>
          <?php if (($sbPending ?? 0) > 0): ?><span class="notif-dot"></span><?php endif; ?>
        </a>
        <div class="topbar-profile"><?= e(getInitials($_SESSION['admin_name'] ?? '')) ?></div>
      </div>
    </header>

    <!-- CATEGORIES BAR -->
    <div class="cat-bar-nav">
      <a class="cat-nav-item<?= $catId ? '' : ' active' ?>" href="<?= e(qs(['category' => null, 'page' => null])) ?>">All</a>
      <?php foreach ($categories as $c): ?>
        <a class="cat-nav-item<?= $catId === (int)$c['category_id'] ? ' active' : '' ?>" href="<?= e(qs(['category' => (int)$c['category_id'], 'page' => null])) ?>"><i class="bi <?= e($c['icon'] ?: 'bi-tag') ?>"></i> <?= e($c['name']) ?></a>
      <?php endforeach; ?>
    </div>

    <!-- CONTENT -->
    <div class="content">

      <!-- Page Header -->
      <div class="page-header">
        <div>
          <div class="breadcrumb">
            <a href="dashboard.php">Dashboard</a>
            <i class="bi bi-chevron-right"></i>
            <span>All Recipes</span>
          </div>
          <h1 class="page-title">All Recipes</h1>
          <p class="page-sub">Manage, filter, and publish your recipe collection.</p>
        </div>
        <div class="header-actions">
          <a href="<?= e(qs(['export' => 'csv'])) ?>" class="btn btn-ghost"><i class="bi bi-download"></i> Export</a>
          <a href="create-recipe.php" class="btn btn-primary"><i class="bi bi-plus-lg"></i> New Recipe</a>
        </div>
      </div>

      <?php if ($flash): ?>
        <div class="alert-box <?= $flash['type'] === 'success' ? 'alert-success-box' : 'alert-error-box' ?>">
          <div><i class="bi bi-<?= $flash['type'] === 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i> <?= e($flash['message']) ?></div>
        </div>
      <?php endif; ?>
      <?php foreach ($errors as $error): ?>
        <div class="alert-box alert-error-box"><div><i class="bi bi-exclamation-circle"></i> <?= e($error) ?></div></div>
      <?php endforeach; ?>

      <!-- Mini Stats -->
      <div class="stats-row">
        <div class="mini-stat">
          <div class="mini-stat-icon gold"><i class="bi bi-journal-richtext"></i></div>
          <div><div class="mini-stat-val"><?= (int)$stats['total'] ?></div><div class="mini-stat-label">Total Recipes</div></div>
        </div>
        <div class="mini-stat">
          <div class="mini-stat-icon green"><i class="bi bi-check-circle"></i></div>
          <div><div class="mini-stat-val"><?= (int)$stats['published'] ?></div><div class="mini-stat-label">Published</div></div>
        </div>
        <div class="mini-stat">
          <div class="mini-stat-icon orange"><i class="bi bi-clock-history"></i></div>
          <div><div class="mini-stat-val"><?= (int)$stats['pending'] ?></div><div class="mini-stat-label">Pending</div></div>
        </div>
        <div class="mini-stat">
          <div class="mini-stat-icon red"><i class="bi bi-file-earmark"></i></div>
          <div><div class="mini-stat-val"><?= (int)$stats['drafts'] ?></div><div class="mini-stat-label">Drafts</div></div>
        </div>
      </div>

      <!-- Toolbar (filters reload the page, so paging and counts stay correct) -->
      <form class="toolbar" method="GET" action="all-recipes.php" id="filterForm">
        <?php if ($catId): ?><input type="hidden" name="category" value="<?= $catId ?>"><?php endif; ?>
        <div class="toolbar-search">
          <i class="bi bi-search"></i>
          <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search recipes... (press Enter)" />
        </div>
        <div class="toolbar-filters">
          <select class="filter-select" name="status" onchange="this.form.submit()">
            <option value="">All Statuses</option>
            <option value="published" <?= $status === 'published' ? 'selected' : '' ?>>Published</option>
            <option value="pending"   <?= $status === 'pending'   ? 'selected' : '' ?>>Pending</option>
            <option value="draft"     <?= $status === 'draft'     ? 'selected' : '' ?>>Draft</option>
          </select>
          <select class="filter-select" name="author" onchange="this.form.submit()">
            <option value="">All Authors</option>
            <?php foreach ($authors as $a): ?>
              <option value="<?= (int)$a['admin_id'] ?>" <?= $authorId === (int)$a['admin_id'] ? 'selected' : '' ?>><?= e($a['full_name']) ?></option>
            <?php endforeach; ?>
          </select>
          <select class="filter-select" name="sort" onchange="this.form.submit()">
            <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Sort: Newest</option>
            <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>Sort: Oldest</option>
            <option value="az"     <?= $sort === 'az'     ? 'selected' : '' ?>>Sort: A–Z</option>
            <option value="za"     <?= $sort === 'za'     ? 'selected' : '' ?>>Sort: Z–A</option>
          </select>
        </div>
        <div class="toolbar-right">
          <?php if ($filtersActive): ?><a class="clear-link" href="all-recipes.php"><i class="bi bi-x-circle"></i> Clear filters</a><?php endif; ?>
          <div class="view-toggle">
            <button type="button" class="view-btn active" id="tableViewBtn" onclick="setView('table')" title="Table view"><i class="bi bi-list-ul"></i></button>
            <button type="button" class="view-btn" id="gridViewBtn" onclick="setView('grid')" title="Grid view"><i class="bi bi-grid-3x3-gap"></i></button>
          </div>
        </div>
      </form>

      <!-- Main Card -->
      <div class="card">
        <div class="card-header">
          <div class="card-title">Recipe Collection</div>
          <div style="display:flex;gap:0.5rem;align-items:center;">
            <span style="font-size:0.78rem;color:var(--text-muted);">
              <?= $totalRows ? 'Showing ' . ($offset + 1) . '–' . ($offset + count($recipes)) . ' of ' . $totalRows : 'No results' ?>
            </span>
            <button type="button" class="btn btn-ghost btn-sm" onclick="selectAllOnPage()"><i class="bi bi-check2-all"></i> Select All</button>
          </div>
        </div>

        <!-- Bulk Action Bar -->
        <div class="bulk-bar" id="bulkBar">
          <span id="bulkCount">0 selected</span>
          <div class="bulk-bar-actions">
            <button type="button" class="bulk-btn bulk-btn-gold" onclick="bulkSubmit('bulk_publish')"><i class="bi bi-check-lg"></i> Publish</button>
            <button type="button" class="bulk-btn bulk-btn-danger" onclick="bulkSubmit('bulk_delete')"><i class="bi bi-trash3"></i> Delete</button>
            <button type="button" class="bulk-btn bulk-btn-ghost" onclick="clearSelection()"><i class="bi bi-x"></i> Clear</button>
          </div>
        </div>
        <form id="bulkForm" method="POST" action="all-recipes.php" style="display:none;">
          <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
          <input type="hidden" name="return" value="<?= e($returnQs) ?>">
          <input type="hidden" name="action" id="bulkAction" value="">
        </form>

        <?php if (!$recipes): ?>
          <div class="empty-state">
            <div class="empty-icon"><i class="bi bi-journal-richtext"></i></div>
            <?php if ($filtersActive): ?>
              <div class="empty-title">No recipes match your filters</div>
              <div class="empty-sub"><a href="all-recipes.php">Clear the filters</a> to see everything.</div>
            <?php else: ?>
              <div class="empty-title">No recipes yet</div>
              <div class="empty-sub"><a href="create-recipe.php">Add your first recipe</a> to get started.</div>
            <?php endif; ?>
          </div>
        <?php else: ?>

        <!-- TABLE VIEW -->
        <div id="tableView">
          <div class="table-wrap">
            <table id="recipesTable">
              <thead>
                <tr>
                  <th style="width:36px;"><input type="checkbox" class="row-check" id="selectAllBox" onchange="toggleSelectAll(this)" aria-label="Select all on this page"></th>
                  <th>Recipe</th>
                  <th>Category</th>
                  <th>Author</th>
                  <th>Cook Time</th>
                  <th>Status</th>
                  <th>Date</th>
                  <th style="width:110px;">Actions</th>
                </tr>
              </thead>
              <tbody id="recipesBody">
                <?php foreach ($recipes as $r): ?>
                  <?php
                    [$badgeClass, $badgeText] = statusBadge($r['status']);
                    $cook = mins($r['cook_time_value'], $r['cook_time_unit']);
                    $prep = mins($r['prep_time_value'], $r['prep_time_unit']);
                    $author = $r['author_name'] ?: 'Unknown';
                    $id = (int)$r['recipe_id'];
                  ?>
                  <tr>
                    <td><input type="checkbox" class="row-check" value="<?= $id ?>" onchange="onCheck(this)" aria-label="Select <?= e($r['title']) ?>"></td>
                    <td>
                      <div class="recipe-thumb">
                        <div class="recipe-img"><?= cover_html($r) ?></div>
                        <div>
                          <div class="recipe-title-cell"><?= e($r['title']) ?></div>
                          <div class="recipe-meta-cell"><?= (int)$r['servings'] ?> servings · <?= e($r['difficulty']) ?></div>
                        </div>
                      </div>
                    </td>
                    <td><span class="badge badge-cat"><?= e($r['category_name'] ?: 'Uncategorised') ?></span></td>
                    <td>
                      <div class="author-cell">
                        <div class="author-ava"><?= e(getInitials($author)) ?></div>
                        <span><?= e($author) ?></span>
                      </div>
                    </td>
                    <td style="font-size:.82rem;color:var(--text-sub);"><?= e(fmtMinutes($cook ?: $prep)) ?></td>
                    <td><span class="badge <?= $badgeClass ?>"><?= $badgeText ?></span></td>
                    <td style="font-size:.78rem;color:var(--text-muted);white-space:nowrap;"><?= e(date('M j, Y', strtotime($r['created_at']))) ?></td>
                    <td>
                      <div class="row-actions">
                        <?php if ($r['status'] === 'published'): ?>
                          <form method="POST" action="all-recipes.php">
                            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="return" value="<?= e($returnQs) ?>">
                            <input type="hidden" name="action" value="draft"><input type="hidden" name="recipe_id" value="<?= $id ?>">
                            <button type="submit" class="icon-btn warn" title="Unpublish (move to draft)"><i class="bi bi-eye-slash"></i></button>
                          </form>
                        <?php else: ?>
                          <form method="POST" action="all-recipes.php">
                            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="return" value="<?= e($returnQs) ?>">
                            <input type="hidden" name="action" value="publish"><input type="hidden" name="recipe_id" value="<?= $id ?>">
                            <button type="submit" class="icon-btn good" title="Publish"><i class="bi bi-check-lg"></i></button>
                          </form>
                        <?php endif; ?>
                        <form method="POST" action="all-recipes.php" onsubmit="return confirm('Delete this recipe? This cannot be undone.');">
                          <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="return" value="<?= e($returnQs) ?>">
                          <input type="hidden" name="action" value="delete"><input type="hidden" name="recipe_id" value="<?= $id ?>">
                          <button type="submit" class="icon-btn del" title="Delete"><i class="bi bi-trash3"></i></button>
                        </form>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>

        <!-- GRID VIEW -->
        <div class="recipes-grid" id="gridView">
          <?php foreach ($recipes as $r): ?>
            <?php
              [$badgeClass, $badgeText] = statusBadge($r['status']);
              $cook = mins($r['cook_time_value'], $r['cook_time_unit']);
              $prep = mins($r['prep_time_value'], $r['prep_time_unit']);
              $author = $r['author_name'] ?: 'Unknown';
              $id = (int)$r['recipe_id'];
            ?>
            <div class="recipe-card">
              <div class="recipe-card-img">
                <input type="checkbox" class="row-check card-check" value="<?= $id ?>" onchange="onCheck(this)" aria-label="Select <?= e($r['title']) ?>">
                <?= cover_html($r) ?>
                <span class="card-status badge <?= $badgeClass ?>"><?= $badgeText ?></span>
              </div>
              <div class="recipe-card-body">
                <div class="recipe-card-title"><?= e($r['title']) ?></div>
                <div class="recipe-card-meta">
                  <span><i class="bi bi-stopwatch"></i> <?= e(fmtMinutes($cook ?: $prep)) ?></span>
                  <span><i class="bi bi-people"></i> <?= (int)$r['servings'] ?></span>
                  <span class="badge badge-cat"><?= e($r['category_name'] ?: 'Uncategorised') ?></span>
                </div>
                <div class="recipe-card-footer">
                  <div class="author-cell">
                    <div class="author-ava"><?= e(getInitials($author)) ?></div>
                    <span style="font-size:.75rem;"><?= e($author) ?></span>
                  </div>
                  <div class="row-actions">
                    <?php if ($r['status'] === 'published'): ?>
                      <form method="POST" action="all-recipes.php">
                        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="return" value="<?= e($returnQs) ?>">
                        <input type="hidden" name="action" value="draft"><input type="hidden" name="recipe_id" value="<?= $id ?>">
                        <button type="submit" class="icon-btn warn" title="Unpublish (move to draft)"><i class="bi bi-eye-slash"></i></button>
                      </form>
                    <?php else: ?>
                      <form method="POST" action="all-recipes.php">
                        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="return" value="<?= e($returnQs) ?>">
                        <input type="hidden" name="action" value="publish"><input type="hidden" name="recipe_id" value="<?= $id ?>">
                        <button type="submit" class="icon-btn good" title="Publish"><i class="bi bi-check-lg"></i></button>
                      </form>
                    <?php endif; ?>
                    <form method="POST" action="all-recipes.php" onsubmit="return confirm('Delete this recipe? This cannot be undone.');">
                      <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="return" value="<?= e($returnQs) ?>">
                      <input type="hidden" name="action" value="delete"><input type="hidden" name="recipe_id" value="<?= $id ?>">
                      <button type="submit" class="icon-btn del" title="Delete"><i class="bi bi-trash3"></i></button>
                    </form>
                  </div>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>

        <!-- Pagination -->
        <?php if ($totalPages > 1): ?>
          <div class="pagination">
            <div class="pagination-info">Showing <?= $offset + 1 ?>–<?= $offset + count($recipes) ?> of <?= $totalRows ?> recipes</div>
            <div class="pagination-btns">
              <a class="page-btn<?= $page <= 1 ? ' disabled' : '' ?>" href="<?= e(qs(['page' => $page - 1])) ?>" aria-label="Previous page"><i class="bi bi-chevron-left"></i></a>
              <?php foreach (pageWindow($page, $totalPages) as $n): ?>
                <?php if ($n === '…'): ?><span class="page-gap">…</span>
                <?php else: ?><a class="page-btn<?= $n === $page ? ' active' : '' ?>" href="<?= e(qs(['page' => $n])) ?>"><?= $n ?></a><?php endif; ?>
              <?php endforeach; ?>
              <a class="page-btn<?= $page >= $totalPages ? ' disabled' : '' ?>" href="<?= e(qs(['page' => $page + 1])) ?>" aria-label="Next page"><i class="bi bi-chevron-right"></i></a>
            </div>
          </div>
        <?php endif; ?>

        <?php endif; ?>
      </div>

    </div><!-- /content -->
  </div><!-- /layout -->

  <script>
    // if an image file is missing or broken, show an icon instead of a broken picture
    function imgFallback(img) {
      const i = document.createElement('i');
      i.className = 'bi bi-image';
      img.replaceWith(i);
    }

    // ── Table / grid view (remembered between visits) ──
    function setView(v) {
      const table = document.getElementById('tableView'), grid = document.getElementById('gridView');
      if (!table || !grid) return;
      table.style.display = v === 'grid' ? 'none' : '';
      grid.style.display  = v === 'grid' ? 'grid' : 'none';
      document.getElementById('tableViewBtn').classList.toggle('active', v !== 'grid');
      document.getElementById('gridViewBtn').classList.toggle('active', v === 'grid');
      try { localStorage.setItem('recipesView', v); } catch (e) {}
    }
    try { setView(localStorage.getItem('recipesView') === 'grid' ? 'grid' : 'table'); } catch (e) { setView('table'); }

    // ── Selection + bulk actions (table and grid checkboxes stay in sync) ──
    function selectedIds() {
      return Array.from(new Set(Array.from(document.querySelectorAll('.row-check:checked'))
        .map(c => c.value).filter(v => v !== '' && v !== 'on')));
    }
    function updateBulk() {
      const n = selectedIds().length;
      document.getElementById('bulkBar').classList.toggle('visible', n > 0);
      document.getElementById('bulkCount').textContent = n + ' selected';
      const all = document.querySelectorAll('#recipesBody .row-check');
      const box = document.getElementById('selectAllBox');
      if (box) box.checked = all.length > 0 && Array.from(all).every(c => c.checked);
    }
    function onCheck(el) {
      document.querySelectorAll('.row-check[value="' + el.value + '"]').forEach(c => c.checked = el.checked);
      updateBulk();
    }
    function toggleSelectAll(box) {
      document.querySelectorAll('.row-check').forEach(c => { if (c.value && c.value !== 'on') c.checked = box.checked; });
      updateBulk();
    }
    function selectAllOnPage() {
      const rows = Array.from(document.querySelectorAll('#recipesBody .row-check'));
      const allOn = rows.length > 0 && rows.every(c => c.checked);
      document.querySelectorAll('.row-check').forEach(c => { if (c.value && c.value !== 'on') c.checked = !allOn; });
      updateBulk();
    }
    function clearSelection() {
      document.querySelectorAll('.row-check').forEach(c => c.checked = false);
      updateBulk();
    }
    function bulkSubmit(action) {
      const ids = selectedIds();
      if (!ids.length) return;
      const msg = action === 'bulk_delete'
        ? 'Delete ' + ids.length + ' recipe' + (ids.length === 1 ? '' : 's') + '? This cannot be undone.'
        : 'Publish ' + ids.length + ' recipe' + (ids.length === 1 ? '' : 's') + '?';
      if (!confirm(msg)) return;
      const form = document.getElementById('bulkForm');
      form.querySelectorAll('input[name="ids[]"]').forEach(i => i.remove());
      ids.forEach(id => {
        const h = document.createElement('input');
        h.type = 'hidden'; h.name = 'ids[]'; h.value = id;
        form.appendChild(h);
      });
      document.getElementById('bulkAction').value = action;
      form.submit();
    }
  </script>
</body>
</html>