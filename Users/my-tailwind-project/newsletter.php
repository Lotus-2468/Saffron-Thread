<?php
require_once __DIR__ . '/public-init.php';

/**
 * newsletter.php — subscribe page AND the handler for every newsletter form on the site
 * (home, footer, this page). Forms POST here, then we redirect back to where they came from.
 * Needs the `newsletter_subscribers` table (schema-public.sql). Self-contained styling.
 */

// Pages we're allowed to send people back to (never trust a raw redirect target)
$allowedReturn = ['home.php', 'about.php', 'contacts.php', 'recipes.php', 'all-recipes.php', 'newsletter.php',
                  'login.php', 'signup.php', 'profile.php', 'submit-recipe.php'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $return = in_array($_POST['return'] ?? '', $allowedReturn, true) ? $_POST['return'] : 'newsletter.php';
    $email  = strtolower(trim((string)($_POST['email'] ?? '')));
    $isLocal = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);

    if (!csrf_ok()) {
        flash_set('error', 'Your session expired. Please reload the page and try again.');
    } elseif (!empty($_POST['company_url'])) {
        flash_set('success', "You're subscribed — welcome to the table!");        // honeypot → bot; pretend success
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        flash_set('error', 'Please enter a valid email address.');
    } else {
        try {
            if (!$db) { throw new RuntimeException('No database connection'); }
            $st = $db->prepare('SELECT subscriber_id, is_active FROM newsletter_subscribers WHERE email = ?');
            $st->execute([$email]);
            $row = $st->fetch(PDO::FETCH_ASSOC);

            if ($row && (int)$row['is_active'] === 1) {
                flash_set('success', "You're already on the list — thanks for being here!");
            } elseif ($row) {                                                      // previously unsubscribed → reactivate
                $db->prepare('UPDATE newsletter_subscribers SET is_active = 1, unsubscribed_at = NULL WHERE subscriber_id = ?')->execute([$row['subscriber_id']]);
                flash_set('success', 'Welcome back! You are subscribed again.');
            } else {
                $db->prepare('INSERT INTO newsletter_subscribers (email, ip_address) VALUES (?, ?)')->execute([$email, $_SERVER['REMOTE_ADDR'] ?? null]);
                flash_set('success', "You're subscribed — welcome to the table!");
            }
        } catch (Throwable $e) {
            error_log('newsletter.php: ' . $e->getMessage());
            $msg = "We couldn't subscribe you right now. Please try again shortly.";
            if ($isLocal) {   // only on localhost: show what is actually wrong
                $msg .= ($e instanceof PDOException && $e->getCode() === '42S02')
                    ? ' [Setup: the newsletter_subscribers table does not exist — run schema-public.sql in phpMyAdmin.]'
                    : ' [' . $e->getMessage() . ']';
            }
            flash_set('error', $msg);
        }
    }
    header('Location: ' . $return);
    exit;
}

