<?php
require_once __DIR__ . '/public-init.php';

/**
 * recipe.php — one recipe, opened from a card: recipe.php?slug=jollof-rice
 * Tables used: recipes, categories, cuisines, ingredients, steps, recipe_nutrition,
 * admins / users (for the author name). Styles are self-contained (prefix rd-).
 */

$slug = trim((string)($_GET['slug'] ?? ''));
$id   = (int)($_GET['id'] ?? 0);          // also works as recipe.php?id=12

// ── Load the recipe ────────────────────────────────────────────────────────
$r = null;
if ($slug !== '' || $id > 0) {
    $rows = db_rows("
        SELECT r.*, c.name AS category_name, c.slug AS category_slug, cu.name AS cuisine_name
          FROM recipes r
          LEFT JOIN categories c  ON c.category_id = r.category_id
          LEFT JOIN cuisines  cu  ON cu.cuisine_id = r.cuisine_id
         WHERE " . ($slug !== '' ? 'r.slug = ?' : 'r.recipe_id = ?') . ' LIMIT 1',
        [$slug !== '' ? $slug : $id]);
    $r = $rows[0] ?? null;
}

// Only published recipes are public; the owner or an admin may preview their own drafts
if ($r && $r['status'] !== 'published') {
    $isOwner = !empty($_SESSION['user_id']) && !empty($r['user_id']) && (int)$r['user_id'] === (int)$_SESSION['user_id'];
    if (!$isOwner && empty($_SESSION['admin_id'])) { $r = null; }
}

