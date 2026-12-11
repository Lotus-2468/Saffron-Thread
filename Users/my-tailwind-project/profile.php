<?php
require_once __DIR__ . '/public-init.php';   // session + $db + helpers (e, csrf_ok, flash_set, img_url, ...)

/* ────────────────────────────────────────────────────────────────────────────
   profile.php — the signed-in member's dashboard.
   Needs profile-migration.sql (extra columns). Until it is run, the page still
   works but only saves name / email / bio and shows a notice.
   ──────────────────────────────────────────────────────────────────────────── */

// ── Must be logged in ───────────────────────────────────────────────────────
if (empty($_SESSION['user_id'])) {
    flash_set('error', 'Please log in to view your profile.');
    header('Location: login.php?next=profile.php');
    exit;
}
$uid = (int)$_SESSION['user_id'];
if (!$db) { die('The database is unavailable right now. Please try again shortly.'); }

// ── Helpers ─────────────────────────────────────────────────────────────────
function table_cols(PDO $db, string $table): array {
    try {
        return array_column($db->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_ASSOC), 'Field');
    } catch (Throwable $e) { return []; }
}
/** UPDATE users SET … for whichever of $fields actually exist as columns. */
function update_user(PDO $db, int $uid, array $fields, array $cols): array {
    $set = []; $vals = []; $skipped = [];
    foreach ($fields as $col => $val) {
        if (isset($cols[$col])) { $set[] = "`$col` = ?"; $vals[] = $val; } else { $skipped[] = $col; }
    }
    if ($set) {
        $vals[] = $uid;
        $db->prepare('UPDATE users SET ' . implode(', ', $set) . ' WHERE user_id = ?')->execute($vals);
    }
    return $skipped;      // columns that do not exist yet (so nothing was saved for them)
}
/** Success message that is honest when some fields could not be saved. */
function saved_msg(string $ok, array $skipped): array {
    return $skipped
        ? ['error', 'Not everything was saved — the database is missing: ' . implode(', ', $skipped) . '. Run profile-migration.sql in phpMyAdmin.']
        : ['success', $ok];
}
/** Adds any missing profile columns automatically (needs ALTER permission; harmless if it fails). */
function ensure_profile_schema(PDO $db): void {
    $want = [
        'location' => 'VARCHAR(100) NULL', 'website' => 'VARCHAR(255) NULL', 'favourite_cuisine' => 'VARCHAR(100) NULL',
        'instagram' => 'VARCHAR(120) NULL', 'twitter' => 'VARCHAR(120) NULL', 'youtube' => 'VARCHAR(120) NULL',
        'avatar_color' => "VARCHAR(7) NULL DEFAULT '#F4C430'", 'avatar_initials' => 'VARCHAR(2) NULL', 'preferences' => 'TEXT NULL',
    ];
    $have = table_cols($db, 'users');
    foreach ($want as $col => $def) {
        if (!in_array($col, $have, true)) {
            try { $db->exec("ALTER TABLE `users` ADD COLUMN `$col` $def"); } catch (Throwable $e) { error_log("profile.php ensure $col: " . $e->getMessage()); }
        }
    }
    if (!in_array('user_id', table_cols($db, 'recipes'), true)) {
        try { $db->exec('ALTER TABLE `recipes` ADD COLUMN `user_id` INT(11) NULL, ADD INDEX `idx_recipes_user` (`user_id`)'); } catch (Throwable $e) { error_log('profile.php ensure recipes.user_id: ' . $e->getMessage()); }
        try { $db->exec('ALTER TABLE `recipes` MODIFY `author_id` INT(11) NULL'); } catch (Throwable $e) { error_log('profile.php author_id: ' . $e->getMessage()); }
    }
}
function go_tab(string $tab): void { header('Location: profile.php?tab=' . urlencode($tab)); exit; }
function time_ago(?string $dt): string {
    if (!$dt) { return ''; }
    $d = time() - strtotime($dt);
    if ($d < 60)      { return 'Just now'; }
    if ($d < 3600)    { $m = (int)floor($d / 60);    return $m . ' min' . ($m > 1 ? 's' : '') . ' ago'; }
    if ($d < 86400)   { $h = (int)floor($d / 3600);  return $h . ' hr' . ($h > 1 ? 's' : '') . ' ago'; }
    if ($d < 172800)  { return 'Yesterday'; }
    if ($d < 2592000) { return (int)floor($d / 86400) . ' days ago'; }
    return date('M j, Y', strtotime($dt));
}
function ua_label(string $ua): string {
    $b = preg_match('/Edg/i', $ua) ? 'Edge' : (preg_match('/OPR|Opera/i', $ua) ? 'Opera' : (preg_match('/Chrome/i', $ua) ? 'Chrome'
       : (preg_match('/Firefox/i', $ua) ? 'Firefox' : (preg_match('/Safari/i', $ua) ? 'Safari' : 'Browser'))));
    $o = preg_match('/iPhone|iPad/i', $ua) ? 'iOS' : (preg_match('/Android/i', $ua) ? 'Android' : (preg_match('/Windows/i', $ua) ? 'Windows'
       : (preg_match('/Mac OS/i', $ua) ? 'macOS' : (preg_match('/Linux/i', $ua) ? 'Linux' : 'Unknown OS'))));
    return "$b · $o";
}
function delete_upload(string $adminRoot, string $sub, ?string $name): void {
    if (!$adminRoot || !$name) { return; }
    $f = $adminRoot . '/' . $sub . '/' . basename($name);
    if (is_file($f)) { @unlink($f); }
}
function user_logout_and_go(string $msg): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    session_start();
    flash_set('success', $msg);
    header('Location: home.php');
    exit;
}

// ── Schema check (which optional columns exist?) ────────────────────────────
ensure_profile_schema($db);
$uCols = array_flip(table_cols($db, 'users'));
$rCols = array_flip(table_cols($db, 'recipes'));
$missing = [];
foreach (['location', 'website', 'favourite_cuisine', 'instagram', 'twitter', 'youtube', 'avatar_color', 'avatar_initials', 'preferences'] as $c) {
    if (!isset($uCols[$c])) { $missing[] = "users.$c"; }
}
if (!isset($rCols['user_id'])) { $missing[] = 'recipes.user_id'; }

// ── Current user ────────────────────────────────────────────────────────────
$st = $db->prepare('SELECT * FROM users WHERE user_id = ? AND is_active = 1 LIMIT 1');
$st->execute([$uid]);
$user = $st->fetch(PDO::FETCH_ASSOC);
if (!$user) {                                   // deleted or suspended while signed in
    user_logout_and_go('Your session has ended. Please log in again.');
}

// ── Preferences (notifications + settings) stored as JSON ───────────────────
$defaultPrefs = [
    'notif'    => ['approved' => 1, 'rejected' => 1, 'comments' => 1, 'newsletter' => 0, 'follower' => 0],
    'settings' => ['language' => 'English (UK)', 'timezone' => 'Africa/Lagos', 'visibility' => 'public', 'show_recipes' => 1, 'allow_comments' => 1],
];
$prefs = json_decode((string)($user['preferences'] ?? ''), true);
$prefs = array_replace_recursive($defaultPrefs, is_array($prefs) ? $prefs : []);

$languages  = ['English (UK)', 'English (US)', 'French'];
$timezones  = ['Africa/Lagos' => 'Africa/Lagos (WAT, UTC+1)', 'Europe/London' => 'Europe/London', 'America/New_York' => 'America/New_York', 'UTC' => 'UTC'];
$visibility = ['public' => 'Public — anyone can see my profile', 'private' => 'Private — only registered users'];

