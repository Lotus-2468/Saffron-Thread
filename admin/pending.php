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
  function flash_redirect(string $type, string $message): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
    header('Location: pending.php');
    exit;
  }
  function agoFromMinutes(int $m): string {
    if ($m < 1)     return 'just now';
    if ($m < 60)    return $m . ' min ago';
    if ($m < 1440)  return floor($m / 60) . ' hr ago';
    if ($m < 2880)  return 'yesterday';
    return floor($m / 1440) . ' days ago';
  }
  function durationMinutes($value, string $unit): int {
    return (int)$value * ($unit === 'hours' ? 60 : 1);
  }
  function fmtMinutes(int $m): string {
    if ($m <= 0)   return '—';
    if ($m < 60)   return $m . ' min';
    $h = intdiv($m, 60); $r = $m % 60;
    return $h . ' hr' . ($r ? ' ' . $r . ' min' : '');
  }
  function csvSafe(string $v): string {
    return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
  }
  // How long a recipe has waited decides its priority: 3+ days high, 1+ day medium, otherwise low
  function priorityFor(int $waitedMin): string {
    return $waitedMin >= 4320 ? 'high' : ($waitedMin >= 1440 ? 'medium' : 'low');
  }

  // recipe_reviews is optional (sql/recipe_reviews.sql). Without it everything works except notes + monthly stats.
  $reviewsOk = (bool)$db->query("SHOW TABLES LIKE 'recipe_reviews'")->fetchColumn();

  // Approve = publish. Reject = send back to draft (the status column has no "rejected" value).
  function decide(PDO $db, array $ids, string $decision, ?string $notes, int $adminId, bool $logReviews): int {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($i) => $i > 0)));
    if (!$ids) { return 0; }
    $done = 0;
    $db->beginTransaction();
    try {
      $find = $db->prepare("SELECT TIMESTAMPDIFF(MINUTE, created_at, NOW()) AS waited FROM recipes WHERE recipe_id = ? AND status = 'pending' FOR UPDATE");
      $pub  = $db->prepare("UPDATE recipes SET status = 'published', published_at = COALESCE(published_at, NOW()) WHERE recipe_id = ?");
      $back = $db->prepare("UPDATE recipes SET status = 'draft' WHERE recipe_id = ?");
      $log  = $logReviews
        ? $db->prepare("INSERT INTO recipe_reviews (recipe_id, admin_id, decision, notes, waited_minutes) VALUES (?, ?, ?, ?, ?)")
        : null;

      foreach ($ids as $id) {
        $find->execute([$id]);
        $row = $find->fetch(PDO::FETCH_ASSOC);
        if (!$row) { continue; }                       // someone else already handled it
        ($decision === 'approved' ? $pub : $back)->execute([$id]);
        if ($log) { $log->execute([$id, $adminId, $decision, $notes ?: null, (int)$row['waited']]); }
        $done++;
      }
      $db->commit();
    } catch (Throwable $ex) {
      if ($db->inTransaction()) { $db->rollBack(); }
      throw $ex;
    }
    return $done;
  }

  // ─── CSV export (GET ?export=csv) ───
  if (($_GET['export'] ?? '') === 'csv') {
    $rows = $db->query("
      SELECT r.title, a.full_name AS author, c.name AS category, r.created_at
      FROM recipes r
      LEFT JOIN admins a ON a.admin_id = r.author_id
      LEFT JOIN categories c ON c.category_id = r.category_id
      WHERE r.status = 'pending' ORDER BY r.created_at ASC
    ")->fetchAll(PDO::FETCH_ASSOC);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="pending-recipes-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Recipe', 'Author', 'Category', 'Submitted'], ',', '"', '\\');
    foreach ($rows as $r) {
      fputcsv($out, [csvSafe((string)$r['title']), csvSafe((string)$r['author']), (string)$r['category'], $r['created_at']], ',', '"', '\\');
    }
    fclose($out);
    exit;
  }

  $errors = [];
  $flash  = $_SESSION['flash'] ?? null;
  unset($_SESSION['flash']);

  // ─── Handle POST ───
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
      http_response_code(403);
      die('Invalid request. Please go back, refresh the page and try again.');
    }

    $action  = $_POST['action'] ?? '';
    $adminId = (int)$_SESSION['admin_id'];
    $notes   = $reviewsOk ? mb_substr(trim($_POST['notes'] ?? ''), 0, 1000) : null;

    try {
      if ($action === 'approve' || $action === 'reject') {
        $n = decide($db, [(int)($_POST['recipe_id'] ?? 0)], $action === 'approve' ? 'approved' : 'rejected', $notes, $adminId, $reviewsOk);
        if ($n) {
          flash_redirect('success', $action === 'approve' ? 'Recipe approved and published.' : 'Recipe sent back to draft.');
        }
        flash_redirect('error', 'That recipe is no longer pending.');
      }

      if ($action === 'bulk_approve' || $action === 'bulk_reject') {
        $ids = $_POST['ids'] ?? [];
        $ids = is_array($ids) ? $ids : [];
        $n = decide($db, $ids, $action === 'bulk_approve' ? 'approved' : 'rejected', null, $adminId, $reviewsOk);
        $verb = $action === 'bulk_approve' ? 'approved and published' : 'sent back to draft';
        flash_redirect($n ? 'success' : 'error', $n ? "$n recipe" . ($n === 1 ? '' : 's') . " $verb." : 'Nothing was changed. Those recipes are no longer pending.');
      }

      if ($action === 'approve_all') {
        $ids = $db->query("SELECT recipe_id FROM recipes WHERE status = 'pending'")->fetchAll(PDO::FETCH_COLUMN);
        $n = decide($db, $ids, 'approved', null, $adminId, $reviewsOk);
        flash_redirect($n ? 'success' : 'error', $n ? "$n recipe" . ($n === 1 ? '' : 's') . ' approved and published.' : 'There was nothing to approve.');
      }
    } catch (Throwable $ex) {
      error_log('Pending action failed: ' . $ex->getMessage());
      $errors[] = 'Something went wrong while saving. Nothing was changed. Please try again.';
    }
  }

  // ─── Fetch pending recipes ───
  $pending = $db->query("
    SELECT r.recipe_id, r.title, r.short_description, r.full_description, r.cover_image,
           r.prep_time_value, r.prep_time_unit, r.cook_time_value, r.cook_time_unit,
           r.servings, r.difficulty, r.created_at,
           TIMESTAMPDIFF(MINUTE, r.created_at, NOW()) AS waited_min,
           c.name AS category_name, c.icon AS category_icon,
           cu.name AS cuisine_name, a.full_name AS author_name
    FROM recipes r
    LEFT JOIN categories c  ON c.category_id = r.category_id
    LEFT JOIN cuisines  cu ON cu.cuisine_id  = r.cuisine_id
    LEFT JOIN admins    a  ON a.admin_id     = r.author_id
    WHERE r.status = 'pending'
    ORDER BY r.created_at DESC
  ")->fetchAll(PDO::FETCH_ASSOC);

  // ingredients + steps for the preview modal
  $ingredientsBy = [];
  $stepsBy       = [];
  if ($pending) {
    $ids = array_column($pending, 'recipe_id');
    $in  = implode(',', array_fill(0, count($ids), '?'));

    $q = $db->prepare("SELECT recipe_id, name, quantity, unit FROM ingredients WHERE recipe_id IN ($in) ORDER BY recipe_id, sort_order, ingredient_id");
    $q->execute($ids);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
      $ingredientsBy[$row['recipe_id']][] = trim(implode(' ', array_filter([$row['quantity'], $row['unit'], $row['name']], fn($v) => $v !== null && $v !== '')));
    }

    $q = $db->prepare("SELECT recipe_id, description FROM steps WHERE recipe_id IN ($in) ORDER BY recipe_id, step_number");
    $q->execute($ids);
    foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
      $stepsBy[$row['recipe_id']][] = $row['description'];
    }
  }

  // data the preview modal reads (built once, rendered safely by JS with textContent)
  $modalData = [];
  foreach ($pending as $p) {
    $id = (int)$p['recipe_id'];
    $modalData[$id] = [
      'id'          => $id,
      'title'       => $p['title'],
      'short'       => $p['short_description'],
      'description' => $p['full_description'],
      'cover'       => $p['cover_image'] ? 'uploads/' . basename($p['cover_image']) : null,
      'category'    => $p['category_name'] ?: 'Uncategorised',
      'cuisine'     => $p['cuisine_name'] ?: '—',
      'author'      => $p['author_name'] ?: 'Unknown',
      'prep'        => fmtMinutes(durationMinutes($p['prep_time_value'], $p['prep_time_unit'])),
      'cook'        => fmtMinutes(durationMinutes($p['cook_time_value'], $p['cook_time_unit'])),
      'servings'    => (int)$p['servings'],
      'difficulty'  => $p['difficulty'],
      'submitted'   => agoFromMinutes((int)$p['waited_min']),
      'ingredients' => $ingredientsBy[$id] ?? [],
      'steps'       => $stepsBy[$id] ?? [],
    ];
  }

  $categories = $db->query("SELECT name, icon FROM categories WHERE is_active = 1 ORDER BY sort_order, name")->fetchAll(PDO::FETCH_ASSOC);

  // ─── Stats ───
  $pendingCount = count($pending);
  $statApproved = $statRejected = $statAvg = '—';
  if ($reviewsOk) {
    $m = $db->query("
      SELECT COALESCE(SUM(decision = 'approved'), 0) AS approved,
             COALESCE(SUM(decision = 'rejected'), 0) AS rejected,
             AVG(waited_minutes) AS avg_wait
      FROM recipe_reviews
      WHERE created_at >= DATE_FORMAT(NOW(), '%Y-%m-01')
    ")->fetch(PDO::FETCH_ASSOC);
    $statApproved = (int)$m['approved'];
    $statRejected = (int)$m['rejected'];
    if ($m['avg_wait'] !== null) {
      $w = (float)$m['avg_wait'];
      $statAvg = $w < 60 ? round($w) . 'm' : ($w < 1440 ? round($w / 60, 1) . 'h' : round($w / 1440, 1) . 'd');
    }
  }
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Pending Approval — Saffron Thread Admin</title>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link rel="stylesheet" href="./Assets/css/pending.css">
  <link rel="shortcut icon" href="../Project Assets/favicon-thread.svg" type="image/x-icon">
  <style>
    .alert-box{display:flex;flex-direction:column;gap:0.3rem;padding:0.85rem 1rem;border-radius:10px;font-size:0.84rem;margin-bottom:1.25rem;line-height:1.5;}
    .alert-success-box{background:rgba(34,197,94,0.1);color:#15803d;border:1px solid rgba(34,197,94,0.25);}
    .alert-error-box{background:rgba(239,68,68,0.1);color:#dc2626;border:1px solid rgba(239,68,68,0.25);}
    .alert-warn-box{background:rgba(249,115,22,0.1);color:#c2410c;border:1px solid rgba(249,115,22,0.25);}
    .pc-thumb{position:relative;font-size:1.6rem;color:var(--text-muted);}
    .pc-check{width:17px;height:17px;accent-color:var(--bark);cursor:pointer;flex-shrink:0;}
    .pc-actions-row form{display:inline;}
    .pc-actions-row .spacer{margin-left:auto;}
    .modal-body h4{font-size:0.78rem;text-transform:uppercase;letter-spacing:0.06em;color:var(--text-muted);margin:1rem 0 0.4rem;}
    .modal-body ul,.modal-body ol{padding-left:1.2rem;font-size:0.85rem;color:var(--text-sub);line-height:1.7;}
    .modal-img img{width:100%;height:100%;object-fit:cover;}
    #noMatch{display:none;}
    @media (max-width:640px){ .pc-actions-row .spacer{display:none;} }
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
      <span class="topbar-title">Pending Approval</span>
      <div class="topbar-right">
        <div class="topbar-profile"><?= e(getInitials($_SESSION['admin_name'] ?? '')) ?></div>
      </div>
    </header>

    <!-- CATEGORIES BAR -->
    <div class="cat-bar-nav">
      <span class="cat-nav-item active" data-cat="all" onclick="filterCat(this,'all')">All</span>
      <?php foreach ($categories as $c): ?>
        <span class="cat-nav-item" data-cat="<?= e($c['name']) ?>" onclick="filterCat(this, this.dataset.cat)"><i class="bi <?= e($c['icon'] ?: 'bi-tag') ?>"></i> <?= e($c['name']) ?></span>
      <?php endforeach; ?>
    </div>

    <!-- CONTENT -->
    <div class="content">

      <!-- Page Header -->
      <div class="page-header">
        <div>
          <div class="breadcrumb">
            <a href="dashboard.php">Dashboard</a><i class="bi bi-chevron-right"></i><span>Pending Approval</span>
          </div>
          <h1 class="page-title">Pending Approval</h1>
          <p class="page-sub">Review and approve or reject submitted recipes before they go live.</p>
        </div>
        <div class="header-actions">
          <form method="POST" action="pending.php" onsubmit="return confirm('Approve and publish all <?= $pendingCount ?> pending recipes?');">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="action" value="approve_all">
            <button type="submit" class="btn btn-approve" <?= $pendingCount ? '' : 'disabled' ?>><i class="bi bi-check-all"></i> Approve All</button>
          </form>
          <a href="pending.php?export=csv" class="btn btn-ghost"><i class="bi bi-download"></i> Export</a>
        </div>
      </div>

      <!-- Alerts -->
      <?php if ($flash): ?>
        <div class="alert-box <?= $flash['type'] === 'success' ? 'alert-success-box' : 'alert-error-box' ?>">
          <div><i class="bi bi-<?= $flash['type'] === 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i> <?= e($flash['message']) ?></div>
        </div>
      <?php endif; ?>
      <?php foreach ($errors as $error): ?>
        <div class="alert-box alert-error-box"><div><i class="bi bi-exclamation-circle"></i> <?= e($error) ?></div></div>
      <?php endforeach; ?>
      <?php if (!$reviewsOk): ?>
        <div class="alert-box alert-warn-box">
          <div><i class="bi bi-database-exclamation"></i> Review history is switched off. Run <strong>sql/recipe_reviews.sql</strong> in phpMyAdmin to save review notes and fill in the monthly stats.</div>
        </div>
      <?php endif; ?>

      <!-- Stats -->
      <div class="stats-row">
        <div class="mini-stat">
          <div class="mini-icon orange"><i class="bi bi-clock-history"></i></div>
          <div><div class="mini-val"><?= $pendingCount ?></div><div class="mini-lbl">Awaiting Review</div></div>
        </div>
        <div class="mini-stat">
          <div class="mini-icon green"><i class="bi bi-check-circle"></i></div>
          <div><div class="mini-val"><?= e($statApproved) ?></div><div class="mini-lbl">Approved This Month</div></div>
        </div>
        <div class="mini-stat">
          <div class="mini-icon red"><i class="bi bi-x-circle"></i></div>
          <div><div class="mini-val"><?= e($statRejected) ?></div><div class="mini-lbl">Rejected This Month</div></div>
        </div>
        <div class="mini-stat">
          <div class="mini-icon blue"><i class="bi bi-hourglass-split"></i></div>
          <div><div class="mini-val"><?= e($statAvg) ?></div><div class="mini-lbl">Avg. Review Time</div></div>
        </div>
      </div>

      <!-- Toolbar -->
      <div class="toolbar">
        <div class="tb-search">
          <i class="bi bi-search"></i>
          <input type="text" id="pendingSearch" placeholder="Search pending recipes..." oninput="renderPending()"/>
        </div>
        <select class="tb-select" id="catFilter" onchange="syncCat(this.value)">
          <option value="all">All Categories</option>
          <?php foreach ($categories as $c): ?><option value="<?= e($c['name']) ?>"><?= e($c['name']) ?></option><?php endforeach; ?>
        </select>
        <select class="tb-select" id="priorityFilter" onchange="renderPending()">
          <option value="all">All Priorities</option>
          <option value="high">High (waiting 3+ days)</option>
          <option value="medium">Medium (1–3 days)</option>
          <option value="low">Low (under 1 day)</option>
        </select>
        <select class="tb-select" id="sortFilter" onchange="renderPending()">
          <option value="newest">Newest First</option>
          <option value="oldest">Oldest First</option>
          <option value="az">A → Z</option>
        </select>
        <div class="tb-right">
          <button type="button" class="btn btn-ghost btn-xs" onclick="selectAllVisible()"><i class="bi bi-check2-all"></i> Select all</button>
          <span id="countLabel" style="font-size:0.8rem;color:var(--text-muted);white-space:nowrap;"></span>
        </div>
      </div>

      <!-- Bulk Bar -->
      <div class="bulk-bar" id="bulkBar">
        <span class="bulk-count" id="bulkCount">0 selected</span>
        <div class="bulk-actions">
          <button type="button" class="btn btn-approve btn-sm" onclick="bulkSubmit('bulk_approve')"><i class="bi bi-check-lg"></i> Approve Selected</button>
          <button type="button" class="btn btn-reject  btn-sm" onclick="bulkSubmit('bulk_reject')"><i class="bi bi-x-lg"></i> Reject Selected</button>
          <button type="button" class="btn btn-ghost-light btn-sm" onclick="clearSel()"><i class="bi bi-x"></i> Clear</button>
        </div>
      </div>
      <form id="bulkForm" method="POST" action="pending.php" style="display:none;">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
        <input type="hidden" name="action" id="bulkAction" value="">
      </form>

      <!-- Pending List (rendered from the database) -->
      <div class="pending-grid" id="pendingGrid">
        <?php foreach ($pending as $p): ?>
          <?php
            $id       = (int)$p['recipe_id'];
            $waited   = (int)$p['waited_min'];
            $priority = priorityFor($waited);
            $total    = durationMinutes($p['prep_time_value'], $p['prep_time_unit']) + durationMinutes($p['cook_time_value'], $p['cook_time_unit']);
            $author   = $p['author_name'] ?: 'Unknown';
            $desc     = $p['short_description'] ?: $p['full_description'];
          ?>
          <div class="pending-card"
               data-id="<?= $id ?>"
               data-title="<?= e(mb_strtolower($p['title'] . ' ' . $author)) ?>"
               data-cat="<?= e($p['category_name'] ?: '') ?>"
               data-priority="<?= $priority ?>"
               data-waited="<?= $waited ?>">
            <div class="pc-inner">
              <div class="pc-strip <?= $priority ?>"></div>
              <div class="pc-thumb">
                <?php if ($p['cover_image']): ?>
                  <img src="uploads/<?= e(basename($p['cover_image'])) ?>" alt="">
                <?php else: ?>
                  <i class="bi bi-image"></i>
                <?php endif; ?>
              </div>
              <div class="pc-body">
                <div class="pc-top">
                  <div class="pc-meta">
                    <span class="badge badge-cat"><?= e($p['category_name'] ?: 'Uncategorised') ?></span>
                    <span class="priority-label <?= $priority ?>"><span class="priority-dot <?= $priority ?>"></span> <?= ucfirst($priority) ?> priority</span>
                  </div>
                  <input type="checkbox" class="pc-check" value="<?= $id ?>" onchange="updateBulk()" aria-label="Select <?= e($p['title']) ?>">
                </div>
                <div class="pc-title"><?= e($p['title']) ?></div>
                <div class="pc-desc"><?= e($desc) ?></div>
                <div class="pc-info-row">
                  <span class="pc-info-item"><i class="bi bi-stopwatch"></i> <?= e(fmtMinutes($total)) ?> total</span>
                  <span class="pc-info-item"><i class="bi bi-people"></i> <?= (int)$p['servings'] ?> servings</span>
                  <span class="pc-info-item"><i class="bi bi-speedometer2"></i> <?= e($p['difficulty']) ?></span>
                  <span class="pc-info-item"><i class="bi bi-clock-history"></i> Submitted <?= e(agoFromMinutes($waited)) ?></span>
                </div>
              </div>
            </div>

            <div class="pc-actions-row">
              <div class="pc-author">
                <div class="pc-author-avatar"><?= e(getInitials($author)) ?></div>
                <div>
                  <div class="pc-author-name"><?= e($author) ?></div>
                  <div class="pc-author-role">Author</div>
                </div>
              </div>
              <span class="spacer"></span>
              <button type="button" class="btn btn-ghost btn-sm" onclick="openPreview(<?= $id ?>)"><i class="bi bi-eye"></i> Preview</button>
              <form method="POST" action="pending.php">
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                <input type="hidden" name="action" value="approve">
                <input type="hidden" name="recipe_id" value="<?= $id ?>">
                <button type="submit" class="btn btn-approve btn-sm"><i class="bi bi-check-lg"></i> Approve</button>
              </form>
              <form method="POST" action="pending.php" onsubmit="return confirm('Reject this recipe? It will be sent back to draft.');">
                <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                <input type="hidden" name="action" value="reject">
                <input type="hidden" name="recipe_id" value="<?= $id ?>">
                <button type="submit" class="btn btn-reject btn-sm"><i class="bi bi-x-lg"></i> Reject</button>
              </form>
            </div>
          </div>
        <?php endforeach; ?>

        <?php if (!$pending): ?>
          <div class="empty-state">
            <div class="empty-icon"><i class="bi bi-check-lg"></i></div>
            <h3>All caught up!</h3>
            <p>There are no recipes waiting for review.</p>
          </div>
        <?php endif; ?>

        <div class="empty-state" id="noMatch">
          <h3>No matches</h3>
          <p>No pending recipes match these filters.</p>
        </div>
      </div>

    </div>
  </div>

  <!-- PREVIEW MODAL -->
  <form id="decisionForm" method="POST" action="pending.php" style="display:none;">
    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
    <input type="hidden" name="recipe_id" id="decisionId" value="">
  </form>

  <div class="modal-overlay" id="modal" onclick="if (event.target === this) closePreview()">
    <div class="modal" id="modalBox">
      <div class="modal-header">
        <div class="modal-title">Recipe Preview</div>
        <button type="button" class="modal-close" onclick="closePreview()"><i class="bi bi-x"></i></button>
      </div>
      <div class="modal-img" id="modalImg"></div>
      <div class="modal-body">
        <div class="pc-meta" id="modalMeta" style="margin-bottom:0.6rem;"></div>
        <div class="modal-recipe-title" id="modalRecipeTitle"></div>
        <div class="modal-desc" id="modalDesc"></div>
        <div class="modal-detail-grid" id="modalDetails"></div>
        <div id="modalLists"></div>
        <?php if ($reviewsOk): ?>
        <div style="margin:1rem 0 0.75rem;">
          <label style="font-size:0.8rem;font-weight:600;color:var(--bark-dark);display:block;margin-bottom:0.4rem;">Review Notes <span style="color:var(--text-muted);font-weight:400;">(optional)</span></label>
          <textarea class="notes-input" name="notes" form="decisionForm" maxlength="1000" placeholder="Add a note about your decision..."></textarea>
        </div>
        <?php endif; ?>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closePreview()">Close</button>
        <button type="submit" form="decisionForm" name="action" value="reject" class="btn btn-reject" onclick="return confirm('Reject this recipe? It will be sent back to draft.');"><i class="bi bi-x-lg"></i> Reject</button>
        <button type="submit" form="decisionForm" name="action" value="approve" class="btn btn-approve"><i class="bi bi-check-lg"></i> Approve</button>
      </div>
    </div>
  </div>

  <script>
    const RECIPES = <?= json_encode($modalData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    function el(tag, cls, text) {
      const n = document.createElement(tag);
      if (cls) n.className = cls;
      if (text !== undefined) n.textContent = text;
      return n;
    }

    // ── Preview modal (all values go in via textContent, so nothing can inject HTML) ──
    function openPreview(id) {
      const r = RECIPES[id];
      if (!r) return;
      document.getElementById('decisionId').value = r.id;

      const img = document.getElementById('modalImg');
      img.textContent = '';
      if (r.cover) { const i = el('img'); i.src = r.cover; i.alt = ''; img.appendChild(i); }
      else img.appendChild(el('i', 'bi bi-image'));

      const meta = document.getElementById('modalMeta');
      meta.textContent = '';
      meta.appendChild(el('span', 'badge badge-cat', r.category));

      document.getElementById('modalRecipeTitle').textContent = r.title;
      document.getElementById('modalDesc').textContent = r.description || r.short || '';

      const grid = document.getElementById('modalDetails');
      grid.textContent = '';
      [['Author', r.author], ['Submitted', r.submitted], ['Cuisine', r.cuisine], ['Difficulty', r.difficulty],
       ['Prep time', r.prep], ['Cook time', r.cook], ['Servings', r.servings]].forEach(([label, val]) => {
        const item = el('div', 'modal-detail-item');
        item.appendChild(el('div', 'modal-detail-label', label));
        item.appendChild(el('div', 'modal-detail-val', String(val)));
        grid.appendChild(item);
      });

      const lists = document.getElementById('modalLists');
      lists.textContent = '';
      if (r.ingredients.length) {
        lists.appendChild(el('h4', '', 'Ingredients'));
        const ul = el('ul');
        r.ingredients.forEach(t => ul.appendChild(el('li', '', t)));
        lists.appendChild(ul);
      }
      if (r.steps.length) {
        lists.appendChild(el('h4', '', 'Steps'));
        const ol = el('ol');
        r.steps.forEach(t => ol.appendChild(el('li', '', t)));
        lists.appendChild(ol);
      }
      document.getElementById('modal').classList.add('open');
    }
    function closePreview() { document.getElementById('modal').classList.remove('open'); }
    document.addEventListener('keydown', e => { if (e.key === 'Escape') closePreview(); });

    // ── Filtering + sorting ──
    let catKey = 'all';
    function filterCat(pill, key) {
      document.querySelectorAll('.cat-nav-item').forEach(i => i.classList.remove('active'));
      pill.classList.add('active');
      catKey = key;
      document.getElementById('catFilter').value = key;
      renderPending();
    }
    function syncCat(key) {
      catKey = key;
      document.querySelectorAll('.cat-nav-item').forEach(i => i.classList.toggle('active', i.dataset.cat === key));
      renderPending();
    }
    function renderPending() {
      const q    = document.getElementById('pendingSearch').value.trim().toLowerCase();
      const prio = document.getElementById('priorityFilter').value;
      const sort = document.getElementById('sortFilter').value;
      const grid = document.getElementById('pendingGrid');
      const cards = Array.from(grid.querySelectorAll('.pending-card'));

      cards.sort((a, b) => {
        if (sort === 'az') return a.dataset.title.localeCompare(b.dataset.title);
        const d = Number(a.dataset.waited) - Number(b.dataset.waited);      // smaller = submitted more recently
        return sort === 'oldest' ? -d : d;
      }).forEach(c => grid.insertBefore(c, document.getElementById('noMatch')));

      let shown = 0;
      cards.forEach(c => {
        const ok = c.dataset.title.includes(q)
                && (catKey === 'all' || c.dataset.cat === catKey)
                && (prio === 'all' || c.dataset.priority === prio);
        c.style.display = ok ? '' : 'none';
        if (ok) shown++;
      });
      document.getElementById('noMatch').style.display = (cards.length > 0 && shown === 0) ? 'block' : 'none';
      document.getElementById('countLabel').textContent = cards.length ? 'Showing ' + shown + ' of ' + cards.length : '';
      updateBulk();
    }

    // ── Selection + bulk actions ──
    function selectedIds() {
      return Array.from(document.querySelectorAll('.pc-check:checked')).map(c => c.value);
    }
    function updateBulk() {
      const n = selectedIds().length;
      document.getElementById('bulkBar').classList.toggle('visible', n > 0);
      document.getElementById('bulkCount').textContent = n + ' selected';
    }
    function selectAllVisible() {
      const boxes = Array.from(document.querySelectorAll('.pending-card')).filter(c => c.style.display !== 'none')
                         .map(c => c.querySelector('.pc-check'));
      const allOn = boxes.length > 0 && boxes.every(b => b.checked);
      boxes.forEach(b => b.checked = !allOn);
      updateBulk();
    }
    function clearSel() {
      document.querySelectorAll('.pc-check').forEach(c => c.checked = false);
      updateBulk();
    }
    function bulkSubmit(action) {
      const ids = selectedIds();
      if (!ids.length) return;
      const verb = action === 'bulk_approve' ? 'Approve and publish' : 'Reject (send back to draft)';
      if (!confirm(verb + ' ' + ids.length + ' recipe' + (ids.length === 1 ? '' : 's') + '?')) return;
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

    renderPending();
  </script>
</body>
</html>