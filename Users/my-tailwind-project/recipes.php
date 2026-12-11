<?php
require_once __DIR__ . '/public-init.php';

/**
 * recipes.php — public recipe browser.
 * Filters (GET): q, category (slug), difficulty, sort, page.
 * Self-contained styles (prefixed rp-) so it looks right even if your compiled
 * Tailwind file (src/output.css) hasn't been rebuilt.
 */

// ── Inputs ────────────────────────────────────────────────────────────────
$q          = trim((string)($_GET['q'] ?? ''));
$catSlug    = trim((string)($_GET['category'] ?? ''));
$difficulty = trim((string)($_GET['difficulty'] ?? ''));
$sort       = (string)($_GET['sort'] ?? 'newest');
$page       = max(1, (int)($_GET['page'] ?? 1));
$perPage    = 12;

$sorts = [
    'newest'  => ['Newest first',   'r.published_at DESC, r.recipe_id DESC'],
    'popular' => ['Most popular',   'r.view_count DESC, r.like_count DESC'],
    'loved'   => ['Most loved',     'r.like_count DESC, r.view_count DESC'],
    'quickest'=> ['Quickest',       'total_min ASC, r.title ASC'],
    'az'      => ['A – Z',          'r.title ASC'],
];
if (!isset($sorts[$sort])) { $sort = 'newest'; }

