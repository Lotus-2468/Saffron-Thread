<?php
require_once __DIR__ . '/public-init.php';

$pageTitle = 'About';
$pageDesc  = 'The story behind The Saffron Thread — simple, soulful recipes shared by home cooks.';

// Live numbers (fall back to 0 if a table is empty / unreachable)
$stats = [
    ['icon' => 'bi-journal-richtext', 'num' => (int)db_val("SELECT COUNT(*) FROM recipes WHERE status='published'"),     'label' => 'Recipes shared'],
    ['icon' => 'bi-tags',             'num' => (int)db_val("SELECT COUNT(*) FROM categories WHERE is_active=1"),         'label' => 'Categories'],
    ['icon' => 'bi-people',           'num' => (int)db_val("SELECT COUNT(*) FROM users WHERE is_active=1"),              'label' => 'Community members'],
    ['icon' => 'bi-chat-heart',       'num' => (int)db_val("SELECT COUNT(*) FROM comments"),                              'label' => 'Kitchen conversations'],
];

$values = [
    ['icon' => 'bi-heart',        'title' => 'Cooked with heart', 'text' => 'Every recipe is something a real person has made, tweaked and made again — no filler, no fuss.'],
    ['icon' => 'bi-basket',       'title' => 'Everyday ingredients', 'text' => 'We build dishes around things you can find at your local market, not a specialty shop across town.'],
    ['icon' => 'bi-people',       'title' => 'Shared at the table', 'text' => 'Food is better together. Our community swaps stories, shortcuts and family secrets.'],
    ['icon' => 'bi-stars',        'title' => 'Tested, then trusted', 'text' => 'Quantities, timings and steps are checked before a recipe is ever published.'],
];

// Sample team — edit freely or later pull from the `admins` table
// $team = [
//     ['name' => 'Akira Johnson', 'role' => 'Founder & Head Cook',    'img' => '../Project Assets/slideshow/download.jpg'],
//     ['name' => 'Amara Smith',   'role' => 'Recipe Editor',          'img' => '../Project Assets/slideshow/Salad.jpg'],
//     ['name' => 'Tunde Bello',   'role' => 'Community Manager',      'img' => '../Project Assets/slideshow/Paleo Grilled Chicken Cobb Salad.jpg'],
// ];

