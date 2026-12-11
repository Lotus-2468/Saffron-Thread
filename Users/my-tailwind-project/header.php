<?php
  // Public site header. Use it with: include 'header.php';  (right after the opening body tag)
  // Self-contained: its own styles and script, so it works whether or not Tailwind has been rebuilt.
  if (session_status() === PHP_SESSION_NONE) { session_start(); }

  $hdr_page = strtolower(basename($_SERVER['SCRIPT_NAME'] ?? ''));
  $hdr_active = function (array $files) use ($hdr_page): string {
    return in_array($hdr_page, $files, true) ? ' is-active' : '';
  };

  $hdr_isAdmin  = !empty($_SESSION['admin_id']);
  $hdr_loggedIn = isset($_SESSION['user_id']) || $hdr_isAdmin;
  // One-time message set by login / signup / newsletter / contact (flash_set() in public-init.php)
  $hdr_flash = null;
  if (!empty($_SESSION['pub_flash'])) { $hdr_flash = $_SESSION['pub_flash']; unset($_SESSION['pub_flash']); }
  $hdr_name     = trim((string)($_SESSION['username'] ?? ''));
  $hdr_parts    = preg_split('/[\s._-]+/', $hdr_name, -1, PREG_SPLIT_NO_EMPTY);
  $hdr_initials = strtoupper(mb_substr($hdr_parts[0] ?? '?', 0, 1) . (count($hdr_parts) > 1 ? mb_substr(end($hdr_parts), 0, 1) : ''));

  // Always show the member's CURRENT name + avatar (read fresh from the database, so profile changes show up straight away)
  $hdr_avStyle = ''; $hdr_avText = $hdr_initials;
  if (!empty($_SESSION['user_id']) && isset($db) && $db instanceof PDO) {
    try {
      $q = $db->prepare('SELECT * FROM users WHERE user_id = ? LIMIT 1');
      $q->execute([(int)$_SESSION['user_id']]);
      if ($row = $q->fetch(PDO::FETCH_ASSOC)) {
        $hdr_name = trim((string)$row['full_name']); $_SESSION['username'] = $hdr_name;
        $p = preg_split('/[\s._-]+/', $hdr_name, -1, PREG_SPLIT_NO_EMPTY);
        $hdr_avText = strtoupper(mb_substr($p[0] ?? '?', 0, 1) . (count($p) > 1 ? mb_substr(end($p), 0, 1) : ''));
        if (!empty($row['avatar_initials'])) { $hdr_avText = $row['avatar_initials']; }
        $col = (string)($row['avatar_color'] ?? '');
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $col)) {
          $lum = (hexdec(substr($col, 1, 2)) * 299 + hexdec(substr($col, 3, 2)) * 587 + hexdec(substr($col, 5, 2)) * 114) / 1000;
          $hdr_avStyle = 'background:' . $col . ';color:' . ($lum > 150 ? '#3d2518' : '#ffffff') . ';';
        }
        if (!empty($row['avatar_url']) && function_exists('img_url')) {
          $hdr_avStyle .= "background-image:url('" . htmlspecialchars(img_url($row['avatar_url']), ENT_QUOTES) . "');background-size:cover;background-position:center;color:transparent;font-size:0;";
          $hdr_avText = '';
        }
      }
    } catch (Throwable $e) { /* keep the session values */ }
  }
?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">

