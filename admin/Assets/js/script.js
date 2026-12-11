/* ═══════════════════════════════════════════
   sidebar.js — shared across all admin pages
   Loaded by sidebar.php, so every page gets it.
   Handles: active link, mobile toggle, scroll shadow, toast
═══════════════════════════════════════════ */
(function () {
  if (window.__sidebarInit) return;          // safe if the file is accidentally loaded twice
  window.__sidebarInit = true;

  // Inject shared keyframes + overlay styles once
  if (!document.getElementById('st-keyframes')) {
    const s = document.createElement('style');
    s.id = 'st-keyframes';
    s.textContent = `
      @keyframes stFadeUp { from{opacity:0;transform:translateY(10px);} to{opacity:1;transform:translateY(0);} }
      .topbar.scrolled { box-shadow:0 4px 20px rgba(92,61,46,0.15); }
      #sidebarOverlay { display:none;position:fixed;inset:0;background:rgba(0,0,0,0.4);z-index:99; }
      #sidebarOverlay.visible { display:block; }
      body.sidebar-open { overflow:hidden; }
      @media (min-width:769px) { #sidebarOverlay { display:none !important; } body.sidebar-open { overflow:auto; } }
    `;
    document.head.appendChild(s);
  }

  // ── Global toast helper (available immediately) ──
  window.showToast = function (msg, type = 'success') {
    const existing = document.querySelector('.st-toast');
    if (existing) existing.remove();
    const t   = document.createElement('div');
    t.className = 'st-toast';
    const bg  = type === 'danger' ? 'var(--red)' : type === 'info' ? 'var(--bark)' : 'var(--bark-dark)';
    const col = type === 'danger' ? 'white' : 'var(--gold)';
    t.style.cssText = `position:fixed;bottom:1.5rem;right:1.5rem;z-index:9999;background:${bg};color:${col};padding:0.75rem 1.25rem;border-radius:12px;font-family:'DM Sans',sans-serif;font-size:0.875rem;font-weight:600;box-shadow:0 6px 28px rgba(92,61,46,0.2);animation:stFadeUp 0.3s ease both;max-width:calc(100vw - 3rem);`;
    t.textContent = msg;
    document.body.appendChild(t);
    setTimeout(() => t.remove(), 3200);
  };

  // ── Highlight the nav link that matches the current page ──
  function setActiveLink() {
    const here = (window.location.pathname.split('/').pop() || 'dashboard.php').toLowerCase();
    document.querySelectorAll('.sidebar-nav .nav-link[href]').forEach(link => {
      const file = (link.getAttribute('href') || '').split(/[?#]/)[0].split('/').pop().toLowerCase();
      const active = file === here;
      link.classList.toggle('active', active);
      if (active) link.setAttribute('aria-current', 'page');
      else link.removeAttribute('aria-current');
    });
  }

  // ── Mobile sidebar (runs after the page's own scripts, so ours wins) ──
  function setupSidebar() {
    const sidebar = document.getElementById('sidebar');
    if (!sidebar) return;                      // e.g. login page

    let overlay = document.getElementById('sidebarOverlay');
    if (!overlay) {
      overlay = document.createElement('div');
      overlay.id = 'sidebarOverlay';
      document.body.appendChild(overlay);
    }

    function setOpen(open) {
      sidebar.classList.toggle('open', open);
      overlay.classList.toggle('visible', open);
      document.body.classList.toggle('sidebar-open', open);
    }

    // Pages' own all.js / cat.js may define a basic toggleSidebar(); this replaces it
    window.toggleSidebar = function () { setOpen(!sidebar.classList.contains('open')); };
    window.closeSidebar  = function () { setOpen(false); };

    overlay.addEventListener('click', () => setOpen(false));
    document.addEventListener('keydown', e => { if (e.key === 'Escape') setOpen(false); });
    window.addEventListener('resize', () => { if (window.innerWidth > 768) setOpen(false); });
    sidebar.querySelectorAll('a').forEach(a => a.addEventListener('click', () => setOpen(false)));
  }

  // ── Topbar shadow on scroll ──
  function setupTopbar() {
    const topbar = document.querySelector('.topbar');
    if (!topbar) return;
    const update = () => topbar.classList.toggle('scrolled', window.scrollY > 10);
    window.addEventListener('scroll', update, { passive: true });
    update();
  }

  // ── Cat nav active on click ──
  function setupCatNav() {
    document.querySelectorAll('.cat-nav-item').forEach(item => {
      item.addEventListener('click', function () {
        document.querySelectorAll('.cat-nav-item').forEach(i => i.classList.remove('active'));
        this.classList.add('active');
      });
    });
  }

  function init() {
    setActiveLink();
    setupSidebar();
    setupTopbar();
    setupCatNav();
  }

  // DOMContentLoaded fires after every page script has run, which is what we want
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();