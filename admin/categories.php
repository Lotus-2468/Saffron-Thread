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
    header('Location: categories.php');
    exit;
  }
  function slugify(string $s): string {
    $s = mb_strtolower(trim($s), 'UTF-8');
    $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);   // é → e
    if ($t !== false) { $s = $t; }
    return trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-');
  }

  // Bootstrap-icon class names; the `icon` column stores one of these (e.g. "bi-sunrise")
  $iconChoices = ['bi-sunrise','bi-grid-3x3','bi-flower1','bi-egg-fried','bi-cake','bi-cup-hot','bi-cup-straw',
                  'bi-basket','bi-fire','bi-droplet','bi-heart','bi-star','bi-tag','bi-trophy','bi-sun',
                  'bi-moon-stars','bi-lightning','bi-snow','bi-tree','bi-balloon'];

  // Validates the add/edit form against the `categories` table rules. Returns [errors, cleanValues].
  function validate_category(PDO $db, array $in, array $iconChoices, ?int $ignoreId): array {
    $errors = [];
    $name   = trim($in['name'] ?? '');
    $slug   = trim($in['slug'] ?? '');
    $desc   = trim($in['description'] ?? '');
    $icon   = trim($in['icon'] ?? '') ?: 'bi-tag';
    $active = isset($in['is_active']) ? 1 : 0;

    if (mb_strlen($name) < 2 || mb_strlen($name) > 50) {
      $errors[] = 'Category name must be between 2 and 50 characters.';
    }
    $slug = slugify($slug !== '' ? $slug : $name);          // clean whatever was typed
    if ($slug === '' || strlen($slug) > 50) {
      $errors[] = 'Slug must be 1–50 characters (letters, numbers and hyphens).';
    }
    if (mb_strlen($desc) > 255) {
      $errors[] = 'Description must be 255 characters or fewer.';
    }
    if (!in_array($icon, $iconChoices, true)) {
      $errors[] = 'Please pick one of the icons.';
    }

    if (!$errors) {
      $q = $db->prepare("SELECT category_id FROM categories WHERE name = ? AND category_id <> ?");
      $q->execute([$name, (int)$ignoreId]);
      if ($q->fetch()) { $errors[] = 'A category with this name already exists.'; }

      $q = $db->prepare("SELECT category_id FROM categories WHERE slug = ? AND category_id <> ?");
      $q->execute([$slug, (int)$ignoreId]);
      if ($q->fetch()) { $errors[] = 'This slug is already used by another category.'; }
    }
    return [$errors, ['name' => $name, 'slug' => $slug, 'description' => $desc, 'icon' => $icon, 'is_active' => $active]];
  }

  $errors    = [];
  $old       = ['name' => '', 'slug' => '', 'description' => '', 'icon' => 'bi-tag', 'is_active' => 1];
  $editRetry = null;

  $flash = $_SESSION['flash'] ?? null;
  unset($_SESSION['flash']);

  // ─── Handle POST ───
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
      http_response_code(403);
      die('Invalid request. Please go back, refresh the page and try again.');
    }

    $action = $_POST['action'] ?? '';

    // ── Add ──
    if ($action === 'add') {
      [$errors, $clean] = validate_category($db, $_POST, $iconChoices, null);
      $old = $clean;

      if (!$errors) {
        try {
          $next = (int)$db->query("SELECT COALESCE(MAX(sort_order), 0) + 1 FROM categories")->fetchColumn();
          $ins = $db->prepare("
            INSERT INTO categories (name, slug, description, icon, sort_order, is_active)
            VALUES (?, ?, ?, ?, ?, ?)
          ");
          $ins->execute([$clean['name'], $clean['slug'], $clean['description'], $clean['icon'], $next, $clean['is_active']]);
          flash_redirect('success', "Category \"{$clean['name']}\" added.");
        } catch (PDOException $ex) {
          error_log('Add category failed: ' . $ex->getMessage());
          $errors[] = $ex->getCode() === '23000'
            ? 'That name or slug is already taken.'
            : 'Could not save the category. Please try again.';
        }
      }
    }

    // ── Edit ──
    elseif ($action === 'edit') {
      $id = (int)($_POST['category_id'] ?? 0);
      [$errors, $clean] = validate_category($db, $_POST, $iconChoices, $id);
      $editRetry = ['category_id' => $id] + $clean;

      $chk = $db->prepare("SELECT category_id FROM categories WHERE category_id = ?");
      $chk->execute([$id]);
      if (!$chk->fetch()) { $errors[] = 'That category no longer exists.'; }

      if (!$errors) {
        try {
          $upd = $db->prepare("UPDATE categories SET name = ?, slug = ?, description = ?, icon = ?, is_active = ? WHERE category_id = ?");
          $upd->execute([$clean['name'], $clean['slug'], $clean['description'], $clean['icon'], $clean['is_active'], $id]);
          flash_redirect('success', "Category \"{$clean['name']}\" updated.");
        } catch (PDOException $ex) {
          error_log('Edit category failed: ' . $ex->getMessage());
          $errors[] = $ex->getCode() === '23000'
            ? 'That name or slug is already taken.'
            : 'Could not update the category. Please try again.';
        }
      }
    }

    // ── Show / hide (is_active toggle) ──
    elseif ($action === 'toggle') {
      $id = (int)($_POST['category_id'] ?? 0);
      $cur = $db->prepare("SELECT name, is_active FROM categories WHERE category_id = ?");
      $cur->execute([$id]);
      if ($row = $cur->fetch(PDO::FETCH_ASSOC)) {
        $new = $row['is_active'] ? 0 : 1;
        $db->prepare("UPDATE categories SET is_active = ? WHERE category_id = ?")->execute([$new, $id]);
        flash_redirect('success', "\"{$row['name']}\" has been " . ($new ? 'reactivated.' : 'suspended.'));
      }
      flash_redirect('error', 'That category no longer exists.');
    }

    // ── Delete (recipes in it become uncategorised via ON DELETE SET NULL) ──
    elseif ($action === 'delete') {
      $id = (int)($_POST['category_id'] ?? 0);
      try {
        $del = $db->prepare("DELETE FROM categories WHERE category_id = ?");
        $del->execute([$id]);
        flash_redirect($del->rowCount() ? 'success' : 'error', $del->rowCount() ? 'Category deleted.' : 'That category no longer exists.');
      } catch (PDOException $ex) {
        error_log('Delete category failed: ' . $ex->getMessage());
        $errors[] = 'Could not delete the category.';
      }
    }
  }

  // ─── Fetch categories (runs on every page load) ───
  $cats = $db->query("
    SELECT c.category_id, c.name, c.slug, c.description, c.icon, c.sort_order, c.is_active,
           (SELECT COUNT(*) FROM recipes r WHERE r.category_id = c.category_id) AS recipe_count
    FROM categories c
    ORDER BY c.sort_order ASC, c.name ASC
  ")->fetchAll(PDO::FETCH_ASSOC);

  $totalCats    = count($cats);
  $activeCats   = count(array_filter($cats, fn($c) => (int)$c['is_active'] === 1));
  $totalRecipes = (int)$db->query("SELECT COUNT(*) FROM recipes")->fetchColumn();
  $maxCount     = max(array_merge([0], array_map(fn($c) => (int)$c['recipe_count'], $cats)));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Admin Panel - Categories</title>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link rel="shortcut icon" href="../Project Assets/favicon-thread.svg" type="image/x-icon">
  <link rel="stylesheet" href="./Assets/css/cat.css">
  <style>
    /* Only things cat.css doesn't already define — everything else (cat-icon-cell,
       cat-icon, cat-name-cell/cat-name/cat-slug, progress-wrap/track/fill/label,
       aib, switch, cards, buttons) comes straight from the theme, unmodified. */
    .alert-box{display:flex;flex-direction:column;gap:0.3rem;padding:0.85rem 1rem;border-radius:10px;font-size:0.84rem;margin-bottom:1.25rem;line-height:1.5;}
    .alert-success-box{background:var(--green-dim);color:#15803d;border:1px solid rgba(34,197,94,0.25);}
    .alert-error-box{background:var(--red-dim);color:#dc2626;border:1px solid rgba(239,68,68,0.25);}

    .cat-desc{font-size:0.75rem;color:var(--text-sub);margin-top:2px;max-width:260px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}

    .pill{display:inline-block;padding:3px 10px;border-radius:20px;font-size:0.7rem;font-weight:600;}
    .pill-on{background:var(--green-dim);color:var(--green);}
    .pill-off{background:var(--cream);color:var(--text-muted);border:1px solid var(--cream-mid);}
    #noMatchRow{display:none;}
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
      <span class="topbar-title">Categories</span>
      <div class="topbar-right">
        <div class="topbar-profile"><?= e(getInitials($_SESSION['admin_name'] ?? '')) ?></div>
      </div>
    </header>

    <!-- FILTER BAR -->
    <div class="cat-bar-nav">
      <span class="cat-nav-item active" onclick="setFilter(this,'all')">All</span>
      <span class="cat-nav-item" onclick="setFilter(this,'active')"><i class="bi bi-circle-fill" style="font-size:0.5rem;color:var(--green);"></i> Active</span>
      <span class="cat-nav-item" onclick="setFilter(this,'suspended')"><i class="bi bi-slash-circle"></i> Suspended</span>
    </div>

    <!-- CONTENT -->
    <div class="content">

      <!-- Page Header -->
      <div class="page-header">
        <div>
          <div class="breadcrumb">
            <a href="dashboard.php">Dashboard</a><i class="bi bi-chevron-right"></i><span>Categories</span>
          </div>
          <h1 class="page-title">Categories</h1>
          <p class="page-sub">Organise your recipes into categories.</p>
        </div>
        <div class="header-actions">
          <button type="button" class="btn btn-primary" onclick="resetForm(); document.getElementById('catName').focus();"><i class="bi bi-plus-lg"></i> New Category</button>
        </div>
      </div>

      <!-- Alerts -->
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

      <!-- Stats -->
      <div class="cat-stats-grid">
        <div class="cat-mini-stat"><div class="cms-val"><?= $totalCats ?></div><div class="cms-lbl">Total Categories</div></div>
        <div class="cat-mini-stat"><div class="cms-val"><?= $totalRecipes ?></div><div class="cms-lbl">Total Recipes</div></div>
        <div class="cat-mini-stat"><div class="cms-val"><?= $activeCats ?></div><div class="cms-lbl">Active</div></div>
      </div>

      <!-- Main Grid -->
      <div class="page-grid">

        <!-- LEFT: Category table (fetched from the database) -->
        <div class="card">
          <div class="card-header">
            <div class="card-title"><i class="bi bi-tags"></i> All Categories</div>
            <div style="display:flex;align-items:center;gap:0.5rem;background:var(--cream);border:1px solid var(--cream-mid);border-radius:9px;padding:0.35rem 0.75rem;">
              <i class="bi bi-search" style="color:var(--text-muted);font-size:0.8rem;"></i>
              <input type="text" id="catSearch" placeholder="Search..." oninput="applyFilters()" style="border:none;background:transparent;outline:none;font-family:'DM Sans',sans-serif;font-size:0.82rem;color:var(--bark-dark);width:140px;">
            </div>
          </div>

          <div style="overflow-x:auto;">
            <table class="cat-table">
              <thead>
                <tr>
                  <th>Category</th>
                  <th>Recipes</th>
                  <th>Distribution</th>
                  <th>Status</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody id="catTableBody">
                <?php foreach ($cats as $c): ?>
                  <?php
                    $isActive = (int)$c['is_active'] === 1;
                    $count    = (int)$c['recipe_count'];
                    $pct      = $maxCount > 0 ? (int)round($count / $maxCount * 100) : 0;
                    $icon     = in_array($c['icon'], $iconChoices, true) ? $c['icon'] : 'bi-tag';
                    $rowData  = ['category_id' => (int)$c['category_id'], 'name' => $c['name'], 'slug' => $c['slug'],
                                 'description' => $c['description'], 'icon' => $icon, 'is_active' => $isActive ? 1 : 0,
                                 'recipe_count' => $count];
                  ?>
                  <tr data-name="<?= e(mb_strtolower($c['name'] . ' ' . $c['slug'])) ?>" data-status="<?= $isActive ? 'active' : 'suspended' ?>">
                    <td>
                      <!-- cat-icon-cell / cat-icon / cat-name-cell are all cat.css theme classes — the
                           slug now sits INSIDE .cat-name-cell so the theme's ".cat-name-cell .cat-slug"
                           rule actually matches it (it didn't before, since cat-name-cell was on the
                           wrong element and the slug lived outside it). -->
                      <div class="cat-icon-cell">
                        <div class="cat-icon"><i class="bi <?= e($icon) ?>"></i></div>
                        <div class="cat-name-cell">
                          <div class="cat-name"><?= e($c['name']) ?></div>
                          <div class="cat-slug">/<?= e($c['slug']) ?></div>
                          <?php if ($c['description'] !== ''): ?><div class="cat-desc" title="<?= e($c['description']) ?>"><?= e($c['description']) ?></div><?php endif; ?>
                        </div>
                      </div>
                    </td>
                    <td><?= $count ?></td>
                    <td>
                      <!-- theme's own progress-wrap/track/fill/label classes, instead of one-off dist-track/dist-fill -->
                      <div class="progress-wrap">
                        <div class="progress-track"><div class="progress-fill" style="width:<?= $pct ?>%;background:var(--gold);"></div></div>
                        <div class="progress-label"><?= $pct ?>%</div>
                      </div>
                    </td>
                    <td><span class="pill <?= $isActive ? 'pill-on' : 'pill-off' ?>"><?= $isActive ? 'Active' : 'Suspended' ?></span></td>
                    <td>
                      <div class="cat-actions">
                        <button type="button" class="aib" title="Edit"
                                onclick='startEdit(<?= json_encode($rowData, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>
                          <i class="bi bi-pencil"></i>
                        </button>
                        <form method="POST" action="categories.php" style="display:inline;">
                          <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                          <input type="hidden" name="action" value="toggle">
                          <input type="hidden" name="category_id" value="<?= (int)$c['category_id'] ?>">
                          <button type="submit" class="aib suspend" title="<?= $isActive ? 'Suspend' : 'Reactivate' ?>">
                            <i class="bi bi-<?= $isActive ? 'slash-circle' : 'arrow-counterclockwise' ?>"></i>
                          </button>
                        </form>
                        <button type="button" class="aib del" title="Delete"
                                onclick='openDelete(<?= json_encode($rowData, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>
                          <i class="bi bi-trash3"></i>
                        </button>
                      </div>
                    </td>
                  </tr>
                <?php endforeach; ?>

                <?php if (!$cats): ?>
                  <tr class="empty-row"><td colspan="5">No categories yet. Add your first one using the form.</td></tr>
                <?php endif; ?>
                <tr id="noMatchRow" class="empty-row"><td colspan="5">No categories match this filter.</td></tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- RIGHT: Add / Edit form -->
        <div>
          <div class="card" id="formCard">
            <div class="card-header">
              <div class="card-title"><i class="bi bi-plus-circle"></i> <span id="formTitle">Add Category</span></div>
              <button type="button" class="btn btn-ghost btn-xs" id="cancelEditBtn" onclick="resetForm()" style="display:none;">Cancel</button>
            </div>
            <form action="categories.php" method="post" class="card-body" id="catForm" novalidate>
              <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
              <input type="hidden" name="action" id="formAction" value="add">
              <input type="hidden" name="category_id" id="formId" value="">

              <div class="form-group">
                <label class="label-req" for="catName">Category Name</label>
                <input type="text" name="name" id="catName" placeholder="e.g. Main Courses" maxlength="50" value="<?= e($old['name']) ?>" oninput="autoSlug()"/>
              </div>

              <div class="form-group">
                <label for="catSlug">Slug</label>
                <input type="text" name="slug" id="catSlug" placeholder="e.g. main-courses" maxlength="50" value="<?= e($old['slug']) ?>" oninput="slugTouched = true"/>
                <div class="input-hint">Used in URLs. Auto-generated from the name; must be unique.</div>
              </div>

              <div class="form-group">
                <label for="catDesc">Description</label>
                <textarea name="description" id="catDesc" maxlength="255" placeholder="A short description of this category..."><?= e($old['description']) ?></textarea>
                <div class="input-hint">Optional. Up to 255 characters.</div>
              </div>

              <div class="form-group">
                <label>Icon</label>
                <div class="icon-picker" id="iconPicker">
                  <?php foreach ($iconChoices as $ic): ?>
                    <button type="button" class="icon-opt<?= $old['icon'] === $ic ? ' selected' : '' ?>" data-icon="<?= e($ic) ?>" title="<?= e($ic) ?>"><i class="bi <?= e($ic) ?>"></i></button>
                  <?php endforeach; ?>
                </div>
                <input type="hidden" name="icon" id="catIcon" value="<?= e($old['icon']) ?>">
              </div>

              <div class="form-group">
                <div class="switch-row">
                  <div>
                    <label style="margin-bottom:2px;">Active</label>
                    <div style="font-size:0.72rem;color:var(--text-muted);">Show this category publicly</div>
                  </div>
                  <label class="switch"><input type="checkbox" name="is_active" id="catActive" value="1" <?= $old['is_active'] ? 'checked' : '' ?>><span class="slider"></span></label>
                </div>
              </div>

              <div style="display:flex;gap:0.6rem;margin-top:1.25rem;">
                <button type="submit" class="btn btn-gold" style="flex:1;justify-content:center;">
                  <i class="bi bi-check-lg"></i> <span id="saveBtnText">Save Category</span>
                </button>
              </div>
            </form>
          </div>
        </div>

      </div>
    </div>
  </div>

  <!-- DELETE CONFIRM MODAL -->
  <div class="modal-overlay" id="deleteModal" onclick="if (event.target === this) closeDelete()">
    <div class="modal">
      <div class="modal-header">
        <div class="modal-title">Delete Category</div>
        <button type="button" class="modal-close" onclick="closeDelete()"><i class="bi bi-x"></i></button>
      </div>
      <form method="POST" action="categories.php">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="category_id" id="deleteId">
        <div class="modal-body">
          <div style="display:flex;align-items:center;gap:1rem;margin-bottom:1rem;">
            <div class="cat-icon" id="deleteIcon" style="width:48px;height:48px;font-size:1.3rem;flex-shrink:0;"></div>
            <div>
              <div style="font-weight:600;color:var(--bark-dark);font-size:0.95rem;" id="deleteName"></div>
              <div style="font-size:0.8rem;color:var(--text-muted);margin-top:2px;" id="deleteInfo"></div>
            </div>
          </div>
          <div style="background:var(--red-dim);border:1px solid rgba(239,68,68,0.2);border-radius:10px;padding:0.85rem 1rem;font-size:0.82rem;color:#dc2626;">
            <i class="bi bi-exclamation-triangle"></i> This permanently deletes the category. Recipes in it will become uncategorised.
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-ghost" onclick="closeDelete()">Cancel</button>
          <button type="submit" class="btn btn-danger"><i class="bi bi-trash3"></i> Delete Category</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    let slugTouched = false;

    function slugify(s) {
      return s.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '')
              .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 50);
    }
    function autoSlug() {
      if (slugTouched) return;
      document.getElementById('catSlug').value = slugify(document.getElementById('catName').value);
    }

    // icon picker
    function selectIcon(icon) {
      document.getElementById('catIcon').value = icon;
      document.querySelectorAll('#iconPicker .icon-opt').forEach(b => b.classList.toggle('selected', b.dataset.icon === icon));
    }
    document.querySelectorAll('#iconPicker .icon-opt').forEach(b => b.addEventListener('click', () => selectIcon(b.dataset.icon)));

    // add / edit form modes
    function setMode(edit) {
      document.getElementById('formAction').value = edit ? 'edit' : 'add';
      document.getElementById('formTitle').textContent = edit ? 'Edit Category' : 'Add Category';
      document.getElementById('saveBtnText').textContent = edit ? 'Save Changes' : 'Save Category';
      document.getElementById('cancelEditBtn').style.display = edit ? '' : 'none';
    }
    function startEdit(c) {
      setMode(true);
      slugTouched = true;                                   // keep the existing slug unless the admin changes it
      document.getElementById('formId').value = c.category_id;
      document.getElementById('catName').value = c.name;
      document.getElementById('catSlug').value = c.slug;
      document.getElementById('catDesc').value = c.description || '';
      document.getElementById('catActive').checked = Number(c.is_active) === 1;
      selectIcon(c.icon || 'bi-tag');
      document.getElementById('formCard').scrollIntoView({ behavior: 'smooth', block: 'start' });
      document.getElementById('catName').focus();
    }
    function resetForm() {
      setMode(false);
      slugTouched = false;
      document.getElementById('formId').value = '';
      document.getElementById('catName').value = '';
      document.getElementById('catSlug').value = '';
      document.getElementById('catDesc').value = '';
      document.getElementById('catActive').checked = true;
      selectIcon('bi-tag');
    }

    // delete modal
    function openDelete(c) {
      document.getElementById('deleteId').value = c.category_id;
      document.getElementById('deleteName').textContent = c.name;
      document.getElementById('deleteInfo').textContent =
        c.recipe_count + (c.recipe_count === 1 ? ' recipe' : ' recipes') + ' in this category';
      document.getElementById('deleteIcon').innerHTML = '<i class="bi ' + c.icon + '"></i>';
      document.getElementById('deleteModal').classList.add('open');
    }
    function closeDelete() { document.getElementById('deleteModal').classList.remove('open'); }
    document.addEventListener('keydown', e => { if (e.key === 'Escape') closeDelete(); });

    // search + status filter
    let statusKey = 'all';
    function applyFilters() {
      const q = document.getElementById('catSearch').value.trim().toLowerCase();
      const rows = document.querySelectorAll('#catTableBody tr[data-name]');
      let shown = 0;
      rows.forEach(row => {
        const ok = row.dataset.name.includes(q) && (statusKey === 'all' || row.dataset.status === statusKey);
        row.style.display = ok ? '' : 'none';
        if (ok) shown++;
      });
      document.getElementById('noMatchRow').style.display = (rows.length > 0 && shown === 0) ? 'table-row' : 'none';
    }
    function setFilter(el, key) {
      document.querySelectorAll('.cat-nav-item').forEach(i => i.classList.remove('active'));
      el.classList.add('active');
      statusKey = key;
      applyFilters();
    }

    <?php if ($editRetry): ?>
    startEdit(<?= json_encode($editRetry, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>);
    <?php elseif ($errors): ?>
    slugTouched = <?= $old['slug'] !== '' ? 'true' : 'false' ?>;
    <?php endif; ?>
  </script>
</body>
</html>