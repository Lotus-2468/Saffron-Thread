// ── Floating dots ──
const dotsContainer = document.getElementById('bgDots');
for (let i = 0; i < 18; i++) {
    const d = document.createElement('div');
    d.className = 'dot';
    const size = Math.random() * 80 + 20;
    d.style.cssText = `
    width: ${size}px;
    height: ${size}px;
    left: ${Math.random() * 100}%;
    animation-duration: ${Math.random() * 20 + 15}s;
    animation-delay: ${Math.random() * 20}s;
    `;
    dotsContainer.appendChild(d);
}

// ── Password toggle ──
function togglePw() {
    const input = document.getElementById('password');
    const icon  = document.getElementById('pwIcon');
    if (input.type === 'password') {
    input.type = 'text';
    icon.className = 'bi bi-eye-slash';
    } else {
    input.type = 'password';
    icon.className = 'bi bi-eye';
    }
}

// ── Validation ──
// function validateEmail(v) { return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v); }

// function showFieldError(field) {
//     document.getElementById(field).classList.add('error');
//     document.getElementById(field + 'Error').classList.add('visible');
// }

// function clearError(field) {
//     document.getElementById(field).classList.remove('error');
//     document.getElementById(field + 'Error').classList.remove('visible');
//     const alertBox = document.getElementById('alertBox');
//     if (alertBox) {
//         alertBox.classList.remove('visible');
//     }
// }

// ── Login handler ──
// function handleLogin(e) {
//     e.preventDefault();
//     const email    = document.getElementById('email').value.trim();
//     const password = document.getElementById('password').value;
//     let valid = true;

//     if (!validateEmail(email)) { showFieldError('email');    valid = false; }
//     if (password.length < 6)   { showFieldError('password'); valid = false; }
//     if (!valid) return;

//     // Submit form to PHP for real login handling
//     document.getElementById('loginForm').submit();
// }

// ── SSO ──
// function ssoLogin(provider) {
//     showToast(`Redirecting to ${provider}…`);
// }

// ── Toast ──
function showToast(msg) {
    const t = document.createElement('div');
    t.style.cssText = `position:fixed;bottom:1.5rem;left:50%;transform:translateX(-50%);z-index:9999;background:var(--bark-dark);color:var(--gold);padding:0.7rem 1.4rem;border-radius:30px;font-family:'DM Sans',sans-serif;font-size:0.85rem;font-weight:600;box-shadow:0 8px 24px rgba(0,0,0,0.3);animation:fadeUp 0.3s ease both;border:1px solid rgba(244,196,48,0.2);white-space:nowrap;`;
    t.textContent = msg;
    document.body.appendChild(t);
    setTimeout(() => t.remove(), 3000);
}

// Shake keyframe
const style = document.createElement('style');
style.textContent = `@keyframes shake{0%,100%{transform:translateX(0)}20%{transform:translateX(-8px)}40%{transform:translateX(8px)}60%{transform:translateX(-5px)}80%{transform:translateX(5px)}}`;
document.head.appendChild(style);