<style>
  .site-nav, .site-nav *, .site-nav *::before, .site-nav *::after { box-sizing: border-box; }
  .site-nav {
    --sn-bark: #5C3D2E; --sn-bark-dark: #3d2518; --sn-bark-mid: #7a5240;
    --sn-gold: #F4C430; --sn-cream: #F5EDE8; --sn-cream-mid: #ecddd5;
    position: sticky; top: 0; z-index: 60;
    background: rgba(61, 37, 24, 0.97);
    border-bottom: 1px solid rgba(244, 196, 48, 0.18);
    font-family: 'DM Sans', sans-serif; color: var(--sn-cream);
    transition: box-shadow .3s ease, background .3s ease;
  }
  .site-nav.scrolled { box-shadow: 0 6px 24px rgba(0, 0, 0, 0.28); backdrop-filter: blur(8px); }
  .site-nav ul { list-style: none; margin: 0; padding: 0; }
  .site-nav a { color: inherit; text-decoration: none; }
  .site-nav button { font: inherit; color: inherit; background: none; border: 0; padding: 0; cursor: pointer; }

  .sn-inner { max-width: 80rem; margin: 0 auto; padding: 0 1.5rem; height: 68px; display: flex; align-items: center; gap: 1.25rem; }

  /* brand */
  .sn-brand { display: flex; align-items: center; gap: .7rem; order: 1; flex-shrink: 0; }
  .sn-logo { width: 40px; height: 40px; border-radius: 10px; background: var(--sn-gold); padding: 5px; object-fit: contain; display: block; }
  .sn-logo-fallback { width: 36px; height: 36px; border-radius: 10px; background: var(--sn-gold); color: var(--sn-bark-dark);
    display: flex; align-items: center; justify-content: center; font-family: 'Playfair Display', serif; font-weight: 700; }
  .sn-brand-text { font-family: 'Playfair Display', serif; font-size: 1.25rem; font-weight: 700; line-height: 1; white-space: nowrap; }
  .sn-brand-text span { color: var(--sn-gold); }

  /* links (the menu wrapper dissolves on desktop so its children join the bar's flex row) */
  .sn-menu { display: contents; }
  .sn-links { order: 2; flex: 1; display: flex; justify-content: center; gap: .25rem; }
  .sn-link { position: relative; display: block; padding: .55rem .95rem; border-radius: 10px; font-size: .92rem; font-weight: 500;
    color: rgba(245, 237, 232, 0.78); transition: color .2s, background .2s; }
  .sn-link:hover { color: var(--sn-gold); background: rgba(244, 196, 48, 0.08); }
  .sn-link.is-active { color: var(--sn-gold); background: rgba(244, 196, 48, 0.12); }
  .sn-link.is-active::after { content: ''; position: absolute; left: 50%; bottom: 3px; width: 18px; height: 2px; margin-left: -9px; border-radius: 2px; background: var(--sn-gold); }

  /* right side */
  .sn-search-btn { order: 3; width: 40px; height: 40px; border-radius: 10px; display: flex; align-items: center; justify-content: center;
    font-size: 1.05rem; color: rgba(245, 237, 232, 0.8); transition: background .2s, color .2s; }
  .sn-search-btn:hover, .sn-search-btn[aria-expanded="true"] { background: rgba(244, 196, 48, 0.12); color: var(--sn-gold); }
  .sn-auth { order: 4; display: flex; align-items: center; gap: .6rem; }
  .sn-btn { display: inline-flex; align-items: center; justify-content: center; gap: .4rem; padding: .55rem 1.1rem; border-radius: 10px;
    font-size: .88rem; font-weight: 600; white-space: nowrap; transition: all .2s ease; }
  .sn-btn--ghost { border: 1px solid rgba(245, 237, 232, 0.3); color: var(--sn-cream); }
  .sn-btn--ghost:hover { border-color: var(--sn-gold); color: var(--sn-gold); }
  .sn-btn--gold { background: var(--sn-gold); color: var(--sn-bark-dark); border: 1px solid var(--sn-gold); }
  .sn-btn--gold:hover { background: #e0b22a; border-color: #e0b22a; transform: translateY(-1px); }

  /* signed-in user menu */
  .sn-user { position: relative; }
  .sn-user-btn { display: flex; align-items: center; gap: .55rem; padding: .3rem .55rem .3rem .3rem; border-radius: 999px;
    border: 1px solid rgba(245, 237, 232, 0.2); transition: border-color .2s, background .2s; }
  .sn-user-btn:hover, .sn-user-btn[aria-expanded="true"] { border-color: var(--sn-gold); background: rgba(244, 196, 48, 0.08); }
  .sn-avatar { width: 30px; height: 30px; border-radius: 50%; background: var(--sn-gold); color: var(--sn-bark-dark);
    display: flex; align-items: center; justify-content: center; font-size: .72rem; font-weight: 700; flex-shrink: 0; }
  .sn-user-name { font-size: .85rem; font-weight: 600; max-width: 110px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .sn-user-btn .bi-chevron-down { font-size: .65rem; opacity: .7; transition: transform .2s; }
  .sn-user-btn[aria-expanded="true"] .bi-chevron-down { transform: rotate(180deg); }
  .sn-dropdown { position: absolute; right: 0; top: calc(100% + 12px); min-width: 200px; padding: .4rem; border-radius: 14px;
    background: var(--sn-cream); color: var(--sn-bark-dark); border: 1px solid var(--sn-cream-mid);
    box-shadow: 0 16px 40px rgba(61, 37, 24, 0.3); display: none; }
  .sn-dropdown.open { display: block; animation: snPop .18s ease both; }
  @keyframes snPop { from { opacity: 0; transform: translateY(-6px); } to { opacity: 1; transform: translateY(0); } }
  .sn-dropdown a { display: flex; align-items: center; gap: .65rem; padding: .6rem .8rem; border-radius: 9px; font-size: .88rem; font-weight: 500; }
  .sn-dropdown a:hover { background: rgba(244, 196, 48, 0.18); }
  .sn-dropdown a i { color: var(--sn-bark); width: 16px; text-align: center; }
  .sn-dropdown hr { border: 0; border-top: 1px solid var(--sn-cream-mid); margin: .35rem 0; }
  .sn-dropdown .sn-logout { color: #b91c1c; }
  .sn-dropdown .sn-logout i { color: #b91c1c; }

  /* hamburger (mobile only) */
  .sn-burger { order: 5; display: none; width: 40px; height: 40px; border-radius: 10px; align-items: center; justify-content: center; font-size: 1.5rem; }
  .sn-burger:hover { background: rgba(244, 196, 48, 0.12); color: var(--sn-gold); }

  /* search panel */
  .sn-search { display: none; border-top: 1px solid rgba(245, 237, 232, 0.1); background: var(--sn-bark-dark); }
  .sn-search.open { display: block; animation: snPop .18s ease both; }
  .sn-search form { max-width: 80rem; margin: 0 auto; padding: .9rem 1.5rem; display: flex; gap: .6rem; }
  .sn-search input { flex: 1; min-width: 0; padding: .7rem 1rem; border-radius: 10px; border: 1.5px solid transparent; outline: none;
    background: var(--sn-cream); color: var(--sn-bark-dark); font: inherit; font-size: .92rem; }
  .sn-search input::placeholder { color: #b09a8e; }
  .sn-search input:focus { border-color: var(--sn-gold); box-shadow: 0 0 0 3px rgba(244, 196, 48, 0.2); }

  /* flash banner */
  .sn-flash { max-width: 80rem; margin: 1rem auto 0; padding: 0 1.5rem; font-family: 'DM Sans', sans-serif; }
  .sn-flash > div { display: flex; align-items: flex-start; gap: .6rem; padding: .85rem 1.1rem; border-radius: 12px; font-size: .9rem; font-weight: 500; border: 1px solid; }
  .sn-flash .ok  { background: #f0fdf4; border-color: #bbf7d0; color: #166534; }
  .sn-flash .bad { background: #fef2f2; border-color: #fecaca; color: #b91c1c; }
  .sn-flash button { margin-left: auto; opacity: .6; cursor: pointer; background: none; border: 0; color: inherit; }
  .sn-flash button:hover { opacity: 1; }

  @media (max-width: 900px) {
    .sn-inner { padding: 0 1rem; gap: .5rem; }
    .sn-search-btn { margin-left: auto; }
    .sn-burger { display: flex; }
    .sn-menu { display: none; position: absolute; left: 0; right: 0; top: 100%; flex-direction: column; gap: 1rem;
      padding: 1rem 1.25rem 1.5rem; background: var(--sn-bark-dark); border-top: 1px solid rgba(245, 237, 232, 0.1);
      box-shadow: 0 18px 30px rgba(0, 0, 0, 0.25); }
    .sn-menu.open { display: flex; animation: snPop .18s ease both; }
    .sn-links { flex-direction: column; align-items: stretch; gap: .15rem; }
    .sn-link { padding: .8rem 1rem; font-size: 1rem; }
    .sn-link.is-active::after { display: none; }
    .sn-auth { flex-direction: row; }
    .sn-auth .sn-btn { flex: 1; padding: .8rem 1rem; }
    .sn-user { width: 100%; }
    .sn-user-btn { width: 100%; border-radius: 12px; padding: .5rem .7rem; }
    .sn-user-name { max-width: none; flex: 1; text-align: left; }
    .sn-dropdown { position: static; margin-top: .5rem; box-shadow: none; }
    .sn-search form { padding: .8rem 1rem; }
    .sn-brand-text { font-size: 1.1rem; }
  }
  @media (prefers-reduced-motion: reduce) { .site-nav *, .site-nav { transition: none !important; animation: none !important; } }
</style>

<nav class="site-nav" id="siteNav" aria-label="Main navigation">
  <div class="sn-inner">

    <a class="sn-brand" href="home.php" aria-label="The Saffron Thread home">
      <img class="sn-logo" src="../../Project Assets/favicon-thread.svg" alt="" data-try="0">
      <span class="sn-brand-text">The <span>Saffron</span> Thread</span>
    </a>

    <div class="sn-menu" id="snMenu">
      <ul class="sn-links">
        <li><a class="sn-link<?= $hdr_active(['home.php', 'index.php']) ?>" href="home.php">Home</a></li>
        <li><a class="sn-link<?= $hdr_active(['recipes.php', 'recipe.php', 'all-recipes.php', 'category.php']) ?>" href="recipes.php">Recipes</a></li>
        <!-- <li><a class="sn-link<?= $hdr_active(['blog.php', 'blog-post.php']) ?>" href="blog.php">Blog</a></li> -->
        <li><a class="sn-link<?= $hdr_active(['about.php']) ?>" href="about.php">About us</a></li>
        <li><a class="sn-link<?= $hdr_active(['contacts.php', 'contact.php', 'newsletter.php']) ?>" href="contacts.php">Contact</a></li>
      </ul>

      <div class="sn-auth">
        <?php if ($hdr_loggedIn): ?>
          <div class="sn-user">
            <button type="button" class="sn-user-btn" id="snUserBtn" aria-haspopup="true" aria-expanded="false" aria-controls="snDropdown">
              <span class="sn-avatar" style="<?= $hdr_avStyle ?>"><?= htmlspecialchars($hdr_avText) ?></span>
              <span class="sn-user-name"><?= htmlspecialchars($hdr_name !== '' ? $hdr_name : 'My account') ?></span>
              <i class="bi bi-chevron-down" aria-hidden="true"></i>
            </button>
            <div class="sn-dropdown" id="snDropdown">
              <?php if ($hdr_isAdmin): ?>
                <a href="<?= htmlspecialchars($adminUrl ?? '../admin/') ?>dashboard.php"><i class="bi bi-speedometer2"></i> Admin panel</a>
              <?php else: ?>
                <a href="profile.php"><i class="bi bi-person-circle"></i> My profile</a>
                <a href="submit-recipe.php"><i class="bi bi-plus-circle"></i> Submit a recipe</a>
              <?php endif; ?>
              <hr>
              <a class="sn-logout" href="logout.php"><i class="bi bi-box-arrow-right"></i> Log out</a>
            </div>
          </div>
        <?php else: ?>
          <a class="sn-btn sn-btn--ghost" href="login.php">Login</a>
          <a class="sn-btn sn-btn--gold" href="signup.php">Sign up</a>
        <?php endif; ?>
      </div>
    </div>

    <button type="button" class="sn-search-btn" id="snSearchBtn" aria-label="Search recipes" aria-expanded="false" aria-controls="snSearch">
      <i class="bi bi-search"></i>
    </button>
    <button type="button" class="sn-burger" id="snBurger" aria-label="Open menu" aria-expanded="false" aria-controls="snMenu">
      <i class="bi bi-list"></i>
    </button>
  </div>

  <div class="sn-search" id="snSearch">
    <form action="recipes.php" method="GET" role="search">
      <input type="search" name="q" id="snSearchInput" placeholder="Search recipes, ingredients..." autocomplete="off" aria-label="Search recipes">
      <button type="submit" class="sn-btn sn-btn--gold"><i class="bi bi-search"></i> Search</button>
    </form>
  </div>
</nav>

<?php if ($hdr_flash): $ok = ($hdr_flash['type'] ?? '') === 'success'; ?>
  <div class="sn-flash" id="snFlash">
    <div class="<?= $ok ? 'ok' : 'bad' ?>" role="status">
      <i class="bi <?= $ok ? 'bi-check-circle-fill' : 'bi-exclamation-circle-fill' ?>"></i>
      <span><?= htmlspecialchars($hdr_flash['msg'] ?? '') ?></span>
      <button type="button" aria-label="Dismiss" onclick="document.getElementById('snFlash').remove()"><i class="bi bi-x-lg"></i></button>
    </div>
  </div>
<?php endif; ?>

<script>
  (function () {
    var nav = document.getElementById('siteNav');
    if (!nav) return;
    var menu = document.getElementById('snMenu'), burger = document.getElementById('snBurger');
    var searchBtn = document.getElementById('snSearchBtn'), searchBox = document.getElementById('snSearch');
    var userBtn = document.getElementById('snUserBtn'), dropdown = document.getElementById('snDropdown');

    function setMenu(open) {
      menu.classList.toggle('open', open);
      burger.setAttribute('aria-expanded', open);
      burger.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
      burger.firstElementChild.className = open ? 'bi bi-x-lg' : 'bi bi-list';
    }
    function setSearch(open) {
      searchBox.classList.toggle('open', open);
      searchBtn.setAttribute('aria-expanded', open);
      if (open) document.getElementById('snSearchInput').focus();
    }
    function setUser(open) {
      if (!userBtn) return;
      dropdown.classList.toggle('open', open);
      userBtn.setAttribute('aria-expanded', open);
    }

    burger.addEventListener('click', function () { setSearch(false); setMenu(!menu.classList.contains('open')); });
    searchBtn.addEventListener('click', function () { setMenu(false); setUser(false); setSearch(!searchBox.classList.contains('open')); });
    if (userBtn) userBtn.addEventListener('click', function (e) { e.stopPropagation(); setUser(!dropdown.classList.contains('open')); });

    document.addEventListener('click', function (e) {          // click outside closes things
      if (!nav.contains(e.target)) { setMenu(false); setSearch(false); setUser(false); }
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') { setMenu(false); setSearch(false); setUser(false); }
    });
    window.addEventListener('resize', function () { if (window.innerWidth > 900) setMenu(false); });
    window.addEventListener('scroll', function () { nav.classList.toggle('scrolled', window.scrollY > 10); }, { passive: true });
    nav.classList.toggle('scrolled', window.scrollY > 10);

    // logo: try the other likely folder, then fall back to a gold "S"
    var logo = nav.querySelector('.sn-logo');
    logo.addEventListener('error', function () {
      var n = Number(logo.dataset.try || 0);
      if (n === 0) { logo.dataset.try = 1; logo.src = '../../Project Assets/favicon-thread.svg'; return; }
      var fb = document.createElement('span');
      fb.className = 'sn-logo-fallback'; fb.textContent = 'S';
      logo.replaceWith(fb);
    });
  })();
</script>