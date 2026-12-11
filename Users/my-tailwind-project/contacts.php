<?php
require_once __DIR__ . '/public-init.php';

/**
 * contacts.php — contact form. Messages are saved to the `contact_messages` table
 * (create it with schema-public.sql). Self-contained styling: no Tailwind needed.
 */

$errors = [];
$old    = ['name' => '', 'email' => '', 'subject' => '', 'message' => ''];
$isLocal = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);   // show setup hints only on your own machine

if (empty($_SESSION['user_id']) === false && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    // Pre-fill for signed-in members
    $old['name'] = (string)($_SESSION['username'] ?? '');
    $u = db_rows('SELECT email FROM users WHERE user_id = ? LIMIT 1', [(int)$_SESSION['user_id']]);
    $old['email'] = $u[0]['email'] ?? '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($old as $k => $_) { $old[$k] = trim((string)($_POST[$k] ?? '')); }

    // Allow at most 5 messages per 10 minutes per visitor
    $_SESSION['contact_times'] = array_values(array_filter($_SESSION['contact_times'] ?? [], fn($t) => $t > time() - 600));

    if (!csrf_ok()) {
        $errors['form'] = 'Your session expired. Please reload the page and try again.';
    } elseif (!empty($_POST['company_url'])) {
        flash_set('success', 'Thanks! Your message has been sent.');      // honeypot filled → bot; pretend success
        header('Location: contacts.php'); exit;
    } elseif (count($_SESSION['contact_times']) >= 5) {
        $errors['form'] = 'You have sent several messages in a short time. Please wait a few minutes and try again.';
    } else {
        if ($old['name'] === '' || mb_strlen($old['name']) > 100)   { $errors['name'] = 'Please enter your name.'; }
        if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || strlen($old['email']) > 190) { $errors['email'] = 'Please enter a valid email address.'; }
        if ($old['subject'] === '' || mb_strlen($old['subject']) > 120)  { $errors['subject'] = 'Please choose a topic.'; }
        if (mb_strlen($old['message']) < 10)                         { $errors['message'] = 'Your message should be at least 10 characters.'; }
        elseif (mb_strlen($old['message']) > 3000)                   { $errors['message'] = 'Your message is too long (3000 characters max).'; }

        if (!$errors) {
            try {
                if (!$db) { throw new RuntimeException('No database connection'); }
                $db->prepare('INSERT INTO contact_messages (name, email, subject, message, ip_address) VALUES (?,?,?,?,?)')
                   ->execute([$old['name'], $old['email'], $old['subject'], $old['message'], $_SERVER['REMOTE_ADDR'] ?? null]);
                $_SESSION['contact_times'][] = time();
                flash_set('success', 'Thanks ' . explode(' ', $old['name'])[0] . '! Your message has been sent — we’ll reply within 1–2 working days.');
                header('Location: contacts.php'); exit;
            } catch (Throwable $e) {
                error_log('contacts.php: ' . $e->getMessage());
                $errors['form'] = "We couldn't save your message right now. Please try again shortly.";
                if ($isLocal) {   // only on localhost: say what is actually wrong
                    $errors['form'] .= ($e instanceof PDOException && $e->getCode() === '42S02')
                        ? ' [Setup: the contact_messages table does not exist — run schema-public.sql in phpMyAdmin.]'
                        : ' [' . $e->getMessage() . ']';
                }
            }
        }
    }
}

