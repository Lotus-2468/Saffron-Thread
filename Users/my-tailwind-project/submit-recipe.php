<?php
require_once __DIR__ . '/public-init.php';   // session + $db + $adminRoot + helpers (e, csrf_*, flash_*, img_url)

/* ────────────────────────────────────────────────────────────────────────────
   submit-recipe.php — members create / edit their own recipes.
   • New:   submit-recipe.php
   • Edit:  submit-recipe.php?edit=<recipe_id>   (only the owner can edit)
   • "Save draft" keeps it private; "Submit for review" sends it to the admin
     queue as status = 'pending'. Admins publish it from the admin panel.
   Needs profile-migration.sql (recipes.user_id + recipes.author_id NULLable).
   ──────────────────────────────────────────────────────────────────────────── */

if (empty($_SESSION['user_id'])) {
    flash_set('error', 'Please log in to submit a recipe.');
    header('Location: login.php?next=submit-recipe.php');
    exit;
}
if (!$db) { die('The database is unavailable right now. Please try again shortly.'); }
$uid = (int)$_SESSION['user_id'];

// ── Is the database ready? (migration run?) ───────────────────────────────
$rCols = [];
try { foreach ($db->query('SHOW COLUMNS FROM recipes')->fetchAll(PDO::FETCH_ASSOC) as $c) { $rCols[$c['Field']] = $c; } } catch (Throwable $e) {}
$ready = isset($rCols['user_id']) && (($rCols['author_id']['Null'] ?? '') === 'YES');

// ── Lookups ───────────────────────────────────────────────────────────────
$categories = db_rows('SELECT category_id, name FROM categories WHERE is_active = 1 ORDER BY sort_order, name');
$cuisines   = db_rows('SELECT cuisine_id, name FROM cuisines WHERE is_active = 1 ORDER BY name');
$difficulties = ['Easy', 'Medium', 'Hard'];
$timeUnits    = ['minutes', 'hours'];

// ── Editing an existing recipe? ───────────────────────────────────────────
$editId   = (int)($_GET['edit'] ?? $_POST['recipe_id'] ?? 0);
$existing = null;
if ($editId && $ready) {
    $st = $db->prepare('SELECT * FROM recipes WHERE recipe_id = ? AND user_id = ? LIMIT 1');
    $st->execute([$editId, $uid]);
    $existing = $st->fetch(PDO::FETCH_ASSOC);
    if (!$existing) {
        flash_set('error', 'That recipe was not found in your account.');
        header('Location: profile.php?tab=recipes'); exit;
    }
}
$isEdit      = (bool)$existing;
$wasLive     = $isEdit && $existing['status'] === 'published';

// ── Form values (defaults → DB values when editing → POST values on error) ─
$form = [
    'title' => '', 'short_description' => '', 'full_description' => '', 'category_id' => '', 'cuisine_id' => '',
    'prep_time_value' => 15, 'prep_time_unit' => 'minutes', 'cook_time_value' => 30, 'cook_time_unit' => 'minutes',
    'servings' => 4, 'difficulty' => 'Easy', 'cover_image_alt' => '',
    'ingredients' => [], 'steps' => [],
    'nutrition' => ['calories' => '', 'protein_g' => '', 'carbs_g' => '', 'fat_g' => '', 'fiber_g' => '', 'sugar_g' => '', 'sodium_mg' => '', 'serving_size' => ''],
];
if ($isEdit) {
    foreach (['title', 'short_description', 'full_description', 'category_id', 'cuisine_id', 'prep_time_value', 'prep_time_unit',
              'cook_time_value', 'cook_time_unit', 'servings', 'difficulty', 'cover_image_alt'] as $k) { $form[$k] = $existing[$k] ?? $form[$k]; }
    $s = $db->prepare('SELECT quantity, unit, name, notes FROM ingredients WHERE recipe_id = ? ORDER BY sort_order, ingredient_id');
    $s->execute([$editId]);
    $form['ingredients'] = $s->fetchAll(PDO::FETCH_ASSOC);
    $s = $db->prepare('SELECT description, timer_minutes FROM steps WHERE recipe_id = ? ORDER BY step_number');
    $s->execute([$editId]);
    $form['steps'] = $s->fetchAll(PDO::FETCH_ASSOC);
    $s = $db->prepare('SELECT calories, protein_g, carbs_g, fat_g, fiber_g, sugar_g, sodium_mg, serving_size FROM recipe_nutrition WHERE recipe_id = ? LIMIT 1');
    $s->execute([$editId]);
    if ($n = $s->fetch(PDO::FETCH_ASSOC)) {
        foreach ($n as $k => $v) { $form['nutrition'][$k] = ($k !== 'serving_size' && (float)$v == 0) ? '' : $v; }
    }
}