// ═══ POST HANDLERS ═══════════════════════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    $tab = 'recipes';

    if (!csrf_ok()) {
        flash_set('error', 'Your session expired. Please try again.');
        go_tab($tab);
    }

    try {
        switch ($action) {

            // ── Personal information ────────────────────────────────────────
            case 'update_profile':
                $tab = 'profile';
                $first   = trim((string)($_POST['first_name'] ?? ''));
                $last    = trim((string)($_POST['last_name'] ?? ''));
                $display = trim((string)($_POST['display_name'] ?? ''));
                $name    = $display !== '' ? $display : trim("$first $last");
                $email   = strtolower(trim((string)($_POST['email'] ?? '')));
                $bio     = trim((string)($_POST['bio'] ?? ''));
                $loc     = trim((string)($_POST['location'] ?? ''));
                $web     = trim((string)($_POST['website'] ?? ''));
                $cuisine = trim((string)($_POST['favourite_cuisine'] ?? ''));

                if ($web !== '' && !preg_match('#^https?://#i', $web)) { $web = 'https://' . $web; }

                $errs = [];
                if (mb_strlen($name) < 2 || mb_strlen($name) > 100)            { $errs[] = 'Please enter your name (2–100 characters).'; }
                if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) { $errs[] = 'Please enter a valid email address.'; }
                if (mb_strlen($bio) > 500)                                      { $errs[] = 'Bio must be 500 characters or fewer.'; }
                if (mb_strlen($loc) > 100)                                      { $errs[] = 'Location is too long.'; }
                if ($web !== '' && (!filter_var($web, FILTER_VALIDATE_URL) || strlen($web) > 255)) { $errs[] = 'Please enter a valid website address.'; }
                if (!$errs) {
                    $dup = $db->prepare('SELECT 1 FROM users WHERE email = ? AND user_id <> ? LIMIT 1');
                    $dup->execute([$email, $uid]);
                    if ($dup->fetchColumn()) { $errs[] = 'That email address is already used by another account.'; }
                }
                if ($errs) { flash_set('error', implode(' ', $errs)); go_tab($tab); }

                $sk = update_user($db, $uid, [
                    'full_name' => $name, 'email' => $email, 'bio' => $bio,
                    'location' => $loc, 'website' => $web, 'favourite_cuisine' => $cuisine,
                ], $uCols);
                $_SESSION['username'] = $name;                      // header.php reads this
                [$ft, $fm] = saved_msg('Profile saved.', $sk); flash_set($ft, $fm);
                go_tab($tab);

            // ── Social links ────────────────────────────────────────────────
            case 'update_social':
                $tab = 'profile';
                $f = [];
                foreach (['instagram', 'twitter', 'youtube'] as $k) {
                    $v = trim((string)($_POST[$k] ?? ''));
                    if (mb_strlen($v) > 120) { flash_set('error', 'One of your social links is too long.'); go_tab($tab); }
                    $f[$k] = $v;
                }
                $sk = update_user($db, $uid, $f, $uCols);
                [$ft, $fm] = saved_msg('Social links saved.', $sk); flash_set($ft, $fm);
                go_tab($tab);

            // ── Change password ─────────────────────────────────────────────
            case 'change_password':
                $tab = 'security';
                $cur = (string)($_POST['current_password'] ?? '');
                $new = (string)($_POST['new_password'] ?? '');
                $con = (string)($_POST['confirm_password'] ?? '');
                if (!password_verify($cur, $user['password'])) { flash_set('error', 'Your current password is incorrect.'); go_tab($tab); }
                if (strlen($new) < 8 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) {
                    flash_set('error', 'New password must be at least 8 characters and include a letter and a number.'); go_tab($tab);
                }
                if ($new !== $con) { flash_set('error', 'The new passwords do not match.'); go_tab($tab); }
                if (hash_equals($cur, $new)) { flash_set('error', 'Choose a password different from your current one.'); go_tab($tab); }
                $db->prepare('UPDATE users SET password = ? WHERE user_id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $uid]);
                session_regenerate_id(true);
                flash_set('success', 'Password updated.');
                go_tab($tab);

            // ── Notifications ───────────────────────────────────────────────
            case 'save_notifications':
                $tab = 'notifications';
                foreach (array_keys($defaultPrefs['notif']) as $k) { $prefs['notif'][$k] = isset($_POST['n_' . $k]) ? 1 : 0; }
                update_user($db, $uid, ['preferences' => json_encode($prefs)], $uCols);

                // "Weekly Newsletter" is a real subscription — keep newsletter_subscribers in sync
                try {
                    $s = $db->prepare('SELECT subscriber_id, is_active FROM newsletter_subscribers WHERE email = ?');
                    $s->execute([$user['email']]);
                    $row = $s->fetch(PDO::FETCH_ASSOC);
                    if ($prefs['notif']['newsletter']) {
                        if ($row && !(int)$row['is_active']) {
                            $db->prepare('UPDATE newsletter_subscribers SET is_active = 1, unsubscribed_at = NULL WHERE subscriber_id = ?')->execute([$row['subscriber_id']]);
                        } elseif (!$row) {
                            $db->prepare('INSERT INTO newsletter_subscribers (email, ip_address) VALUES (?, ?)')->execute([$user['email'], $_SERVER['REMOTE_ADDR'] ?? null]);
                        }
                    } elseif ($row && (int)$row['is_active']) {
                        $db->prepare('UPDATE newsletter_subscribers SET is_active = 0, unsubscribed_at = NOW() WHERE subscriber_id = ?')->execute([$row['subscriber_id']]);
                    }
                } catch (Throwable $e) { /* newsletter table not created yet — ignore */ }

                flash_set('success', isset($uCols['preferences']) ? 'Notification preferences saved.' : 'Saved — but run profile-migration.sql so your choices are remembered.');
                go_tab($tab);

            // ── Account settings ────────────────────────────────────────────
            case 'save_settings':
                $tab = 'settings';
                $lang = (string)($_POST['language'] ?? '');
                $tz   = (string)($_POST['timezone'] ?? '');
                $vis  = (string)($_POST['visibility'] ?? '');
                if (in_array($lang, $languages, true))   { $prefs['settings']['language']   = $lang; }
                if (isset($timezones[$tz]))              { $prefs['settings']['timezone']   = $tz; }
                if (isset($visibility[$vis]))            { $prefs['settings']['visibility'] = $vis; }
                $prefs['settings']['show_recipes']   = isset($_POST['show_recipes']) ? 1 : 0;
                $prefs['settings']['allow_comments'] = isset($_POST['allow_comments']) ? 1 : 0;
                update_user($db, $uid, ['preferences' => json_encode($prefs)], $uCols);
                flash_set('success', isset($uCols['preferences']) ? 'Settings saved.' : 'Run profile-migration.sql so your settings are remembered.');
                go_tab($tab);

            // ── Avatar: initials + colour + optional photo ──────────────────
            case 'save_avatar':
                $initials = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', (string)($_POST['initials'] ?? '')), 0, 2));
                $color    = (string)($_POST['avatar_color'] ?? '');
                if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) { $color = '#F4C430'; }
                $fields = ['avatar_initials' => $initials, 'avatar_color' => $color];

                if (!empty($_FILES['avatar']['name'])) {
                    $f = $_FILES['avatar'];
                    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
                    if ($f['error'] !== UPLOAD_ERR_OK)                        { flash_set('error', 'The photo could not be uploaded.'); go_tab('recipes'); }
                    if ($f['size'] > 2 * 1024 * 1024)                          { flash_set('error', 'Photo must be under 2MB.'); go_tab('recipes'); }
                    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) || @getimagesize($f['tmp_name']) === false) {
                        flash_set('error', 'Photo must be a JPG, PNG or WEBP image.'); go_tab('recipes');
                    }
                    if (!$adminRoot) { flash_set('error', 'Upload folder not found.'); go_tab('recipes'); }
                    $dir = $adminRoot . '/uploads/avatars';
                    if (!is_dir($dir)) { @mkdir($dir, 0755, true); }
                    $fname = 'u' . $uid . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
                    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $fname)) { flash_set('error', 'Could not save the photo.'); go_tab('recipes'); }
                    if (!empty($user['avatar_url']) && strpos($user['avatar_url'], 'uploads/avatars/') === 0) {
                        delete_upload($adminRoot, 'uploads/avatars', $user['avatar_url']);
                    }
                    $fields['avatar_url'] = 'uploads/avatars/' . $fname;
                }
                $sk = update_user($db, $uid, $fields, $uCols + ['avatar_url' => 1]);
                [$ft, $fm] = saved_msg('Avatar updated.', $sk); flash_set($ft, $fm);
                go_tab('recipes');

            case 'remove_avatar':
                if (!empty($user['avatar_url']) && strpos($user['avatar_url'], 'uploads/avatars/') === 0) {
                    delete_upload($adminRoot, 'uploads/avatars', $user['avatar_url']);
                }
                $db->prepare('UPDATE users SET avatar_url = NULL WHERE user_id = ?')->execute([$uid]);
                flash_set('success', 'Photo removed.');
                go_tab('recipes');

            // ── Recipes: submit draft for review / delete ───────────────────
            case 'submit_recipe':
                if (isset($rCols['user_id'])) {
                    $s = $db->prepare("UPDATE recipes SET status = 'pending' WHERE recipe_id = ? AND user_id = ? AND status = 'draft'");
                    $s->execute([(int)($_POST['recipe_id'] ?? 0), $uid]);
                    flash_set($s->rowCount() ? 'success' : 'error', $s->rowCount() ? 'Recipe submitted for review.' : 'That recipe could not be submitted.');
                }
                go_tab('recipes');

            case 'delete_recipe':
                if (isset($rCols['user_id'])) {
                    $rid = (int)($_POST['recipe_id'] ?? 0);
                    $s = $db->prepare('SELECT cover_image FROM recipes WHERE recipe_id = ? AND user_id = ?');
                    $s->execute([$rid, $uid]);
                    $rec = $s->fetch(PDO::FETCH_ASSOC);
                    if ($rec) {
                        try {
                            $db->prepare('DELETE FROM recipes WHERE recipe_id = ? AND user_id = ?')->execute([$rid, $uid]);
                            if ($rec['cover_image'] && strpos($rec['cover_image'], '/') === false) { delete_upload($adminRoot, 'uploads', $rec['cover_image']); }
                            flash_set('success', 'Recipe deleted.');
                        } catch (Throwable $e) {
                            flash_set('error', 'This recipe could not be deleted because other content depends on it. Please contact us.');
                        }
                    } else {
                        flash_set('error', 'Recipe not found.');
                    }
                }
                go_tab('recipes');

            // ── Close account (deactivates; an admin can restore it) ────────
            case 'close_account':
                if (!password_verify((string)($_POST['confirm_password'] ?? ''), $user['password'])) {
                    flash_set('error', 'Password incorrect — your account was not closed.'); go_tab('settings');
                }
                $db->prepare('UPDATE users SET is_active = 0 WHERE user_id = ?')->execute([$uid]);
                user_logout_and_go('Your account has been closed. We are sorry to see you go.');

            default:
                go_tab('recipes');
        }
    } catch (Throwable $e) {
        flash_set('error', 'Something went wrong. Please try again.');
        go_tab($tab);
    }
}

