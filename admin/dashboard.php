<?php
  if (session_status() === PHP_SESSION_NONE) { session_start(); }
  require_once './includes/db.php';
  require_once './includes/auth.php';           // redirects to login.php if not signed in

  if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));   // used by the approve/reject buttons below
  }

  // ─── Helpers ───
  if (!function_exists('e')) {
    function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
  }
  function fmtMinutes(int $m): string {
    if ($m < 60) return $m . ' min';
    $h = intdiv($m, 60); $r = $m % 60;
    return $h . ' hr' . ($r ? ' ' . $r . ' min' : '');
  }
  function mins($value, string $unit): int { return (int)$value * ($unit === 'hours' ? 60 : 1); }
  function timeLabel(array $r): string {
    $cook = mins($r['cook_time_value'], $r['cook_time_unit']);
    $prep = mins($r['prep_time_value'], $r['prep_time_unit']);
    if ($cook > 0) return fmtMinutes($cook) . ' cook time';
    if ($prep > 0) return fmtMinutes($prep) . ' prep';
    return 'No time set';
  }
  function statusBadge(string $s): array {
    return ['published' => ['badge-approved', 'Published'],
            'pending'   => ['badge-pending',  'Pending'],
            'draft'     => ['badge-draft',    'Draft']][$s] ?? ['badge-draft', ucfirst($s)];
  }
  // 38×38 thumbnail: the recipe's cover image, otherwise its category icon
  function thumb(?string $cover, ?string $icon): string {
    if ($cover) {
      return '<img src="uploads/' . e(basename($cover)) . '" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:inherit;">';
    }
    return '<i class="bi ' . e($icon ?: 'bi-journal-richtext') . '"></i>';
  }

  // Page numbers to show: first, last, and the current page ±1, with … for gaps
  function pageWindow(int $current, int $total): array {
    $out = [];
    for ($i = 1; $i <= $total; $i++) {
      if ($i === 1 || $i === $total || abs($i - $current) <= 1) { $out[] = $i; }
      elseif (end($out) !== '…') { $out[] = '…'; }
    }
    return $out;
  }

  $isSuper   = ($_SESSION['admin_role'] ?? '') === 'super_admin';
  $firstName = explode(' ', trim($_SESSION['admin_name'] ?? 'there'))[0] ?: 'there';

  // ─── Stat cards ───
  $s = $db->query("
    SELECT
      (SELECT COUNT(*) FROM recipes)                                                                AS total_recipes,
      (SELECT COUNT(*) FROM recipes WHERE created_at >= DATE_FORMAT(NOW(), '%Y-%m-01'))             AS recipes_month,
      (SELECT COUNT(*) FROM recipes WHERE status = 'pending')                                       AS pending,
      (SELECT COUNT(*) FROM categories)                                                             AS categories,
      (SELECT COUNT(*) FROM categories WHERE is_active = 1)                                         AS categories_active,
      (SELECT COUNT(*) FROM categories WHERE created_at >= DATE_FORMAT(NOW(), '%Y-%m-01'))          AS categories_month,
      (SELECT COUNT(*) FROM admins)                                                                 AS admins,
      (SELECT COUNT(*) FROM admins WHERE role = 'super_admin')                                      AS super_admins
  ")->fetch(PDO::FETCH_ASSOC);
  $pendingCount = (int)$s['pending'];

  // ─── Recent recipes + pending queue ───
  $recipeSelect = "
    SELECT r.recipe_id, r.title, r.cover_image, r.status, r.created_at,
           r.prep_time_value, r.prep_time_unit, r.cook_time_value, r.cook_time_unit,
           c.name AS category_name, c.icon AS category_icon, a.full_name AS author_name
    FROM recipes r
    LEFT JOIN categories c ON c.category_id = r.category_id
    LEFT JOIN admins a     ON a.admin_id    = r.author_id
  ";
  $perPage    = 5;
  $totalRows  = (int)$s['total_recipes'];
  $totalPages = max(1, (int)ceil($totalRows / $perPage));
  $page       = min(max(1, (int)($_GET['page'] ?? 1)), $totalPages);   // clamp to a valid page
  $offset     = ($page - 1) * $perPage;
  $recent      = $db->query($recipeSelect . " ORDER BY r.created_at DESC, r.recipe_id DESC LIMIT $perPage OFFSET $offset")->fetchAll(PDO::FETCH_ASSOC);
  $pendingList = $db->query($recipeSelect . " WHERE r.status = 'pending' ORDER BY r.created_at ASC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);

  // ─── Categories breakdown ───
  $catRows = $db->query("
    SELECT c.name, (SELECT COUNT(*) FROM recipes r WHERE r.category_id = c.category_id) AS cnt
    FROM categories c
    WHERE c.is_active = 1
    ORDER BY cnt DESC, c.sort_order ASC, c.name ASC
  ")->fetchAll(PDO::FETCH_ASSOC);
  $uncategorised = (int)$db->query("SELECT COUNT(*) FROM recipes WHERE category_id IS NULL")->fetchColumn();
  if ($uncategorised > 0) { $catRows[] = ['name' => 'Uncategorised', 'cnt' => $uncategorised]; }
  $maxCat  = max(array_merge([0], array_map(fn($r) => (int)$r['cnt'], $catRows)));
  $palette = ['#F4C430', '#f97316', '#3b82f6', '#22c55e', '#a855f7', '#ec4899', '#14b8a6', '#ef4444'];

  $navCats = $db->query("SELECT name, icon FROM categories WHERE is_active = 1 ORDER BY sort_order, name")->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Dashboard — Saffron Thread Admin</title>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link rel="shortcut icon" href="../Project Assets/favicon-thread.svg" type="image/x-icon">
  <link rel="stylesheet" href="./Assets/css/sidebar.css">
  <style>
    .post-img, .pending-emoji{overflow:hidden;color:var(--bark);}
    .pending-emoji{display:flex;align-items:center;justify-content:center;height:38px;border-radius:8px;}
    .pending-actions form{display:inline;}
    .empty-note{padding:1.5rem 1.4rem;text-align:center;font-size:0.85rem;color:var(--text-muted);}
    a.topbar-icon-btn{text-decoration:none;}

    /* pagination */
    .pager{display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap;padding:0.9rem 1.4rem;border-top:1px solid var(--cream-mid);}
    .pager-info{font-size:0.78rem;color:var(--text-muted);}
    .pager-btns{display:flex;align-items:center;gap:0.3rem;}
    .pager-btn{min-width:32px;height:32px;padding:0 0.5rem;display:inline-flex;align-items:center;justify-content:center;border-radius:8px;border:1px solid var(--cream-mid);background:var(--white);color:var(--text-sub);font-size:0.8rem;font-weight:600;text-decoration:none;transition:all .2s;}
    a.pager-btn:hover{border-color:var(--gold);background:var(--gold-dim);color:var(--bark);}
    .pager-btn.active{background:var(--bark);border-color:var(--bark);color:var(--gold);}
    .pager-btn.disabled{opacity:.4;pointer-events:none;}
    .pager-gap{padding:0 0.25rem;color:var(--text-muted);font-size:0.8rem;}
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
          <line x1="3" y1="12" x2="21" y2="12"/>
          <line x1="3" y1="6"  x2="21" y2="6"/>
          <line x1="3" y1="18" x2="21" y2="18"/>
        </svg>
      </button>
      <span class="topbar-title">Dashboard</span>

      <div class="topbar-right">
        <a href="pending.php" class="topbar-icon-btn" title="Pending approvals">
          <i class="bi bi-bell"></i>
          <?php if ($pendingCount > 0): ?><span class="notif-dot"></span><?php endif; ?>
        </a>
        <div class="topbar-profile"><?= e(getInitials($_SESSION['admin_name'] ?? '')) ?></div>
      </div>
    </header>

    <!-- CATEGORIES BAR -->
    <div class="cat-bar-nav">
      <a href="all-recipes.php" class="cat-nav-item active">All</a>
      <?php foreach ($navCats as $c): ?>
        <a href="all-recipes.php" class="cat-nav-item"><i class="bi <?= e($c['icon'] ?: 'bi-tag') ?>"></i> <?= e($c['name']) ?></a>
      <?php endforeach; ?>
    </div>

    <!-- CONTENT -->
    <div class="content">

      <!-- Header -->
      <div class="section-header">
        <div>
          <h2>Welcome back, <?= e($firstName) ?> 👋</h2>
          <p>Here's a quick overview of your recipe platform.</p>
        </div>
        <a class="btn btn-primary" href="create-recipe.php">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
            <line x1="12" y1="5" x2="12" y2="19"/>
            <line x1="5"  y1="12" x2="19" y2="12"/>
          </svg>
          New Recipe
        </a>
      </div>

      <!-- STAT CARDS -->
      <div class="stats-grid">
        <div class="stat-card accent">
          <div class="stat-icon accent">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
              <polyline points="14,2 14,8 20,8"/>
            </svg>
          </div>
          <div class="stat-value"><?= (int)$s['total_recipes'] ?></div>
          <div class="stat-label">Total Recipes</div>
          <?php if ((int)$s['recipes_month'] > 0): ?>
            <div class="stat-trend trend-up">↑ <?= (int)$s['recipes_month'] ?> this month</div>
          <?php else: ?>
            <div class="stat-trend trend-down">None added this month</div>
          <?php endif; ?>
        </div>

        <div class="stat-card orange">
          <div class="stat-icon orange">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <circle cx="12" cy="12" r="10"/>
              <polyline points="12,6 12,12 16,14"/>
            </svg>
          </div>
          <div class="stat-value"><?= $pendingCount ?></div>
          <div class="stat-label">Pending Review</div>
          <?php if ($pendingCount > 0): ?>
            <div class="stat-trend trend-down">Needs attention</div>
          <?php else: ?>
            <div class="stat-trend trend-up">All clear</div>
          <?php endif; ?>
        </div>

        <div class="stat-card blue">
          <div class="stat-icon blue">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/>
              <line x1="7" y1="7" x2="7.01" y2="7"/>
            </svg>
          </div>
          <div class="stat-value"><?= (int)$s['categories'] ?></div>
          <div class="stat-label">Categories</div>
          <?php if ((int)$s['categories_month'] > 0): ?>
            <div class="stat-trend trend-up">↑ <?= (int)$s['categories_month'] ?> new this month</div>
          <?php else: ?>
            <div class="stat-trend trend-up"><?= (int)$s['categories_active'] ?> active</div>
          <?php endif; ?>
        </div>

        <div class="stat-card green">
          <div class="stat-icon green">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
              <circle cx="9" cy="7" r="4"/>
              <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
              <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
            </svg>
          </div>
          <div class="stat-value"><?= (int)$s['admins'] ?></div>
          <div class="stat-label">Admins</div>
          <div class="stat-trend trend-up"><?= (int)$s['super_admins'] ?> super admin<?= (int)$s['super_admins'] === 1 ? '' : 's' ?></div>
        </div>
      </div>

      <!-- RECENT RECIPES + QUICK ACTIONS -->
      <div class="grid-2" style="margin-bottom:1.25rem;">

        <!-- Recent Recipes Table -->
        <div class="card" id="recent-recipes">
          <div class="card-header">
            <div class="card-title">Recent Recipes</div>
            <a class="btn btn-ghost btn-sm" href="all-recipes.php">View all</a>
          </div>
          <div class="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>Recipe</th>
                  <th>Author</th>
                  <th>Category</th>
                  <th>Status</th>
                  <th>Date</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($recent as $r): ?>
                  <?php [$badgeClass, $badgeText] = statusBadge($r['status']); ?>
                  <tr>
                    <td>
                      <div class="post-thumb">
                        <div class="post-img"><?= thumb($r['cover_image'], $r['category_icon']) ?></div>
                        <div>
                          <div class="post-title-cell"><?= e($r['title']) ?></div>
                          <div class="post-meta-cell"><?= e(timeLabel($r)) ?></div>
                        </div>
                      </div>
                    </td>
                    <td style="color:var(--text-sub);font-size:.82rem"><?= e($r['author_name'] ?: 'Unknown') ?></td>
                    <td><span class="badge badge-admin"><?= e($r['category_name'] ?: 'Uncategorised') ?></span></td>
                    <td><span class="badge <?= $badgeClass ?>"><?= $badgeText ?></span></td>
                    <td style="color:var(--text-muted);font-size:.78rem"><?= e(date('M j', strtotime($r['created_at']))) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
            <?php if (!$recent): ?>
              <div class="empty-note">No recipes yet. <a href="create-recipe.php">Add your first recipe</a>.</div>
            <?php endif; ?>
          </div>

          <?php if ($totalPages > 1): ?>
            <?php $from = $offset + 1; $to = $offset + count($recent); ?>
            <nav class="pager" aria-label="Recent recipes pages">
              <div class="pager-info">Showing <?= $from ?>–<?= $to ?> of <?= $totalRows ?> recipes</div>
              <div class="pager-btns">
                <?php if ($page > 1): ?>
                  <a class="pager-btn" href="dashboard.php?page=<?= $page - 1 ?>#recent-recipes" aria-label="Previous page"><i class="bi bi-chevron-left"></i></a>
                <?php else: ?>
                  <span class="pager-btn disabled" aria-disabled="true"><i class="bi bi-chevron-left"></i></span>
                <?php endif; ?>

                <?php foreach (pageWindow($page, $totalPages) as $n): ?>
                  <?php if ($n === '…'): ?>
                    <span class="pager-gap">…</span>
                  <?php elseif ($n === $page): ?>
                    <span class="pager-btn active" aria-current="page"><?= $n ?></span>
                  <?php else: ?>
                    <a class="pager-btn" href="dashboard.php?page=<?= $n ?>#recent-recipes"><?= $n ?></a>
                  <?php endif; ?>
                <?php endforeach; ?>

                <?php if ($page < $totalPages): ?>
                  <a class="pager-btn" href="dashboard.php?page=<?= $page + 1 ?>#recent-recipes" aria-label="Next page"><i class="bi bi-chevron-right"></i></a>
                <?php else: ?>
                  <span class="pager-btn disabled" aria-disabled="true"><i class="bi bi-chevron-right"></i></span>
                <?php endif; ?>
              </div>
            </nav>
          <?php endif; ?>
        </div>

        <!-- Quick Actions -->
        <div class="card">
          <div class="card-header">
            <div class="card-title">Quick Actions</div>
          </div>
          <div class="quick-actions">
            <a href="create-recipe.php" class="action-item">
              <div class="action-icon"><i class="bi bi-plus-lg"></i></div>
              <div>
                <div class="action-label">Add New Recipe</div>
                <div class="action-sub">Create & publish a recipe</div>
              </div>
              <i class="bi bi-chevron-right" style="margin-left:auto;color:var(--text-muted);font-size:.8rem;"></i>
            </a>
            <a href="pending.php" class="action-item">
              <div class="action-icon"><i class="bi bi-clock-history"></i></div>
              <div>
                <div class="action-label">Review Pending</div>
                <div class="action-sub"><?= $pendingCount === 0 ? 'Nothing waiting for approval' : $pendingCount . ' recipe' . ($pendingCount === 1 ? '' : 's') . ' awaiting approval' ?></div>
              </div>
              <i class="bi bi-chevron-right" style="margin-left:auto;color:var(--text-muted);font-size:.8rem;"></i>
            </a>
            <a href="categories.php" class="action-item">
              <div class="action-icon"><i class="bi bi-tags"></i></div>
              <div>
                <div class="action-label">Manage Categories</div>
                <div class="action-sub">Edit or add categories</div>
              </div>
              <i class="bi bi-chevron-right" style="margin-left:auto;color:var(--text-muted);font-size:.8rem;"></i>
            </a>
            <a href="all-recipes.php" class="action-item">
              <div class="action-icon"><i class="bi bi-journal-richtext"></i></div>
              <div>
                <div class="action-label">All Recipes</div>
                <div class="action-sub">Browse and manage your collection</div>
              </div>
              <i class="bi bi-chevron-right" style="margin-left:auto;color:var(--text-muted);font-size:.8rem;"></i>
            </a>
            <?php if ($isSuper): ?>
              <a href="users.php" class="action-item">
                <div class="action-icon"><i class="bi bi-person-plus"></i></div>
                <div>
                  <div class="action-label">Manage Users</div>
                  <div class="action-sub">Add or edit user accounts</div>
                </div>
                <i class="bi bi-chevron-right" style="margin-left:auto;color:var(--text-muted);font-size:.8rem;"></i>
              </a>
            <?php else: ?>
              <a href="settings.php" class="action-item">
                <div class="action-icon"><i class="bi bi-gear"></i></div>
                <div>
                  <div class="action-label">Settings</div>
                  <div class="action-sub">Update your profile and password</div>
                </div>
                <i class="bi bi-chevron-right" style="margin-left:auto;color:var(--text-muted);font-size:.8rem;"></i>
              </a>
            <?php endif; ?>
          </div>
        </div>

      </div>

      <!-- CATEGORIES + PENDING -->
      <div class="grid-2">

        <!-- Categories Breakdown -->
        <div class="card">
          <div class="card-header">
            <div class="card-title">Categories Breakdown</div>
            <a class="btn btn-ghost btn-sm" href="categories.php">Manage</a>
          </div>
          <div class="cat-list">
            <?php foreach ($catRows as $i => $c): ?>
              <?php
                $color = $c['name'] === 'Uncategorised' ? '#b09a8e' : $palette[$i % count($palette)];
                $pct   = $maxCat > 0 ? (int)round((int)$c['cnt'] / $maxCat * 100) : 0;
              ?>
              <div class="cat-item">
                <div class="cat-name">
                  <span class="cat-dot" style="background:<?= $color ?>"></span>
                  <?= e($c['name']) ?>
                </div>
                <div class="cat-bar-wrap">
                  <div class="cat-bar" style="width:<?= $pct ?>%;background:<?= $color ?>"></div>
                </div>
                <div class="cat-count"><?= (int)$c['cnt'] ?></div>
              </div>
            <?php endforeach; ?>
            <?php if (!$catRows): ?>
              <div class="empty-note">No categories yet. <a href="categories.php">Add one</a>.</div>
            <?php endif; ?>
          </div>
        </div>

        <!-- Pending Approval -->
        <div class="card">
          <div class="card-header">
            <div class="card-title">Pending Approval</div>
            <a class="btn btn-ghost btn-sm" href="pending.php">View all</a>
          </div>
          <div class="pending-list">
            <?php foreach ($pendingList as $p): ?>
              <div class="pending-item">
                <div class="pending-emoji"><?= thumb($p['cover_image'], $p['category_icon']) ?></div>
                <div class="pending-info">
                  <div class="pending-title"><?= e($p['title']) ?></div>
                  <div class="pending-author"><?= e($p['author_name'] ?: 'Unknown') ?> · <?= e($p['category_name'] ?: 'Uncategorised') ?></div>
                </div>
                <div class="pending-actions">
                  <form method="POST" action="pending.php">
                    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                    <input type="hidden" name="action" value="approve">
                    <input type="hidden" name="recipe_id" value="<?= (int)$p['recipe_id'] ?>">
                    <button type="submit" class="icon-btn approve" title="Approve"><i class="bi bi-check-lg"></i></button>
                  </form>
                  <form method="POST" action="pending.php" onsubmit="return confirm('Reject this recipe? It will be sent back to draft.');">
                    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                    <input type="hidden" name="action" value="reject">
                    <input type="hidden" name="recipe_id" value="<?= (int)$p['recipe_id'] ?>">
                    <button type="submit" class="icon-btn reject" title="Reject"><i class="bi bi-x-lg"></i></button>
                  </form>
                </div>
              </div>
            <?php endforeach; ?>
            <?php if (!$pendingList): ?>
              <div class="empty-note"><i class="bi bi-check-circle" style="color:#22c55e;"></i> All caught up. Nothing is waiting for review.</div>
            <?php endif; ?>
          </div>
        </div>

      </div>

    </div><!-- /content -->
  </div><!-- /layout -->
</body>
</html>