if (!$r) {
    http_response_code(404);
    $notFound = true;
} else {
    $notFound = false;
    $rid = (int)$r['recipe_id'];

    // Count a view once per visitor session
    if (empty($_SESSION['viewed_recipes'][$rid]) && $r['status'] === 'published') {
        $_SESSION['viewed_recipes'][$rid] = 1;
        try { $db->prepare('UPDATE recipes SET view_count = view_count + 1 WHERE recipe_id = ?')->execute([$rid]); $r['view_count']++; }
        catch (Throwable $e) { /* column missing — ignore */ }
    }

    $ingredients = db_rows('SELECT name, quantity, unit, notes FROM ingredients WHERE recipe_id = ? ORDER BY sort_order, 1', [$rid]);
    $steps       = db_rows('SELECT step_number, description, timer_minutes FROM steps WHERE recipe_id = ? ORDER BY step_number', [$rid]);
    $nutrition   = (db_rows('SELECT * FROM recipe_nutrition WHERE recipe_id = ? LIMIT 1', [$rid])[0] ?? null);

    // Author (admin or member)
    $author = '';
    if (!empty($r['author_id']))    { $author = (string)db_val('SELECT full_name FROM admins WHERE admin_id = ?', [(int)$r['author_id']], ''); }
    if ($author === '' && !empty($r['user_id'])) { $author = (string)db_val('SELECT full_name FROM users WHERE user_id = ?', [(int)$r['user_id']], ''); }

    // More like this (same category first, then newest)
    $related = db_rows("
        SELECT recipe_id, title, slug, cover_image, cover_image_alt,
               prep_time_value, prep_time_unit, cook_time_value, cook_time_unit
          FROM recipes
         WHERE status = 'published' AND recipe_id <> ?
      ORDER BY (category_id = ?) DESC, published_at DESC LIMIT 3", [$rid, (int)$r['category_id']]);
}

// ── View helpers ───────────────────────────────────────────────────────────
function rd_qty($q): string {
    if ($q === null || $q === '' || (float)$q == 0) { return ''; }
    $q = (float)$q;
    $whole = floor($q); $frac = $q - $whole;
    $map = ['¼' => .25, '⅓' => 1/3, '½' => .5, '⅔' => 2/3, '¾' => .75];
    foreach ($map as $sym => $v) { if (abs($frac - $v) < 0.02) { return ($whole ? (int)$whole . ' ' : '') . $sym; } }
    return rtrim(rtrim(number_format($q, 2, '.', ''), '0'), '.');
}
function rd_time($v, $u): string {
    $v = (int)$v; if ($v <= 0) { return '—'; }
    $u = stripos((string)$u, 'h') === 0 ? ($v > 1 ? 'hrs' : 'hr') : 'min';
    return "$v $u";
}
function rd_nut($v, string $unit = 'g'): string { return ($v === null || $v === '') ? '—' : rtrim(rtrim(number_format((float)$v, 1, '.', ''), '0'), '.') . $unit; }

$pageTitle = $notFound ? 'Recipe not found' : $r['title'];
$pageDesc  = $notFound ? '' : ($r['short_description'] ?: '');
$cover     = (!$notFound && $r['cover_image']) ? img_url($r['cover_image']) : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — The Saffron Thread</title>
    <?php if ($pageDesc): ?><meta name="description" content="<?= e($pageDesc) ?>"><?php endif; ?>
    <meta property="og:title" content="<?= e($pageTitle) ?>">
    <?php if ($cover): ?><meta property="og:image" content="<?= e($cover) ?>"><?php endif; ?>
    <link rel="shortcut icon" href="../../Project Assets/favicon-thread.svg" type="image/x-icon">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body { margin: 0; background: #F5EDE8; color: #3d2518; font-family: 'DM Sans', sans-serif; }
        .rd { padding: 1.5rem 1.5rem 4rem; }
        .rd-wrap { max-width: 1100px; margin: 0 auto; }
        .rd h1, .rd h2, .rd h3 { font-family: 'Playfair Display', serif; margin: 0; }
        .rd a { color: inherit; }
        .rd-crumbs { font-size: .85rem; color: #7a6258; margin: .5rem 0 1.25rem; display: flex; flex-wrap: wrap; gap: .4rem; align-items: center; }
        .rd-crumbs a { text-decoration: none; } .rd-crumbs a:hover { color: #5C3D2E; text-decoration: underline; }

        .rd-hero { display: grid; grid-template-columns: 1fr; gap: 1.75rem; background: #fff; border: 1px solid #ecddd5; border-radius: 1.5rem; overflow: hidden; box-shadow: 0 10px 30px rgba(92,61,46,.08); }
        @media (min-width: 860px) { .rd-hero { grid-template-columns: 1.05fr 1fr; } }
        .rd-photo { background: #ecddd5; min-height: 280px; position: relative; }
        .rd-photo img { width: 100%; height: 100%; object-fit: cover; display: block; position: absolute; inset: 0; }
        .rd-photo .rd-noimg { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center; font-size: 3.5rem; color: #b09a8e; }
        .rd-info { padding: 2rem 1.75rem 2rem; display: flex; flex-direction: column; gap: 1rem; }
        .rd-tags { display: flex; flex-wrap: wrap; gap: .5rem; }
        .rd-tag { font-size: .72rem; font-weight: 600; letter-spacing: .05em; text-transform: uppercase; padding: .3rem .7rem; border-radius: 999px; background: rgba(244,196,48,.22); color: #5C3D2E; text-decoration: none; }
        .rd-info h1 { font-size: clamp(1.8rem, 4vw, 2.6rem); line-height: 1.15; }
        .rd-lead { color: #7a6258; line-height: 1.65; margin: 0; }
        .rd-by { font-size: .85rem; color: #7a6258; display: flex; flex-wrap: wrap; gap: .4rem 1rem; }
        .rd-by i { color: #c9a000; margin-right: .25rem; }
        .rd-stats { display: grid; grid-template-columns: repeat(2, 1fr); gap: .75rem; margin-top: auto; }
        @media (min-width: 500px) { .rd-stats { grid-template-columns: repeat(4, 1fr); } }
        .rd-stat { background: #F5EDE8; border-radius: .9rem; padding: .75rem .5rem; text-align: center; }
        .rd-stat i { color: #c9a000; font-size: 1.1rem; }
        .rd-stat b { display: block; font-size: .95rem; margin-top: .15rem; }
        .rd-stat span { font-size: .68rem; text-transform: uppercase; letter-spacing: .06em; color: #7a6258; }
        .rd-actions { display: flex; flex-wrap: wrap; gap: .6rem; }
        .rd-btn { display: inline-flex; align-items: center; gap: .45rem; padding: .6rem 1.1rem; border-radius: .8rem; border: 1px solid #ecddd5; background: #fff; font: 600 .85rem 'DM Sans', sans-serif; color: #5C3D2E; cursor: pointer; text-decoration: none; transition: all .2s; }
        .rd-btn:hover { background: #5C3D2E; color: #F4C430; border-color: #5C3D2E; }

        .rd-body { display: grid; grid-template-columns: 1fr; gap: 1.75rem; margin-top: 1.75rem; align-items: start; }
        @media (min-width: 860px) { .rd-body { grid-template-columns: 340px 1fr; } }
        .rd-card { background: #fff; border: 1px solid #ecddd5; border-radius: 1.25rem; padding: 1.5rem; }
        .rd-card + .rd-card { margin-top: 1.5rem; }
        .rd-card h2 { font-size: 1.3rem; margin-bottom: 1rem; display: flex; align-items: center; justify-content: space-between; gap: .75rem; }
        .rd-scale { display: inline-flex; align-items: center; gap: .4rem; font: 600 .8rem 'DM Sans', sans-serif; }
        .rd-scale button { width: 1.7rem; height: 1.7rem; border-radius: 50%; border: 1px solid #ecddd5; background: #F5EDE8; color: #5C3D2E; cursor: pointer; font-weight: 700; line-height: 1; }
        .rd-scale button:hover { background: #F4C430; }
        .rd-ing { list-style: none; margin: 0; padding: 0; }
        .rd-ing li { display: flex; gap: .7rem; align-items: flex-start; padding: .6rem 0; border-bottom: 1px dashed #ecddd5; line-height: 1.45; }
        .rd-ing li:last-child { border-bottom: 0; }
        .rd-ing input { margin-top: .25rem; accent-color: #F4C430; width: 1rem; height: 1rem; flex-shrink: 0; }
        .rd-ing label { cursor: pointer; flex: 1; }
        .rd-ing input:checked + label { text-decoration: line-through; color: #b09a8e; }
        .rd-ing small { display: block; color: #7a6258; font-size: .78rem; }
        .rd-steps { list-style: none; margin: 0; padding: 0; counter-reset: s; }
        .rd-steps li { counter-increment: s; position: relative; padding: 0 0 1.4rem 3rem; line-height: 1.7; }
        .rd-steps li::before { content: counter(s); position: absolute; left: 0; top: 0; width: 2.1rem; height: 2.1rem; border-radius: 50%; background: #5C3D2E; color: #F4C430; font-weight: 700; display: flex; align-items: center; justify-content: center; font-size: .9rem; }
        .rd-steps li:last-child { padding-bottom: 0; }
        .rd-timer { display: inline-flex; align-items: center; gap: .35rem; margin-top: .4rem; font-size: .78rem; font-weight: 600; color: #5C3D2E; background: rgba(244,196,48,.22); padding: .25rem .65rem; border-radius: 999px; }
        .rd-story { color: #5a463c; line-height: 1.75; white-space: pre-line; }
        .rd-nut { display: grid; grid-template-columns: repeat(2, 1fr); gap: .6rem; }
        .rd-nut div { background: #F5EDE8; border-radius: .8rem; padding: .7rem .5rem; text-align: center; }
        .rd-nut b { display: block; font-size: 1rem; } .rd-nut span { font-size: .68rem; text-transform: uppercase; letter-spacing: .06em; color: #7a6258; }
        .rd-nut-note { font-size: .75rem; color: #b09a8e; margin: .8rem 0 0; }

        .rd-more { margin-top: 2.5rem; }
        .rd-more h2 { font-size: 1.5rem; margin-bottom: 1.2rem; }
        .rd-grid { display: grid; grid-template-columns: 1fr; gap: 1.25rem; }
        @media (min-width: 640px) { .rd-grid { grid-template-columns: repeat(3, 1fr); } }
        .rd-rc { display: block; text-decoration: none; background: #fff; border: 1px solid #ecddd5; border-radius: 1rem; overflow: hidden; transition: all .25s; }
        .rd-rc:hover { transform: translateY(-4px); box-shadow: 0 14px 30px rgba(92,61,46,.14); }
        .rd-rc .im { aspect-ratio: 4/3; background: #ecddd5; overflow: hidden; }
        .rd-rc img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .rd-rc div.t { padding: .9rem 1rem 1.1rem; }
        .rd-rc h3 { font-size: 1rem; line-height: 1.3; }
        .rd-rc small { color: #7a6258; font-size: .78rem; }

        .rd-404 { text-align: center; background: #fff; border: 1px solid #ecddd5; border-radius: 1.5rem; padding: 4rem 1.5rem; margin-top: 2rem; }
        .rd-404 i { font-size: 3rem; color: #c9a000; }
        .rd-404 h1 { font-size: 2rem; margin: .8rem 0 .5rem; } .rd-404 p { color: #7a6258; margin: 0 0 1.5rem; }
        .rd-toast { position: fixed; bottom: 1.5rem; left: 50%; transform: translateX(-50%); background: #3d2518; color: #F4C430; padding: .7rem 1.2rem; border-radius: .8rem; font-weight: 600; font-size: .85rem; z-index: 99; }
        @media print {
            header, footer, .rd-actions, .rd-more, .rd-scale, .rd-crumbs { display: none !important; }
            body { background: #fff; } .rd-hero, .rd-card { box-shadow: none; border-color: #ddd; }
        }
    </style>
</head>
<body>

<?php include __DIR__ . '/header.php'; ?>

<main class="rd">
<div class="rd-wrap">

<?php if ($notFound): ?>

    <div class="rd-404">
        <i class="bi bi-egg-fried"></i>
        <h1>We couldn't find that recipe</h1>
        <p>It may have been removed, or the link is incorrect.</p>
        <a class="rd-btn" href="recipes.php"><i class="bi bi-arrow-left"></i> Browse all recipes</a>
    </div>

<?php else:
    $cookTotal = fmt_total_time($r['prep_time_value'], $r['prep_time_unit'], $r['cook_time_value'], $r['cook_time_unit']);
    $servings  = max(1, (int)($r['servings'] ?? 1));
    $hasNut    = $nutrition && array_filter([$nutrition['calories'] ?? null, $nutrition['protein_g'] ?? null, $nutrition['carbs_g'] ?? null, $nutrition['fat_g'] ?? null], fn($v) => $v !== null && (float)$v > 0);
?>

    <nav class="rd-crumbs" aria-label="Breadcrumb">
        <a href="home.php">Home</a> <i class="bi bi-chevron-right"></i>
        <a href="recipes.php">Recipes</a>
        <?php if ($r['category_name']): ?><i class="bi bi-chevron-right"></i>
            <a href="recipes.php?category=<?= urlencode($r['category_slug']) ?>"><?= e($r['category_name']) ?></a><?php endif; ?>
        <i class="bi bi-chevron-right"></i> <span><?= e($r['title']) ?></span>
    </nav>

    <?php if ($r['status'] !== 'published'): ?>
        <div style="background:#fff7d6;border:1px solid #F4C430;border-radius:.9rem;padding:.8rem 1rem;margin-bottom:1rem;font-size:.9rem;">
            <i class="bi bi-eye"></i> Preview — this recipe is <b><?= e($r['status']) ?></b> and not visible to the public yet.
        </div>
    <?php endif; ?>

    <section class="rd-hero">
        <div class="rd-photo">
            <?php if ($cover): ?><img src="<?= e($cover) ?>" alt="<?= e($r['cover_image_alt'] ?: $r['title']) ?>"><?php else: ?><div class="rd-noimg"><i class="bi bi-image"></i></div><?php endif; ?>
        </div>
        <div class="rd-info">
            <div class="rd-tags">
                <?php if ($r['category_name']): ?><a class="rd-tag" href="recipes.php?category=<?= urlencode($r['category_slug']) ?>"><?= e($r['category_name']) ?></a><?php endif; ?>
                <?php if ($r['cuisine_name']): ?><span class="rd-tag"><?= e($r['cuisine_name']) ?></span><?php endif; ?>
                <?php if (!empty($r['is_featured'])): ?><span class="rd-tag"><i class="bi bi-star-fill"></i> Featured</span><?php endif; ?>
            </div>
            <h1><?= e($r['title']) ?></h1>
            <?php if ($r['short_description']): ?><p class="rd-lead"><?= e($r['short_description']) ?></p><?php endif; ?>
            <div class="rd-by">
                <?php if ($author): ?><span><i class="bi bi-person"></i> By <?= e($author) ?></span><?php endif; ?>
                <?php if (!empty($r['published_at'])): ?><span><i class="bi bi-calendar3"></i> <?= e(date('M j, Y', strtotime($r['published_at']))) ?></span><?php endif; ?>
                <span><i class="bi bi-eye"></i> <?= (int)($r['view_count'] ?? 0) ?> views</span>
            </div>
            <div class="rd-stats">
                <div class="rd-stat"><i class="bi bi-hourglass-split"></i><b><?= e(rd_time($r['prep_time_value'], $r['prep_time_unit'])) ?></b><span>Prep</span></div>
                <div class="rd-stat"><i class="bi bi-fire"></i><b><?= e(rd_time($r['cook_time_value'], $r['cook_time_unit'])) ?></b><span>Cook</span></div>
                <div class="rd-stat"><i class="bi bi-people"></i><b><?= $servings ?></b><span>Serves</span></div>
                <div class="rd-stat"><i class="bi bi-speedometer2"></i><b><?= e($r['difficulty'] ?: '—') ?></b><span>Level</span></div>
            </div>
            <div class="rd-actions">
                <button type="button" class="rd-btn" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
                <button type="button" class="rd-btn" id="rdShare"><i class="bi bi-share"></i> Share</button>
                <a class="rd-btn" href="recipes.php"><i class="bi bi-arrow-left"></i> All recipes</a>
            </div>
        </div>
    </section>

    <div class="rd-body">
        <aside>
            <div class="rd-card">
                <h2>Ingredients
                    <span class="rd-scale" aria-label="Adjust servings">
                        <button type="button" id="rdMinus" aria-label="Fewer servings">−</button>
                        <span><span id="rdServ"><?= $servings ?></span> servings</span>
                        <button type="button" id="rdPlus" aria-label="More servings">+</button>
                    </span>
                </h2>
                <?php if ($ingredients): ?>
                    <ul class="rd-ing">
                    <?php foreach ($ingredients as $n => $ing): ?>
                        <li>
                            <input type="checkbox" id="ing<?= $n ?>">
                            <label for="ing<?= $n ?>">
                                <?php $q = rd_qty($ing['quantity']); if ($q !== ''): ?><b class="rd-q" data-q="<?= e((float)$ing['quantity']) ?>"><?= e($q) ?></b><?php endif; ?>
                                <?= e(trim(($ing['unit'] ?? '') . ' ' . $ing['name'])) ?>
                                <?php if (!empty($ing['notes'])): ?><small><?= e($ing['notes']) ?></small><?php endif; ?>
                            </label>
                        </li>
                    <?php endforeach; ?>
                    </ul>
                <?php else: ?><p class="rd-story">Ingredients haven't been added yet.</p><?php endif; ?>
            </div>

            <?php if ($hasNut): ?>
            <div class="rd-card">
                <h2>Nutrition</h2>
                <div class="rd-nut">
                    <div><b><?= rd_nut($nutrition['calories'] ?? null, '') ?></b><span>Calories</span></div>
                    <div><b><?= rd_nut($nutrition['protein_g'] ?? null) ?></b><span>Protein</span></div>
                    <div><b><?= rd_nut($nutrition['carbs_g'] ?? null) ?></b><span>Carbs</span></div>
                    <div><b><?= rd_nut($nutrition['fat_g'] ?? null) ?></b><span>Fat</span></div>
                    <div><b><?= rd_nut($nutrition['fiber_g'] ?? null) ?></b><span>Fibre</span></div>
                    <div><b><?= rd_nut($nutrition['sugar_g'] ?? null) ?></b><span>Sugar</span></div>
                    <?php if (isset($nutrition['sodium_mg']) && $nutrition['sodium_mg'] !== null): ?><div><b><?= rd_nut($nutrition['sodium_mg'], 'mg') ?></b><span>Sodium</span></div><?php endif; ?>
                </div>
                <p class="rd-nut-note">Per serving<?= !empty($nutrition['serving_size']) ? ' (' . e($nutrition['serving_size']) . ')' : '' ?>. Values are estimates.</p>
            </div>
            <?php endif; ?>
        </aside>

        <div>
            <?php if (trim((string)$r['full_description']) !== ''): ?>
            <div class="rd-card">
                <h2>The story</h2>
                <div class="rd-story"><?= e($r['full_description']) ?></div>
            </div>
            <?php endif; ?>

            <div class="rd-card">
                <h2>Method <small style="font:500 .8rem 'DM Sans',sans-serif;color:#7a6258;"><?= e($cookTotal) ?> total</small></h2>
                <?php if ($steps): ?>
                    <ol class="rd-steps">
                    <?php foreach ($steps as $s): ?>
                        <li>
                            <?= nl2br(e($s['description'])) ?>
                            <?php if (!empty($s['timer_minutes'])): ?><br><span class="rd-timer"><i class="bi bi-stopwatch"></i> <?= (int)$s['timer_minutes'] ?> min</span><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                    </ol>
                <?php else: ?><p class="rd-story">The method hasn't been added yet.</p><?php endif; ?>
            </div>
        </div>
    </div>

    <?php if ($related): ?>
    <section class="rd-more">
        <h2>You might also like</h2>
        <div class="rd-grid">
            <?php foreach ($related as $x): ?>
                <a class="rd-rc" href="recipe.php?slug=<?= urlencode($x['slug']) ?>">
                    <div class="im"><?php if ($x['cover_image']): ?><img src="<?= e(img_url($x['cover_image'])) ?>" alt="<?= e($x['cover_image_alt'] ?: $x['title']) ?>" loading="lazy"><?php endif; ?></div>
                    <div class="t"><h3><?= e($x['title']) ?></h3>
                        <small><i class="bi bi-stopwatch"></i> <?= e(fmt_total_time($x['prep_time_value'], $x['prep_time_unit'], $x['cook_time_value'], $x['cook_time_unit'])) ?></small></div>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

<?php endif; ?>

</div>
</main>

<?php include __DIR__ . '/footer.php'; ?>

<?php if (!$notFound): ?>
<script>
(function () {
    var base = <?= (int)$servings ?>, now = base;
    var out = document.getElementById('rdServ');
    var frac = [[0.25,'¼'],[1/3,'⅓'],[0.5,'½'],[2/3,'⅔'],[0.75,'¾']];
    function fmt(q) {
        var w = Math.floor(q + 1e-9), f = q - w;
        for (var i = 0; i < frac.length; i++) if (Math.abs(f - frac[i][0]) < 0.02) return (w ? w + ' ' : '') + frac[i][1];
        if (f < 0.02) return String(w);
        return String(Math.round(q * 100) / 100);
    }
    function scale(n) {
        now = Math.max(1, Math.min(60, n));
        out.textContent = now;
        document.querySelectorAll('.rd-q').forEach(function (el) { el.textContent = fmt(parseFloat(el.dataset.q) * now / base); });
    }
    document.getElementById('rdMinus').addEventListener('click', function () { scale(now - 1); });
    document.getElementById('rdPlus').addEventListener('click',  function () { scale(now + 1); });

    function toast(m) {
        var t = document.createElement('div'); t.className = 'rd-toast'; t.textContent = m;
        document.body.appendChild(t); setTimeout(function () { t.remove(); }, 2200);
    }
    document.getElementById('rdShare').addEventListener('click', function () {
        var data = { title: document.title, url: location.href };
        if (navigator.share) { navigator.share(data).catch(function () {}); }
        else if (navigator.clipboard) { navigator.clipboard.writeText(location.href).then(function () { toast('Link copied'); }); }
        else { prompt('Copy this link:', location.href); }
    });
})();
</script>
<?php endif; ?>
</body>
</html>