// ── Filter options ────────────────────────────────────────────────────────
$cats = db_rows("
    SELECT c.name, c.slug, c.icon, COUNT(r.recipe_id) AS n
      FROM categories c
      LEFT JOIN recipes r ON r.category_id = c.category_id AND r.status = 'published'
     WHERE c.is_active = 1
  GROUP BY c.category_id
  ORDER BY c.sort_order, c.name");
$difficulties = array_column(db_rows("SELECT DISTINCT difficulty FROM recipes WHERE status='published' AND difficulty <> '' ORDER BY difficulty"), 'difficulty');

// ── Query ─────────────────────────────────────────────────────────────────
$where  = ["r.status = 'published'"];
$params = [];
if ($q !== '') {
    $where[] = '(r.title LIKE :q OR r.short_description LIKE :q OR c.name LIKE :q)';
    $params[':q'] = '%' . $q . '%';
}
if ($catSlug !== '')    { $where[] = 'c.slug = :cat';        $params[':cat'] = $catSlug; }
if ($difficulty !== '') { $where[] = 'r.difficulty = :diff'; $params[':diff'] = $difficulty; }
$whereSql = implode(' AND ', $where);

$total = (int)db_val("SELECT COUNT(*) FROM recipes r LEFT JOIN categories c ON c.category_id = r.category_id WHERE $whereSql", $params);
$pages = max(1, (int)ceil($total / $perPage));
$page  = min($page, $pages);
$offset = ($page - 1) * $perPage;

$recipes = db_rows("
    SELECT r.recipe_id, r.title, r.slug, r.short_description, r.cover_image, r.cover_image_alt,
           r.difficulty, r.servings, r.like_count, r.view_count, r.is_featured,
           r.prep_time_value, r.prep_time_unit, r.cook_time_value, r.cook_time_unit,
           c.name AS category_name,
           (r.prep_time_value * IF(r.prep_time_unit LIKE 'h%', 60, 1)
          + r.cook_time_value * IF(r.cook_time_unit LIKE 'h%', 60, 1)) AS total_min
      FROM recipes r
      LEFT JOIN categories c ON c.category_id = r.category_id
     WHERE $whereSql
  ORDER BY {$sorts[$sort][1]}
     LIMIT $perPage OFFSET $offset", $params);

// ── Helpers ───────────────────────────────────────────────────────────────
/** Build a query string keeping current filters, overriding some. */
function rp_url(array $over = []): string {
    $cur = ['q' => $_GET['q'] ?? '', 'category' => $_GET['category'] ?? '', 'difficulty' => $_GET['difficulty'] ?? '',
            'sort' => $_GET['sort'] ?? '', 'page' => $_GET['page'] ?? ''];
    $p = array_filter(array_merge($cur, $over), fn($v) => $v !== '' && $v !== null && $v !== 'newest' && $v !== 1 && $v !== '1');
    return 'recipes.php' . ($p ? '?' . http_build_query($p) : '');
}
/** Windowed page list: 1 … 4 5 [6] 7 8 … 20 */
function rp_pages(int $cur, int $last): array {
    $out = [];
    for ($i = 1; $i <= $last; $i++) {
        if ($i === 1 || $i === $last || abs($i - $cur) <= 1) { $out[] = $i; }
        elseif (end($out) !== '…') { $out[] = '…'; }
    }
    return $out;
}
$hasFilters = ($q !== '' || $catSlug !== '' || $difficulty !== '' || $sort !== 'newest');
$activeCatName = '';
foreach ($cats as $c) { if ($c['slug'] === $catSlug) { $activeCatName = $c['name']; } }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recipes — The Saffron Thread</title>
    <meta name="description" content="Browse every recipe on The Saffron Thread — search, filter by category and difficulty.">
    <link rel="shortcut icon" href="../../Project Assets/favicon-thread.svg" type="image/x-icon">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body { margin: 0; background: #F5EDE8; color: #3d2518; font-family: 'DM Sans', sans-serif; }
        h1, h2, h3 { font-family: 'Playfair Display', serif; margin: 0; }
        a { color: inherit; text-decoration: none; }

        .rp { --bark:#5C3D2E; --bark-dark:#3d2518; --gold:#F4C430; --cream:#F5EDE8; --mid:#ecddd5; --muted:#7a6258; --faint:#b09a8e; }
        .rp-wrap { max-width: 80rem; margin: 0 auto; padding: 0 1.5rem; }

        /* Hero */
        .rp-hero { padding: 3.5rem 0 2.5rem; text-align: center; }
        .rp-eyebrow { font-size: .8rem; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; color: #c9a000; }
        .rp-hero h1 { font-size: clamp(2rem, 5vw, 3.2rem); margin: .5rem 0 .8rem; line-height: 1.15; }
        .rp-hero p { color: var(--muted); max-width: 34rem; margin: 0 auto 1.8rem; line-height: 1.6; }
        .rp-search { position: relative; max-width: 36rem; margin: 0 auto; }
        .rp-search > i { position: absolute; left: 1.1rem; top: 50%; transform: translateY(-50%); color: var(--faint); }
        .rp-search input { width: 100%; padding: .95rem 7rem .95rem 2.9rem; border-radius: 14px; border: 1px solid var(--mid); background: #fff; font: inherit; color: inherit; outline: none; }
        .rp-search input:focus { border-color: var(--gold); box-shadow: 0 0 0 3px rgba(244,196,48,.25); }
        .rp-search button { position: absolute; right: .45rem; top: 50%; transform: translateY(-50%); padding: .6rem 1.3rem; border-radius: 10px; border: 0; background: var(--bark); color: var(--gold); font: inherit; font-weight: 600; font-size: .9rem; cursor: pointer; }
        .rp-search button:hover { background: #7a5240; }

        /* Category chips */
        .rp-chips { display: flex; gap: .6rem; overflow-x: auto; padding: .4rem 0 1.2rem; scrollbar-width: thin; }
        .rp-chip { flex-shrink: 0; display: inline-flex; align-items: center; gap: .45rem; padding: .55rem 1rem; border-radius: 999px; background: #fff; border: 1px solid var(--mid); font-size: .88rem; font-weight: 500; color: var(--bark); transition: all .2s; }
        .rp-chip:hover { border-color: var(--gold); transform: translateY(-1px); }
        .rp-chip.on { background: var(--bark); border-color: var(--bark); color: var(--gold); }
        .rp-chip small { opacity: .65; font-size: .75rem; }

        /* Toolbar */
        .rp-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 1rem; padding: 1rem 0 1.5rem; border-top: 1px solid var(--mid); }
        .rp-count { color: var(--muted); font-size: .92rem; }
        .rp-count strong { color: var(--bark-dark); }
        .rp-selects { display: flex; flex-wrap: wrap; gap: .7rem; align-items: center; }
        .rp-select { padding: .6rem 2rem .6rem .9rem; border-radius: 10px; border: 1px solid var(--mid); background: #fff; font: inherit; font-size: .88rem; color: var(--bark-dark); cursor: pointer; outline: none; }
        .rp-select:focus { border-color: var(--gold); }
        .rp-clear { font-size: .85rem; font-weight: 600; color: var(--bark); text-decoration: underline; text-underline-offset: 3px; }
        .rp-clear:hover { color: #c9a000; }

        /* Grid + cards */
        .rp-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 1.6rem; padding-bottom: 1rem; }
        .rp-card { display: flex; flex-direction: column; background: #fff; border: 1px solid var(--mid); border-radius: 18px; overflow: hidden; box-shadow: 0 1px 3px rgba(61,37,24,.06); transition: transform .25s, box-shadow .25s; }
        .rp-card:hover { transform: translateY(-4px); box-shadow: 0 16px 36px rgba(61,37,24,.14); }
        .rp-img { position: relative; aspect-ratio: 4 / 3; overflow: hidden; background: var(--mid); }
        .rp-img img { width: 100%; height: 100%; object-fit: cover; display: block; transition: transform .5s; }
        .rp-card:hover .rp-img img { transform: scale(1.06); }
        .rp-noimg { width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; font-size: 2.4rem; color: var(--faint); }
        .rp-badge { position: absolute; top: .8rem; left: .8rem; padding: .3rem .7rem; border-radius: 999px; background: var(--gold); color: var(--bark-dark); font-size: .7rem; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; }
        .rp-diff { position: absolute; top: .8rem; right: .8rem; padding: .3rem .7rem; border-radius: 999px; background: rgba(61,37,24,.85); color: #fff; font-size: .7rem; font-weight: 600; text-transform: capitalize; }
        .rp-body { display: flex; flex-direction: column; flex: 1; padding: 1.15rem 1.25rem 1.25rem; }
        .rp-cat { font-size: .7rem; font-weight: 700; letter-spacing: .07em; text-transform: uppercase; color: #c9a000; }
        .rp-title { font-size: 1.12rem; line-height: 1.3; margin: .35rem 0 .5rem; }
        .rp-desc { font-size: .86rem; line-height: 1.55; color: var(--muted); margin: 0 0 1rem; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .rp-meta { display: flex; flex-wrap: wrap; gap: .4rem 1rem; margin-top: auto; padding-top: .9rem; border-top: 1px solid var(--mid); font-size: .78rem; color: var(--muted); }
        .rp-meta span { display: inline-flex; align-items: center; gap: .35rem; }
        .rp-meta i { color: var(--bark); }

        /* Empty state */
        .rp-empty { text-align: center; padding: 4rem 1rem 5rem; }
        .rp-empty .ico { width: 4.2rem; height: 4.2rem; margin: 0 auto 1.2rem; border-radius: 18px; background: rgba(244,196,48,.2); color: var(--bark); display: flex; align-items: center; justify-content: center; font-size: 1.9rem; }
        .rp-empty h3 { font-size: 1.4rem; margin-bottom: .5rem; }
        .rp-empty p { color: var(--muted); margin: 0 0 1.5rem; }
        .rp-btn { display: inline-flex; align-items: center; gap: .5rem; padding: .8rem 1.6rem; border-radius: 12px; background: var(--bark); color: var(--gold); font-weight: 600; transition: background .2s; }
        .rp-btn:hover { background: #7a5240; }

        /* Pagination */
        .rp-pager { display: flex; justify-content: center; flex-wrap: wrap; gap: .45rem; padding: 2.2rem 0 4.5rem; }
        .rp-pg { min-width: 2.5rem; height: 2.5rem; padding: 0 .6rem; display: inline-flex; align-items: center; justify-content: center; border-radius: 10px; background: #fff; border: 1px solid var(--mid); font-size: .88rem; font-weight: 600; color: var(--bark-dark); transition: all .2s; }
        a.rp-pg:hover { border-color: var(--gold); }
        .rp-pg.on { background: var(--bark); border-color: var(--bark); color: var(--gold); }
        .rp-pg.gap { border: 0; background: none; color: var(--faint); }

        @media (max-width: 600px) {
            .rp-wrap { padding: 0 1rem; }
            .rp-hero { padding: 2.5rem 0 2rem; }
            .rp-bar { flex-direction: column; align-items: flex-start; }
            .rp-selects { width: 100%; }
            .rp-select { flex: 1; }
        }
    </style>
</head>
<body>

<?php include __DIR__ . '/header.php'; ?>

<main class="rp">
    <div class="rp-wrap">

        <!-- Hero + search -->
        <section class="rp-hero">
            <span class="rp-eyebrow"><i class="bi bi-journal-richtext"></i> The recipe collection</span>
            <h1><?= $activeCatName ? e($activeCatName) . ' recipes' : 'Find your next favorite meal' ?></h1>
            <p>Search the whole collection, or narrow it down by category and difficulty.</p>
            <form class="rp-search" method="GET" action="recipes.php" role="search">
                <i class="bi bi-search"></i>
                <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search recipes…" aria-label="Search recipes">
                <?php foreach (['category' => $catSlug, 'difficulty' => $difficulty, 'sort' => $sort !== 'newest' ? $sort : ''] as $k => $v): ?>
                    <?php if ($v !== ''): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endif; ?>
                <?php endforeach; ?>
                <button type="submit">Search</button>
            </form>
        </section>

        <!-- Category chips -->
        <?php if ($cats): ?>
            <nav class="rp-chips" aria-label="Categories">
                <a class="rp-chip<?= $catSlug === '' ? ' on' : '' ?>" href="<?= e(rp_url(['category' => '', 'page' => ''])) ?>"><i class="bi bi-grid"></i> All</a>
                <?php foreach ($cats as $c): ?>
                    <a class="rp-chip<?= $catSlug === $c['slug'] ? ' on' : '' ?>" href="<?= e(rp_url(['category' => $c['slug'], 'page' => ''])) ?>">
                        <i class="bi <?= e($c['icon'] ?: 'bi-tag') ?>"></i> <?= e($c['name']) ?> <small><?= (int)$c['n'] ?></small>
                    </a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>

        <!-- Toolbar -->
        <form class="rp-bar" method="GET" action="recipes.php" id="rpFilters">
            <p class="rp-count" style="margin:0">
                <?php if ($total): ?>
                    Showing <strong><?= $offset + 1 ?>–<?= min($offset + $perPage, $total) ?></strong> of <strong><?= $total ?></strong> recipe<?= $total === 1 ? '' : 's' ?>
                <?php else: ?>
                    No recipes found
                <?php endif; ?>
                <?php if ($q !== ''): ?> for “<strong><?= e($q) ?></strong>”<?php endif; ?>
            </p>
            <div class="rp-selects">
                <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>
                <?php if ($catSlug !== ''): ?><input type="hidden" name="category" value="<?= e($catSlug) ?>"><?php endif; ?>

                <?php if ($difficulties): ?>
                    <select class="rp-select" name="difficulty" aria-label="Difficulty" onchange="this.form.submit()">
                        <option value="">Any difficulty</option>
                        <?php foreach ($difficulties as $d): ?>
                            <option value="<?= e($d) ?>" <?= $difficulty === $d ? 'selected' : '' ?>><?= e(ucfirst($d)) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>

                <select class="rp-select" name="sort" aria-label="Sort by" onchange="this.form.submit()">
                    <?php foreach ($sorts as $key => [$label]): ?>
                        <option value="<?= e($key) ?>" <?= $sort === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>

                <?php if ($hasFilters): ?><a class="rp-clear" href="recipes.php">Clear all</a><?php endif; ?>
                <noscript><button type="submit" class="rp-btn" style="border:0;cursor:pointer">Apply</button></noscript>
            </div>
        </form>

        <!-- Results -->
        <?php if ($recipes): ?>
            <section class="rp-grid" aria-label="Recipes">
                <?php foreach ($recipes as $r): ?>
                    <a class="rp-card" href="recipe.php?slug=<?= urlencode($r['slug']) ?>">
                        <div class="rp-img">
                            <?php if ($r['cover_image']): ?>
                                <img src="<?= e(img_url($r['cover_image'])) ?>" alt="<?= e($r['cover_image_alt'] ?: $r['title']) ?>" loading="lazy">
                            <?php else: ?>
                                <div class="rp-noimg"><i class="bi bi-image"></i></div>
                            <?php endif; ?>
                            <?php if ($r['is_featured']): ?><span class="rp-badge"><i class="bi bi-star-fill"></i> Featured</span><?php endif; ?>
                            <?php if ($r['difficulty']): ?><span class="rp-diff"><?= e($r['difficulty']) ?></span><?php endif; ?>
                        </div>
                        <div class="rp-body">
                            <?php if ($r['category_name']): ?><span class="rp-cat"><?= e($r['category_name']) ?></span><?php endif; ?>
                            <h3 class="rp-title"><?= e($r['title']) ?></h3>
                            <?php if ($r['short_description']): ?><p class="rp-desc"><?= e($r['short_description']) ?></p><?php endif; ?>
                            <div class="rp-meta">
                                <span><i class="bi bi-stopwatch"></i> <?= e(fmt_total_time($r['prep_time_value'], $r['prep_time_unit'], $r['cook_time_value'], $r['cook_time_unit'])) ?></span>
                                <?php if ((int)$r['servings'] > 0): ?><span><i class="bi bi-people"></i> <?= (int)$r['servings'] ?> serving<?= (int)$r['servings'] === 1 ? '' : 's' ?></span><?php endif; ?>
                                <span><i class="bi bi-heart"></i> <?= (int)$r['like_count'] ?></span>
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </section>

            <?php if ($pages > 1): ?>
                <nav class="rp-pager" aria-label="Pagination">
                    <?php if ($page > 1): ?><a class="rp-pg" href="<?= e(rp_url(['page' => $page - 1])) ?>" aria-label="Previous page"><i class="bi bi-chevron-left"></i></a><?php endif; ?>
                    <?php foreach (rp_pages($page, $pages) as $p): ?>
                        <?php if ($p === '…'): ?><span class="rp-pg gap">…</span>
                        <?php elseif ($p === $page): ?><span class="rp-pg on" aria-current="page"><?= $p ?></span>
                        <?php else: ?><a class="rp-pg" href="<?= e(rp_url(['page' => $p])) ?>"><?= $p ?></a><?php endif; ?>
                    <?php endforeach; ?>
                    <?php if ($page < $pages): ?><a class="rp-pg" href="<?= e(rp_url(['page' => $page + 1])) ?>" aria-label="Next page"><i class="bi bi-chevron-right"></i></a><?php endif; ?>
                </nav>
            <?php else: ?>
                <div style="padding-bottom:4.5rem"></div>
            <?php endif; ?>

        <?php else: ?>
            <section class="rp-empty">
                <div class="ico"><i class="bi bi-search-heart"></i></div>
                <h3>No recipes found</h3>
                <p><?= $hasFilters ? 'Try a different search or clear your filters.' : 'New recipes will appear here as soon as they are published.' ?></p>
                <?php if ($hasFilters): ?><a class="rp-btn" href="recipes.php"><i class="bi bi-arrow-counterclockwise"></i> Clear filters</a><?php endif; ?>
            </section>
        <?php endif; ?>

    </div>
</main>

</body>
</html>