// ═══ DATA FOR DISPLAY ═══════════════════════════════════════════════════════
$validTabs = ['recipes', 'profile', 'security', 'notifications', 'settings'];
$tab = in_array($_GET['tab'] ?? '', $validTabs, true) ? $_GET['tab'] : 'recipes';

$name      = $user['full_name'];
$nameParts = preg_split('/\s+/', trim($name), 2);
$firstName = $nameParts[0] ?? '';
$lastName  = $nameParts[1] ?? '';
$roleLabel = ['super_admin' => 'Super Admin', 'admin' => 'Admin', 'author' => 'Contributor'][$user['role']] ?? 'Member';
$memberSince = date('F Y', strtotime($user['created_at']));

// Avatar
$avInitials = trim((string)($user['avatar_initials'] ?? '')) ?: initials($name);
$avColor    = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($user['avatar_color'] ?? '')) ? $user['avatar_color'] : '#F4C430';
$avPhoto    = !empty($user['avatar_url']) ? img_url($user['avatar_url']) : '';
$lum = (hexdec(substr($avColor, 1, 2)) * 299 + hexdec(substr($avColor, 3, 2)) * 587 + hexdec(substr($avColor, 5, 2)) * 114) / 1000;
$avText = $lum > 150 ? '#3d2518' : '#ffffff';
$avStyle = 'background:' . e($avColor) . ';color:' . $avText . ';'
         . ($avPhoto ? "background-image:url('" . e($avPhoto) . "');background-size:cover;background-position:center;" : '');

