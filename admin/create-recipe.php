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
  function str_in($v): string { return is_scalar($v) ? trim((string)$v) : ''; }   // safe against tampered array inputs
  function flash_redirect(string $type, string $message, string $status = ''): void {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message, 'status' => $status];
    header('Location: create-recipe.php');
    exit;
  }
  function slugify(string $s): string {
    $s = mb_strtolower(trim($s), 'UTF-8');
    $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);          // é → e
    if ($t !== false) { $s = $t; }
    return trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-');
  }
  function unique_slug(PDO $db, string $title): string {          // recipes.slug is NOT NULL and UNIQUE
    $base = substr(slugify($title), 0, 200) ?: 'recipe';
    $slug = $base;
    $q = $db->prepare("SELECT 1 FROM recipes WHERE slug = ?");
    for ($i = 2; $i < 500; $i++) {
      $q->execute([$slug]);
      if (!$q->fetchColumn()) { return $slug; }
      $slug = $base . '-' . $i;
    }
    return $base . '-' . bin2hex(random_bytes(4));
  }

  $adminId = (int)$_SESSION['admin_id'];
  $isSuper = ($_SESSION['admin_role'] ?? '') === 'super_admin';

  // ─── Dropdown data (all from the database) ───
  $categories = $db->query("SELECT category_id, name FROM categories WHERE is_active = 1 ORDER BY sort_order, name")->fetchAll(PDO::FETCH_ASSOC);
  $cuisines   = $db->query("SELECT cuisine_id, name FROM cuisines WHERE is_active = 1 ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
  $authors    = $isSuper
    ? $db->query("SELECT admin_id, full_name FROM admins ORDER BY full_name")->fetchAll(PDO::FETCH_ASSOC)
    : [['admin_id' => $adminId, 'full_name' => $_SESSION['admin_name'] ?? 'You']];

  $categoryIds = array_map('intval', array_column($categories, 'category_id'));
  $cuisineIds  = array_map('intval', array_column($cuisines, 'cuisine_id'));
  $authorIds   = array_map('intval', array_column($authors, 'admin_id'));
  $units        = ['minutes', 'hours'];
  $difficulties = ['Easy', 'Medium', 'Hard'];
  $nutritionMax = ['calories' => 999999.99, 'protein_g' => 9999.99, 'carbs_g' => 9999.99, 'fat_g' => 9999.99,
                   'fiber_g' => 9999.99, 'sugar_g' => 9999.99, 'sodium_mg' => 9999.99, 'cholesterol_mg' => 9999.99];

  // ─── Form defaults (also used to refill the form after an error) ───
  $form = [
    'title' => '', 'short_description' => '', 'category_id' => '', 'cuisine_id' => '', 'full_description' => '',
    'ingredients' => [], 'steps' => [],
    'nutrition' => ['calories' => '', 'protein_g' => '', 'carbs_g' => '', 'fat_g' => '', 'fiber_g' => '',
                    'sugar_g' => '', 'sodium_mg' => '', 'cholesterol_mg' => '', 'serving_size' => ''],
    'prep_time' => '', 'prep_time_unit' => 'minutes', 'cook_time' => '', 'cook_time_unit' => 'minutes',
    'servings' => '', 'difficulty' => 'Easy', 'status' => 'published', 'cover_alt' => '', 'author_id' => $adminId,
    'is_featured' => 1, 'allow_comments' => 1, 'notify_subscribers' => 0,
  ];
  $errors = [];

  $flash = $_SESSION['flash'] ?? null;
  unset($_SESSION['flash']);

  // ─── Handle POST ───
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // PHP drops the whole POST when it exceeds post_max_size
    if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
      $errors[] = 'The form was too large to upload. Try a smaller cover image (max 5MB).';
    } elseif (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
      http_response_code(403);
      die('Invalid request. Please go back, refresh the page and try again.');
    } else {

      $isDraft = (($_POST['intent'] ?? 'publish') === 'draft');
      $pick    = str_in($_POST['status'] ?? 'published');
      $status  = $isDraft ? 'draft' : ($pick === 'pending' ? 'pending' : 'published');   // buttons decide; the dropdown picks published vs pending

      $form['title']             = str_in($_POST['recipe_title'] ?? '');
      $form['short_description'] = str_in($_POST['short_description'] ?? '');
      $form['category_id']       = str_in($_POST['category_id'] ?? '');
      $form['cuisine_id']        = str_in($_POST['cuisine_id'] ?? '');
      $form['full_description']  = str_in($_POST['full_description'] ?? '');
      $form['prep_time']         = str_in($_POST['prep_time'] ?? '');
      $form['prep_time_unit']    = str_in($_POST['prep_time_unit'] ?? 'minutes');
      $form['cook_time']         = str_in($_POST['cook_time'] ?? '');
      $form['cook_time_unit']    = str_in($_POST['cook_time_unit'] ?? 'minutes');
      $form['servings']          = str_in($_POST['servings'] ?? '');
      $form['difficulty']        = str_in($_POST['difficulty'] ?? 'Easy');
      $form['status']            = $pick;
      $form['cover_alt']         = str_in($_POST['cover_alt'] ?? '');
      $form['author_id']         = $isSuper ? (int)($_POST['author_id'] ?? $adminId) : $adminId;
      $form['is_featured']       = isset($_POST['is_featured']) ? 1 : 0;
      $form['allow_comments']    = isset($_POST['allow_comments']) ? 1 : 0;
      $form['notify_subscribers']= isset($_POST['notify_subscribers']) ? 1 : 0;
      foreach ($form['nutrition'] as $k => $_) { $form['nutrition'][$k] = str_in($_POST[$k] ?? ''); }

      // ingredient rows: quantity | unit | name  (→ ingredients table)
      $qty = (array)($_POST['ing_qty'] ?? []); $iun = (array)($_POST['ing_unit'] ?? []); $inm = (array)($_POST['ing_name'] ?? []);
      foreach ($inm as $i => $n) {
        $row = ['qty' => str_in($qty[$i] ?? ''), 'unit' => str_in($iun[$i] ?? ''), 'name' => str_in($n)];
        if ($row['qty'] === '' && $row['unit'] === '' && $row['name'] === '') { continue; }
        $form['ingredients'][] = $row;
      }
      // step rows: description | timer minutes  (→ steps table)
      $stx = (array)($_POST['step_text'] ?? []); $stm = (array)($_POST['step_timer'] ?? []);
      foreach ($stx as $i => $t) {
        $row = ['text' => str_in($t), 'timer' => str_in($stm[$i] ?? '')];
        if ($row['text'] === '') { continue; }
        $form['steps'][] = $row;
      }

      // ── Validation (drafts only need a title) ──
      $len = fn(string $s) => mb_strlen($s);
      if ($len($form['title']) < 3 || $len($form['title']) > 255) { $errors[] = 'Title must be between 3 and 255 characters.'; }
      if ($len($form['short_description']) > 160)  { $errors[] = 'Short description must be 160 characters or fewer.'; }
      if ($len($form['full_description']) > 20000) { $errors[] = 'Full description is too long (20,000 characters max).'; }
      if (!$isDraft && $len($form['full_description']) < 20) { $errors[] = 'Please write at least 20 characters in the full description.'; }

      if ($form['category_id'] === '') {
        if (!$isDraft) { $errors[] = 'Please choose a category.'; }
      } elseif (!in_array((int)$form['category_id'], $categoryIds, true)) {
        $errors[] = 'Please choose a valid category.';
      }
      if ($form['cuisine_id'] !== '' && !in_array((int)$form['cuisine_id'], $cuisineIds, true)) {
        $errors[] = 'Please choose a valid cuisine.';
      }
      if (!in_array($form['author_id'], $authorIds, true)) { $errors[] = 'Please choose a valid author.'; }

      foreach (['prep_time' => 'Prep time', 'cook_time' => 'Cook time'] as $k => $label) {
        if ($form[$k] !== '' && (!ctype_digit($form[$k]) || (int)$form[$k] > 9999)) { $errors[] = "$label must be a whole number between 0 and 9999."; }
      }
      if (!in_array($form['prep_time_unit'], $units, true) || !in_array($form['cook_time_unit'], $units, true)) { $errors[] = 'Invalid time unit.'; }
      if (!in_array($form['difficulty'], $difficulties, true)) { $form['difficulty'] = 'Easy'; }
      if (!in_array($pick, ['published', 'draft', 'pending'], true)) { $errors[] = 'Invalid status.'; }

      if ($form['servings'] === '') {
        if (!$isDraft) { $errors[] = 'Please enter the number of servings.'; }
      } elseif (!ctype_digit($form['servings']) || (int)$form['servings'] < 1 || (int)$form['servings'] > 999) {
        $errors[] = 'Servings must be a whole number between 1 and 999.';
      }

      if (!$isDraft && count($form['ingredients']) < 1) { $errors[] = 'Add at least one ingredient.'; }
      foreach ($form['ingredients'] as $row) {
        if ($row['name'] === '')            { $errors[] = 'Every ingredient needs a name.'; break; }
        if ($len($row['name']) > 255 || $len($row['qty']) > 50 || $len($row['unit']) > 50) { $errors[] = 'An ingredient entry is too long.'; break; }
      }
      if (!$isDraft && count($form['steps']) < 2) { $errors[] = 'Add at least two preparation steps.'; }
      foreach ($form['steps'] as $row) {
        if ($len($row['text']) > 5000) { $errors[] = 'A step is too long (5,000 characters max).'; break; }
        if ($row['timer'] !== '' && (!ctype_digit($row['timer']) || (int)$row['timer'] > 1440)) { $errors[] = 'Step timers must be whole minutes between 0 and 1440.'; break; }
      }

      $hasNutrition = false;
      foreach ($nutritionMax as $k => $max) {
        $v = $form['nutrition'][$k];
        if ($v === '') { continue; }
        $hasNutrition = true;
        if (!is_numeric($v) || (float)$v < 0 || (float)$v > $max) { $errors[] = 'Nutrition values must be numbers from 0 to ' . $max . '.'; break; }
      }
      if ($form['nutrition']['serving_size'] !== '') {
        $hasNutrition = true;
        if ($len($form['nutrition']['serving_size']) > 50) { $errors[] = 'Serving size must be 50 characters or fewer.'; }
      }
      if ($len($form['cover_alt']) > 255) { $errors[] = 'Image description must be 255 characters or fewer.'; }

      // ── Cover image (validated now, moved to disk only if the database save succeeds) ──
      $coverFile = null;
      if (!empty($_FILES['cover_image']['name'])) {
        $f = $_FILES['cover_image'];
        if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) {
          $errors[] = 'That image is larger than this server allows (upload_max_filesize is ' . ini_get('upload_max_filesize') . ').';
        } elseif ($f['error'] !== UPLOAD_ERR_OK) {
          $errors[] = 'There was a problem uploading the cover image.';
        } elseif ($f['size'] > 5 * 1024 * 1024) {
          $errors[] = 'Cover image must be under 5MB.';
        } else {
          $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
          $mime  = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
          if (!isset($types[$mime]) || @getimagesize($f['tmp_name']) === false) {
            $errors[] = 'Cover image must be a JPG, PNG or WEBP file.';
          } else {
            $coverFile = bin2hex(random_bytes(16)) . '.' . $types[$mime];
          }
        }
      } elseif (!$isDraft) {
        $errors[] = 'A cover image is required to publish or submit for review.';
      }

      // ── Save ──
      if (!$errors) {
        $movedTo = null;
        try {
          $db->beginTransaction();

          $ins = $db->prepare("
            INSERT INTO recipes
              (title, slug, short_description, full_description, category_id, cuisine_id, author_id,
               prep_time_value, prep_time_unit, cook_time_value, cook_time_unit, servings, difficulty,
               cover_image, cover_image_alt, status, is_featured, allow_comments, notify_subscribers, published_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
                    CASE WHEN ? = 'published' THEN NOW() ELSE NULL END)
          ");
          $ins->execute([
            $form['title'], unique_slug($db, $form['title']),
            $form['short_description'] !== '' ? $form['short_description'] : null,
            $form['full_description']  !== '' ? $form['full_description']  : null,
            $form['category_id'] !== '' ? (int)$form['category_id'] : null,
            $form['cuisine_id']  !== '' ? (int)$form['cuisine_id']  : null,
            $form['author_id'],
            (int)$form['prep_time'], $form['prep_time_unit'], (int)$form['cook_time'], $form['cook_time_unit'],
            $form['servings'] !== '' ? (int)$form['servings'] : 1, $form['difficulty'],
            $coverFile, $form['cover_alt'] !== '' ? $form['cover_alt'] : null,
            $status, $form['is_featured'], $form['allow_comments'], $form['notify_subscribers'],
            $status,                                                    // for the published_at CASE
          ]);
          $recipeId = (int)$db->lastInsertId();

          $insIng = $db->prepare("INSERT INTO ingredients (recipe_id, name, quantity, unit, sort_order) VALUES (?, ?, ?, ?, ?)");
          foreach ($form['ingredients'] as $i => $row) {
            $insIng->execute([$recipeId, $row['name'], $row['qty'] !== '' ? $row['qty'] : null, $row['unit'] !== '' ? $row['unit'] : null, $i + 1]);
          }

          $insStep = $db->prepare("INSERT INTO steps (recipe_id, step_number, description, timer_minutes) VALUES (?, ?, ?, ?)");
          foreach ($form['steps'] as $i => $row) {
            $insStep->execute([$recipeId, $i + 1, $row['text'], $row['timer'] !== '' ? (int)$row['timer'] : null]);
          }

          if ($hasNutrition) {
            $n = $form['nutrition'];
            $db->prepare("
              INSERT INTO recipe_nutrition
                (recipe_id, calories, protein_g, carbs_g, fat_g, fiber_g, sugar_g, sodium_mg, cholesterol_mg, serving_size)
              VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ")->execute([
              $recipeId,
              $n['calories'] !== '' ? $n['calories'] : 0, $n['protein_g'] !== '' ? $n['protein_g'] : 0,
              $n['carbs_g']  !== '' ? $n['carbs_g']  : 0, $n['fat_g']     !== '' ? $n['fat_g']     : 0,
              $n['fiber_g']  !== '' ? $n['fiber_g']  : 0, $n['sugar_g']   !== '' ? $n['sugar_g']   : 0,
              $n['sodium_mg'] !== '' ? $n['sodium_mg'] : 0, $n['cholesterol_mg'] !== '' ? $n['cholesterol_mg'] : 0,
              $n['serving_size'] !== '' ? $n['serving_size'] : null,
            ]);
          }

          if ($coverFile !== null) {
            $dir = __DIR__ . '/uploads';
            if (!is_dir($dir) && !mkdir($dir, 0755, true)) { throw new RuntimeException('Could not create the uploads folder.'); }
            $movedTo = $dir . '/' . $coverFile;
            if (!move_uploaded_file($_FILES['cover_image']['tmp_name'], $movedTo)) { $movedTo = null; throw new RuntimeException('Could not save the cover image.'); }
          }

          $db->commit();

          $name = $form['title'];
          flash_redirect('success',
            $status === 'draft'   ? "Draft \"{$name}\" saved."
            : ($status === 'pending' ? "\"{$name}\" was submitted for review." : "\"{$name}\" was published."),
            $status);

        } catch (Throwable $ex) {
          if ($db->inTransaction()) { $db->rollBack(); }
          if (!empty($movedTo) && is_file($movedTo)) { @unlink($movedTo); }
          error_log('Create recipe failed: ' . $ex->getMessage());
          $errors[] = 'Something went wrong while saving the recipe, so nothing was saved. Please try again.';
        }
      }
    }
  }

  // keep at least a few empty rows on screen
  $ingRows  = $form['ingredients'] ?: [['qty' => '', 'unit' => '', 'name' => ''], ['qty' => '', 'unit' => '', 'name' => ''], ['qty' => '', 'unit' => '', 'name' => '']];
  while (count($ingRows) < 3) { $ingRows[] = ['qty' => '', 'unit' => '', 'name' => '']; }
  $stepRows = $form['steps'] ?: [['text' => '', 'timer' => ''], ['text' => '', 'timer' => '']];
  while (count($stepRows) < 2) { $stepRows[] = ['text' => '', 'timer' => '']; }
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link rel="shortcut icon" href="../Project Assets/favicon-thread.svg" type="image/x-icon">
  <link rel="stylesheet" href="./Assets/css/create.css">
  <title>Admin Panel - Create Recipe</title>
  <style>
    .alert-box{display:flex;flex-direction:column;gap:0.3rem;padding:0.85rem 1rem;border-radius:10px;font-size:0.84rem;margin-bottom:1.25rem;line-height:1.5;}
    .alert-success-box{background:rgba(34,197,94,0.1);color:#15803d;border:1px solid rgba(34,197,94,0.25);}
    .alert-error-box{background:rgba(239,68,68,0.1);color:#dc2626;border:1px solid rgba(239,68,68,0.25);}
    .alert-box a{color:inherit;font-weight:600;}
    .card{margin-bottom:1.25rem;}
    .dynamic-item input{min-width:0;}
    .nutrition-item.full{grid-column:1 / -1;}
    a.topbar-icon-btn{text-decoration:none;}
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
      <span class="topbar-title">Create Recipe</span>

      <div class="topbar-right">
        <a href="pending.php" class="topbar-icon-btn" title="Pending approvals">
          <i class="bi bi-bell"></i>
          <?php if (($sbPending ?? 0) > 0): ?><span class="notif-dot"></span><?php endif; ?>
        </a>
        <div class="topbar-profile"><?= e(getInitials($_SESSION['admin_name'] ?? '')) ?></div>
      </div>
    </header>

    <!-- CONTENT -->
    <div class="content">

      <!-- Page Header -->
      <div class="page-header">
        <div>
          <div class="breadcrumb">
            <a href="dashboard.php">Dashboard</a>
            <i class="bi bi-chevron-right"></i>
            <a href="all-recipes.php">All Recipes</a>
            <i class="bi bi-chevron-right"></i>
            <span>Create New</span>
          </div>
          <h1 class="page-title">Create New Recipe</h1>
          <p class="page-sub">Fill in the details below to publish a new recipe.</p>
        </div>
        <div class="header-actions">
          <button class="btn btn-ghost" type="submit" form="recipeForm" name="intent" value="draft"><i class="bi bi-save"></i> Save Draft</button>
          <button class="btn btn-gold btn-lg" type="submit" form="recipeForm" name="intent" value="publish"><i class="bi bi-send"></i> Publish</button>
        </div>
      </div>

      <!-- Alerts -->
      <?php if ($flash): ?>
        <div class="alert-box alert-success-box">
          <div><i class="bi bi-check-circle"></i> <?= e($flash['message']) ?></div>
          <div>
            <?php if (($flash['status'] ?? '') === 'pending'): ?><a href="pending.php">View pending recipes</a> ·<?php endif; ?>
            <a href="all-recipes.php">View all recipes</a> · <a href="dashboard.php">Back to dashboard</a>
          </div>
        </div>
      <?php endif; ?>
      <?php if ($errors): ?>
        <div class="alert-box alert-error-box">
          <?php foreach ($errors as $error): ?>
            <div><i class="bi bi-exclamation-circle"></i> <?= e($error) ?></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <!-- FORM GRID -->
      <form action="create-recipe.php" method="POST" enctype="multipart/form-data" class="form-grid" id="recipeForm" novalidate>
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">

        <!-- LEFT COLUMN -->
        <div>

          <!-- Basic Info -->
          <div class="card">
            <div class="card-header">
              <div class="card-title"><i class="bi bi-info-circle"></i> Basic Information</div>
            </div>
            <div class="card-body">
              <div class="form-group">
                <label class="label-required" for="recipeTitle">Recipe Title</label>
                <input type="text" id="recipeTitle" name="recipe_title" maxlength="255" placeholder="e.g. Creamy Garlic Butter Pasta" value="<?= e($form['title']) ?>"/>
              </div>

              <div class="form-group">
                <label for="shortDesc">Short Description</label>
                <textarea id="shortDesc" name="short_description" maxlength="160" placeholder="A brief, appetizing description of this recipe..." style="min-height:80px;" oninput="document.getElementById('shortCount').textContent = this.value.length"><?= e($form['short_description']) ?></textarea>
                <div class="input-hint"><span id="shortCount"><?= mb_strlen($form['short_description']) ?></span>/160 · Shown in recipe cards and search results.</div>
              </div>

              <div class="form-row">
                <div class="form-group">
                  <label class="label-required" for="categorySelect">Category</label>
                  <select id="categorySelect" name="category_id">
                    <option value="">Select category</option>
                    <?php foreach ($categories as $c): ?>
                      <option value="<?= (int)$c['category_id'] ?>" <?= (string)$form['category_id'] === (string)$c['category_id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
                <div class="form-group">
                  <label for="cuisineSelect">Cuisine</label>
                  <select id="cuisineSelect" name="cuisine_id">
                    <option value="">Select cuisine</option>
                    <?php foreach ($cuisines as $c): ?>
                      <option value="<?= (int)$c['cuisine_id'] ?>" <?= (string)$form['cuisine_id'] === (string)$c['cuisine_id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
              </div>
            </div>
          </div>

          <!-- Full Description -->
          <div class="card">
            <div class="card-header">
              <div class="card-title"><i class="bi bi-text-paragraph"></i> Full Description</div>
            </div>
            <div class="card-body">
              <div class="editor-wrap">
                <textarea class="editor-content" name="full_description" placeholder="Write a detailed description of your recipe: its origin, flavour profile, tips for success..."><?= e($form['full_description']) ?></textarea>
              </div>
            </div>
          </div>

          <!-- Ingredients -->
          <div class="card">
            <div class="card-header">
              <div class="card-title"><i class="bi bi-basket"></i> Ingredients</div>
              <span style="font-size:0.75rem;color:var(--text-muted);">quantity · unit · ingredient</span>
            </div>
            <div class="card-body">
              <div class="dynamic-list" id="ingredientsList">
                <?php foreach ($ingRows as $i => $row): ?>
                  <div class="dynamic-item">
                    <span class="item-number"><?= $i + 1 ?></span>
                    <input type="text" name="ing_qty[]"  maxlength="50"  placeholder="2"    style="width:70px;flex-shrink:0;" value="<?= e($row['qty']) ?>"/>
                    <input type="text" name="ing_unit[]" maxlength="50"  placeholder="cups" style="width:84px;flex-shrink:0;" value="<?= e($row['unit']) ?>"/>
                    <input type="text" name="ing_name[]" maxlength="255" placeholder="all-purpose flour" style="flex:1;" value="<?= e($row['name']) ?>"/>
                    <button class="remove-item-btn" type="button" onclick="removeItem(this)" aria-label="Remove ingredient"><i class="bi bi-trash3"></i></button>
                  </div>
                <?php endforeach; ?>
              </div>
              <button class="add-item-btn" type="button" onclick="addIngredient()"><i class="bi bi-plus"></i> Add Ingredient</button>
            </div>
          </div>

          <!-- Steps -->
          <div class="card">
            <div class="card-header">
              <div class="card-title"><i class="bi bi-list-check"></i> Preparation Steps</div>
              <span style="font-size:0.75rem;color:var(--text-muted);">optional timer in minutes</span>
            </div>
            <div class="card-body">
              <div class="dynamic-list" id="stepsList">
                <?php foreach ($stepRows as $i => $row): ?>
                  <div class="dynamic-item" style="align-items:flex-start;">
                    <span class="item-number" style="margin-top:0.6rem;"><?= $i + 1 ?></span>
                    <textarea name="step_text[]" maxlength="5000" placeholder="Describe this step clearly..." style="flex:1;min-height:72px;"><?= e($row['text']) ?></textarea>
                    <input type="number" name="step_timer[]" min="0" max="1440" placeholder="min" title="Timer (minutes)" style="width:72px;flex-shrink:0;margin-top:0.1rem;" value="<?= e($row['timer']) ?>"/>
                    <button class="remove-item-btn" type="button" onclick="removeItem(this)" style="margin-top:0.6rem;" aria-label="Remove step"><i class="bi bi-trash3"></i></button>
                  </div>
                <?php endforeach; ?>
              </div>
              <button class="add-item-btn" type="button" onclick="addStep()"><i class="bi bi-plus"></i> Add Step</button>
            </div>
          </div>

          <!-- Nutrition -->
          <div class="card">
            <div class="card-header">
              <div class="card-title"><i class="bi bi-heart-pulse"></i> Nutrition Info <span style="font-size:0.72rem;font-weight:400;color:var(--text-muted);margin-left:0.4rem;">(optional)</span></div>
            </div>
            <div class="card-body">
              <div class="nutrition-grid">
                <?php
                  $nutFields = ['calories' => 'Calories (kcal)', 'protein_g' => 'Protein (g)', 'carbs_g' => 'Carbohydrates (g)',
                                'fat_g' => 'Fat (g)', 'fiber_g' => 'Fiber (g)', 'sugar_g' => 'Sugar (g)',
                                'sodium_mg' => 'Sodium (mg)', 'cholesterol_mg' => 'Cholesterol (mg)'];
                  foreach ($nutFields as $key => $label):
                ?>
                  <div class="nutrition-item">
                    <label for="nut_<?= e($key) ?>"><?= e($label) ?></label>
                    <input type="number" id="nut_<?= e($key) ?>" name="<?= e($key) ?>" min="0" step="0.01" placeholder="0" value="<?= e($form['nutrition'][$key]) ?>" />
                  </div>
                <?php endforeach; ?>
                <div class="nutrition-item full">
                  <label for="nut_serving">Serving size</label>
                  <input type="text" id="nut_serving" name="serving_size" maxlength="50" placeholder="e.g. 1 bowl (250g)" value="<?= e($form['nutrition']['serving_size']) ?>" />
                </div>
              </div>
            </div>
          </div>

        </div>

        <!-- RIGHT COLUMN -->
        <div>

          <!-- Cover Image -->
          <div class="card">
            <div class="card-header">
              <div class="card-title"><i class="bi bi-image"></i> Cover Image</div>
            </div>
            <div class="card-body">
              <div class="img-preview" id="imgPreview">
                <img id="previewImg" src="" alt="">
                <button class="img-preview-remove" type="button" onclick="removeImage()" aria-label="Remove image"><i class="bi bi-x"></i></button>
              </div>
              <div class="upload-area" id="uploadArea">
                <input type="file" id="coverInput" name="cover_image" accept="image/jpeg,image/png,image/webp" onchange="previewImage(event)"/>
                <div class="upload-icon"><i class="bi bi-cloud-upload"></i></div>
                <div class="upload-title">Drop image here</div>
                <div class="upload-sub">or click to browse: JPG, PNG, WEBP up to 5MB</div>
              </div>
              <div class="form-group" style="margin-top:1rem;margin-bottom:0;">
                <label for="coverAlt">Image description (alt text)</label>
                <input type="text" id="coverAlt" name="cover_alt" maxlength="255" placeholder="e.g. A bowl of creamy garlic pasta" value="<?= e($form['cover_alt']) ?>"/>
              </div>
            </div>
          </div>

          <!-- Cook Details -->
          <div class="card">
            <div class="card-header">
              <div class="card-title"><i class="bi bi-stopwatch"></i> Cook Details</div>
            </div>
            <div class="card-body">
              <div class="form-group">
                <label for="prepTime">Prep Time</label>
                <div style="display:flex;gap:0.5rem;">
                  <input type="number" id="prepTime" name="prep_time" min="0" max="9999" placeholder="0" style="width:80px;flex-shrink:0;" value="<?= e($form['prep_time']) ?>">
                  <select name="prep_time_unit" style="flex:1;">
                    <?php foreach ($units as $u): ?><option value="<?= $u ?>" <?= $form['prep_time_unit'] === $u ? 'selected' : '' ?>><?= $u ?></option><?php endforeach; ?>
                  </select>
                </div>
              </div>
              <div class="form-group">
                <label for="cookTime">Cook Time</label>
                <div style="display:flex;gap:0.5rem;">
                  <input type="number" id="cookTime" name="cook_time" min="0" max="9999" placeholder="0" style="width:80px;flex-shrink:0;" value="<?= e($form['cook_time']) ?>">
                  <select name="cook_time_unit" style="flex:1;">
                    <?php foreach ($units as $u): ?><option value="<?= $u ?>" <?= $form['cook_time_unit'] === $u ? 'selected' : '' ?>><?= $u ?></option><?php endforeach; ?>
                  </select>
                </div>
              </div>
              <div class="form-group">
                <label for="servings">Servings</label>
                <input type="number" id="servings" name="servings" min="1" max="999" placeholder="e.g. 4" value="<?= e($form['servings']) ?>" />
              </div>
              <div class="form-group">
                <label>Difficulty</label>
                <div class="difficulty-btns">
                  <?php foreach ($difficulties as $d): ?>
                    <button class="diff-btn<?= $form['difficulty'] === $d ? ' active' : '' ?>" type="button" data-value="<?= $d ?>" onclick="setDiff(this)"><?= $d ?></button>
                  <?php endforeach; ?>
                </div>
                <input type="hidden" name="difficulty" id="difficultyInput" value="<?= e($form['difficulty']) ?>">
              </div>
            </div>
          </div>

          <!-- Publish Settings -->
          <div class="card">
            <div class="card-header">
              <div class="card-title"><i class="bi bi-send"></i> Publish Settings</div>
            </div>
            <div class="card-body">
              <div class="form-group">
                <label for="statusSelect">When you press Publish</label>
                <div class="status-select-wrap">
                  <span class="status-dot" id="statusDot"></span>
                  <select id="statusSelect" name="status" onchange="updateStatusDot()">
                    <option value="published" <?= $form['status'] === 'published' ? 'selected' : '' ?>>Publish immediately</option>
                    <option value="pending"   <?= $form['status'] === 'pending'   ? 'selected' : '' ?>>Send for review (Pending)</option>
                  </select>
                </div>
                <div class="input-hint">"Save Draft" always saves as a draft, whatever this says.</div>
              </div>

              <div class="toggle-row">
                <div class="toggle-info">
                  <div class="toggle-label">Featured Recipe</div>
                  <div class="toggle-sub">Show on homepage featured section</div>
                </div>
                <label class="switch"><input type="checkbox" name="is_featured" value="1" <?= $form['is_featured'] ? 'checked' : '' ?>><span class="slider"></span></label>
              </div>

              <div class="toggle-row">
                <div class="toggle-info">
                  <div class="toggle-label">Allow Comments</div>
                  <div class="toggle-sub">Let users comment on this recipe</div>
                </div>
                <label class="switch"><input type="checkbox" name="allow_comments" value="1" <?= $form['allow_comments'] ? 'checked' : '' ?>><span class="slider"></span></label>
              </div>

              <div class="toggle-row">
                <div class="toggle-info">
                  <div class="toggle-label">Notify Subscribers</div>
                  <div class="toggle-sub">Flag for the newsletter (email sending isn't set up yet)</div>
                </div>
                <label class="switch"><input type="checkbox" name="notify_subscribers" value="1" <?= $form['notify_subscribers'] ? 'checked' : '' ?>><span class="slider"></span></label>
              </div>
            </div>
          </div>

          <!-- Author -->
          <div class="card">
            <div class="card-header">
              <div class="card-title"><i class="bi bi-person"></i> Author</div>
            </div>
            <div class="card-body">
              <select name="author_id" <?= $isSuper ? '' : 'disabled' ?>>
                <?php foreach ($authors as $a): ?>
                  <option value="<?= (int)$a['admin_id'] ?>" <?= (int)$form['author_id'] === (int)$a['admin_id'] ? 'selected' : '' ?>>
                    <?= e($a['full_name']) ?><?= (int)$a['admin_id'] === $adminId ? ' (You)' : '' ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <?php if (!$isSuper): ?><div class="input-hint">Recipes you create are credited to you.</div><?php endif; ?>
            </div>
          </div>

          <!-- Action Buttons -->
          <div style="display:flex;flex-direction:column;gap:0.6rem;">
            <button class="btn btn-gold btn-lg btn-block" type="submit" name="intent" value="publish">
              <i class="bi bi-send"></i> Publish Recipe
            </button>
            <button class="btn btn-ghost btn-block" type="submit" name="intent" value="draft">
              <i class="bi bi-save"></i> Save as Draft
            </button>
            <button class="btn btn-danger btn-block" onclick="discardRecipe()" type="button">
              <i class="bi bi-trash3"></i> Discard
            </button>
          </div>

        </div>
      </form>
    </div>
  </div>

  <script>
    // ── Dynamic ingredient / step rows ──
    function renumber(listId) {
      document.querySelectorAll('#' + listId + ' .dynamic-item .item-number').forEach((n, i) => n.textContent = i + 1);
    }
    function removeItem(btn) {
      const list = btn.closest('.dynamic-list');
      if (list.children.length <= 1) {                     // keep one row: just clear it
        list.querySelectorAll('input, textarea').forEach(f => f.value = '');
        return;
      }
      btn.closest('.dynamic-item').remove();
      renumber(list.id);
    }
    function addRow(listId, html, focusSel) {
      const list = document.getElementById(listId);
      const row = document.createElement('div');
      row.className = 'dynamic-item';
      row.innerHTML = html;                                // static markup only, no user data
      if (listId === 'stepsList') row.style.alignItems = 'flex-start';
      list.appendChild(row);
      renumber(listId);
      row.querySelector(focusSel).focus();
    }
    function addIngredient() {
      addRow('ingredientsList',
        '<span class="item-number"></span>' +
        '<input type="text" name="ing_qty[]" maxlength="50" placeholder="2" style="width:70px;flex-shrink:0;"/>' +
        '<input type="text" name="ing_unit[]" maxlength="50" placeholder="cups" style="width:84px;flex-shrink:0;"/>' +
        '<input type="text" name="ing_name[]" maxlength="255" placeholder="all-purpose flour" style="flex:1;"/>' +
        '<button class="remove-item-btn" type="button" onclick="removeItem(this)" aria-label="Remove ingredient"><i class="bi bi-trash3"></i></button>',
        'input[name="ing_qty[]"]');
    }
    function addStep() {
      addRow('stepsList',
        '<span class="item-number" style="margin-top:0.6rem;"></span>' +
        '<textarea name="step_text[]" maxlength="5000" placeholder="Describe this step clearly..." style="flex:1;min-height:72px;"></textarea>' +
        '<input type="number" name="step_timer[]" min="0" max="1440" placeholder="min" title="Timer (minutes)" style="width:72px;flex-shrink:0;margin-top:0.1rem;"/>' +
        '<button class="remove-item-btn" type="button" onclick="removeItem(this)" style="margin-top:0.6rem;" aria-label="Remove step"><i class="bi bi-trash3"></i></button>',
        'textarea');
    }

    // ── Cover image preview ──
    function previewImage(ev) {
      const file = ev.target.files[0];
      if (!file) return;
      if (file.size > 5 * 1024 * 1024) {
        alert('Image must be under 5MB.');
        ev.target.value = '';
        return;
      }
      document.getElementById('previewImg').src = URL.createObjectURL(file);
      document.getElementById('imgPreview').style.display = 'block';
      document.getElementById('uploadArea').style.display = 'none';
    }
    function removeImage() {
      document.getElementById('coverInput').value = '';
      document.getElementById('previewImg').src = '';
      document.getElementById('imgPreview').style.display = 'none';
      document.getElementById('uploadArea').style.display = '';
    }

    // ── Difficulty + status dot ──
    function setDiff(btn) {
      document.querySelectorAll('.diff-btn').forEach(b => b.classList.remove('active'));
      btn.classList.add('active');
      document.getElementById('difficultyInput').value = btn.dataset.value;
    }
    function updateStatusDot() {
      const colours = { published: '#22c55e', pending: '#f97316', draft: '#b09a8e' };
      document.getElementById('statusDot').style.background = colours[document.getElementById('statusSelect').value] || '#b09a8e';
    }
    updateStatusDot();

    function discardRecipe() {
      if (confirm('Discard this recipe? Anything you entered will be lost.')) window.location.href = 'create-recipe.php';
    }

    // stop double-clicks from creating the recipe twice
    let submitting = false;
    document.getElementById('recipeForm').addEventListener('submit', e => {
      if (submitting) { e.preventDefault(); return; }
      submitting = true;
    });
  </script>
</body>
</html>