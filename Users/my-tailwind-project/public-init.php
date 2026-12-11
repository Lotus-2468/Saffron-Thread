<?php
/**
 * public-init.php — included at the very top of every public page.
 * Starts the session, connects to the DB (reusing the admin connection file),
 * and defines small helpers used across the public site.
 */
if (session_status() === PHP_SESSION_NONE) { session_start(); }

// ── Database ──────────────────────────────────────────────────────────────
// Reuses admin/includes/db.php, which must define a PDO called $db.
// If the DB is unreachable the pages still render (with empty states).
$db = null;

// Finds admin/includes/db.php by walking up from this folder, so it works whether
// the public files sit in my-project/User/ or my-project/Users/my-tailwind-project/.
$adminRoot = null;      // filesystem path to the admin folder (also used by img_url below)
$dir = __DIR__;
for ($i = 0; $i < 5; $i++) {
    if (is_file($dir . '/admin/includes/db.php')) { $adminRoot = $dir . '/admin'; break; }
    $parent = dirname($dir);
    if ($parent === $dir) { break; }
    $dir = $parent;
}
if ($adminRoot) {
    try {
        require_once $adminRoot . '/includes/db.php';
    } catch (Throwable $e) {
        $db = null;
    }
}

// URL prefix from this folder up to admin/ (e.g. "../../admin/"), for images in admin/uploads
$adminUrl = '../admin/';
if ($adminRoot) {
    $up = substr_count(trim(str_replace('\\', '/', substr(__DIR__, strlen(dirname($adminRoot)))), '/'), '/') + 1;
    $adminUrl = str_repeat('../', $up) . 'admin/';
}

// ── Helpers ───────────────────────────────────────────────────────────────
if (!function_exists('e')) {
    function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
}

/** Run a SELECT and return all rows; returns [] on any DB error (e.g. table missing). */
function db_rows(string $sql, array $params = []): array {
    global $db;
    if (!$db) { return []; }
    try {
        $st = $db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }
}

/** Single value (COUNT etc.); returns $default on error. */
function db_val(string $sql, array $params = [], $default = 0) {
    global $db;
    if (!$db) { return $default; }
    try {
        $st = $db->prepare($sql);
        $st->execute($params);
        $v = $st->fetchColumn();
        return $v === false ? $default : $v;
    } catch (Throwable $e) {
        return $default;
    }
}

/**
 * Public URL for an image stored in the DB.
 * create-recipe.php saves only a filename (stored in admin/uploads/), so a bare
 * filename is resolved there; anything containing a slash is treated as a path
 * relative to the admin folder (e.g. uploads/avatars/x.jpg).
 */
function img_url(?string $file, string $fallback = ''): string {
    global $adminUrl;
    if (!$file) { return $fallback; }
    if (preg_match('#^(https?:)?//#', $file)) { return $file; }
    if (strpos($file, '/') === false) { return $adminUrl . 'uploads/' . rawurlencode($file); }
    return $adminUrl . $file;
}

/** "1 hr 15 min" from prep + cook values stored with their units. */
function fmt_total_time($prepVal, $prepUnit, $cookVal, $cookUnit): string {
    $toMin = function ($v, $u) {
        $v = (int)$v;
        return (stripos((string)$u, 'h') === 0) ? $v * 60 : $v;
    };
    $mins = $toMin($prepVal, $prepUnit) + $toMin($cookVal, $cookUnit);
    if ($mins <= 0) { return '—'; }
    $h = intdiv($mins, 60);
    $m = $mins % 60;
    if ($h && $m) { return "{$h} hr {$m} min"; }
    if ($h)       { return $h . ($h > 1 ? ' hrs' : ' hr'); }
    return "{$m} min";
}

function initials(string $name): string {
    $parts = preg_split('/\s+/', trim($name));
    $i = strtoupper(($parts[0][0] ?? '') . (count($parts) > 1 ? ($parts[count($parts) - 1][0] ?? '') : ''));
    return $i ?: '?';
}

// ── Site settings (contact details, social links) — edit site-config.php ──
function site_cfg(?string $key = null, $default = '') {
    static $cfg = null;
    if ($cfg === null) {
        $f = __DIR__ . '/site-config.php';
        $cfg = is_file($f) ? (array)(include $f) : [];
    }
    return $key === null ? $cfg : ($cfg[$key] ?? $default);
}

// ── CSRF ──────────────────────────────────────────────────────────────────
function csrf_token(): string {
    if (empty($_SESSION['csrf_public'])) { $_SESSION['csrf_public'] = bin2hex(random_bytes(32)); }
    return $_SESSION['csrf_public'];
}
function csrf_ok(): bool {
    return !empty($_POST['csrf']) && !empty($_SESSION['csrf_public'])
        && hash_equals($_SESSION['csrf_public'], (string)$_POST['csrf']);
}

// ── Flash messages (Post/Redirect/Get) ────────────────────────────────────
function flash_set(string $type, string $msg): void { $_SESSION['pub_flash'] = ['type' => $type, 'msg' => $msg]; }
function flash_get(): ?array {
    if (empty($_SESSION['pub_flash'])) { return null; }
    $f = $_SESSION['pub_flash'];
    unset($_SESSION['pub_flash']);
    return $f;
}