// ── Handle the form ───────────────────────────────────────────────────────
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ready) {
    $intent = (($_POST['intent'] ?? '') === 'submit' || $wasLive) ? 'submit' : 'draft';   // live recipes always go back through review

    $form['title']             = trim((string)($_POST['title'] ?? ''));
    $form['short_description'] = trim((string)($_POST['short_description'] ?? ''));
    $form['full_description']  = trim((string)($_POST['full_description'] ?? ''));
    $form['category_id']       = (int)($_POST['category_id'] ?? 0) ?: '';
    $form['cuisine_id']        = (int)($_POST['cuisine_id'] ?? 0) ?: '';
    $form['prep_time_value']   = max(0, (int)($_POST['prep_time_value'] ?? 0));
    $form['prep_time_unit']    = in_array($_POST['prep_time_unit'] ?? '', $timeUnits, true) ? $_POST['prep_time_unit'] : 'minutes';
    $form['cook_time_value']   = max(0, (int)($_POST['cook_time_value'] ?? 0));
    $form['cook_time_unit']    = in_array($_POST['cook_time_unit'] ?? '', $timeUnits, true) ? $_POST['cook_time_unit'] : 'minutes';
    $form['servings']          = (int)($_POST['servings'] ?? 1);
    $form['difficulty']        = in_array($_POST['difficulty'] ?? '', $difficulties, true) ? $_POST['difficulty'] : 'Easy';
    $form['cover_image_alt']   = trim((string)($_POST['cover_image_alt'] ?? ''));
    foreach (array_keys($form['nutrition']) as $k) { $form['nutrition'][$k] = trim((string)($_POST['nut_' . $k] ?? '')); }

    // Ingredients (parallel arrays) — blank rows are dropped
    $form['ingredients'] = [];
    $iq = $_POST['ing_qty'] ?? []; $iu = $_POST['ing_unit'] ?? []; $in = $_POST['ing_name'] ?? []; $ino = $_POST['ing_notes'] ?? [];
    foreach ((array)$in as $i => $nm) {
        $nm = trim((string)$nm);
        if ($nm === '') { continue; }
        $form['ingredients'][] = ['quantity' => trim((string)($iq[$i] ?? '')), 'unit' => trim((string)($iu[$i] ?? '')), 'name' => $nm, 'notes' => trim((string)($ino[$i] ?? ''))];
    }
    // Steps
    $form['steps'] = [];
    $sd = $_POST['step_desc'] ?? []; $st_ = $_POST['step_timer'] ?? [];
    foreach ((array)$sd as $i => $d) {
        $d = trim((string)$d);
        if ($d === '') { continue; }
        $t = trim((string)($st_[$i] ?? ''));
        $form['steps'][] = ['description' => $d, 'timer_minutes' => ($t === '' ? null : (int)$t)];
    }

    // ── Validation ──
    if (!csrf_ok()) { $errors[] = 'Your session expired. Please try again.'; }
    if (mb_strlen($form['title']) < 3 || mb_strlen($form['title']) > 255)  { $errors[] = 'Give your recipe a title (3–255 characters).'; }
    if (mb_strlen($form['short_description']) > 160)                        { $errors[] = 'The short description must be 160 characters or fewer.'; }
    if ($form['servings'] < 1 || $form['servings'] > 100)                   { $errors[] = 'Servings must be between 1 and 100.'; }
    if ($form['prep_time_value'] > 999 || $form['cook_time_value'] > 999)   { $errors[] = 'Times must be 999 or less.'; }
    if (count($form['ingredients']) > 60)                                   { $errors[] = 'Please keep ingredients to 60 or fewer.'; }
    if (count($form['steps']) > 50)                                         { $errors[] = 'Please keep steps to 50 or fewer.'; }
    foreach ($form['ingredients'] as $ing) {
        if (mb_strlen($ing['name']) > 255 || mb_strlen($ing['quantity']) > 50 || mb_strlen($ing['unit']) > 50 || mb_strlen($ing['notes']) > 255) { $errors[] = 'One of the ingredients is too long.'; break; }
    }
    foreach ($form['steps'] as $stp) {
        if ($stp['timer_minutes'] !== null && ($stp['timer_minutes'] < 0 || $stp['timer_minutes'] > 1440)) { $errors[] = 'Step timers must be between 0 and 1440 minutes.'; break; }
    }
    $catIds = array_column($categories, 'category_id'); $cuiIds = array_column($cuisines, 'cuisine_id');
    if ($form['category_id'] !== '' && !in_array($form['category_id'], array_map('intval', $catIds), true)) { $errors[] = 'Please choose a valid category.'; }
    if ($form['cuisine_id']  !== '' && !in_array($form['cuisine_id'],  array_map('intval', $cuiIds), true)) { $errors[] = 'Please choose a valid cuisine.'; }

    $nutVals = [];
    foreach ($form['nutrition'] as $k => $v) {
        if ($k === 'serving_size') { if (mb_strlen($v) > 50) { $errors[] = 'Serving size is too long.'; } continue; }
        if ($v === '') { $nutVals[$k] = 0; continue; }
        if (!is_numeric($v) || $v < 0 || $v > 9999) { $errors[] = 'Nutrition values must be numbers between 0 and 9999.'; break; }
        $nutVals[$k] = round((float)$v, 2);
    }
    $hasNutrition = (bool)array_filter($form['nutrition'], fn($v) => $v !== '');

    // Cover image
    $newCover = null;
    $f = $_FILES['cover_image'] ?? null;
    if ($f && $f['error'] !== UPLOAD_ERR_NO_FILE) {
        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        if ($f['error'] !== UPLOAD_ERR_OK)                                                       { $errors[] = 'The cover photo could not be uploaded.'; }
        elseif ($f['size'] > 5 * 1024 * 1024)                                                    { $errors[] = 'The cover photo must be under 5MB.'; }
        elseif (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) || !@getimagesize($f['tmp_name'])) { $errors[] = 'The cover photo must be a JPG, PNG or WEBP image.'; }
        elseif (!$adminRoot)                                                                     { $errors[] = 'The upload folder could not be found.'; }
        else { $newCover = ['tmp' => $f['tmp_name'], 'ext' => $ext]; }
    }

    // Stricter rules when sending for review
    if ($intent === 'submit') {
        if (mb_strlen($form['short_description']) < 10) { $errors[] = 'Add a short description (at least 10 characters).'; }
        if ($form['category_id'] === '')                { $errors[] = 'Choose a category.'; }
        if (!$form['ingredients'])                      { $errors[] = 'Add at least one ingredient.'; }
        if (!$form['steps'])                            { $errors[] = 'Add at least one step.'; }
        if (!$newCover && empty($existing['cover_image'])) { $errors[] = 'Upload a cover photo before submitting for review.'; }
    }

    // ── Save ──
    if (!$errors) {
        $savedFile = null;
        try {
            if ($newCover) {
                $dir = $adminRoot . '/uploads';
                if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
                $savedFile = bin2hex(random_bytes(16)) . '.' . $newCover['ext'];
                if (!move_uploaded_file($newCover['tmp'], $dir . '/' . $savedFile)) { throw new RuntimeException('Could not save the cover photo.'); }
            }
            $cover  = $savedFile ?? ($existing['cover_image'] ?? null);
            $status = $intent === 'submit' ? 'pending' : 'draft';
            $catId  = $form['category_id'] === '' ? null : (int)$form['category_id'];
            $cuiId  = $form['cuisine_id']  === '' ? null : (int)$form['cuisine_id'];
            $desc   = $form['short_description'] === '' ? null : $form['short_description'];

            $db->beginTransaction();
            if ($isEdit) {
                $recipeId = $editId;
                $db->prepare('UPDATE recipes SET title=?, short_description=?, full_description=?, category_id=?, cuisine_id=?,
                                  prep_time_value=?, prep_time_unit=?, cook_time_value=?, cook_time_unit=?, servings=?, difficulty=?,
                                  cover_image=?, cover_image_alt=?, status=? WHERE recipe_id=? AND user_id=?')
                   ->execute([$form['title'], $desc, $form['full_description'], $catId, $cuiId,
                              $form['prep_time_value'], $form['prep_time_unit'], $form['cook_time_value'], $form['cook_time_unit'],
                              $form['servings'], $form['difficulty'], $cover, $form['cover_image_alt'], $status, $editId, $uid]);
            } else {
                // Unique slug
                $base = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $form['title']))), '-') ?: 'recipe';
                $slug = $base; $n = 2;
                $chk = $db->prepare('SELECT 1 FROM recipes WHERE slug = ? LIMIT 1');
                while (true) { $chk->execute([$slug]); if (!$chk->fetchColumn()) { break; } $slug = $base . '-' . $n++; }

                $db->prepare('INSERT INTO recipes (title, slug, short_description, full_description, category_id, cuisine_id, author_id, user_id,
                                  prep_time_value, prep_time_unit, cook_time_value, cook_time_unit, servings, difficulty,
                                  cover_image, cover_image_alt, status, allow_comments)
                              VALUES (?,?,?,?,?,?,NULL,?,?,?,?,?,?,?,?,?,?,1)')
                   ->execute([$form['title'], $slug, $desc, $form['full_description'], $catId, $cuiId, $uid,
                              $form['prep_time_value'], $form['prep_time_unit'], $form['cook_time_value'], $form['cook_time_unit'],
                              $form['servings'], $form['difficulty'], $cover, $form['cover_image_alt'], $status]);
                $recipeId = (int)$db->lastInsertId();
            }

            // Replace ingredients / steps / nutrition
            $db->prepare('DELETE FROM ingredients WHERE recipe_id = ?')->execute([$recipeId]);
            $ins = $db->prepare('INSERT INTO ingredients (recipe_id, name, quantity, unit, notes, sort_order) VALUES (?,?,?,?,?,?)');
            foreach ($form['ingredients'] as $i => $ing) {
                $ins->execute([$recipeId, $ing['name'], $ing['quantity'] ?: null, $ing['unit'] ?: null, $ing['notes'] ?: null, $i]);
            }
            $db->prepare('DELETE FROM steps WHERE recipe_id = ?')->execute([$recipeId]);
            $ins = $db->prepare('INSERT INTO steps (recipe_id, step_number, description, timer_minutes) VALUES (?,?,?,?)');
            foreach ($form['steps'] as $i => $stp) { $ins->execute([$recipeId, $i + 1, $stp['description'], $stp['timer_minutes']]); }

            $db->prepare('DELETE FROM recipe_nutrition WHERE recipe_id = ?')->execute([$recipeId]);
            if ($hasNutrition) {
                $db->prepare('INSERT INTO recipe_nutrition (recipe_id, calories, protein_g, carbs_g, fat_g, fiber_g, sugar_g, sodium_mg, serving_size)
                              VALUES (?,?,?,?,?,?,?,?,?)')
                   ->execute([$recipeId, $nutVals['calories'], $nutVals['protein_g'], $nutVals['carbs_g'], $nutVals['fat_g'],
                              $nutVals['fiber_g'], $nutVals['sugar_g'], $nutVals['sodium_mg'], $form['nutrition']['serving_size'] ?: null]);
            }
            $db->commit();

            // Remove the replaced cover photo only after everything succeeded
            if ($savedFile && !empty($existing['cover_image']) && strpos($existing['cover_image'], '/') === false) {
                @unlink($adminRoot . '/uploads/' . basename($existing['cover_image']));
            }
            flash_set('success', $intent === 'submit'
                ? '“' . $form['title'] . '” was submitted for review. We’ll let you know once it’s live!'
                : 'Draft saved — “' . $form['title'] . '”.');
            header('Location: profile.php?tab=recipes'); exit;

        } catch (Throwable $e) {
            if ($db->inTransaction()) { $db->rollBack(); }
            if ($savedFile) { @unlink($adminRoot . '/uploads/' . $savedFile); }
            $errors[] = 'Something went wrong while saving. Please try again.';
        }
    }
}

