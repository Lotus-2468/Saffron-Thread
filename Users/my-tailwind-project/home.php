<?php
require_once __DIR__ . '/public-init.php';

$pageTitle = 'Home';
$pageDesc  = 'Simple, soulful recipes that connect you to the flavors and memories that matter.';

// ── DATA ──────────────────────────────────────────────────────────────────
$recipeCols = "r.recipe_id, r.title, r.slug, r.cover_image, r.cover_image_alt,
               r.prep_time_value, r.prep_time_unit, r.cook_time_value, r.cook_time_unit,
               c.name AS category_name";
$recipeFrom = "FROM recipes r LEFT JOIN categories c ON c.category_id = r.category_id
               WHERE r.status = 'published'";

// Featured (is_featured = 1); if none are flagged yet, fall back to the newest.
$featured = db_rows("SELECT $recipeCols $recipeFrom AND r.is_featured = 1
                     ORDER BY r.published_at DESC, r.recipe_id DESC LIMIT 6");
$featuredIsFallback = false;
if (!$featured) {
    $featured = db_rows("SELECT $recipeCols $recipeFrom ORDER BY r.published_at DESC, r.recipe_id DESC LIMIT 6");
    $featuredIsFallback = (bool)$featured;
}

// Recently added
$recent = db_rows("SELECT $recipeCols $recipeFrom ORDER BY r.published_at DESC, r.recipe_id DESC LIMIT 5");

// Categories (active only) + number of published recipes in each
$categories = db_rows("
    SELECT c.name, c.slug, c.description, c.icon, COUNT(r.recipe_id) AS recipe_count
      FROM categories c
      LEFT JOIN recipes r ON r.category_id = c.category_id AND r.status = 'published'
     WHERE c.is_active = 1
  GROUP BY c.category_id
  ORDER BY c.sort_order, c.name
     LIMIT 6");

// ── Slideshow images: find "Project Assets/slideshow" by walking up from this folder ──
$slideDir = null; $slideUrl = '';
$walk = __DIR__;
for ($i = 0; $i < 6; $i++) {
    if (is_dir($walk . '/Project Assets/slideshow')) {
        $slideDir = $walk . '/Project Assets/slideshow';
        $slideUrl = str_repeat('../', $i) . 'Project Assets/slideshow/';
        break;
    }
    $parent = dirname($walk);
    if ($parent === $walk) { break; }
    $walk = $parent;
}
$slides = [];
if ($slideDir) {
    foreach (glob($slideDir . '/*.{jpg,jpeg,png,webp,JPG,JPEG,PNG,WEBP}', GLOB_BRACE) ?: [] as $f) {
        $slides[] = $slideUrl . rawurlencode(basename($f));
    }
    sort($slides);
}

// Latest blog posts (blog_posts table — see schema-public.sql); sample cards until it has rows
// $blog = db_rows("SELECT title, slug, cover_image, author_name, published_at
//                    FROM blog_posts WHERE status = 'published'
//                ORDER BY published_at DESC LIMIT 4");
// $blogIsSample = false;
// if (!$blog) {
//     $blogIsSample = true;
//     $p = $slideUrl !== '' ? $slideUrl : '../Project Assets/slideshow/';
//     $blog = [
//         ['title' => 'Five pantry staples every home cook needs',     'slug' => '', 'cover_image' => $p . 'download.jpg', 'author_name' => 'Akira Johnson', 'published_at' => '2026-02-17'],
//         ['title' => 'How to build a salad that actually fills you up','slug' => '', 'cover_image' => $p . 'Salad.jpg',    'author_name' => 'Akira Johnson', 'published_at' => '2026-02-14'],
//         ['title' => 'The marble cake trick French bakers swear by',   'slug' => '', 'cover_image' => $p . 'Gâteau Marbré Chocolat-Vanille _ Recette Facile.jpg', 'author_name' => 'Amara Smith', 'published_at' => '2026-02-10'],
//         ['title' => 'Morning smoothies that taste like dessert',      'slug' => '', 'cover_image' => $p . 'This pretty-in-pink strawberry banana smoothie….jpg', 'author_name' => 'Amara Smith', 'published_at' => '2026-02-06'],
//     ];
// }

// Small view helpers
function recipe_href(array $r): string { return 'recipe.php?slug=' . urlencode($r['slug']); }
function recipe_time(array $r): string { return fmt_total_time($r['prep_time_value'], $r['prep_time_unit'], $r['cook_time_value'], $r['cook_time_unit']); }
function card_img(?string $f): string  { return strpos((string)$f, '../') === 0 ? $f : img_url($f); }

require __DIR__ . '/head.php';
require __DIR__ . '/header.php';
?>
<style>
.hs-slideshow{position:relative;width:100%;aspect-ratio:4/3;border-radius:1.5rem;overflow:hidden;background:#ecddd5;border:1px solid #ecddd5;box-shadow:0 25px 50px -12px rgba(61,37,24,.25)}
.hs-slide{position:absolute;inset:0;opacity:0;transition:opacity .9s ease;pointer-events:none}
.hs-slide.active{opacity:1;pointer-events:auto}
.hs-slide img{width:100%;height:100%;object-fit:cover;display:block}
.hs-empty{display:flex;align-items:center;justify-content:center;font-size:3rem;color:#b09a8e}
.hs-nav{position:absolute;top:50%;transform:translateY(-50%);width:2.5rem;height:2.5rem;border-radius:50%;border:0;background:rgba(255,255,255,.85);color:#5C3D2E;cursor:pointer;display:flex;align-items:center;justify-content:center;opacity:0;transition:opacity .2s,background .2s;z-index:2}
.hs-slideshow:hover .hs-nav,.hs-nav:focus-visible{opacity:1}
.hs-nav:hover{background:#F4C430}
.hs-prev{left:.75rem}.hs-next{right:.75rem}
.hs-dots{position:absolute;left:0;right:0;bottom:.85rem;display:flex;justify-content:center;gap:.45rem;z-index:2}
.hs-dot{width:.55rem;height:.55rem;border-radius:50%;border:0;padding:0;background:rgba(255,255,255,.6);cursor:pointer;transition:all .25s}
.hs-dot.active{background:#F4C430;width:1.4rem;border-radius:.5rem}
@media(hover:none){.hs-nav{opacity:1}}
</style>
<main>

    <!-- ══════════ HERO ══════════ -->
    <section class="w-full px-6 md:px-12 py-14 md:py-24">
        <div class="max-w-7xl mx-auto flex flex-col md:flex-row items-center gap-12 lg:gap-16">
            <div class="flex-1 text-center md:text-left">
                <span class="inline-block mb-5 px-4 py-1.5 rounded-full bg-[#F4C430]/20 text-[#5C3D2E] text-sm font-semibold">
                    <i class="bi bi-egg-fried mr-1"></i> Homemade, always
                </span>
                <h1 class="font-display text-4xl md:text-5xl lg:text-6xl font-bold leading-tight mb-6">
                    Weaving flavor <br class="hidden md:block"> into every meal
                </h1>
                <p class="text-lg text-[#7a6258] max-w-md mx-auto md:mx-0 mb-9 leading-relaxed">
                    Simple, soulful dishes that connect you to the flavors and memories that matter.
                </p>
                <div class="flex flex-wrap gap-4 justify-center md:justify-start">
                    <a href="all-recipes.php" class="inline-flex items-center gap-2 px-7 py-3.5 rounded-xl bg-[#5C3D2E] text-[#F4C430] font-semibold hover:bg-[#7a5240] hover:-translate-y-0.5 transition-all shadow-lg">
                        <i class="bi bi-journal-richtext"></i> Explore Recipes
                    </a>
                    <?php if ((empty($_SESSION['user_id'])) && (empty($_SESSION['admin_id']))): ?>
                        <a href="signup.php" class="inline-flex items-center gap-2 px-7 py-3.5 rounded-xl bg-[#F4C430] text-[#3d2518] font-semibold hover:bg-[#e0b22a] hover:-translate-y-0.5 transition-all shadow-lg">
                            <i class="bi bi-person-plus"></i> Join Now
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="flex-1 w-full">
                <div class="hs-slideshow" id="ss">
                    <?php if ($slides): foreach ($slides as $i => $src): ?>
                        <div class="hs-slide<?= $i === 0 ? ' active' : '' ?>"><img src="<?= e($src) ?>" alt="" <?= $i ? 'loading="lazy"' : '' ?>></div>
                    <?php endforeach; else: ?>
                        <div class="hs-slide active hs-empty"><i class="bi bi-image"></i></div>
                    <?php endif; ?>
                    <?php if (count($slides) > 1): ?>
                        <button type="button" class="hs-nav hs-prev" aria-label="Previous slide"><i class="bi bi-chevron-left"></i></button>
                        <button type="button" class="hs-nav hs-next" aria-label="Next slide"><i class="bi bi-chevron-right"></i></button>
                        <div class="hs-dots">
                            <?php foreach ($slides as $i => $src): ?><button type="button" class="hs-dot<?= $i === 0 ? ' active' : '' ?>" aria-label="Go to slide <?= $i + 1 ?>"></button><?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </section>

    <!-- ══════════ FEATURED RECIPES ══════════ -->
    <section class="w-full px-6 md:px-12 py-16 md:py-20 bg-white">
        <div class="max-w-7xl mx-auto">
            <div class="text-center mb-12">
                <span class="text-sm font-semibold text-[#c9a000] uppercase tracking-wide"><?= $featuredIsFallback ? 'Fresh picks' : 'Hand-picked' ?></span>
                <h2 class="font-display text-3xl md:text-4xl font-bold mt-2">Featured Recipes</h2>
            </div>

            <?php if ($featured): ?>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-7">
                    <?php foreach ($featured as $r): ?>
                        <a href="<?= e(recipe_href($r)) ?>" class="group block rounded-2xl overflow-hidden bg-[#F5EDE8] border border-[#ecddd5] shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all">
                            <div class="aspect-[4/3] overflow-hidden bg-[#ecddd5]">
                                <?php if ($r['cover_image']): ?>
                                    <img src="<?= e(card_img($r['cover_image'])) ?>" alt="<?= e($r['cover_image_alt'] ?: $r['title']) ?>" loading="lazy"
                                         class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                                <?php else: ?>
                                    <div class="w-full h-full flex items-center justify-center text-4xl text-[#b09a8e]"><i class="bi bi-image"></i></div>
                                <?php endif; ?>
                            </div>
                            <div class="p-5">
                                <?php if ($r['category_name']): ?>
                                    <small class="text-[11px] font-semibold text-[#c9a000] uppercase tracking-wide"><?= e($r['category_name']) ?></small>
                                <?php endif; ?>
                                <h3 class="font-display text-lg font-semibold mt-1 mb-2 leading-snug"><?= e($r['title']) ?></h3>
                                <small class="inline-flex items-center gap-1.5 text-xs text-[#7a6258]">
                                    <i class="bi bi-stopwatch"></i> <?= e(recipe_time($r)) ?>
                                </small>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-center text-[#7a6258] py-10">No recipes published yet — check back soon.</p>
            <?php endif; ?>
        </div>
    </section>

    <!-- ══════════ CATEGORIES ══════════ -->
    <section class="w-full px-6 md:px-12 py-16 md:py-20">
        <div class="max-w-7xl mx-auto">
            <div class="text-center mb-12">
                <span class="text-sm font-semibold text-[#c9a000] uppercase tracking-wide">Browse by</span>
                <h2 class="font-display text-3xl md:text-4xl font-bold mt-2">Categories</h2>
            </div>

            <?php if ($categories): ?>
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-5">
                    <?php foreach ($categories as $c): ?>
                        <a href="all-recipes.php?category=<?= e($c['slug']) ?>"
                           class="group flex flex-col items-center text-center gap-4 p-6 rounded-2xl bg-white border border-[#ecddd5] shadow-sm hover:shadow-lg hover:border-[#F4C430] hover:-translate-y-1 transition-all">
                            <div class="w-14 h-14 rounded-xl bg-[#F4C430]/20 text-[#5C3D2E] flex items-center justify-center text-2xl group-hover:bg-[#5C3D2E] group-hover:text-[#F4C430] transition-colors">
                                <i class="bi <?= e($c['icon'] ?: 'bi-tag') ?>"></i>
                            </div>
                            <div>
                                <h3 class="font-semibold text-sm"><?= e($c['name']) ?></h3>
                                <p class="text-xs text-[#b09a8e] mt-1">
                                    <?= (int)$c['recipe_count'] ?> recipe<?= (int)$c['recipe_count'] === 1 ? '' : 's' ?>
                                </p>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-center text-[#7a6258]">Categories will appear here once they're added.</p>
            <?php endif; ?>
        </div>
    </section>

    <!-- ══════════ RECENTLY ADDED ══════════ -->
    <section class="w-full px-6 md:px-12 py-16 md:py-20 bg-white">
        <div class="max-w-7xl mx-auto">
            <div class="text-center mb-12">
                <span class="text-sm font-semibold text-[#c9a000] uppercase tracking-wide">Fresh off the stove</span>
                <h2 class="font-display text-3xl md:text-4xl font-bold mt-2">Recently Added Recipes</h2>
            </div>

            <?php if ($recent): ?>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-6 mb-12">
                    <?php foreach ($recent as $r): ?>
                        <a href="<?= e(recipe_href($r)) ?>" class="group block rounded-2xl overflow-hidden bg-[#F5EDE8] border border-[#ecddd5] shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all">
                            <div class="aspect-square overflow-hidden bg-[#ecddd5]">
                                <?php if ($r['cover_image']): ?>
                                    <img src="<?= e(card_img($r['cover_image'])) ?>" alt="<?= e($r['cover_image_alt'] ?: $r['title']) ?>" loading="lazy"
                                         class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                                <?php else: ?>
                                    <div class="w-full h-full flex items-center justify-center text-3xl text-[#b09a8e]"><i class="bi bi-image"></i></div>
                                <?php endif; ?>
                            </div>
                            <div class="p-4">
                                <?php if ($r['category_name']): ?>
                                    <small class="text-[11px] font-semibold text-[#c9a000] uppercase tracking-wide"><?= e($r['category_name']) ?></small>
                                <?php endif; ?>
                                <h3 class="font-display text-base font-semibold mt-1 leading-snug"><?= e($r['title']) ?></h3>
                                <small class="inline-flex items-center gap-1.5 text-xs text-[#7a6258] mt-2">
                                    <i class="bi bi-stopwatch"></i> <?= e(recipe_time($r)) ?>
                                </small>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
                <div class="text-center">
                    <a href="all-recipes.php" class="inline-flex items-center gap-2 px-7 py-3.5 rounded-xl bg-[#5C3D2E] text-[#F4C430] font-semibold hover:bg-[#7a5240] transition-colors shadow-md">
                        View All Recipes <i class="bi bi-arrow-right"></i>
                    </a>
                </div>
            <?php else: ?>
                <p class="text-center text-[#7a6258]">New recipes will show up here as soon as they're published.</p>
            <?php endif; ?>
        </div>
    </section>

    <!-- ══════════ LATEST FROM BLOG ══════════ -->
    <!-- <section class="w-full px-6 md:px-12 py-16 md:py-20">
        <div class="max-w-7xl mx-auto">
            <div class="flex flex-col sm:flex-row sm:items-end sm:justify-between gap-4 mb-12 text-center sm:text-left">
                <div>
                    <span class="text-sm font-semibold text-[#c9a000] uppercase tracking-wide">Stories &amp; tips</span>
                    <h2 class="font-display text-3xl md:text-4xl font-bold mt-2">Latest from the Blog</h2>
                </div>
                <a href="blog.php" class="inline-flex items-center justify-center gap-2 text-sm font-semibold text-[#5C3D2E] hover:text-[#c9a000] transition-colors">
                    Read all articles <i class="bi bi-arrow-right"></i>
                </a>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                <?php foreach ($blog as $b): ?>
                    <a href="<?= $b['slug'] ? 'blog-post.php?slug=' . urlencode($b['slug']) : 'blog.php' ?>"
                       class="group block rounded-2xl overflow-hidden bg-white border border-[#ecddd5] shadow-sm hover:shadow-xl hover:-translate-y-1 transition-all">
                        <div class="aspect-[4/3] overflow-hidden bg-[#ecddd5]">
                            <img src="<?= e(card_img($b['cover_image'])) ?>" alt="" loading="lazy"
                                 class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                        </div>
                        <div class="p-5">
                            <h3 class="font-display text-base font-semibold leading-snug mb-4"><?= e($b['title']) ?></h3>
                            <div class="flex items-center gap-2.5">
                                <span class="w-8 h-8 rounded-full bg-[#5C3D2E] text-[#F4C430] text-[10px] font-bold flex items-center justify-center shrink-0">
                                    <?= e(initials($b['author_name'] ?? '')) ?>
                                </span>
                                <div class="leading-tight">
                                    <p class="text-xs font-semibold"><?= e($b['author_name']) ?></p>
                                    <small class="text-[11px] text-[#b09a8e]"><?= e(date('M j, Y', strtotime($b['published_at']))) ?></small>
                                </div>
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </section> -->

    <!-- ══════════ NEWSLETTER ══════════ -->
    <section class="w-full px-6 md:px-12 py-16 md:py-20 bg-[#5C3D2E]">
        <div class="max-w-2xl mx-auto text-center">
            <h2 class="font-display text-3xl md:text-4xl font-bold text-[#F4C430] mb-4">Join our Newsletter</h2>
            <p class="text-[#F5EDE8]/80 mb-8 leading-relaxed">
                Subscribe for the latest recipes, cooking tips, and exclusive content delivered straight to your inbox.
            </p>
            <form action="newsletter.php" method="POST" class="flex flex-col sm:flex-row gap-3 justify-center max-w-lg mx-auto">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="return" value="home.php">
                <input type="text" name="company_url" value="" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0">
                <input type="email" name="email" required placeholder="Enter your email address"
                       class="flex-1 px-5 py-3.5 rounded-xl border-none outline-none text-[#3d2518] placeholder-[#b09a8e] focus:ring-2 focus:ring-[#F4C430]">
                <button type="submit"
                        class="px-7 py-3.5 rounded-xl bg-[#F4C430] text-[#3d2518] font-semibold hover:bg-[#e0b22a] transition-colors shadow-md whitespace-nowrap">
                    Subscribe
                </button>
            </form>
        </div>
    </section>

</main>

<?php require __DIR__ . '/footer.php'; ?>
<script>
(function () {
    var box = document.getElementById('ss');
    if (!box) return;
    var slides = box.querySelectorAll('.hs-slide'), dots = box.querySelectorAll('.hs-dot');
    if (slides.length < 2) return;
    var i = 0, timer = null, DELAY = 4500;
    function show(n) {
        slides[i].classList.remove('active'); if (dots[i]) dots[i].classList.remove('active');
        i = (n + slides.length) % slides.length;
        slides[i].classList.add('active'); if (dots[i]) dots[i].classList.add('active');
    }
    function start() { stop(); timer = setInterval(function () { show(i + 1); }, DELAY); }
    function stop() { if (timer) { clearInterval(timer); timer = null; } }
    var prev = box.querySelector('.hs-prev'), next = box.querySelector('.hs-next');
    if (prev) prev.addEventListener('click', function () { show(i - 1); start(); });
    if (next) next.addEventListener('click', function () { show(i + 1); start(); });
    dots.forEach(function (d, n) { d.addEventListener('click', function () { show(n); start(); }); });
    box.addEventListener('mouseenter', stop);
    box.addEventListener('mouseleave', start);
    var x0 = null;
    box.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, {passive: true});
    box.addEventListener('touchend', function (e) {
        if (x0 === null) return;
        var dx = e.changedTouches[0].clientX - x0;
        if (Math.abs(dx) > 40) { show(i + (dx < 0 ? 1 : -1)); start(); }
        x0 = null;
    });
    start();
})();
</script>
</body>
</html>