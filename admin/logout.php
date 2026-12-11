<?php
  session_start();

  // POST = the real logout (called by the button below via fetch)
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
      $_SESSION = [];
      if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
      }
      session_destroy();
      http_response_code(204);
    } else {
      http_response_code(403);
    }
    exit;
  }

  // GET = just show the confirm page (visiting this URL never logs you out by itself)
  if (empty($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit;
  }
  if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
  }

  $parts    = preg_split('/\s+/', trim($_SESSION['admin_name'] ?? ''));
  $initials = strtoupper(($parts[0][0] ?? '') . ($parts[count($parts) - 1][0] ?? '')) ?: '?';
  $roleName = $_SESSION['admin_role'] === 'super_admin'
              ? 'Super Administrator'
              : ucwords(str_replace('_', ' ', $_SESSION['admin_role'] ?? 'admin'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Logging Out — Saffron Thread Admin</title>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link rel="shortcut icon" href="../Project Assets/favicon-thread.svg" type="image/x-icon">
  <style>
    :root {
      --bark:#5C3D2E;--bark-dark:#3d2518;--bark-mid:#7a5240;
      --gold:#F4C430;--gold-dim:rgba(244,196,48,0.12);
      --cream:#F5EDE8;--cream-mid:#ecddd5;--white:#ffffff;
      --text-main:#3d2518;--text-sub:#7a6258;--text-muted:#b09a8e;
      --green:#22c55e;--red:#ef4444;
      --shadow:0 2px 16px rgba(92,61,46,0.08);
      --shadow-md:0 6px 28px rgba(92,61,46,0.13);
      --shadow-lg:0 20px 60px rgba(92,61,46,0.22);
    }

    *,*::before,*::after{box-sizing:border-box;margin:0;padding:0;}

    body {
      font-family: 'DM Sans', sans-serif;
      background: var(--bark-dark);
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 1.5rem;
      position: relative;
      overflow: hidden;
    }

    /* Background */
    body::before {
      content:'';
      position:fixed;inset:0;
      background:
        radial-gradient(ellipse 70% 50% at 15% 15%, rgba(244,196,48,0.06) 0%, transparent 60%),
        radial-gradient(ellipse 50% 70% at 85% 85%, rgba(92,61,46,0.5) 0%, transparent 60%),
        linear-gradient(135deg,#3d2518 0%,#2a1a10 50%,#3d2518 100%);
      pointer-events:none;
    }

    /* Floating dots */
    .bg-dots{position:fixed;inset:0;pointer-events:none;overflow:hidden;}
    .dot{position:absolute;border-radius:50%;background:var(--gold);opacity:0.04;animation:floatDot linear infinite;}
    @keyframes floatDot{0%{transform:translateY(100vh) scale(0);opacity:0;}10%{opacity:0.05;}90%{opacity:0.05;}100%{transform:translateY(-20vh) scale(1.2);opacity:0;}}

    /* WRAP */
    .logout-wrap {
      position:relative;z-index:1;
      width:100%;max-width:420px;
      text-align:center;
    }

    /* Brand */
    .brand {
      margin-bottom:2rem;
      animation: slideDown 0.5s cubic-bezier(0.16,1,0.3,1) both;
    }

    @keyframes slideDown{from{opacity:0;transform:translateY(-20px);}to{opacity:1;transform:translateY(0);}}

    .brand-icon {
      width:56px;height:56px;
      background:var(--gold);border-radius:16px;
      display:inline-flex;align-items:center;justify-content:center;
      font-size:1.5rem;margin-bottom:0.85rem;
      box-shadow:0 8px 24px rgba(244,196,48,0.25);
    }

    .brand-name {
      font-family:'Playfair Display',serif;
      color:var(--gold);font-size:1.3rem;font-weight:700;
      display:block;margin-bottom:0.2rem;
    }

    .brand-sub {color:rgba(245,237,232,0.35);font-size:0.8rem;}

    /* CARD */
    .logout-card {
      background:var(--white);
      border-radius:20px;
      box-shadow:var(--shadow-lg);
      overflow:hidden;
      border:1px solid rgba(244,196,48,0.1);
      animation: slideUp 0.6s cubic-bezier(0.16,1,0.3,1) 0.1s both;
    }

    @keyframes slideUp{from{opacity:0;transform:translateY(24px);}to{opacity:1;transform:translateY(0);}}

    .card-accent{height:4px;background:linear-gradient(90deg,var(--bark) 0%,var(--gold) 50%,var(--bark-mid) 100%);}

    .card-body{padding:2.25rem 2rem;}

    /* States */
    .state{display:none;animation:fadeIn 0.3s ease both;}
    .state.active{display:block;}
    @keyframes fadeIn{from{opacity:0;transform:scale(0.97);}to{opacity:1;transform:scale(1);}}

    /* Confirm state */
    .logout-icon {
      width:72px;height:72px;
      border-radius:20px;
      display:flex;align-items:center;justify-content:center;
      margin:0 auto 1.25rem;
      font-size:1.8rem;
    }

    .logout-icon.confirm{background:rgba(249,115,22,0.1);}
    .logout-icon.loading{background:var(--gold-dim);}
    .logout-icon.done{background:rgba(34,197,94,0.1);}

    .state-title {
      font-family:'Playfair Display',serif;
      font-size:1.3rem;font-weight:700;
      color:var(--bark-dark);margin-bottom:0.5rem;
    }

    .state-desc{font-size:0.875rem;color:var(--text-muted);line-height:1.6;margin-bottom:1.75rem;}

    /* Session info */
    .session-box {
      background:var(--cream);border-radius:12px;
      border:1px solid var(--cream-mid);
      padding:1rem 1.1rem;
      display:flex;align-items:center;gap:0.85rem;
      margin-bottom:1.5rem;
      text-align:left;
    }

    .session-av {
      width:42px;height:42px;border-radius:50%;
      background:var(--gold-dim);border:2px solid rgba(244,196,48,0.4);
      display:flex;align-items:center;justify-content:center;
      font-family:'Playfair Display',serif;font-weight:700;font-size:0.9rem;
      color:var(--bark);flex-shrink:0;
    }

    .session-name{font-size:0.875rem;font-weight:600;color:var(--bark-dark);}
    .session-email{font-size:0.72rem;color:var(--text-muted);margin-top:2px;}
    .session-role{font-size:0.7rem;font-weight:600;background:var(--gold-dim);color:var(--bark);padding:2px 8px;border-radius:10px;margin-top:4px;display:inline-block;}

    /* Buttons */
    .btn{display:inline-flex;align-items:center;justify-content:center;gap:0.4rem;width:100%;padding:0.8rem;border-radius:11px;font-size:0.9rem;font-weight:700;cursor:pointer;border:none;transition:all 0.2s ease;font-family:'DM Sans',sans-serif;margin-bottom:0.6rem;}
    .btn-logout{background:var(--bark);color:var(--gold);}
    .btn-logout:hover{background:var(--bark-mid);transform:translateY(-1px);box-shadow:var(--shadow-md);}
    .btn-cancel{background:var(--cream);color:var(--text-sub);border:1.5px solid var(--cream-mid);}
    .btn-cancel:hover{background:var(--cream-mid);color:var(--bark);}
    .btn-cancel:last-child{margin-bottom:0;}
    .btn-login{background:var(--gold);color:var(--bark-dark);}
    .btn-login:hover{background:#e0b22a;transform:translateY(-1px);}

    /* Loading spinner */
    .spinner-wrap{display:flex;align-items:center;justify-content:center;margin-bottom:1rem;}
    .spinner{width:40px;height:40px;border:3px solid var(--gold-dim);border-top-color:var(--gold);border-radius:50%;animation:spin 0.7s linear infinite;}
    @keyframes spin{to{transform:rotate(360deg);}}

    /* Progress bar */
    .progress-wrap{margin:1rem 0;}
    .progress-track{height:4px;background:var(--cream-mid);border-radius:4px;overflow:hidden;}
    .progress-fill{height:100%;background:linear-gradient(90deg,var(--bark),var(--gold));border-radius:4px;width:0%;transition:width 0.1s linear;}
    .progress-label{font-size:0.72rem;color:var(--text-muted);margin-top:0.4rem;}

    /* Checkmark */
    .check-circle {
      width:72px;height:72px;
      border-radius:50%;
      background:var(--green-dim);
      display:flex;align-items:center;justify-content:center;
      margin:0 auto 1.25rem;
      animation:popIn 0.5s cubic-bezier(0.34,1.56,0.64,1) both;
    }

    @keyframes popIn{from{opacity:0;transform:scale(0.4);}to{opacity:1;transform:scale(1);}}
    .check-icon{font-size:2rem;}

    /* Countdown */
    .countdown{font-size:0.82rem;color:var(--text-muted);margin-top:0.5rem;}
    .countdown span{font-weight:700;color:var(--bark);}

    /* Below card */
    .below-card{margin-top:1.25rem;font-size:0.78rem;color:rgba(245,237,232,0.3);animation:slideUp 0.5s ease 0.4s both;}
    .below-card a{color:rgba(244,196,48,0.6);text-decoration:none;}
    .below-card a:hover{color:var(--gold);}

    /* Quick stats strip */
    .stats-strip{display:flex;gap:1px;background:var(--cream-mid);border-top:1px solid var(--cream-mid);}
    .stat-strip-item{flex:1;padding:0.85rem 0.5rem;text-align:center;background:var(--white);}
    .stat-strip-val{font-family:'Playfair Display',serif;font-size:1rem;font-weight:700;color:var(--bark-dark);}
    .stat-strip-lbl{font-size:0.65rem;color:var(--text-muted);text-transform:uppercase;letter-spacing:0.05em;margin-top:2px;}
  </style>
</head>
<body>

  <div class="bg-dots" id="bgDots"></div>

  <div class="logout-wrap">

    <!-- Brand -->
    <div class="brand">
      <div class="brand-icon">🍽️</div>
      <span class="brand-name">Saffron Thread</span>
      <span class="brand-sub">Admin Panel</span>
    </div>

    <!-- Card -->
    <div class="logout-card">
      <div class="card-accent"></div>

      <!-- STATE 1: Confirm -->
      <div class="state active" id="stateConfirm">
        <div class="card-body">
          <div class="logout-icon confirm">👋</div>
          <div class="state-title">Sign out?</div>
          <div class="state-desc">You're about to sign out of the admin panel. Make sure any unsaved changes have been saved before leaving.</div>

          <div class="session-box">
            <div class="session-av"><?= htmlspecialchars($initials) ?></div>
            <div>
              <div class="session-name"><?= htmlspecialchars($_SESSION['admin_name'] ?? '') ?></div>
              <div class="session-role"><?= htmlspecialchars($roleName) ?></div>
            </div>
          </div>

          <button class="btn btn-logout" onclick="startLogout()">
            <i class="bi bi-box-arrow-right"></i> Yes, Sign Me Out
          </button>
          <button class="btn btn-cancel" onclick="goBack()">
            <i class="bi bi-arrow-left"></i> Cancel, Go Back
          </button>
        </div>

        <!-- Session stats -->
        <div class="stats-strip">
          <div class="stat-strip-item"><div class="stat-strip-val">3h 24m</div><div class="stat-strip-lbl">Session Time</div></div>
          <div class="stat-strip-item"><div class="stat-strip-val">12</div><div class="stat-strip-lbl">Actions Done</div></div>
          <div class="stat-strip-item"><div class="stat-strip-val">3</div><div class="stat-strip-lbl">Approved</div></div>
        </div>
      </div>

      <!-- STATE 2: Loading -->
      <div class="state" id="stateLoading">
        <div class="card-body">
          <div class="logout-icon loading">
            <div class="spinner" style="width:32px;height:32px;border-width:3px;"></div>
          </div>
          <div class="state-title">Signing you out…</div>
          <div class="state-desc">Ending your session securely.</div>

          <div class="progress-wrap">
            <div class="progress-track"><div class="progress-fill" id="progressFill"></div></div>
            <div class="progress-label" id="progressLabel">Clearing session data…</div>
          </div>
        </div>
      </div>

      <!-- STATE 3: Done -->
      <div class="state" id="stateDone">
        <div class="card-body">
          <div class="check-circle"><div class="check-icon">✓</div></div>
          <div class="state-title">You're signed out</div>
          <div class="state-desc">Your session has been securely ended. Have a great day!</div>

          <button class="btn btn-login" onclick="window.location.href='login.php'">
            <i class="bi bi-arrow-right-circle"></i> Sign Back In
          </button>
          <button class="btn btn-cancel" onclick="window.location.href='../index.php'">
            <i class="bi bi-house"></i> Back to Website
          </button>

          <div class="countdown">Redirecting to login in <span id="cdNum">5</span> seconds…</div>
        </div>
      </div>

    </div>

    <!-- Below card -->
    <div class="below-card">
      <a href="../index.php">← Back to website</a>
      &nbsp;·&nbsp;
      <a href="login.php">Sign in as different user</a>
    </div>

  </div>

  <script>
    // Floating dots
    const dots = document.getElementById('bgDots');
    for(let i=0;i<14;i++){
      const d=document.createElement('div');
      d.className='dot';
      const size=Math.random()*80+20;
      d.style.cssText=`width:${size}px;height:${size}px;left:${Math.random()*100}%;animation-duration:${Math.random()*20+15}s;animation-delay:${Math.random()*20}s;`;
      dots.appendChild(d);
    }

    function goBack() { history.back(); }

    function setState(id) {
      document.querySelectorAll('.state').forEach(s=>s.classList.remove('active'));
      document.getElementById(id).classList.add('active');
    }

    const CSRF = <?= json_encode($_SESSION['csrf']) ?>;

    async function startLogout() {
      setState('stateLoading');

      try {
        const res = await fetch('logout.php', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
          body: new URLSearchParams({ csrf: CSRF })
        });
        if (!res.ok) throw new Error('logout failed');
      } catch (e) {
        setState('stateConfirm');
        alert('Could not sign you out. Please try again.');
        return;
      }


      const steps = [
        {pct:20,  label:'Clearing session data…',     delay:0},
        {pct:45,  label:'Revoking access tokens…',    delay:300},
        {pct:70,  label:'Syncing with server…',       delay:600},
        {pct:90,  label:'Cleaning up cookies…',       delay:900},
        {pct:100, label:'Done!',                       delay:1200},
      ];

      steps.forEach(({pct, label, delay}) => {
        setTimeout(() => {
          document.getElementById('progressFill').style.width = pct + '%';
          document.getElementById('progressLabel').textContent = label;
        }, delay);
      });

      setTimeout(() => {
        setState('stateDone');
        startCountdown();
        // In real app: window.location.href = 'login.php';
      }, 1500);
    }

    function startCountdown() {
      let n = 5;
      document.getElementById('cdNum').textContent = n;
      const t = setInterval(() => {
        n--;
        document.getElementById('cdNum').textContent = n;
        if (n <= 0) {
          clearInterval(t);
          window.location.href = 'login.php';
        }
      }, 1000);
    }
  </script>
</body>
</html>