$currentCover = $isEdit && !empty($existing['cover_image']) ? img_url($existing['cover_image']) : '';
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$units = ['g', 'kg', 'ml', 'l', 'cup', 'tbsp', 'tsp', 'pcs', 'slice', 'pinch', 'clove', 'can'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="../../Project Assets/favicon-thread.svg" type="image/x-icon">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;600;700&family=Lato:wght@300;400;700&display=swap" rel="stylesheet">
    <title><?= $isEdit ? 'Edit Recipe' : 'Submit a Recipe' ?> — The Saffron Thread</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        :root { --bark:#5C3D2E; --bark-dark:#3d2518; --bark-mid:#7a5240; --gold:#F4C430; --cream:#F5EDE8; --cream-mid:#ecddd5; }
        body { margin: 0; font-family: 'Lato', sans-serif; background: var(--cream); color: var(--bark); }
        h1, h2, h3 { font-family: 'Playfair Display', serif; margin: 0; }
        a { color: inherit; text-decoration: none; }

        .sr-hero { background: linear-gradient(135deg, var(--bark-dark) 0%, var(--bark-mid) 60%, var(--bark) 100%); padding: 2.6rem 1.5rem 3.4rem; color: #fff; text-align: center; position: relative; overflow: hidden; }
        .sr-hero::after { content:''; position:absolute; inset:0; background-image: radial-gradient(circle, rgba(244,196,48,.07) 1px, transparent 1px); background-size: 24px 24px; }
        .sr-hero > * { position: relative; z-index: 1; }
        .sr-hero small { color: var(--gold); font-weight: 700; letter-spacing: .14em; text-transform: uppercase; font-size: .72rem; }
        .sr-hero h1 { font-size: clamp(1.8rem, 4vw, 2.6rem); margin: .4rem 0 .5rem; }
        .sr-hero p { margin: 0 auto; max-width: 34rem; color: rgba(245,237,232,.8); line-height: 1.6; font-size: .95rem; }

        .sr-wrap { max-width: 52rem; margin: -1.8rem auto 0; padding: 0 1.25rem 5rem; position: relative; z-index: 2; }
        .card { background: #fff; border: 1px solid var(--cream-mid); border-radius: 16px; box-shadow: 0 2px 16px rgba(92,61,46,.07); margin-bottom: 1.25rem; overflow: hidden; }
        .card-head { display: flex; align-items: center; justify-content: space-between; gap: .5rem; padding: 1rem 1.4rem; border-bottom: 1px solid var(--cream-mid); }
        .card-title { font-family: 'Playfair Display', serif; font-weight: 700; font-size: 1.02rem; color: var(--bark-dark); display: flex; align-items: center; gap: .5rem; }
        .card-title i { color: var(--gold); }
        .card-body { padding: 1.4rem; }
        .opt { font-size: .7rem; font-weight: 700; color: var(--bark-mid); background: var(--cream); padding: 2px 9px; border-radius: 20px; text-transform: uppercase; letter-spacing: .05em; }

        .fg { margin-bottom: 1.1rem; }
        .fg:last-child { margin-bottom: 0; }
        .fg label { display: block; font-size: .78rem; font-weight: 700; color: var(--bark-dark); text-transform: uppercase; letter-spacing: .04em; margin-bottom: .4rem; }
        .fg input, .fg select, .fg textarea, .row-in { width: 100%; padding: .7rem .95rem; border: 1.5px solid var(--cream-mid); border-radius: 10px; font: inherit; font-size: .92rem; color: var(--bark-dark); background: var(--cream); outline: none; transition: border-color .2s, box-shadow .2s; }
        .fg input:focus, .fg select:focus, .fg textarea:focus, .row-in:focus { border-color: var(--gold); box-shadow: 0 0 0 3px rgba(244,196,48,.18); background: #fff; }
        .fg textarea { resize: vertical; min-height: 110px; line-height: 1.6; }
        .hint { font-size: .72rem; color: var(--bark-mid); opacity: .75; margin-top: .3rem; display: flex; justify-content: space-between; }
        .grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
        .grid3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1rem; }
        .grid4 { display: grid; grid-template-columns: repeat(4, 1fr); gap: 1rem; }
        .inline { display: grid; grid-template-columns: 1fr 1fr; gap: .5rem; }

        .cover { display: flex; gap: 1.1rem; align-items: center; flex-wrap: wrap; }
        .cover-prev { width: 150px; height: 112px; border-radius: 12px; background: var(--cream) center/cover no-repeat; border: 2px dashed var(--cream-mid); display: flex; align-items: center; justify-content: center; color: #b09a8e; font-size: 1.8rem; flex-shrink: 0; }

        .row-list { display: flex; flex-direction: column; gap: .6rem; }
        .ing-row { display: grid; grid-template-columns: 80px 100px 1fr 1fr 38px; gap: .5rem; align-items: center; }
        .step-row { display: grid; grid-template-columns: 34px 1fr 100px 38px; gap: .6rem; align-items: start; }
        .step-no { width: 34px; height: 34px; border-radius: 50%; background: var(--gold); color: var(--bark-dark); font-weight: 700; display: flex; align-items: center; justify-content: center; font-size: .85rem; margin-top: 4px; }
        .step-row textarea.row-in { min-height: 72px; resize: vertical; line-height: 1.5; }
        .x-btn { width: 38px; height: 38px; border-radius: 10px; border: 1.5px solid rgba(239,68,68,.2); background: rgba(239,68,68,.08); color: #dc2626; cursor: pointer; font-size: 1rem; }
        .x-btn:hover { background: #ef4444; color: #fff; }
        .step-row .x-btn { margin-top: 2px; }

        .btn { display: inline-flex; align-items: center; justify-content: center; gap: .45rem; padding: .7rem 1.4rem; border-radius: 30px; font: inherit; font-size: .88rem; font-weight: 700; border: 0; cursor: pointer; transition: all .2s; }
        .btn-gold { background: var(--gold); color: var(--bark-dark); }
        .btn-gold:hover { background: #e0b22a; transform: translateY(-1px); box-shadow: 0 4px 16px rgba(244,196,48,.35); }
        .btn-bark { background: var(--bark); color: #fff; }
        .btn-bark:hover { background: var(--bark-mid); transform: translateY(-1px); }
        .btn-outline { background: transparent; color: var(--bark); border: 2px solid var(--cream-mid); }
        .btn-outline:hover { border-color: var(--bark); background: var(--cream); }
        .btn-add { background: var(--cream); color: var(--bark); border: 1.5px dashed var(--cream-mid); width: 100%; margin-top: .8rem; }
        .btn-add:hover { border-color: var(--gold); background: #fff; }

        .actions { position: sticky; bottom: 0; z-index: 30; background: rgba(245,237,232,.94); backdrop-filter: blur(8px); border-top: 1px solid var(--cream-mid); padding: .85rem 1.25rem; }
        .actions-in { max-width: 52rem; margin: 0 auto; display: flex; gap: .7rem; flex-wrap: wrap; justify-content: flex-end; align-items: center; }
        .actions-in .note { margin-right: auto; font-size: .78rem; color: var(--bark-mid); }

        .alert { border-radius: 12px; padding: .9rem 1.1rem; font-size: .88rem; line-height: 1.5; margin-bottom: 1.25rem; border: 1px solid; }
        .alert.err { background: #fef2f2; border-color: #fecaca; color: #b91c1c; }
        .alert.warn { background: #fff8e1; border-color: var(--gold); color: var(--bark-mid); }
        .alert.info { background: #fff; border-color: var(--cream-mid); color: var(--bark-mid); }
        .alert ul { margin: .3rem 0 0; padding-left: 1.2rem; }
        .alert code { background: rgba(0,0,0,.06); padding: 1px 6px; border-radius: 5px; font-size: .8rem; }

        @media (max-width: 700px) {
            .grid2, .grid3, .grid4 { grid-template-columns: 1fr 1fr; }
            .ing-row { grid-template-columns: 1fr 1fr 38px; }
            .ing-row .i-name { grid-column: 1 / 3; grid-row: 2; }
            .ing-row .i-notes { grid-column: 1 / 3; grid-row: 3; }
            .ing-row .x-btn { grid-column: 3; grid-row: 1; }
            .step-row { grid-template-columns: 34px 1fr 38px; }
            .step-row .s-timer { grid-column: 2; grid-row: 2; }
            .step-row .x-btn { grid-column: 3; grid-row: 1; }
            .actions-in .note { width: 100%; }
        }
        @media (max-width: 460px) { .grid2, .grid3, .grid4 { grid-template-columns: 1fr; } }
    </style>
</head>
<body>

<?php include __DIR__ . '/header.php'; ?>

<div class="sr-hero">
    <small><i class="bi bi-journal-plus"></i> <?= $isEdit ? 'Edit your recipe' : 'Share with the community' ?></small>
    <h1><?= $isEdit ? e($form['title'] ?: 'Edit Recipe') : 'Submit a Recipe' ?></h1>
    <p>Save it as a draft while you work, then send it for review. Our editors check every recipe before it goes live.</p>
</div>

<div class="sr-wrap">

<?php if (!$ready): ?>
    <div class="alert warn">
        <strong><i class="bi bi-database-exclamation"></i> One-time setup needed.</strong>
        Run <code>profile-migration.sql</code> in phpMyAdmin (it adds <code>recipes.user_id</code> and lets <code>recipes.author_id</code> be empty for member recipes), then refresh this page.
    </div>
<?php else: ?>

    <?php if ($wasLive): ?>
        <div class="alert info"><i class="bi bi-info-circle"></i> This recipe is live. Saving your changes will send it back for review, and it will stay hidden until it's approved again.</div>
    <?php elseif ($isEdit && $existing['status'] === 'pending'): ?>
        <div class="alert info"><i class="bi bi-hourglass-split"></i> This recipe is waiting for review. You can still edit it.</div>
    <?php endif; ?>

    <?php if ($errors): ?>
        <div class="alert err"><strong><i class="bi bi-exclamation-circle"></i> Please fix the following:</strong>
            <ul><?php foreach ($errors as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <form method="POST" action="submit-recipe.php<?= $isEdit ? '?edit=' . $editId : '' ?>" enctype="multipart/form-data" id="recipeForm" novalidate>
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <?php if ($isEdit): ?><input type="hidden" name="recipe_id" value="<?= $editId ?>"><?php endif; ?>

        <!-- BASICS -->
        <div class="card">
            <div class="card-head"><div class="card-title"><i class="bi bi-card-text"></i> The Basics</div></div>
            <div class="card-body">
                <div class="fg"><label for="title">Recipe title *</label>
                    <input type="text" id="title" name="title" value="<?= e($form['title']) ?>" maxlength="255" placeholder="e.g. Smoky Party Jollof Rice" required></div>
                <div class="fg"><label for="short_description">Short description</label>
                    <input type="text" id="short_description" name="short_description" value="<?= e($form['short_description']) ?>" maxlength="160" placeholder="One line that makes people hungry">
                    <div class="hint"><span>Shown on recipe cards.</span><span id="sdCount">0 / 160</span></div></div>
                <div class="grid2">
                    <div class="fg"><label for="category_id">Category</label>
                        <select id="category_id" name="category_id"><option value="">— Choose —</option>
                            <?php foreach ($categories as $c): ?><option value="<?= (int)$c['category_id'] ?>" <?= (string)$form['category_id'] === (string)$c['category_id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
                        </select></div>
                    <div class="fg"><label for="cuisine_id">Cuisine</label>
                        <select id="cuisine_id" name="cuisine_id"><option value="">— Choose —</option>
                            <?php foreach ($cuisines as $c): ?><option value="<?= (int)$c['cuisine_id'] ?>" <?= (string)$form['cuisine_id'] === (string)$c['cuisine_id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
                        </select></div>
                </div>
                <div class="fg"><label for="full_description">The story</label>
                    <textarea id="full_description" name="full_description" placeholder="Where does this recipe come from? Any tips or substitutions?"><?= e($form['full_description']) ?></textarea></div>
            </div>
        </div>

        <!-- COVER -->
        <div class="card">
            <div class="card-head"><div class="card-title"><i class="bi bi-image"></i> Cover Photo</div><span class="opt">Required to submit</span></div>
            <div class="card-body">
                <div class="cover">
                    <div class="cover-prev" id="coverPrev" style="<?= $currentCover ? "background-image:url('" . e($currentCover) . "')" : '' ?>"><?= $currentCover ? '' : '<i class="bi bi-camera"></i>' ?></div>
                    <div style="flex:1;min-width:220px">
                        <div class="fg"><label for="cover_image"><?= $currentCover ? 'Replace photo' : 'Upload photo' ?></label>
                            <input type="file" id="cover_image" name="cover_image" accept="image/jpeg,image/png,image/webp">
                            <div class="hint"><span>JPG, PNG or WEBP · up to 5MB</span></div></div>
                        <div class="fg"><label for="cover_image_alt">Photo description (for accessibility)</label>
                            <input type="text" id="cover_image_alt" name="cover_image_alt" value="<?= e($form['cover_image_alt']) ?>" maxlength="255" placeholder="e.g. A pot of smoky jollof rice with fried plantain"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TIME & SERVINGS -->
        <div class="card">
            <div class="card-head"><div class="card-title"><i class="bi bi-stopwatch"></i> Time &amp; Servings</div></div>
            <div class="card-body">
                <div class="grid4">
                    <div class="fg"><label>Prep time</label>
                        <div class="inline">
                            <input type="number" min="0" max="999" name="prep_time_value" value="<?= (int)$form['prep_time_value'] ?>" class="row-in">
                            <select name="prep_time_unit" class="row-in"><?php foreach ($timeUnits as $u): ?><option <?= $form['prep_time_unit'] === $u ? 'selected' : '' ?>><?= $u ?></option><?php endforeach; ?></select>
                        </div></div>
                    <div class="fg"><label>Cook time</label>
                        <div class="inline">
                            <input type="number" min="0" max="999" name="cook_time_value" value="<?= (int)$form['cook_time_value'] ?>" class="row-in">
                            <select name="cook_time_unit" class="row-in"><?php foreach ($timeUnits as $u): ?><option <?= $form['cook_time_unit'] === $u ? 'selected' : '' ?>><?= $u ?></option><?php endforeach; ?></select>
                        </div></div>
                    <div class="fg"><label for="servings">Servings</label>
                        <input type="number" id="servings" min="1" max="100" name="servings" value="<?= (int)$form['servings'] ?>"></div>
                    <div class="fg"><label for="difficulty">Difficulty</label>
                        <select id="difficulty" name="difficulty"><?php foreach ($difficulties as $d): ?><option <?= $form['difficulty'] === $d ? 'selected' : '' ?>><?= $d ?></option><?php endforeach; ?></select></div>
                </div>
            </div>
        </div>

        <!-- INGREDIENTS -->
        <div class="card">
            <div class="card-head"><div class="card-title"><i class="bi bi-basket"></i> Ingredients</div><span class="opt">At least 1 to submit</span></div>
            <div class="card-body">
                <div class="row-list" id="ingList"></div>
                <button type="button" class="btn btn-add" onclick="addIng()"><i class="bi bi-plus-lg"></i> Add ingredient</button>
                <datalist id="unitList"><?php foreach ($units as $u): ?><option value="<?= e($u) ?>"><?php endforeach; ?></datalist>
            </div>
        </div>

        <!-- STEPS -->
        <div class="card">
            <div class="card-head"><div class="card-title"><i class="bi bi-list-ol"></i> Method</div><span class="opt">At least 1 to submit</span></div>
            <div class="card-body">
                <div class="row-list" id="stepList"></div>
                <button type="button" class="btn btn-add" onclick="addStep()"><i class="bi bi-plus-lg"></i> Add step</button>
            </div>
        </div>

        <!-- NUTRITION -->
        <div class="card">
            <div class="card-head"><div class="card-title"><i class="bi bi-heart-pulse"></i> Nutrition <small style="font-weight:400;color:var(--bark-mid)">(per serving)</small></div><span class="opt">Optional</span></div>
            <div class="card-body">
                <div class="grid4">
                    <?php foreach (['calories' => 'Calories (kcal)', 'protein_g' => 'Protein (g)', 'carbs_g' => 'Carbs (g)', 'fat_g' => 'Fat (g)', 'fiber_g' => 'Fibre (g)', 'sugar_g' => 'Sugar (g)', 'sodium_mg' => 'Sodium (mg)'] as $k => $lbl): ?>
                        <div class="fg"><label for="nut_<?= $k ?>"><?= e($lbl) ?></label>
                            <input type="number" step="0.01" min="0" max="9999" id="nut_<?= $k ?>" name="nut_<?= $k ?>" value="<?= e($form['nutrition'][$k]) ?>"></div>
                    <?php endforeach; ?>
                    <div class="fg"><label for="nut_serving_size">Serving size</label>
                        <input type="text" id="nut_serving_size" name="nut_serving_size" value="<?= e($form['nutrition']['serving_size']) ?>" maxlength="50" placeholder="e.g. 1 bowl"></div>
                </div>
            </div>
        </div>

        <!-- ACTIONS -->
        <div class="actions">
            <div class="actions-in">
                <span class="note"><i class="bi bi-shield-check"></i> Only you can see drafts.</span>
                <a href="profile.php?tab=recipes" class="btn btn-outline">Cancel</a>
                <?php if (!$wasLive): ?>
                    <button type="submit" name="intent" value="draft" class="btn btn-bark"><i class="bi bi-save"></i> Save draft</button>
                <?php endif; ?>
                <button type="submit" name="intent" value="submit" class="btn btn-gold"><i class="bi bi-send"></i> <?= $wasLive ? 'Save &amp; send for review' : 'Submit for review' ?></button>
            </div>
        </div>
    </form>

<?php endif; ?>
</div>

<script>
    const INIT_ING   = <?= json_encode(array_values($form['ingredients']), $jsonFlags) ?>;
    const INIT_STEPS = <?= json_encode(array_values($form['steps']), $jsonFlags) ?>;

    // Build rows with the DOM (values set as properties, never as HTML) so user text can't break the page.
    function el(tag, attrs = {}, kids = []) {
        const n = document.createElement(tag);
        for (const [k, v] of Object.entries(attrs)) { if (k === 'class') n.className = v; else if (k === 'value') n.value = v; else n.setAttribute(k, v); }
        kids.forEach(c => n.appendChild(c)); return n;
    }
    function removeBtn(onclick) {
        const b = el('button', { type: 'button', class: 'x-btn', 'aria-label': 'Remove' }); b.innerHTML = '<i class="bi bi-x-lg"></i>'; b.onclick = onclick; return b;
    }

    function addIng(d = {}) {
        const row = el('div', { class: 'ing-row' }, [
            el('input', { class: 'row-in', name: 'ing_qty[]',  placeholder: 'Qty',  value: d.quantity ?? '', maxlength: 50 }),
            el('input', { class: 'row-in', name: 'ing_unit[]', placeholder: 'Unit', value: d.unit ?? '', list: 'unitList', maxlength: 50 }),
            el('input', { class: 'row-in i-name',  name: 'ing_name[]',  placeholder: 'Ingredient', value: d.name ?? '', maxlength: 255 }),
            el('input', { class: 'row-in i-notes', name: 'ing_notes[]', placeholder: 'Notes (optional)', value: d.notes ?? '', maxlength: 255 }),
        ]);
        row.appendChild(removeBtn(() => { row.remove(); }));
        document.getElementById('ingList').appendChild(row);
        if (!d.name && !d.quantity) row.querySelector('input').focus();
    }

    function renumber() { document.querySelectorAll('#stepList .step-no').forEach((n, i) => n.textContent = i + 1); }
    function addStep(d = {}) {
        const ta = el('textarea', { class: 'row-in', name: 'step_desc[]', placeholder: 'Describe this step…' }); ta.value = d.description ?? '';
        const row = el('div', { class: 'step-row' }, [
            el('div', { class: 'step-no' }), ta,
            el('input', { class: 'row-in s-timer', type: 'number', min: 0, max: 1440, name: 'step_timer[]', placeholder: 'Timer (min)', value: d.timer_minutes ?? '' }),
        ]);
        row.appendChild(removeBtn(() => { row.remove(); renumber(); }));
        document.getElementById('stepList').appendChild(row);
        renumber();
        if (!d.description) ta.focus();
    }

    if (document.getElementById('ingList')) {
        (INIT_ING.length   ? INIT_ING   : [{}, {}, {}]).forEach(d => addIng(d));
        (INIT_STEPS.length ? INIT_STEPS : [{}, {}]).forEach(d => addStep(d));
        document.activeElement && document.activeElement.blur();

        // Short-description counter
        const sd = document.getElementById('short_description'), cnt = document.getElementById('sdCount');
        const upd = () => cnt.textContent = sd.value.length + ' / 160'; sd.addEventListener('input', upd); upd();

        // Cover preview
        document.getElementById('cover_image').addEventListener('change', e => {
            const f = e.target.files[0]; if (!f) return;
            const r = new FileReader();
            r.onload = ev => { const p = document.getElementById('coverPrev'); p.style.backgroundImage = `url(${ev.target.result})`; p.style.backgroundSize = 'cover'; p.textContent = ''; };
            r.readAsDataURL(f);
        });
    }
</script>
</body>
</html>