require __DIR__ . '/head.php';
require __DIR__ . '/header.php';
?>
<main>

    <!-- HERO -->
    <section class="px-6 md:px-12 pt-16 pb-14 md:pt-24 md:pb-20">
        <div class="max-w-4xl mx-auto text-center">
            <span class="inline-block mb-5 px-4 py-1.5 rounded-full bg-[#F4C430]/20 text-[#5C3D2E] text-sm font-semibold">
                <i class="bi bi-egg-fried mr-1"></i> Our story
            </span>
            <h1 class="font-display text-4xl md:text-6xl font-bold leading-tight mb-6">
                A thread of flavor that runs through every kitchen
            </h1>
            <p class="text-lg text-[#7a6258] max-w-2xl mx-auto leading-relaxed">
                The Saffron Thread began with one idea: the best food isn't complicated — it's remembered.
                We collect those dishes and the stories behind them, so you can cook them with confidence.
            </p>
        </div>
    </section>

    <!-- STORY -->
    <section class="px-6 md:px-12 pb-20">
        <div class="max-w-7xl mx-auto grid lg:grid-cols-2 gap-12 lg:gap-16 items-center">
            <div class="relative">
                <div class="aspect-[4/5] rounded-3xl overflow-hidden shadow-2xl border border-[#ecddd5]">
                    <img src="../../Project Assets/slideshow/Gâteau Marbré Chocolat-Vanille _ Recette Facile.jpg" alt="Marble cake fresh from the oven"
                         class="w-full h-full object-cover">
                </div>
                <div class="absolute -bottom-6 -right-2 md:-right-6 bg-[#5C3D2E] text-[#F4C430] rounded-2xl px-6 py-5 shadow-xl">
                    <div class="font-display text-3xl font-bold leading-none">100%</div>
                    <div class="text-xs text-[#F5EDE8]/80 mt-1">Homemade, always</div>
                </div>
            </div>

            <div>
                <span class="text-sm font-semibold text-[#c9a000] uppercase tracking-wide">Where it started</span>
                <h2 class="font-display text-3xl md:text-4xl font-bold mt-2 mb-6">From a family kitchen to yours</h2>
                <div class="space-y-4 text-[#7a6258] leading-relaxed">
                    <p>What started as a handwritten notebook of family recipes grew into a small community of cooks who wanted a better place to keep, share and discover food they actually make.</p>
                    <p>Today every recipe on Saffron Thread is written clearly, tested properly and organised so you can find what you need — whether it's a 15-minute weeknight dinner or a Sunday showpiece.</p>
                    <p>We're not chasing trends. We're building a quiet, reliable corner of the internet where good food is simply good food.</p>
                </div>
                <a href="all-recipes.php" class="inline-flex items-center gap-2 mt-8 px-7 py-3 rounded-xl bg-[#5C3D2E] text-[#F4C430] font-semibold hover:bg-[#7a5240] hover:-translate-y-0.5 transition-all shadow-lg">
                    Browse recipes <i class="bi bi-arrow-right"></i>
                </a>
            </div>
        </div>
    </section>

    <!-- STATS -->
    <section class="px-6 md:px-12 py-16 bg-[#5C3D2E]">
        <div class="max-w-7xl mx-auto grid grid-cols-2 lg:grid-cols-4 gap-8">
            <?php foreach ($stats as $s): ?>
                <div class="text-center">
                    <div class="w-12 h-12 mx-auto mb-4 rounded-xl bg-[#F4C430]/15 text-[#F4C430] flex items-center justify-center text-xl">
                        <i class="bi <?= e($s['icon']) ?>"></i>
                    </div>
                    <div class="font-display text-4xl font-bold text-[#F4C430]"><?= number_format($s['num']) ?></div>
                    <div class="text-sm text-[#F5EDE8]/75 mt-1"><?= e($s['label']) ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- VALUES -->
    <section class="px-6 md:px-12 py-20">
        <div class="max-w-7xl mx-auto">
            <div class="text-center mb-12">
                <span class="text-sm font-semibold text-[#c9a000] uppercase tracking-wide">What we believe</span>
                <h2 class="font-display text-3xl md:text-4xl font-bold mt-2">Our kitchen values</h2>
            </div>
            <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-6">
                <?php foreach ($values as $v): ?>
                    <div class="p-7 rounded-2xl bg-white border border-[#ecddd5] shadow-sm hover:shadow-lg hover:-translate-y-1 transition-all">
                        <div class="w-12 h-12 rounded-xl bg-[#F4C430]/20 text-[#5C3D2E] flex items-center justify-center text-xl mb-5">
                            <i class="bi <?= e($v['icon']) ?>"></i>
                        </div>
                        <h3 class="font-display text-lg font-semibold mb-2"><?= e($v['title']) ?></h3>
                        <p class="text-sm text-[#7a6258] leading-relaxed"><?= e($v['text']) ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- TEAM -->
    <!-- <section class="px-6 md:px-12 py-20 bg-white">
        <div class="max-w-5xl mx-auto">
            <div class="text-center mb-12">
                <span class="text-sm font-semibold text-[#c9a000] uppercase tracking-wide">The people</span>
                <h2 class="font-display text-3xl md:text-4xl font-bold mt-2">Meet the team</h2>
            </div>
            <div class="grid sm:grid-cols-3 gap-8">
                <?php foreach ($team as $t): ?>
                    <div class="text-center">
                        <div class="aspect-square rounded-3xl overflow-hidden border border-[#ecddd5] shadow-md mb-5">
                            <img src="<?= e($t['img']) ?>" alt="<?= e($t['name']) ?>" class="w-full h-full object-cover">
                        </div>
                        <h3 class="font-display text-lg font-semibold"><?= e($t['name']) ?></h3>
                        <p class="text-sm text-[#7a6258]"><?= e($t['role']) ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </section> -->

    <!-- CTA -->
    <section class="px-6 md:px-12 py-20">
        <div class="max-w-4xl mx-auto rounded-3xl bg-[#5C3D2E] px-8 py-14 text-center shadow-2xl">
            <h2 class="font-display text-3xl md:text-4xl font-bold text-[#F4C430] mb-4">Have a recipe worth sharing?</h2>
            <p class="text-[#F5EDE8]/80 max-w-xl mx-auto mb-8">Join the community, save your favorites and submit your own dishes for the world to cook.</p>
            <div class="flex flex-wrap gap-4 justify-center">
                <a href="signup.php" class="px-7 py-3 rounded-xl bg-[#F4C430] text-[#3d2518] font-semibold hover:bg-[#e0b22a] transition-colors">Join now</a>
                <a href="contacts.php" class="px-7 py-3 rounded-xl border border-[#F5EDE8]/40 text-[#F5EDE8] font-semibold hover:bg-white/10 transition-colors">Get in touch</a>
            </div>
        </div>
    </section>

</main>
<?php require __DIR__ . '/footer.php'; ?>
</body>
</html>