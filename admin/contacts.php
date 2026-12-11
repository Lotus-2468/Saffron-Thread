<?php
  if (session_status() === PHP_SESSION_NONE) { session_start(); }
  require_once './includes/db.php';
  require_once './includes/auth.php';           // redirects to login.php if not signed in

  if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(32)); }
  if (!function_exists('e')) {
    function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
  }

  /* ─────────────────────────────────────────────────────────────────────────
     Admin inbox for the public Contact form (table: contact_messages) and a
     newsletter-subscriber export (table: newsletter_subscribers).
     Create both tables by running User/schema-public.sql once.
     ───────────────────────────────────────────────────────────────────────── */

  $flash = $_SESSION['flash_contacts'] ?? null;
  unset($_SESSION['flash_contacts']);
  $tablesOk = true;

  // ── CSV export of active newsletter subscribers (GET, signed-in admins only) ──
  if (($_GET['export'] ?? '') === 'subscribers') {
    try {
      $rows = $db->query("SELECT email, subscribed_at FROM newsletter_subscribers WHERE is_active = 1 ORDER BY subscribed_at DESC")->fetchAll(PDO::FETCH_ASSOC);
      header('Content-Type: text/csv; charset=utf-8');
      header('Content-Disposition: attachment; filename="subscribers-' . date('Y-m-d') . '.csv"');
      $out = fopen('php://output', 'w');
      fputcsv($out, ['email', 'subscribed_at']);
      foreach ($rows as $r) { fputcsv($out, [$r['email'], $r['subscribed_at']]); }
      fclose($out);
      exit;
    } catch (Throwable $ex) {
      $_SESSION['flash_contacts'] = ['type' => 'error', 'message' => 'The newsletter_subscribers table was not found — run schema-public.sql first.'];
      header('Location: contacts.php'); exit;
    }
  }

  // ── POST actions: read / unread / delete / mark all read ──
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $back = 'contacts.php' . (!empty($_POST['back']) ? '?' . ltrim((string)$_POST['back'], '?') : '');
    $isAjax = ($_POST['ajax'] ?? '') === '1';
    if (empty($_POST['csrf']) || !hash_equals($_SESSION['csrf'], (string)$_POST['csrf'])) {
      if ($isAjax) { http_response_code(403); exit; }
      $_SESSION['flash_contacts'] = ['type' => 'error', 'message' => 'Your session expired. Please try again.'];
      header('Location: ' . $back); exit;
    }
    $act = (string)($_POST['action'] ?? '');
    $id  = (int)($_POST['message_id'] ?? 0);
    try {
      if ($act === 'mark_read' && $id)        { $db->prepare('UPDATE contact_messages SET is_read = 1 WHERE message_id = ?')->execute([$id]); }
      elseif ($act === 'mark_unread' && $id)  { $db->prepare('UPDATE contact_messages SET is_read = 0 WHERE message_id = ?')->execute([$id]);
                                                $_SESSION['flash_contacts'] = ['type' => 'success', 'message' => 'Marked as unread.']; }
      elseif ($act === 'mark_all')            { $n = $db->exec('UPDATE contact_messages SET is_read = 1 WHERE is_read = 0');
                                                $_SESSION['flash_contacts'] = ['type' => 'success', 'message' => "$n message(s) marked as read."]; }
      elseif ($act === 'delete' && $id)       { $db->prepare('DELETE FROM contact_messages WHERE message_id = ?')->execute([$id]);
                                                $_SESSION['flash_contacts'] = ['type' => 'success', 'message' => 'Message deleted.']; }
    } catch (Throwable $ex) {
      error_log('contacts admin: ' . $ex->getMessage());
      $_SESSION['flash_contacts'] = ['type' => 'error', 'message' => 'Something went wrong. Please try again.'];
    }
    if ($isAjax) { exit('ok'); }
    header('Location: ' . $back); exit;
  }

  // ── Filters + pagination ──
  $filter  = in_array($_GET['filter'] ?? '', ['unread', 'read'], true) ? $_GET['filter'] : 'all';
  $q       = trim((string)($_GET['q'] ?? ''));
  $page    = max(1, (int)($_GET['page'] ?? 1));
  $perPage = 15;

  $where = []; $params = [];
  if ($filter === 'unread') { $where[] = 'is_read = 0'; }
  if ($filter === 'read')   { $where[] = 'is_read = 1'; }
  if ($q !== '')            { $where[] = '(name LIKE :q OR email LIKE :q OR subject LIKE :q OR message LIKE :q)'; $params[':q'] = "%$q%"; }
  $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

  $messages = []; $total = 0; $totalAll = 0; $unread = 0; $subs = 0;
  try {
    $st = $db->prepare("SELECT COUNT(*) FROM contact_messages $whereSql"); $st->execute($params); $total = (int)$st->fetchColumn();
    $totalAll = (int)$db->query('SELECT COUNT(*) FROM contact_messages')->fetchColumn();
    $unread   = (int)$db->query('SELECT COUNT(*) FROM contact_messages WHERE is_read = 0')->fetchColumn();
    $pages = max(1, (int)ceil($total / $perPage));
    $page  = min($page, $pages);
    $off   = ($page - 1) * $perPage;
    $st = $db->prepare("SELECT * FROM contact_messages $whereSql ORDER BY created_at DESC, message_id DESC LIMIT $perPage OFFSET $off");
    $st->execute($params);
    $messages = $st->fetchAll(PDO::FETCH_ASSOC);
  } catch (Throwable $ex) { $tablesOk = false; $pages = 1; }
  try { $subs = (int)$db->query('SELECT COUNT(*) FROM newsletter_subscribers WHERE is_active = 1')->fetchColumn(); } catch (Throwable $ex) {}

  function cq(array $o = []): string {
    $p = array_merge(['filter' => $_GET['filter'] ?? '', 'q' => $_GET['q'] ?? '', 'page' => $_GET['page'] ?? ''], $o);
    $p = array_filter($p, fn($v) => $v !== '' && $v !== null && $v !== 'all' && $v !== 1 && $v !== '1');
    return 'contacts.php' . ($p ? '?' . http_build_query($p) : '');
  }
  $backQs = http_build_query(array_filter(['filter' => $filter !== 'all' ? $filter : '', 'q' => $q, 'page' => $page > 1 ? $page : '']));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Admin Panel - Messages</title>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link rel="shortcut icon" href="../Project Assets/favicon-thread.svg" type="image/x-icon">
  <link rel="stylesheet" href="./Assets/css/cat.css">
  <style>
    .alert-box{display:flex;flex-direction:column;gap:0.3rem;padding:0.85rem 1rem;border-radius:10px;font-size:0.84rem;margin-bottom:1.25rem;line-height:1.5;}
    .alert-success-box{background:var(--green-dim);color:#15803d;border:1px solid rgba(34,197,94,0.25);}
    .alert-error-box{background:var(--red-dim);color:#dc2626;border:1px solid rgba(239,68,68,0.25);}
    .pill{display:inline-block;padding:3px 10px;border-radius:20px;font-size:0.7rem;font-weight:600;}
    .pill-new{background:rgba(244,196,48,0.2);color:#8a6d00;}
    .pill-done{background:var(--cream);color:var(--text-muted);border:1px solid var(--cream-mid);}
    .msg-row.unread td{background:rgba(244,196,48,0.06);}
    .msg-row.unread .msg-from{font-weight:700;}
    .msg-from{color:var(--bark-dark);}
    .msg-mail{font-size:0.75rem;color:var(--text-muted);}
    .msg-snip{font-size:0.78rem;color:var(--text-sub);max-width:300px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-top:2px;}
    .msg-full{white-space:pre-wrap;line-height:1.65;font-size:0.9rem;color:var(--bark-dark);background:var(--cream);border:1px solid var(--cream-mid);border-radius:10px;padding:1rem;max-height:300px;overflow:auto;}
    .msg-meta{display:grid;grid-template-columns:auto 1fr;gap:.35rem 1rem;font-size:.82rem;margin-bottom:1rem;}
    .msg-meta b{color:var(--text-muted);font-weight:600;}
    .pager{display:flex;gap:.4rem;justify-content:center;padding:1.1rem;flex-wrap:wrap;}
    .pager a,.pager span{min-width:34px;height:34px;padding:0 .6rem;display:inline-flex;align-items:center;justify-content:center;border-radius:8px;border:1px solid var(--cream-mid);background:#fff;font-size:.82rem;font-weight:600;color:var(--bark-dark);text-decoration:none;}
    .pager a:hover{border-color:var(--gold);}
    .pager .on{background:var(--bark);border-color:var(--bark);color:var(--gold);}
    .inline-form{display:inline;}
  </style>
</head>
<body>

  <!-- SIDEBAR  (step 1: include it right after <body>) -->
  <?php include 'sidebar.php'; ?>

  <!-- LAYOUT   (step 2: wrap everything else in .layout) -->
  <div class="layout">

    <!-- TOPBAR -->
    <header class="topbar">
      <button class="topbar-menu-btn" onclick="toggleSidebar()" aria-label="Open menu">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/>
        </svg>
      </button>
      <span class="topbar-title">Messages</span>
      <div class="topbar-right">
        <div class="topbar-profile"><?= e(getInitials($_SESSION['admin_name'] ?? '')) ?></div>
      </div>
    </header>

    <!-- FILTER BAR -->
    <div class="cat-bar-nav">
      <a class="cat-nav-item<?= $filter === 'all' ? ' active' : '' ?>" href="<?= e(cq(['filter' => 'all', 'page' => ''])) ?>">All</a>
      <a class="cat-nav-item<?= $filter === 'unread' ? ' active' : '' ?>" href="<?= e(cq(['filter' => 'unread', 'page' => ''])) ?>"><i class="bi bi-circle-fill" style="font-size:0.5rem;color:var(--gold);"></i> Unread<?= $unread ? " ($unread)" : '' ?></a>
      <a class="cat-nav-item<?= $filter === 'read' ? ' active' : '' ?>" href="<?= e(cq(['filter' => 'read', 'page' => ''])) ?>"><i class="bi bi-check2-all"></i> Read</a>
    </div>

    <!-- CONTENT -->
    <div class="content">

      <div class="page-header">
        <div>
          <div class="breadcrumb"><a href="dashboard.php">Dashboard</a><i class="bi bi-chevron-right"></i><span>Messages</span></div>
          <h1 class="page-title">Messages</h1>
          <p class="page-sub">Messages sent through the public Contact form.</p>
        </div>
        <div class="header-actions">
          <a class="btn btn-ghost" href="contacts.php?export=subscribers"><i class="bi bi-download"></i> Export subscribers</a>
          <?php if ($unread): ?>
            <form method="post" action="contacts.php" class="inline-form">
              <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="mark_all">
              <button type="submit" class="btn btn-primary"><i class="bi bi-check2-all"></i> Mark all read</button>
            </form>
          <?php endif; ?>
        </div>
      </div>

      <?php if ($flash): ?>
        <div class="alert-box <?= $flash['type'] === 'success' ? 'alert-success-box' : 'alert-error-box' ?>">
          <div><i class="bi bi-<?= $flash['type'] === 'success' ? 'check-circle' : 'exclamation-circle' ?>"></i> <?= e($flash['message']) ?></div>
        </div>
      <?php endif; ?>
      <?php if (!$tablesOk): ?>
        <div class="alert-box alert-error-box"><div><i class="bi bi-database-exclamation"></i> The <b>contact_messages</b> table doesn't exist yet. Run <b>User/schema-public.sql</b> in phpMyAdmin, then refresh.</div></div>
      <?php endif; ?>

      <div class="cat-stats-grid">
        <div class="cat-mini-stat"><div class="cms-val"><?= $totalAll ?></div><div class="cms-lbl">Total Messages</div></div>
        <div class="cat-mini-stat"><div class="cms-val"><?= $unread ?></div><div class="cms-lbl">Unread</div></div>
        <div class="cat-mini-stat"><div class="cms-val"><?= $subs ?></div><div class="cms-lbl">Newsletter Subscribers</div></div>
      </div>

      <div class="card">
        <div class="card-header">
          <div class="card-title"><i class="bi bi-envelope"></i> Inbox</div>
          <form method="get" action="contacts.php" style="display:flex;align-items:center;gap:0.5rem;background:var(--cream);border:1px solid var(--cream-mid);border-radius:9px;padding:0.35rem 0.75rem;">
            <?php if ($filter !== 'all'): ?><input type="hidden" name="filter" value="<?= e($filter) ?>"><?php endif; ?>
            <i class="bi bi-search" style="color:var(--text-muted);font-size:0.8rem;"></i>
            <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search messages..." style="border:none;background:transparent;outline:none;font-family:'DM Sans',sans-serif;font-size:0.82rem;color:var(--bark-dark);width:170px;">
          </form>
        </div>

        <div style="overflow-x:auto;">
          <table class="cat-table">
            <thead><tr><th>From</th><th>Topic &amp; message</th><th>Received</th><th>Status</th><th>Actions</th></tr></thead>
            <tbody>
              <?php foreach ($messages as $m):
                $isNew = (int)$m['is_read'] === 0;
                $data = ['id' => (int)$m['message_id'], 'name' => $m['name'], 'email' => $m['email'], 'subject' => $m['subject'],
                         'message' => $m['message'], 'when' => date('M j, Y · g:i a', strtotime($m['created_at'])), 'ip' => $m['ip_address'], 'unread' => $isNew]; ?>
                <tr class="msg-row<?= $isNew ? ' unread' : '' ?>" id="row-<?= (int)$m['message_id'] ?>">
                  <td><div class="msg-from"><?= e($m['name']) ?></div><div class="msg-mail"><?= e($m['email']) ?></div></td>
                  <td><div style="font-weight:600;font-size:.85rem;color:var(--bark-dark);"><?= e($m['subject']) ?></div><div class="msg-snip"><?= e(mb_strimwidth(preg_replace('/\s+/', ' ', $m['message']), 0, 90, '…')) ?></div></td>
                  <td style="white-space:nowrap;font-size:.8rem;color:var(--text-sub);"><?= e(date('M j, Y', strtotime($m['created_at']))) ?><br><span style="color:var(--text-muted);"><?= e(date('g:i a', strtotime($m['created_at']))) ?></span></td>
                  <td><span class="pill <?= $isNew ? 'pill-new' : 'pill-done' ?>" id="pill-<?= (int)$m['message_id'] ?>"><?= $isNew ? 'New' : 'Read' ?></span></td>
                  <td>
                    <div class="action-btns">
                      <button type="button" class="aib" title="Read message" onclick='openMsg(<?= json_encode($data, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'><i class="bi bi-eye"></i></button>
                      <a class="aib" title="Reply by email" href="mailto:<?= e($m['email']) ?>?subject=<?= rawurlencode('Re: ' . $m['subject']) ?>"><i class="bi bi-reply"></i></a>
                      <?php if (!$isNew): ?>
                        <form method="post" action="contacts.php" class="inline-form">
                          <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="mark_unread">
                          <input type="hidden" name="message_id" value="<?= (int)$m['message_id'] ?>"><input type="hidden" name="back" value="<?= e($backQs) ?>">
                          <button type="submit" class="aib suspend" title="Mark as unread"><i class="bi bi-envelope"></i></button>
                        </form>
                      <?php endif; ?>
                      <form method="post" action="contacts.php" class="inline-form" onsubmit="return confirm('Delete this message permanently?')">
                        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="action" value="delete">
                        <input type="hidden" name="message_id" value="<?= (int)$m['message_id'] ?>"><input type="hidden" name="back" value="<?= e($backQs) ?>">
                        <button type="submit" class="aib del" title="Delete"><i class="bi bi-trash3"></i></button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
              <?php if (!$messages): ?>
                <tr class="empty-row"><td colspan="5"><?= $total === 0 && ($q !== '' || $filter !== 'all') ? 'No messages match your filters.' : 'No messages yet. They will appear here when someone uses the Contact form.' ?></td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>

        <?php if (($pages ?? 1) > 1): ?>
          <div class="pager">
            <?php if ($page > 1): ?><a href="<?= e(cq(['page' => $page - 1])) ?>"><i class="bi bi-chevron-left"></i></a><?php endif; ?>
            <?php for ($i = 1; $i <= $pages; $i++): ?>
              <?php if ($i === $page): ?><span class="on"><?= $i ?></span><?php else: ?><a href="<?= e(cq(['page' => $i])) ?>"><?= $i ?></a><?php endif; ?>
            <?php endfor; ?>
            <?php if ($page < $pages): ?><a href="<?= e(cq(['page' => $page + 1])) ?>"><i class="bi bi-chevron-right"></i></a><?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- MESSAGE MODAL -->
  <div class="modal-overlay" id="msgModal" onclick="if (event.target === this) closeMsg()">
    <div class="modal">
      <div class="modal-header">
        <div class="modal-title" id="mSubject">Message</div>
        <button type="button" class="modal-close" onclick="closeMsg()"><i class="bi bi-x"></i></button>
      </div>
      <div class="modal-body">
        <div class="msg-meta">
          <b>From</b><span id="mFrom"></span>
          <b>Email</b><span id="mEmail"></span>
          <b>Received</b><span id="mWhen"></span>
        </div>
        <div class="msg-full" id="mBody"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeMsg()">Close</button>
        <a class="btn btn-gold" id="mReply" href="#"><i class="bi bi-reply"></i> Reply by email</a>
      </div>
    </div>
  </div>

  <script>
    const CSRF = <?= json_encode($_SESSION['csrf']) ?>;

    function openMsg(m) {
      document.getElementById('mSubject').textContent = m.subject;
      document.getElementById('mFrom').textContent    = m.name;
      document.getElementById('mEmail').textContent   = m.email;
      document.getElementById('mWhen').textContent    = m.when;
      document.getElementById('mBody').textContent    = m.message;      // textContent: message text can never run as HTML
      document.getElementById('mReply').href = 'mailto:' + m.email + '?subject=' + encodeURIComponent('Re: ' + m.subject);
      document.getElementById('msgModal').classList.add('open');
      if (m.unread) {                                                   // opening a new message marks it read
        const fd = new FormData();
        fd.append('csrf', CSRF); fd.append('action', 'mark_read'); fd.append('message_id', m.id); fd.append('ajax', '1');
        fetch('contacts.php', { method: 'POST', body: fd }).then(r => {
          if (!r.ok) return;
          const row = document.getElementById('row-' + m.id), pill = document.getElementById('pill-' + m.id);
          if (row) row.classList.remove('unread');
          if (pill) { pill.textContent = 'Read'; pill.className = 'pill pill-done'; }
          m.unread = false;
        });
      }
    }
    function closeMsg() { document.getElementById('msgModal').classList.remove('open'); }
    document.addEventListener('keydown', e => { if (e.key === 'Escape') closeMsg(); });
  </script>
</body>
</html>