$topics = ['General question', 'Recipe feedback', 'Submit a recipe', 'Partnerships', 'Report a problem', 'Something else'];
$faqs = [
    ['How do I submit my own recipe?',         'Create a free account, then choose “Submit a recipe” from your profile. Our editors review every recipe before it goes live.'],
    ['I found a mistake in a recipe.',         'Thank you! Choose “Recipe feedback” above and tell us the recipe name and what needs fixing.'],
    ['How long until I get a reply?',          'We usually respond within one to two working days.'],
    ['Can I unsubscribe from the newsletter?', 'Yes — send us a message here with the email address you signed up with and we’ll remove it.'],
];
// Contact details come from site-config.php — edit them there. Empty values are hidden.
$info = [];
if (site_cfg('email'))   { $info[] = ['bi-envelope',  'Email us',      site_cfg('email'),   'mailto:' . site_cfg('email')]; }
if (site_cfg('phone'))   { $info[] = ['bi-telephone', 'Call us',       site_cfg('phone'),   'tel:' . preg_replace('/[^\d+]/', '', site_cfg('phone'))]; }
if (site_cfg('address')) { $info[] = ['bi-geo-alt',   'Visit us',      site_cfg('address'), null]; }
if (site_cfg('hours'))   { $info[] = ['bi-clock',     'Opening hours', site_cfg('hours'),   null]; }
$socials = array_filter((array)site_cfg('social', []));      // only networks that have a link
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact — The Saffron Thread</title>
    <meta name="description" content="Questions, feedback or a recipe to share? Get in touch with The Saffron Thread.">
    <link rel="shortcut icon" href="../Project Assets/favicon-thread.svg" type="image/x-icon">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; flex-direction: column; background: #F5EDE8; color: #3d2518; font-family: 'DM Sans', sans-serif; }
        h1, h2, h3 { font-family: 'Playfair Display', serif; margin: 0; }
        a { color: inherit; text-decoration: none; }
        .ct { --bark:#5C3D2E; --gold:#F4C430; --mid:#ecddd5; --muted:#7a6258; --faint:#b09a8e; }
        .ct-wrap { max-width: 80rem; margin: 0 auto; padding: 0 1.5rem; }

        .ct-hero { text-align: center; padding: 3.8rem 0 2.8rem; }
        .ct-eyebrow { font-size: .8rem; font-weight: 600; letter-spacing: .08em; text-transform: uppercase; color: #c9a000; }
        .ct-hero h1 { font-size: clamp(2rem, 5vw, 3.1rem); margin: .5rem 0 .9rem; line-height: 1.15; }
        .ct-hero p { color: var(--muted); font-size: 1.05rem; line-height: 1.6; max-width: 36rem; margin: 0 auto; }

        .ct-grid { display: grid; grid-template-columns: 1.6fr 1fr; gap: 2.2rem; padding-bottom: 4.5rem; align-items: start; }
        .ct-card { background: #fff; border: 1px solid var(--mid); border-radius: 24px; box-shadow: 0 1px 3px rgba(61,37,24,.06); padding: 2.4rem; }
        .ct-card h2 { font-size: 1.55rem; margin-bottom: .3rem; }
        .ct-sub { font-size: .88rem; color: var(--muted); margin: 0 0 1.8rem; }

        .ct-row { display: grid; grid-template-columns: 1fr 1fr; gap: 1.1rem; }
        .ct-f { margin-bottom: 1.15rem; }
        .ct-f label { display: block; font-size: .85rem; font-weight: 600; margin-bottom: .4rem; }
        .ct-f input, .ct-f select, .ct-f textarea { width: 100%; padding: .85rem 1rem; border: 1px solid var(--mid); border-radius: 12px; background: #F5EDE8; color: #3d2518; font: inherit; font-size: .95rem; outline: none; transition: all .2s; }
        .ct-f textarea { resize: vertical; min-height: 150px; line-height: 1.55; }
        .ct-f input::placeholder, .ct-f textarea::placeholder { color: var(--faint); }
        .ct-f input:focus, .ct-f select:focus, .ct-f textarea:focus { border-color: var(--gold); background: #fff; box-shadow: 0 0 0 3px rgba(244,196,48,.25); }
        .ct-f.bad input, .ct-f.bad select, .ct-f.bad textarea { border-color: #f87171; }
        .ct-err { font-size: .78rem; color: #dc2626; margin: .4rem 0 0; }
        .ct-alert { display: flex; gap: .6rem; align-items: flex-start; background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; border-radius: 12px; padding: .85rem 1.05rem; font-size: .88rem; margin-bottom: 1.4rem; line-height: 1.5; }
        .ct-ok { background: #f0fdf4; border-color: #bbf7d0; color: #166534; }
        .ct-btn { display: inline-flex; align-items: center; justify-content: center; gap: .55rem; padding: .95rem 2rem; border-radius: 12px; border: 0; background: var(--bark); color: var(--gold); font: inherit; font-weight: 600; cursor: pointer; box-shadow: 0 8px 20px rgba(92,61,46,.25); transition: all .2s; }
        .ct-btn:hover { background: #7a5240; transform: translateY(-2px); }

        .ct-info { display: flex; flex-direction: column; gap: 1rem; }
        .ct-i { display: flex; gap: 1rem; align-items: flex-start; background: #fff; border: 1px solid var(--mid); border-radius: 18px; padding: 1.15rem 1.25rem; box-shadow: 0 1px 3px rgba(61,37,24,.05); }
        .ct-ico { width: 44px; height: 44px; flex-shrink: 0; border-radius: 12px; background: rgba(244,196,48,.2); color: var(--bark); display: flex; align-items: center; justify-content: center; font-size: 1.15rem; }
        .ct-i small { display: block; font-size: .7rem; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: var(--faint); margin-bottom: .15rem; }
        .ct-i span, .ct-i a { font-weight: 500; font-size: .95rem; }
        .ct-i a:hover { color: var(--bark); text-decoration: underline; }
        .ct-follow { background: var(--bark); color: #F5EDE8; border-radius: 18px; padding: 1.5rem; }
        .ct-follow h3 { color: var(--gold); font-size: 1.1rem; margin-bottom: .4rem; }
        .ct-follow p { margin: 0 0 1rem; font-size: .88rem; color: rgba(245,237,232,.75); line-height: 1.55; }
        .ct-soc { display: flex; gap: .6rem; }
        .ct-soc a { width: 40px; height: 40px; border-radius: 50%; background: rgba(255,255,255,.1); display: flex; align-items: center; justify-content: center; transition: all .2s; }
        .ct-soc a:hover { background: var(--gold); color: #3d2518; }

        .ct-faq { background: #fff; padding: 4.5rem 0; }
        .ct-faq .in { max-width: 46rem; margin: 0 auto; padding: 0 1.5rem; }
        .ct-faq h2 { text-align: center; font-size: 2rem; margin: .4rem 0 2.2rem; }
        .ct-faq .ct-eyebrow { display: block; text-align: center; }
        details { background: #F5EDE8; border: 1px solid var(--mid); border-radius: 16px; padding: 1.15rem 1.4rem; margin-bottom: .75rem; transition: all .2s; }
        details[open] { background: #fff; box-shadow: 0 8px 24px rgba(61,37,24,.1); }
        summary { display: flex; justify-content: space-between; align-items: center; gap: 1rem; cursor: pointer; font-weight: 600; list-style: none; }
        summary::-webkit-details-marker { display: none; }
        summary i { color: var(--bark); transition: transform .2s; }
        details[open] summary i { transform: rotate(45deg); }
        details p { margin: .8rem 0 0; font-size: .9rem; color: var(--muted); line-height: 1.65; }

        @media (max-width: 900px) { .ct-grid { grid-template-columns: 1fr; } }
        @media (max-width: 560px) { .ct-wrap { padding: 0 1rem; } .ct-card { padding: 1.5rem; border-radius: 20px; } .ct-row { grid-template-columns: 1fr; gap: 0; } .ct-btn { width: 100%; } }
    </style>
</head>
<body>

<?php include __DIR__ . '/header.php'; ?>

<?php if ($__f = flash_get()): $ok = ($__f['type'] ?? '') === 'success'; ?>
    <div class="ct-wrap" style="padding-top:1.2rem"><div class="ct-alert <?= $ok ? 'ct-ok' : '' ?>" style="margin-bottom:0"><i class="bi <?= $ok ? 'bi-check-circle-fill' : 'bi-exclamation-circle-fill' ?>"></i><span><?= e($__f['msg']) ?></span></div></div>
<?php endif; ?>

<main class="ct">
    <div class="ct-wrap">

        <section class="ct-hero">
            <span class="ct-eyebrow">We'd love to hear from you</span>
            <h1>Get in touch</h1>
            <p>Questions, feedback, or a recipe you're proud of? Drop us a line and a real person will write back.</p>
        </section>

        <div class="ct-grid">

            <div class="ct-card">
                <h2>Send us a message</h2>
                <p class="ct-sub">All fields are required.</p>

                <?php if (!empty($errors['form'])): ?>
                    <div class="ct-alert"><i class="bi bi-exclamation-circle"></i><span><?= e($errors['form']) ?></span></div>
                <?php endif; ?>

                <form method="POST" action="contacts.php" novalidate>
                    <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                    <input type="text" name="company_url" value="" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px;opacity:0">

                    <div class="ct-row">
                        <div class="ct-f <?= isset($errors['name']) ? 'bad' : '' ?>">
                            <label for="name">Your name</label>
                            <input type="text" id="name" name="name" value="<?= e($old['name']) ?>" placeholder="Amara Smith" maxlength="100">
                            <?php if (isset($errors['name'])): ?><p class="ct-err"><?= e($errors['name']) ?></p><?php endif; ?>
                        </div>
                        <div class="ct-f <?= isset($errors['email']) ? 'bad' : '' ?>">
                            <label for="email">Email address</label>
                            <input type="email" id="email" name="email" value="<?= e($old['email']) ?>" placeholder="you@example.com" maxlength="190">
                            <?php if (isset($errors['email'])): ?><p class="ct-err"><?= e($errors['email']) ?></p><?php endif; ?>
                        </div>
                    </div>

                    <div class="ct-f <?= isset($errors['subject']) ? 'bad' : '' ?>">
                        <label for="subject">What's it about?</label>
                        <select id="subject" name="subject">
                            <option value="">Choose a topic…</option>
                            <?php foreach ($topics as $t): ?>
                                <option value="<?= e($t) ?>" <?= $old['subject'] === $t ? 'selected' : '' ?>><?= e($t) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['subject'])): ?><p class="ct-err"><?= e($errors['subject']) ?></p><?php endif; ?>
                    </div>

                    <div class="ct-f <?= isset($errors['message']) ? 'bad' : '' ?>">
                        <label for="message">Message</label>
                        <textarea id="message" name="message" maxlength="3000" placeholder="Tell us what's on your mind…"><?= e($old['message']) ?></textarea>
                        <?php if (isset($errors['message'])): ?><p class="ct-err"><?= e($errors['message']) ?></p><?php endif; ?>
                    </div>

                    <button type="submit" class="ct-btn"><i class="bi bi-send"></i> Send message</button>
                </form>
            </div>

            <aside class="ct-info">
                <?php foreach ($info as [$icon, $label, $value, $href]): ?>
                    <div class="ct-i">
                        <div class="ct-ico"><i class="bi <?= e($icon) ?>"></i></div>
                        <div>
                            <small><?= e($label) ?></small>
                            <?php if ($href): ?><a href="<?= e($href) ?>"><?= e($value) ?></a><?php else: ?><span><?= e($value) ?></span><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <?php if ($socials): ?>
                <div class="ct-follow">
                    <h3>Follow along</h3>
                    <p>Behind-the-scenes kitchen moments and new recipe drops.</p>
                    <div class="ct-soc">
                        <?php foreach ($socials as $net => $url): ?>
                            <a href="<?= e($url) ?>" target="_blank" rel="noopener" aria-label="<?= e($net) ?>"><i class="bi bi-<?= e($net) ?>"></i></a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
            </aside>
        </div>
    </div>

    <section class="ct-faq">
        <div class="in">
            <span class="ct-eyebrow">Quick answers</span>
            <h2>Frequently asked</h2>
            <?php foreach ($faqs as [$qn, $an]): ?>
                <details><summary><?= e($qn) ?> <i class="bi bi-plus-lg"></i></summary><p><?= e($an) ?></p></details>
            <?php endforeach; ?>
        </div>
    </section>
</main>

<?php require __DIR__ . '/footer.php'; ?>
</body>
</html>