// This member's recipes
$myRecipes = [];
if (isset($rCols['user_id'])) {
    $myRecipes = db_rows("
        SELECT r.recipe_id, r.title, r.slug, r.cover_image, r.cover_image_alt, r.status, r.created_at, r.updated_at,
               r.view_count, r.like_count, r.comment_count,
               r.prep_time_value, r.prep_time_unit, r.cook_time_value, r.cook_time_unit,
               c.name AS category_name
          FROM recipes r
          LEFT JOIN categories c ON c.category_id = r.category_id
         WHERE r.user_id = :u
      ORDER BY r.updated_at DESC, r.recipe_id DESC
         LIMIT 200", [':u' => $uid]);
}
$cnt = ['all' => count($myRecipes), 'published' => 0, 'pending' => 0, 'draft' => 0];
$views = $likes = $comments = 0;
foreach ($myRecipes as $r) {
    if (isset($cnt[$r['status']])) { $cnt[$r['status']]++; }
    $views += (int)$r['view_count']; $likes += (int)$r['like_count']; $comments += (int)$r['comment_count'];
}
$overview = [
    ['Total Views', number_format($views),    'bi-eye',           '#F4C430'],
    ['Recipe Likes', number_format($likes),   'bi-heart-fill',    '#ef4444'],
    ['Comments',    number_format($comments), 'bi-chat-left',     '#7a5240'],
    ['Published',   number_format($cnt['published']), 'bi-check-circle-fill', '#22c55e'],
];

// Recent activity — derived from the member's latest recipe changes
$activity = [];
foreach (array_slice($myRecipes, 0, 4) as $r) {
    $t = '“' . $r['title'] . '”';
    if ($r['status'] === 'published')   { $activity[] = ["Your recipe $t is live", '#22c55e', $r['updated_at']]; }
    elseif ($r['status'] === 'pending') { $activity[] = ["$t is pending review",   '#f97316', $r['updated_at']]; }
    else                                { $activity[] = ["Draft $t saved",          '#F4C430', $r['updated_at']]; }
}

// Cuisines for the dropdown (from the cuisines table; static fallback)
$cuisineNames = array_column(db_rows('SELECT name FROM cuisines WHERE is_active = 1 ORDER BY name'), 'name')
    ?: ['Nigerian', 'Italian', 'French', 'Asian', 'American'];
$favCuisine = (string)($user['favourite_cuisine'] ?? '');
if ($favCuisine !== '' && !in_array($favCuisine, $cuisineNames, true)) { $cuisineNames[] = $favCuisine; }

$location = (string)($user['location'] ?? '');
$csrf = csrf_token();
$ua = ua_label($_SERVER['HTTP_USER_AGENT'] ?? '');
$colors = ['#F4C430', '#5C3D2E', '#22c55e', '#3b82f6', '#f97316', '#a855f7', '#ec4899', '#ef4444'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="../../Project Assets/favicon-thread.svg" type="image/x-icon">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <!-- <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script> -->
    <link rel="stylesheet" href="./src/output.css">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;600;700&family=Lato:wght@300;400;700&display=swap" rel="stylesheet">
    <title>My Profile — The Saffron Thread</title>
    <style>
        :root {
            --bark: #5C3D2E;
            --bark-dark: #3d2518;
            --bark-mid: #7a5240;
            --gold: #F4C430;
            --gold-dim: rgba(244,196,48,0.12);
            --cream: #F5EDE8;
            --cream-mid: #ecddd5;
            --white: #ffffff;
        }

        body { font-family: 'Lato', sans-serif; background: var(--cream); color: var(--bark); }
        h1, h2, h3, h4 { font-family: 'Playfair Display', serif; }

        /* HERO BANNER */
        .profile-banner {
            height: 220px;
            background: linear-gradient(135deg, var(--bark-dark) 0%, var(--bark-mid) 60%, var(--bark) 100%);
            position: relative;
            overflow: hidden;
        }

        .profile-banner::after {
            content: '';
            position: absolute;
            inset: 0;
            background-image: radial-gradient(circle, rgba(244,196,48,0.06) 1px, transparent 1px);
            background-size: 24px 24px;
        }

        /* AVATAR */
        .avatar-ring {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            border: 4px solid white;
            background: var(--gold);
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Playfair Display', serif;
            font-size: 2rem;
            font-weight: 700;
            color: var(--bark-dark);
            box-shadow: 0 8px 24px rgba(92,61,46,0.2);
            cursor: pointer;
            overflow: hidden;
            transition: opacity 0.2s;
            position: relative;
            flex-shrink: 0;
        }

        .avatar-ring:hover::after {
            content: '📷';
            position: absolute;
            inset: 0;
            background: rgba(0,0,0,0.4);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.4rem;
        }

        /* TABS */
        .tab-bar {
            display: flex;
            gap: 0;
            border-bottom: 2px solid var(--cream-mid);
            overflow-x: auto;
            scrollbar-width: none;
        }
        .tab-bar::-webkit-scrollbar { display: none; }

        .tab-btn {
            padding: 0.85rem 1.5rem;
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--bark-mid);
            border: none;
            background: transparent;
            cursor: pointer;
            border-bottom: 2px solid transparent;
            margin-bottom: -2px;
            transition: all 0.2s;
            white-space: nowrap;
            display: flex;
            align-items: center;
            gap: 0.4rem;
        }

        .tab-btn:hover { color: var(--bark); }
        .tab-btn.active { color: var(--bark); border-bottom-color: var(--gold); }

        .tab-panel { display: none; animation: fadeIn 0.3s ease both; }
        .tab-panel.active { display: block; }
        @keyframes fadeIn { from { opacity:0; transform:translateY(6px); } to { opacity:1; transform:translateY(0); } }

        /* CARDS */
        .card {
            background: white;
            border-radius: 16px;
            border: 1px solid var(--cream-mid);
            box-shadow: 0 2px 16px rgba(92,61,46,0.07);
            overflow: hidden;
            margin-bottom: 1.25rem;
        }

        .card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 1.1rem 1.4rem;
            border-bottom: 1px solid var(--cream-mid);
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        .card-title {
            font-family: 'Playfair Display', serif;
            font-size: 1rem;
            font-weight: 700;
            color: var(--bark-dark);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .card-title i { color: var(--gold); }
        .card-body { padding: 1.4rem; }

        /* FORM */
        .fg { margin-bottom: 1.1rem; }
        .fg:last-child { margin-bottom: 0; }
        .fg label { display: block; font-size: 0.8rem; font-weight: 700; color: var(--bark-dark); margin-bottom: 0.4rem; text-transform: uppercase; letter-spacing: 0.04em; }

        .fg input,
        .fg textarea,
        .fg select {
            width: 100%;
            padding: 0.7rem 1rem;
            border: 1.5px solid var(--cream-mid);
            border-radius: 10px;
            font-family: 'Lato', sans-serif;
            font-size: 0.9rem;
            color: var(--bark-dark);
            background: var(--cream);
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s;
            appearance: none;
        }

        .fg input:focus,
        .fg textarea:focus,
        .fg select:focus {
            border-color: var(--gold);
            box-shadow: 0 0 0 3px rgba(244,196,48,0.15);
            background: white;
        }

        .fg input::placeholder, .fg textarea::placeholder { color: var(--bark-mid); opacity: 0.5; }
        .fg textarea { resize: vertical; min-height: 90px; line-height: 1.6; }

        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
        .hint { font-size: 0.72rem; color: var(--bark-mid); opacity: 0.7; margin-top: 0.3rem; }

        /* TOGGLE */
        .toggle-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 0.85rem 0;
            border-bottom: 1px solid var(--cream-mid);
            gap: 1rem;
        }
        .toggle-row:last-child { border-bottom: none; padding-bottom: 0; }
        .toggle-row:first-child { padding-top: 0; }
        .toggle-label { font-size: 0.875rem; font-weight: 700; color: var(--bark-dark); }
        .toggle-sub   { font-size: 0.72rem; color: var(--bark-mid); margin-top: 2px; }

        .switch { position: relative; width: 40px; height: 22px; flex-shrink: 0; }
        .switch input { opacity: 0; width: 0; height: 0; }
        .slider { position: absolute; cursor: pointer; inset: 0; border-radius: 34px; background: var(--cream-mid); transition: 0.3s; }
        .slider::before { content: ''; position: absolute; width: 16px; height: 16px; left: 3px; bottom: 3px; border-radius: 50%; background: white; transition: 0.3s; box-shadow: 0 1px 4px rgba(0,0,0,0.15); }
        .switch input:checked + .slider { background: var(--gold); }
        .switch input:checked + .slider::before { transform: translateX(18px); }

        /* BUTTONS */
        .btn { display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.6rem 1.2rem; border-radius: 30px; font-size: 0.85rem; font-weight: 700; cursor: pointer; border: none; transition: all 0.2s; white-space: nowrap; font-family: 'Lato', sans-serif; text-decoration: none; }
        .btn-gold    { background: var(--gold); color: var(--bark-dark); }
        .btn-gold:hover { background: #e0b22a; transform: translateY(-1px); box-shadow: 0 4px 16px rgba(244,196,48,0.35); }
        .btn-bark    { background: var(--bark); color: white; }
        .btn-bark:hover { background: var(--bark-mid); transform: translateY(-1px); }
        .btn-outline { background: transparent; color: var(--bark); border: 2px solid var(--cream-mid); }
        .btn-outline:hover { border-color: var(--bark); background: var(--cream); }
        .btn-danger  { background: rgba(239,68,68,0.1); color: #dc2626; border: 1.5px solid rgba(239,68,68,0.2); }
        .btn-danger:hover { background: #ef4444; color: white; }
        .btn-sm { padding: 0.35rem 0.85rem; font-size: 0.78rem; }

        /* RECIPE MINI CARD */
        .recipe-mini {
            display: flex;
            gap: 0.85rem;
            padding: 0.85rem;
            border-radius: 12px;
            border: 1px solid var(--cream-mid);
            background: var(--cream);
            transition: all 0.2s;
            text-decoration: none;
        }
        .recipe-mini:hover { transform: translateY(-2px); box-shadow: 0 4px 16px rgba(92,61,46,0.1); border-color: var(--gold); }
        .recipe-mini-img { width: 64px; height: 64px; border-radius: 10px; object-fit: cover; flex-shrink: 0; background: var(--cream-mid); }
        .recipe-mini-tag  { font-size: 0.65rem; font-weight: 700; color: var(--gold); text-transform: uppercase; letter-spacing: 0.08em; }
        .recipe-mini-title { font-family: 'Playfair Display', serif; font-size: 0.9rem; font-weight: 700; color: var(--bark-dark); margin: 2px 0; line-height: 1.3; }
        .recipe-mini-meta  { font-size: 0.75rem; color: var(--bark-mid); }

        /* STATUS BADGES */
        .badge { display: inline-block; padding: 3px 10px; border-radius: 20px; font-size: 0.68rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.06em; }
        .badge-approved { background: rgba(34,197,94,0.1);  color: #16a34a; }
        .badge-pending  { background: rgba(249,115,22,0.1); color: #ea580c; }
        .badge-draft    { background: var(--cream-mid);      color: var(--bark-mid); }

        /* STAT PILLS */
        .stat-pill { text-align: center; padding: 1rem; }
        .stat-pill .val { font-family: 'Playfair Display', serif; font-size: 1.6rem; font-weight: 700; color: var(--bark-dark); line-height: 1; }
        .stat-pill .lbl { font-size: 0.72rem; color: var(--bark-mid); margin-top: 3px; }

        /* PASSWORD STRENGTH */
        .pw-track { height: 4px; background: var(--cream-mid); border-radius: 4px; overflow: hidden; margin-top: 0.5rem; }
        .pw-fill  { height: 100%; border-radius: 4px; transition: width 0.3s ease, background 0.3s ease; width: 0; }
        .pw-hint  { font-size: 0.7rem; color: var(--bark-mid); margin-top: 3px; }

        /* ACTIVITY */
        .activity-dot { width: 8px; height: 8px; border-radius: 50%; flex-shrink: 0; margin-top: 5px; }

        /* SECTION LABEL */
        .section-label { display: inline-block; font-size: 0.68rem; font-weight: 700; letter-spacing: 0.15em; text-transform: uppercase; color: var(--gold); border-bottom: 2px solid var(--gold); padding-bottom: 2px; margin-bottom: 0.5rem; }

        .hidden-file { display: none; }
        .notice { background: #fff7ed; border: 1px solid #fed7aa; color: #9a3412; border-radius: 12px; padding: .85rem 1.1rem; font-size: .82rem; margin-bottom: 1.25rem; line-height: 1.5; }
        .notice code { background: rgba(0,0,0,.06); padding: 1px 5px; border-radius: 4px; }
        .empty-box { text-align: center; padding: 2.5rem 1rem; color: var(--bark-mid); background: white; border: 1px dashed var(--cream-mid); border-radius: 16px; }
        .empty-box i { font-size: 2rem; color: var(--gold); display: block; margin-bottom: .5rem; }
        .inline-form { display: inline; margin: 0; }
        .av-col.sel { border-color: var(--bark-dark) !important; transform: scale(1.15); }
        /* RESPONSIVE */
        @media (max-width: 768px) {
            .form-row { grid-template-columns: 1fr; }
            .profile-grid { grid-template-columns: 1fr !important; }
        }
    </style>
</head>
<body>

    <?php include 'header.php'; ?>

    <main>

        <!-- PROFILE BANNER -->
        <div class="profile-banner"></div>

        <!-- PROFILE INFO ROW -->
        <div class="bg-white border-b border-[#ecddd5]">
            <div class="max-w-5xl mx-auto px-6 pb-0">
                <div class="flex items-end gap-5 -mt-12 pb-4 flex-wrap">

                    <!-- Avatar -->
                    <div class="avatar-ring" id="avatarEl" style="<?= $avStyle ?>" onclick="document.getElementById('avatarInput').click()"><?= $avPhoto ? '' : e($avInitials) ?></div>

                    <!-- Name & Info -->
                    <div class="flex-1 min-w-0 pt-14">
                        <div class="flex items-center gap-3 flex-wrap">
                            <h1 class="text-2xl font-bold text-[#3d2518]" id="profileName"><?= e($name) ?></h1>
                            <span class="badge badge-approved"><?= e($roleLabel) ?></span>
                        </div>
                        <p class="text-sm text-[#7a5240] mt-1">Member since <?= e($memberSince) ?><?= $location !== '' ? ' · ' . e($location) : '' ?></p>
                        <?php if (trim((string)$user['bio']) !== ''): ?>
                            <p class="text-sm text-[#5C3D2E]/70 mt-1 max-w-md"><?= e(mb_strimwidth($user['bio'], 0, 140, '…')) ?></p>
                        <?php endif; ?>
                    </div>

                    <!-- Quick actions -->
                    <div class="flex gap-2 pb-4 flex-wrap">
                        <a href="submit-recipe.php" class="btn btn-gold btn-sm"><i class="bi bi-plus-lg"></i> New Recipe</a>
                        <button type="button" class="btn btn-outline btn-sm" onclick="switchTab('settings')"><i class="bi bi-gear"></i> Settings</button>
                    </div>
                </div>

                <!-- Stats strip -->
                <div class="grid grid-cols-4 divide-x divide-[#ecddd5] border-t border-[#ecddd5]">
                    <div class="stat-pill"><div class="val"><?= $cnt['all'] ?></div><div class="lbl">Recipes</div></div>
                    <div class="stat-pill"><div class="val"><?= $cnt['published'] ?></div><div class="lbl">Published</div></div>
                    <div class="stat-pill"><div class="val"><?= $cnt['pending'] ?></div><div class="lbl">Pending</div></div>
                    <div class="stat-pill"><div class="val"><?= $cnt['draft'] ?></div><div class="lbl">Drafts</div></div>
                </div>
            </div>
        </div>

        <!-- TABS -->
        <div class="bg-white border-b border-[#ecddd5] sticky z-40" style="top:68px">
            <div class="max-w-5xl mx-auto px-6">
                <div class="tab-bar">
                    <?php
                      $tabs = ['recipes' => ['bi-journal-richtext', 'My Recipes'], 'profile' => ['bi-person', 'Profile'], 'security' => ['bi-shield-lock', 'Security'],
                               'notifications' => ['bi-bell', 'Notifications'], 'settings' => ['bi-gear', 'Settings']];
                      foreach ($tabs as $key => [$icon, $label]): ?>
                        <button type="button" class="tab-btn<?= $tab === $key ? ' active' : '' ?>" data-tab="<?= $key ?>" onclick="switchTab('<?= $key ?>', this)"><i class="bi <?= $icon ?>"></i> <?= $label ?></button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- CONTENT -->
        <div class="max-w-5xl mx-auto px-6 py-8">

            <?php if ($missing): ?>
                <div class="notice">
                    <strong><i class="bi bi-exclamation-triangle"></i> One-time database update needed.</strong>
                    Run <code>profile-migration.sql</code> in phpMyAdmin to enable saving of: <?= e(implode(', ', $missing)) ?>.
                    Until then, only your name, email and bio will save<?= isset($rCols['user_id']) ? '' : ', and “My Recipes” will stay empty' ?>.
                </div>
            <?php endif; ?>

            <div class="grid gap-6 profile-grid" style="grid-template-columns: 1fr 300px;">

                <!-- LEFT -->
                <div>

                    <!-- ── TAB: RECIPES ── -->
                    <div class="tab-panel<?= $tab === 'recipes' ? ' active' : '' ?>" id="tab-recipes">

                        <!-- Filter bar -->
                        <div class="flex items-center gap-3 mb-5 flex-wrap">
                            <div class="flex gap-2 flex-wrap">
                                <button type="button" class="btn btn-gold btn-sm filter-btn active-filter" data-filter="all" onclick="filterRecipes(this,'all')">All (<?= $cnt['all'] ?>)</button>
                                <button type="button" class="btn btn-outline btn-sm filter-btn" data-filter="published" onclick="filterRecipes(this,'published')">Published (<?= $cnt['published'] ?>)</button>
                                <button type="button" class="btn btn-outline btn-sm filter-btn" data-filter="pending" onclick="filterRecipes(this,'pending')">Pending (<?= $cnt['pending'] ?>)</button>
                                <button type="button" class="btn btn-outline btn-sm filter-btn" data-filter="draft" onclick="filterRecipes(this,'draft')">Drafts (<?= $cnt['draft'] ?>)</button>
                            </div>
                            <a href="submit-recipe.php" class="btn btn-bark btn-sm ml-auto"><i class="bi bi-plus-lg"></i> Add Recipe</a>
                        </div>

                        <!-- Recipe list -->
                        <div class="flex flex-col gap-3" id="recipeList">
                            <?php foreach ($myRecipes as $r):
                                $badge = $r['status'] === 'published' ? 'badge-approved' : ($r['status'] === 'pending' ? 'badge-pending' : 'badge-draft');
                                $time  = fmt_total_time($r['prep_time_value'], $r['prep_time_unit'], $r['cook_time_value'], $r['cook_time_unit']);
                            ?>
                            <div class="recipe-mini-card" data-status="<?= e($r['status']) ?>">
                                <a href="recipe.php?slug=<?= urlencode($r['slug']) ?>" class="recipe-mini">
                                    <?php if ($r['cover_image']): ?>
                                        <img src="<?= e(img_url($r['cover_image'])) ?>" alt="<?= e($r['cover_image_alt'] ?: $r['title']) ?>" class="recipe-mini-img">
                                    <?php else: ?>
                                        <div class="recipe-mini-img flex items-center justify-center text-[#b09a8e] text-xl"><i class="bi bi-image"></i></div>
                                    <?php endif; ?>
                                    <div class="flex-1 min-w-0">
                                        <div class="flex items-start justify-between gap-2">
                                            <div>
                                                <div class="recipe-mini-tag"><?= e($r['category_name'] ?? 'Uncategorised') ?></div>
                                                <div class="recipe-mini-title"><?= e($r['title']) ?></div>
                                                <div class="recipe-mini-meta flex items-center gap-3 mt-1">
                                                    <span><i class="bi bi-stopwatch"></i> <?= e($time) ?></span>
                                                    <span><i class="bi bi-calendar3"></i> <?= e(date('M j', strtotime($r['created_at']))) ?></span>
                                                    <?php if ($r['status'] === 'published'): ?><span><i class="bi bi-eye"></i> <?= (int)$r['view_count'] ?></span><?php endif; ?>
                                                </div>
                                            </div>
                                            <div class="flex items-center gap-2 flex-shrink-0">
                                                <span class="badge <?= $badge ?>"><?= e(ucfirst($r['status'])) ?></span>
                                            </div>
                                        </div>
                                    </div>
                                </a>
                                <div class="flex items-center gap-2 px-3 pb-2 pt-1">
                                    <a href="submit-recipe.php?edit=<?= (int)$r['recipe_id'] ?>" class="btn btn-outline btn-sm"><i class="bi bi-pencil"></i> Edit</a>
                                    <?php if ($r['status'] === 'draft'): ?>
                                    <form method="POST" class="inline-form">
                                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                                        <input type="hidden" name="action" value="submit_recipe">
                                        <input type="hidden" name="recipe_id" value="<?= (int)$r['recipe_id'] ?>">
                                        <button type="submit" class="btn btn-gold btn-sm"><i class="bi bi-send"></i> Submit</button>
                                    </form>
                                    <?php endif; ?>
                                    <form method="POST" class="inline-form ml-auto" onsubmit="return confirm('Delete “<?= e(addslashes($r['title'])) ?>”? This cannot be undone.')">
                                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                                        <input type="hidden" name="action" value="delete_recipe">
                                        <input type="hidden" name="recipe_id" value="<?= (int)$r['recipe_id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm" aria-label="Delete recipe"><i class="bi bi-trash3"></i></button>
                                    </form>
                                </div>
                            </div>
                            <?php endforeach; ?>

                            <?php if (!$myRecipes): ?>
                                <div class="empty-box">
                                    <i class="bi bi-journal-plus"></i>
                                    <p style="font-weight:700;color:var(--bark-dark);margin-bottom:.25rem">No recipes yet</p>
                                    <p style="font-size:.85rem;margin-bottom:1rem">Share your first dish with the community.</p>
                                    <a href="submit-recipe.php" class="btn btn-gold btn-sm"><i class="bi bi-plus-lg"></i> Submit a recipe</a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- ── TAB: PROFILE ── -->
                    <div class="tab-panel<?= $tab === 'profile' ? ' active' : '' ?>" id="tab-profile">
                        <form method="POST" action="profile.php" class="card">
                            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                            <input type="hidden" name="action" value="update_profile">
                            <div class="card-header">
                                <div class="card-title"><i class="bi bi-person"></i> Personal Information</div>
                            </div>
                            <div class="card-body">
                                <div class="form-row">
                                    <div class="fg">
                                        <label for="firstName">First Name</label>
                                        <input type="text" name="first_name" value="<?= e($firstName) ?>" id="firstName" oninput="updateName()">
                                    </div>
                                    <div class="fg">
                                        <label for="lastName">Last Name</label>
                                        <input type="text" name="last_name" value="<?= e($lastName) ?>" id="lastName" oninput="updateName()">
                                    </div>
                                </div>
                                <div class="fg">
                                    <label for="displayName">Display Name</label>
                                    <input type="text" name="display_name" id="displayName" value="<?= e($name) ?>" required maxlength="100">
                                    <div class="hint">This is how your name appears on recipes and comments.</div>
                                </div>
                                <div class="fg">
                                    <label for="email">Email Address</label>
                                    <input type="email" name="email" id="email" value="<?= e($user['email']) ?>" required>
                                </div>
                                <div class="form-row">
                                    <div class="fg">
                                        <label for="location">Location</label>
                                        <input type="text" name="location" id="location" value="<?= e($location) ?>" maxlength="100" placeholder="City, Country">
                                    </div>
                                    <div class="fg">
                                        <label for="website">Website</label>
                                        <input type="text" name="website" id="website" value="<?= e($user['website'] ?? '') ?>" placeholder="https://yoursite.com">
                                    </div>
                                </div>
                                <div class="fg">
                                    <label for="bio">Bio</label>
                                    <textarea name="bio" id="bio" maxlength="500" placeholder="Tell the community about your cooking…"><?= e($user['bio']) ?></textarea>
                                    <div class="hint">Up to 500 characters.</div>
                                </div>
                                <div class="fg">
                                    <label for="cuisine">Favourite Cuisine</label>
                                    <select name="favourite_cuisine" id="cuisine">
                                        <option value="">— Not set —</option>
                                        <?php foreach ($cuisineNames as $cn): ?>
                                            <option value="<?= e($cn) ?>" <?= $favCuisine === $cn ? 'selected' : '' ?>><?= e($cn) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="flex gap-3 mt-2">
                                    <button type="submit" class="btn btn-gold"><i class="bi bi-check-lg"></i> Save Changes</button>
                                    <a href="profile.php?tab=profile" class="btn btn-outline">Cancel</a>
                                </div>
                            </div>
                        </form>

                        <form method="POST" action="profile.php" class="card">
                            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                            <input type="hidden" name="action" value="update_social">
                            <div class="card-header"><div class="card-title"><i class="bi bi-share"></i> Social Links</div></div>
                            <div class="card-body">
                                <div class="form-row">
                                    <div class="fg">
                                        <label for="instagram">Instagram</label>
                                        <input type="text" name="instagram" id="instagram" value="<?= e($user['instagram'] ?? '') ?>" placeholder="@username" maxlength="120">
                                    </div>
                                    <div class="fg">
                                        <label for="twitter">Twitter / X</label>
                                        <input type="text" name="twitter" id="twitter" value="<?= e($user['twitter'] ?? '') ?>" placeholder="@username" maxlength="120">
                                    </div>
                                </div>
                                <div class="fg">
                                    <label for="youtube">YouTube</label>
                                    <input type="text" name="youtube" id="youtube" value="<?= e($user['youtube'] ?? '') ?>" placeholder="youtube.com/@channel" maxlength="120">
                                </div>
                                <button type="submit" class="btn btn-gold btn-sm"><i class="bi bi-check-lg"></i> Save</button>
                            </div>
                        </form>
                    </div>

                    <!-- ── TAB: SECURITY ── -->
                    <div class="tab-panel<?= $tab === 'security' ? ' active' : '' ?>" id="tab-security">
                        <form method="POST" action="profile.php" class="card" autocomplete="off">
                            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                            <input type="hidden" name="action" value="change_password">
                            <div class="card-header"><div class="card-title"><i class="bi bi-key"></i> Change Password</div></div>
                            <div class="card-body">
                                <div class="fg">
                                    <label for="curPw">Current Password</label>
                                    <input type="password" name="current_password" id="curPw" required placeholder="Enter current password" autocomplete="current-password">
                                </div>
                                <div class="fg">
                                    <label for="newPw">New Password</label>
                                    <input type="password" name="new_password" id="newPw" required minlength="8" placeholder="Min. 8 characters" oninput="checkPwStrength(this)" autocomplete="new-password">
                                    <div class="pw-track"><div class="pw-fill" id="pwFill"></div></div>
                                    <div class="pw-hint" id="pwHint">Enter a password</div>
                                </div>
                                <div class="fg">
                                    <label for="confPw">Confirm New Password</label>
                                    <input type="password" name="confirm_password" id="confPw" required minlength="8" placeholder="Repeat new password" autocomplete="new-password">
                                </div>
                                <button type="submit" class="btn btn-bark"><i class="bi bi-check-lg"></i> Update Password</button>
                            </div>
                        </form>

                        <div class="card">
                            <div class="card-header">
                                <div class="card-title"><i class="bi bi-laptop"></i> This Device</div>
                                <a href="logout.php" class="btn btn-danger btn-sm"><i class="bi bi-box-arrow-right"></i> Log out</a>
                            </div>
                            <div class="card-body" style="padding:0.5rem 1.4rem;">
                                <div class="toggle-row">
                                    <div>
                                        <div class="toggle-label flex items-center gap-2">💻 <?= e($ua) ?> <span class="badge badge-approved" style="font-size:0.6rem;">Current</span></div>
                                        <div class="toggle-sub"><?= e($_SERVER['REMOTE_ADDR'] ?? '') ?> · Signed in</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ── TAB: NOTIFICATIONS ── -->
                    <div class="tab-panel<?= $tab === 'notifications' ? ' active' : '' ?>" id="tab-notifications">
                        <form method="POST" action="profile.php" class="card">
                            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                            <input type="hidden" name="action" value="save_notifications">
                            <div class="card-header"><div class="card-title"><i class="bi bi-bell"></i> Email Notifications</div></div>
                            <div class="card-body">
                                <?php
                                  $notifRows = [
                                    'approved'   => ['Recipe Approved',      'When your recipe gets approved and published'],
                                    'rejected'   => ['Recipe Rejected',      'When a recipe is rejected with feedback'],
                                    'comments'   => ['Comments on Recipes',  'When someone comments on your recipe'],
                                    'newsletter' => ['Weekly Newsletter',    'New recipes and cooking tips every week'],
                                    'follower'   => ['New Follower',         'When someone follows your profile'],
                                  ];
                                  foreach ($notifRows as $key => [$label, $sub]): ?>
                                    <div class="toggle-row">
                                        <div class="flex-1"><div class="toggle-label"><?= e($label) ?></div><div class="toggle-sub"><?= e($sub) ?></div></div>
                                        <label class="switch"><input type="checkbox" name="n_<?= $key ?>" <?= !empty($prefs['notif'][$key]) ? 'checked' : '' ?>><span class="slider"></span></label>
                                    </div>
                                <?php endforeach; ?>
                                <button type="submit" class="btn btn-gold mt-4"><i class="bi bi-check-lg"></i> Save Preferences</button>
                            </div>
                        </form>
                    </div>

                    <!-- ── TAB: SETTINGS ── -->
                    <div class="tab-panel<?= $tab === 'settings' ? ' active' : '' ?>" id="tab-settings">
                        <form method="POST" action="profile.php" class="card">
                            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                            <input type="hidden" name="action" value="save_settings">
                            <div class="card-header"><div class="card-title"><i class="bi bi-person-gear"></i> Account Settings</div></div>
                            <div class="card-body">
                                <div class="fg">
                                    <label for="language">Language</label>
                                    <select name="language" id="language">
                                        <?php foreach ($languages as $l): ?><option value="<?= e($l) ?>" <?= $prefs['settings']['language'] === $l ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="fg">
                                    <label for="timezone">Timezone</label>
                                    <select name="timezone" id="timezone">
                                        <?php foreach ($timezones as $v => $l): ?><option value="<?= e($v) ?>" <?= $prefs['settings']['timezone'] === $v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="fg">
                                    <label for="visibility">Profile Visibility</label>
                                    <select name="visibility" id="visibility">
                                        <?php foreach ($visibility as $v => $l): ?><option value="<?= e($v) ?>" <?= $prefs['settings']['visibility'] === $v ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="toggle-row" style="padding-top:0"><div class="flex-1"><div class="toggle-label">Show recipes on profile</div><div class="toggle-sub">Display your published recipes publicly</div></div><label class="switch"><input type="checkbox" name="show_recipes" <?= !empty($prefs['settings']['show_recipes']) ? 'checked' : '' ?>><span class="slider"></span></label></div>
                                <div class="toggle-row"><div class="flex-1"><div class="toggle-label">Allow comments on my recipes</div><div class="toggle-sub">Let users leave comments</div></div><label class="switch"><input type="checkbox" name="allow_comments" <?= !empty($prefs['settings']['allow_comments']) ? 'checked' : '' ?>><span class="slider"></span></label></div>
                                <button type="submit" class="btn btn-gold mt-2"><i class="bi bi-check-lg"></i> Save Settings</button>
                            </div>
                        </form>

                        <div class="card" style="border-color:rgba(239,68,68,0.3);">
                            <div class="card-header" style="background:rgba(239,68,68,0.05);">
                                <div class="card-title" style="color:#dc2626;"><i class="bi bi-exclamation-triangle" style="color:#dc2626;"></i> Danger Zone</div>
                            </div>
                            <div class="card-body">
                                <div class="flex items-start justify-between gap-3 mb-4">
                                    <div><div style="font-weight:700;font-size:.875rem;color:var(--bark-dark);">Delete My Recipes</div><div style="font-size:.75rem;color:var(--bark-mid);margin-top:2px;">Use the bin icon on each recipe in “My Recipes”, or ask us to remove them all.</div></div>
                                    <a href="contacts.php" class="btn btn-danger btn-sm">Contact us</a>
                                </div>
                                <form method="POST" action="profile.php" onsubmit="return confirm('Close your account? You will be logged out and your account deactivated.')">
                                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                                    <input type="hidden" name="action" value="close_account">
                                    <div style="font-weight:700;font-size:.875rem;color:var(--bark-dark);">Close My Account</div>
                                    <div style="font-size:.75rem;color:var(--bark-mid);margin:2px 0 .75rem;">Deactivates your account and logs you out. Enter your password to confirm.</div>
                                    <div class="flex gap-2 flex-wrap">
                                        <div class="fg" style="flex:1;min-width:180px;margin:0"><input type="password" name="confirm_password" required placeholder="Your password" autocomplete="current-password"></div>
                                        <button type="submit" class="btn btn-danger btn-sm">Close Account</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                </div>

                <!-- RIGHT SIDEBAR -->
                <div>

                    <!-- Quick stats -->
                    <div class="card">
                        <div class="card-header"><div class="card-title"><i class="bi bi-bar-chart-line"></i> Overview</div></div>
                        <div class="card-body" style="padding:0.75rem 1.2rem;">
                            <?php foreach ($overview as [$label, $val, $icon, $color]): ?>
                            <div class="flex items-center justify-between py-2.5 border-b border-[#ecddd5] last:border-0">
                                <div class="flex items-center gap-2 text-sm text-[#7a5240]">
                                    <i class="bi <?= $icon ?>" style="color:<?= $color ?>;font-size:0.9rem;"></i>
                                    <?= e($label) ?>
                                </div>
                                <span style="font-family:'Playfair Display',serif;font-weight:700;color:var(--bark-dark);font-size:0.95rem;"><?= e($val) ?></span>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Avatar + colour -->
                    <form method="POST" action="profile.php" enctype="multipart/form-data" class="card" id="avatarForm">
                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                        <input type="hidden" name="action" value="save_avatar">
                        <input type="hidden" name="avatar_color" id="avatarColorInput" value="<?= e($avColor) ?>">
                        <input type="file" name="avatar" id="avatarInput" accept="image/jpeg,image/png,image/webp" class="hidden-file" onchange="previewAvatar(event)">
                        <div class="card-header"><div class="card-title"><i class="bi bi-palette"></i> Avatar</div></div>
                        <div class="card-body" style="text-align:center;">
                            <div class="avatar-ring mx-auto mb-3" id="avatarPreview" style="<?= $avStyle ?>" onclick="document.getElementById('avatarInput').click()"><?= $avPhoto ? '' : e($avInitials) ?></div>
                            <p style="font-size:.75rem;color:var(--bark-mid);margin-bottom:.75rem;">Click to change photo (JPG, PNG or WEBP, max 2MB)</p>
                            <div class="fg" style="text-align:left;">
                                <label for="initials">Initials</label>
                                <input type="text" name="initials" id="initials" value="<?= e($avInitials) ?>" maxlength="2" oninput="updateInitials(this)" style="text-align:center;font-weight:700;text-transform:uppercase;letter-spacing:.1em;">
                            </div>
                            <div class="flex flex-wrap gap-2 mt-2 justify-center">
                                <?php foreach ($colors as $c): ?>
                                <div onclick="setAvatarColor('<?= $c ?>')"
                                     style="width:24px;height:24px;border-radius:50%;background:<?= $c ?>;cursor:pointer;border:2px solid transparent;transition:all .15s;"
                                     class="av-col<?= strcasecmp($c, $avColor) === 0 ? ' sel' : '' ?>" data-color="<?= $c ?>"></div>
                                <?php endforeach; ?>
                            </div>
                            <div class="flex gap-2 justify-center mt-4 flex-wrap">
                                <button type="submit" class="btn btn-gold btn-sm"><i class="bi bi-check-lg"></i> Save Avatar</button>
                                <?php if ($avPhoto): ?>
                                    <button type="submit" form="removeAvatarForm" class="btn btn-outline btn-sm"><i class="bi bi-trash3"></i> Remove photo</button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </form>
                    <form method="POST" action="profile.php" id="removeAvatarForm" class="hidden-file">
                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                        <input type="hidden" name="action" value="remove_avatar">
                    </form>

                    <!-- Recent activity -->
                    <div class="card">
                        <div class="card-header"><div class="card-title"><i class="bi bi-clock-history"></i> Recent Activity</div></div>
                        <div class="card-body" style="padding:0.5rem 1.2rem;">
                            <?php foreach ($activity as [$text, $dot, $when]): ?>
                            <div class="flex items-start gap-2.5 py-2.5 border-b border-[#ecddd5] last:border-0">
                                <div class="activity-dot mt-1.5" style="background:<?= $dot ?>"></div>
                                <div>
                                    <p style="font-size:.8rem;color:var(--bark-dark);"><?= e($text) ?></p>
                                    <p style="font-size:.7rem;color:var(--bark-mid);"><?= e(time_ago($when)) ?></p>
                                </div>
                            </div>
                            <?php endforeach; ?>
                            <?php if (!$activity): ?>
                                <p style="font-size:.8rem;color:var(--bark-mid);padding:.75rem 0;">Nothing yet — your recipe activity will show up here.</p>
                            <?php endif; ?>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </main>

    <!-- FOOTER (minimal) -->
    <footer class="bg-[#3d2518] text-[#F5EDE8]/40 text-xs text-center py-6 mt-4">
        &copy; <?= date('Y') ?> The Saffron Thread &middot; <a href="contacts.php" class="hover:text-[#F4C430] transition-colors">Contact</a>
    </footer>

    <script>
        // ── TABS ──
        const tabBtns   = document.querySelectorAll('.tab-btn');
        const tabPanels = document.querySelectorAll('.tab-panel');

        function switchTab(name, btn) {
            tabBtns.forEach(b => b.classList.remove('active'));
            tabPanels.forEach(p => p.classList.remove('active'));
            document.getElementById('tab-' + name).classList.add('active');
            (btn || document.querySelector('.tab-btn[data-tab="' + name + '"]')).classList.add('active');
            history.replaceState(null, '', '?tab=' + name);
        }

        // ── FILTER RECIPES ──
        function filterRecipes(btn, status) {
            document.querySelectorAll('.filter-btn').forEach(b => b.classList.replace('btn-gold','btn-outline'));
            btn.classList.replace('btn-outline','btn-gold');
            document.querySelectorAll('.recipe-mini-card').forEach(card => {
                card.style.display = (status === 'all' || card.dataset.status === status) ? '' : 'none';
            });
        }

        // ── AVATAR (live preview; saved with the "Save Avatar" button) ──
        function previewAvatar(e) {
            const file = e.target.files[0];
            if (!file) return;
            if (file.size > 2 * 1024 * 1024) { showToast('Photo must be under 2MB.', 'danger'); e.target.value = ''; return; }
            const reader = new FileReader();
            reader.onload = ev => {
                ['avatarEl','avatarPreview'].forEach(id => {
                    const el = document.getElementById(id);
                    el.style.backgroundImage = `url(${ev.target.result})`;
                    el.style.backgroundSize = 'cover';
                    el.style.backgroundPosition = 'center';
                    el.textContent = '';
                });
                showToast('Photo selected — click Save Avatar to keep it.', 'info');
            };
            reader.readAsDataURL(file);
        }

        function setAvatarColor(color) {
            const lum = (parseInt(color.substr(1,2),16)*299 + parseInt(color.substr(3,2),16)*587 + parseInt(color.substr(5,2),16)*114) / 1000;
            ['avatarEl','avatarPreview'].forEach(id => {
                const el = document.getElementById(id);
                el.style.backgroundColor = color;
                el.style.color = lum > 150 ? '#3d2518' : '#ffffff';
            });
            document.getElementById('avatarColorInput').value = color;
            document.querySelectorAll('.av-col').forEach(d => d.classList.toggle('sel', d.dataset.color === color));
        }

        function updateInitials(inp) {
            const v = inp.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0,2);
            inp.value = v;
            ['avatarEl','avatarPreview'].forEach(id => {
                const el = document.getElementById(id);
                if (!el.style.backgroundImage || el.style.backgroundImage === 'none') el.textContent = v || '?';
            });
        }

        // ── NAME ──
        function updateName() {
            const fn = document.getElementById('firstName').value;
            const ln = document.getElementById('lastName').value;
            const full = `${fn} ${ln}`.trim();
            document.getElementById('profileName').textContent = full;
            document.getElementById('displayName').value = full;
        }

        // ── PASSWORD STRENGTH ──
        function checkPwStrength(inp) {
            const v = inp.value;
            let score = 0;
            if (v.length >= 8)         score++;
            if (/[A-Z]/.test(v))       score++;
            if (/[0-9]/.test(v))       score++;
            if (/[^A-Za-z0-9]/.test(v)) score++;
            const states = [
                {w:'0%',   bg:'var(--cream-mid)', txt:'Enter a password'},
                {w:'25%',  bg:'#ef4444', txt:'Weak'},
                {w:'50%',  bg:'#f97316', txt:'Fair'},
                {w:'75%',  bg:'#3b82f6', txt:'Good'},
                {w:'100%', bg:'#22c55e', txt:'Strong ✓'},
            ];
            const s = v ? states[Math.min(score,4)] : states[0];
            document.getElementById('pwFill').style.width = s.w;
            document.getElementById('pwFill').style.background = s.bg;
            document.getElementById('pwHint').textContent = s.txt;
        }

        // ── TOAST (client-side hints only; save results come back as the banner under the header) ──
        function showToast(msg, type = 'success') {
            const colors = { success:{bg:'#3d2518',col:'#F4C430'}, danger:{bg:'#ef4444',col:'white'}, info:{bg:'#5C3D2E',col:'#F4C430'} };
            const {bg, col} = colors[type] || colors.success;
            const t = document.createElement('div');
            t.style.cssText = `position:fixed;bottom:1.5rem;right:1.5rem;z-index:9999;background:${bg};color:${col};padding:.75rem 1.25rem;border-radius:12px;font-family:'Lato',sans-serif;font-size:.875rem;font-weight:700;box-shadow:0 6px 28px rgba(92,61,46,.25);animation:_ti .3s ease both;`;
            t.textContent = msg;
            if (!document.getElementById('_ts')) { const s=document.createElement('style');s.id='_ts';s.textContent='@keyframes _ti{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}';document.head.appendChild(s); }
            document.body.appendChild(t);
            setTimeout(() => t.remove(), 3500);
        }
    </script>
</body>
</html>