// ── GET: render the page ──────────────────────────────────────────────────
$subs = (int)db_val('SELECT COUNT(*) FROM newsletter_subscribers WHERE is_active = 1');
$recent = db_rows("
    SELECT r.title, r.slug, r.cover_image, r.cover_image_alt, c.name AS category_name
      FROM recipes r LEFT JOIN categories c ON c.category_id = r.category_id
     WHERE r.status = 'published'
  ORDER BY r.published_at DESC, r.recipe_id DESC LIMIT 3");

$perks = [
    ['bi-journal-richtext', 'New recipes weekly', 'Fresh, tested dishes delivered the moment they go live — never a recipe missed.'],
    ['bi-lightbulb',        'Cooking tips',       'Short, useful techniques and pantry wisdom. No fluff, no filler.'],
    ['bi-gift',             'Subscriber extras',  'Early access to new features and printable recipe cards just for you.'],
];
$steps = [
    ['1', 'Enter your email',   'Pop your address in any signup box on the site.'],
    ['2', 'Get one email a week','Every Friday: a recipe, a tip, and a story from our kitchen.'],
    ['3', 'Cook & enjoy',        'Save what you love. Leave any time — it takes one message.'],
];
$faqs = [
    ['How often will I hear from you?',  'Once a week, on Fridays. We never send more than that.'],
    ['Is it free?',                       'Completely free, always.'],
    ['Will you share my email?',          'No. Your address is only used to send The Thread, and never sold or shared.'],
    ['How do I unsubscribe?',             'Send us a quick message from the Contact page with your email address and we’ll remove you straight away.'],
];

$flash = null;   // the header normally shows flash messages; this is a fallback if it didn't
ob_start();
include __DIR__ . '/header.php';
$headerHtml = ob_get_clean();
$flash = flash_get();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Newsletter — The Saffron Thread</title>
    <meta name="description" content="Get new recipes and cooking tips from The Saffron Thread in your inbox.">
    <link rel="shortcut icon" href="../../Project Assets/favicon-thread.svg" type="image/x-icon">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; flex-direction: column; background: #F5EDE8; color: #3d2518; font-family: 'DM Sans', sans-serif; }
        h1, h2, h3 { font-family: 'Playfair Display', serif; margin: 0; }
        a { color: inherit; text-decoration: none; }
        .nl { --bark:#5C3D2E; --gold:#F4C430; --mid:#ecddd5; --muted:#7a6258; --faint:#b09a8e; }
        .nl-wrap { max-width: 80rem; margin: 0 auto; padding: 0 1.5rem; }
        .nl-eyebrow { font-size: .8rem; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; color: #c9a000; }
        .nl-title { text-align: center; margin-bottom: 2.6rem; }
        .nl-title h2 { font-size: clamp(1.7rem, 3.5vw, 2.3rem); margin-top: .4rem; }

        .nl-hero { padding: 4.2rem 0 5rem; display: grid; grid-template-columns: 1fr 1fr; gap: 3.5rem; align-items: center; }
        .nl-pill { display: inline-block; padding: .4rem 1rem; border-radius: 999px; background: rgba(244,196,48,.22); color: var(--bark); font-size: .85rem; font-weight: 600; margin-bottom: 1.3rem; }
        .nl-hero h1 { font-size: clamp(2.2rem, 5vw, 3.4rem); line-height: 1.12; margin-bottom: 1.2rem; }
        .nl-hero p.lead { font-size: 1.1rem; line-height: 1.65; color: var(--muted); max-width: 32rem; margin: 0 0 2rem; }

        .nl-form { display: flex; gap: .7rem; max-width: 33rem; }
        .nl-field { position: relative; flex: 1; }
        .nl-field i { position: absolute; left: 1rem; top: 50%; transform: translateY(-50%); color: var(--faint); }
        .nl-field input { width: 100%; padding: .95rem 1rem .95rem 2.8rem; border: 1px solid var(--mid); border-radius: 12px; background: #fff; font: inherit; color: #3d2518; outline: none; transition: all .2s; }
        .nl-field input:focus { border-color: var(--gold); box-shadow: 0 0 0 3px rgba(244,196,48,.25); }
        .nl-btn { padding: .95rem 1.8rem; border-radius: 12px; border: 0; background: var(--bark); color: var(--gold); font: inherit; font-weight: 600; cursor: pointer; white-space: nowrap; box-shadow: 0 8px 20px rgba(92,61,46,.25); transition: all .2s; }
        .nl-btn:hover { background: #7a5240; transform: translateY(-2px); }
        .nl-note { margin: 1rem 0 0; font-size: .8rem; color: var(--faint); }

        .nl-visual { position: relative; }
        .nl-mail { background: #fff; border: 1px solid var(--mid); border-radius: 22px; box-shadow: 0 25px 60px rgba(61,37,24,.18); overflow: hidden; transform: rotate(1.2deg); }
        .nl-mail-top { background: var(--bark); color: #F5EDE8; padding: 1rem 1.4rem; display: flex; align-items: center; gap: .8rem; }
        .nl-mail-top .dot { width: 34px; height: 34px; border-radius: 9px; background: var(--gold); display: flex; align-items: center; justify-content: center; }
        .nl-mail-top .dot img { width: 18px; height: 18px; }
        .nl-mail-top strong { display: block; font-size: .9rem; } .nl-mail-top small { color: rgba(245,237,232,.65); font-size: .72rem; }
        .nl-mail-body { padding: 1.4rem; }
        .nl-mail-body .tag { font-size: .68rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #c9a000; }
        .nl-mail-body h3 { font-size: 1.25rem; margin: .35rem 0 .8rem; line-height: 1.3; }
        .nl-mail-img { aspect-ratio: 16 / 9; border-radius: 12px; overflow: hidden; background: var(--mid); margin-bottom: .9rem; }
        .nl-mail-img img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .nl-mail-body p { font-size: .85rem; color: var(--muted); line-height: 1.6; margin: 0 0 .9rem; }
        .nl-mail-tip { background: #F5EDE8; border-radius: 12px; padding: .8rem 1rem; font-size: .8rem; color: var(--bark); }
        .nl-mail-tip b { color: #3d2518; }
        .nl-badge { position: absolute; left: -1rem; bottom: -1.2rem; display: flex; align-items: center; gap: .8rem; background: #fff; border: 1px solid var(--mid); border-radius: 16px; padding: .85rem 1.2rem; box-shadow: 0 14px 34px rgba(61,37,24,.16); }
        .nl-badge i { width: 38px; height: 38px; border-radius: 50%; background: var(--gold); color: #3d2518; display: flex; align-items: center; justify-content: center; font-size: 1.1rem; }
        .nl-badge b { display: block; font-size: .88rem; } .nl-badge small { font-size: .72rem; color: var(--muted); }

        .nl-sec { padding: 4.5rem 0; }
        .nl-sec.white { background: #fff; }
        .nl-3 { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1.5rem; }
        .nl-box { background: #F5EDE8; border: 1px solid var(--mid); border-radius: 20px; padding: 2rem 1.6rem; text-align: center; }
        .nl-sec:not(.white) .nl-box { background: #fff; }
        .nl-ico { width: 52px; height: 52px; margin: 0 auto 1.1rem; border-radius: 14px; background: var(--bark); color: var(--gold); display: flex; align-items: center; justify-content: center; font-size: 1.3rem; }
        .nl-box h3 { font-size: 1.12rem; margin-bottom: .5rem; }
        .nl-box p { margin: 0; font-size: .9rem; color: var(--muted); line-height: 1.6; }
        .nl-num { width: 46px; height: 46px; margin: 0 auto 1.1rem; border-radius: 50%; background: var(--gold); color: #3d2518; font-family: 'Playfair Display', serif; font-weight: 700; font-size: 1.2rem; display: flex; align-items: center; justify-content: center; }

        .nl-recipes { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1.5rem; }
        .nl-rc { display: block; background: #fff; border: 1px solid var(--mid); border-radius: 18px; overflow: hidden; transition: all .25s; }
        .nl-rc:hover { transform: translateY(-4px); box-shadow: 0 16px 36px rgba(61,37,24,.14); }
        .nl-rc .img { aspect-ratio: 4 / 3; background: var(--mid); overflow: hidden; }
        .nl-rc img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .nl-rc .b { padding: 1rem 1.2rem 1.2rem; }
        .nl-rc small { font-size: .68rem; font-weight: 700; letter-spacing: .07em; text-transform: uppercase; color: #c9a000; }
        .nl-rc h3 { font-size: 1.05rem; margin-top: .3rem; line-height: 1.3; }

        .nl-faq { max-width: 44rem; margin: 0 auto; }
        details { background: #fff; border: 1px solid var(--mid); border-radius: 16px; padding: 1.1rem 1.4rem; margin-bottom: .75rem; }
        details[open] { box-shadow: 0 8px 24px rgba(61,37,24,.1); }
        summary { display: flex; justify-content: space-between; align-items: center; gap: 1rem; cursor: pointer; font-weight: 600; list-style: none; }
        summary::-webkit-details-marker { display: none; }
        summary i { color: var(--bark); transition: transform .2s; } details[open] summary i { transform: rotate(45deg); }
        details p { margin: .8rem 0 0; font-size: .9rem; color: var(--muted); line-height: 1.65; }

        .nl-cta { background: var(--bark); padding: 4.5rem 1.5rem; text-align: center; }
        .nl-cta h2 { color: var(--gold); font-size: clamp(1.7rem, 3.5vw, 2.4rem); margin-bottom: .8rem; }
        .nl-cta p { color: rgba(245,237,232,.8); margin: 0 auto 2rem; max-width: 30rem; line-height: 1.6; }
        .nl-cta .nl-form { margin: 0 auto; }
        .nl-cta .nl-btn { background: var(--gold); color: #3d2518; box-shadow: none; }
        .nl-cta .nl-btn:hover { background: #e0b22a; }

        .nl-flash { max-width: 80rem; margin: 1.2rem auto 0; padding: 0 1.5rem; }
        .nl-flash div { display: flex; gap: .6rem; align-items: flex-start; border-radius: 12px; padding: .85rem 1.1rem; font-size: .9rem; font-weight: 500; border: 1px solid; }
        .nl-flash .ok { background: #f0fdf4; border-color: #bbf7d0; color: #166534; } .nl-flash .bad { background: #fef2f2; border-color: #fecaca; color: #b91c1c; }

        @media (max-width: 900px) { .nl-hero { grid-template-columns: 1fr; gap: 3rem; padding: 3rem 0 4rem; } .nl-3, .nl-recipes { grid-template-columns: 1fr; } .nl-badge { left: .5rem; } }
        @media (max-width: 520px) { .nl-wrap { padding: 0 1rem; } .nl-form { flex-direction: column; } .nl-btn { width: 100%; } }
    </style>
</head>
<body>

<?= $headerHtml ?>

<?php if ($flash): $ok = ($flash['type'] ?? '') === 'success'; ?>
    <div class="nl-flash"><div class="<?= $ok ? 'ok' : 'bad' ?>"><i class="bi <?= $ok ? 'bi-check-circle-fill' : 'bi-exclamation-circle-fill' ?>"></i><span><?= e($flash['msg']) ?></span></div></div>
<?php endif; ?>

<main class="nl">

    <!-- HERO + SIGN-UP -->
    <div class="nl-wrap">
        <section class="nl-hero">
            <div>
                <span class="nl-pill"><i class="bi bi-envelope-heart"></i> The Thread, weekly</span>
                <h1>Great food, delivered to your inbox</h1>
                <p class="lead">One friendly email a week with new recipes, cooking tips and stories from our kitchen. Free, and easy to leave.</p>

                <form class="nl-form" action="newsletter.php" method="POST">
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="return" value="newsletter.php">
                    <input type="text" name="company_url" value="" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0">
                    <div class="nl-field"><i class="bi bi-envelope"></i><input type="email" name="email" required placeholder="Enter your email address" aria-label="Email address"></div>
                    <button type="submit" class="nl-btn">Subscribe</button>
                </form>
                <p class="nl-note"><i class="bi bi-shield-check"></i> No spam, ever.<?php if ($subs >= 10): ?> Join <?= number_format($subs) ?>+ other home cooks.<?php endif; ?></p>
            </div>

            <!-- Sample issue preview -->
            <div class="nl-visual">
                <div class="nl-mail">
                    <div class="nl-mail-top">
                        <span class="dot"><img src="../../Project Assets/favicon-thread.svg" alt=""></span>
                        <div><strong>The Thread</strong><small>This Friday's issue</small></div>
                    </div>
                    <div class="nl-mail-body">
                        <span class="tag">Recipe of the week</span>
                        <h3><?= $recent ? e($recent[0]['title']) : 'A fresh recipe, every Friday' ?></h3>
                        <div class="nl-mail-img">
                            <?php if ($recent && $recent[0]['cover_image']): ?><img src="<?= e(img_url($recent[0]['cover_image'])) ?>" alt=""><?php else: ?><img src="../../Project Assets/slideshow/Salad.jpg" alt=""><?php endif; ?>
                        </div>
                        <p>Simple steps, honest ingredients, and the little tricks that make it taste like home.</p>
                        <div class="nl-mail-tip"><b>Kitchen tip:</b> Salt your pasta water until it tastes like the sea.</div>
                    </div>
                </div>
                <div class="nl-badge"><i class="bi bi-check-lg"></i><div><b>Every Friday</b><small>Straight to your inbox</small></div></div>
            </div>
        </section>
    </div>

    <!-- WHAT YOU GET -->
    <section class="nl-sec white">
        <div class="nl-wrap">
            <div class="nl-title"><span class="nl-eyebrow">What's inside</span><h2>Why you'll love it</h2></div>
            <div class="nl-3">
                <?php foreach ($perks as [$icon, $title, $text]): ?>
                    <div class="nl-box"><div class="nl-ico"><i class="bi <?= e($icon) ?>"></i></div><h3><?= e($title) ?></h3><p><?= e($text) ?></p></div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- HOW IT WORKS -->
    <section class="nl-sec">
        <div class="nl-wrap">
            <div class="nl-title"><span class="nl-eyebrow">Simple as 1-2-3</span><h2>How it works</h2></div>
            <div class="nl-3">
                <?php foreach ($steps as [$n, $title, $text]): ?>
                    <div class="nl-box"><div class="nl-num"><?= e($n) ?></div><h3><?= e($title) ?></h3><p><?= e($text) ?></p></div>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- RECENT RECIPES -->
    <?php if ($recent): ?>
    <section class="nl-sec white">
        <div class="nl-wrap">
            <div class="nl-title"><span class="nl-eyebrow">A taste of what's coming</span><h2>Recent recipes</h2></div>
            <div class="nl-recipes">
                <?php foreach ($recent as $r): ?>
                    <a class="nl-rc" href="recipe.php?slug=<?= urlencode($r['slug']) ?>">
                        <div class="img"><?php if ($r['cover_image']): ?><img src="<?= e(img_url($r['cover_image'])) ?>" alt="<?= e($r['cover_image_alt'] ?: $r['title']) ?>" loading="lazy"><?php endif; ?></div>
                        <div class="b"><?php if ($r['category_name']): ?><small><?= e($r['category_name']) ?></small><?php endif; ?><h3><?= e($r['title']) ?></h3></div>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- FAQ -->
    <section class="nl-sec">
        <div class="nl-wrap">
            <div class="nl-title"><span class="nl-eyebrow">Good to know</span><h2>Questions</h2></div>
            <div class="nl-faq">
                <?php foreach ($faqs as [$q, $a]): ?>
                    <details><summary><?= e($q) ?> <i class="bi bi-plus-lg"></i></summary><p><?= e($a) ?></p></details>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- FINAL CTA -->
    <section class="nl-cta">
        <h2>Ready to join the table?</h2>
        <p>Get the next issue of The Thread in your inbox this Friday.</p>
        <form class="nl-form" action="newsletter.php" method="POST">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="return" value="newsletter.php">
            <input type="text" name="company_url" value="" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0">
            <div class="nl-field"><i class="bi bi-envelope"></i><input type="email" name="email" required placeholder="Enter your email address" aria-label="Email address"></div>
            <button type="submit" class="nl-btn">Subscribe</button>
        </form>
    </section>

</main>

<?php require __DIR__ . '/footer.php'; ?>
</body>
</html>