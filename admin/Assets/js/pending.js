let recipes = [
    {id:1, emoji:'🥗', title:'Italian Mozzarella & Tomato Salad', cat:'Salads',       author:'Amara S.',  role:'Editor',      time:'20 min',  serves:2, date:'May 14, 2026', submitted:'2 days ago', priority:'high',   desc:'A fresh and vibrant salad featuring creamy mozzarella, ripe cherry tomatoes, fragrant basil leaves, and a drizzle of premium extra-virgin olive oil.'},
    {id:2, emoji:'🍓', title:'Pink Strawberry Banana Smoothie',   cat:'Breakfast',    author:'Kyle D.',   role:'Contributor', time:'10 min',  serves:1, date:'May 13, 2026', submitted:'3 days ago', priority:'medium', desc:'A gorgeous pink smoothie made with fresh strawberries, ripe bananas, Greek yogurt, and a splash of almond milk. Perfect start to any morning.'},
    {id:3, emoji:'🥖', title:'Classic French Croissant Lunch',    cat:'Appetizers',   author:'James K.',  role:'Editor',      time:'3 hrs',   serves:8, date:'May 12, 2026', submitted:'4 days ago', priority:'medium', desc:'Buttery, flaky croissants made from scratch with a laminated dough technique. Filled with ham and gruyère for a classic French bistro experience.'},
    {id:4, emoji:'🍗', title:'Chicken with French Fries',         cat:'Main Courses', author:'Ngozi A.',  role:'Contributor', time:'1 hr',    serves:4, date:'May 11, 2026', submitted:'5 days ago', priority:'low',    desc:'Juicy seasoned fried chicken thighs served alongside perfectly crispy golden french fries. A crowd-pleasing comfort food classic for the whole family.'},
    {id:5, emoji:'🍌', title:'Banana with Dark Chocolate Sauce',  cat:'Desserts',     author:'Kyle D.',   role:'Contributor', time:'15 min',  serves:2, date:'May 10, 2026', submitted:'6 days ago', priority:'low',    desc:'Caramelised banana slices drizzled with a rich, silky dark chocolate ganache and topped with crushed toasted hazelnuts. Simple yet indulgent.'},
];

let selected = new Set();
let activeCat = 'all';

function priorityBadge(p) {
    const map = { high: 'badge-rejected', medium: 'badge-pending', low: 'badge badge-cat' };
    const label = p.charAt(0).toUpperCase() + p.slice(1);
    return `<span class="badge ${p==='high'?'badge-rejected':p==='medium'?'badge-pending':'badge-cat'}">${label} Priority</span>`;
}

function getFiltered() {
    const s  = document.getElementById('pendingSearch').value.toLowerCase();
    const cat = document.getElementById('catFilter').value;
    const pri = document.getElementById('priorityFilter').value;
    const sort = document.getElementById('sortFilter').value;

    let data = recipes.filter(r => {
    const ms  = r.title.toLowerCase().includes(s) || r.author.toLowerCase().includes(s);
    const mc  = (cat === 'all' && activeCat === 'all') || r.cat === cat || (activeCat !== 'all' && r.cat === activeCat && cat === 'all');
    const mp  = pri === 'all' || r.priority === pri;
    return ms && mc && mp;
    });

    if (sort === 'az') data.sort((a,b) => a.title.localeCompare(b.title));
    else if (sort === 'oldest') data.reverse();
    return data;
}

function renderPending() {
    const data = getFiltered();
    const grid = document.getElementById('pendingGrid');
    document.getElementById('countLabel').textContent = `${data.length} recipe${data.length !== 1 ? 's' : ''}`;

    if (!data.length) {
    grid.innerHTML = `
        <div class="empty-state">
        <div class="empty-icon">✅</div>
        <h3>All caught up!</h3>
        <p>No pending recipes match your current filters.</p>
        </div>`;
    return;
    }

    grid.innerHTML = data.map(r => `
    <div class="pending-card" id="card-${r.id}">
        <div class="pc-inner">
        <div class="pc-strip ${r.priority}"></div>
        <div class="pc-thumb">${r.emoji}</div>
        <div class="pc-body">
            <div class="pc-top">
            <div style="flex:1;min-width:0;">
                <div class="pc-meta">
                <span class="badge badge-cat">${r.cat}</span>
                ${priorityBadge(r.priority)}
                <span class="badge badge-pending">Pending</span>
                </div>
                <div class="pc-title">${r.title}</div>
                <div class="pc-desc">${r.desc}</div>
                <div class="pc-info-row">
                <div class="pc-author">
                    <div class="pc-author-avatar">${r.author[0]}</div>
                    <div>
                    <div class="pc-author-name">${r.author}</div>
                    <div class="pc-author-role">${r.role}</div>
                    </div>
                </div>
                <div class="pc-info-item"><i class="bi bi-stopwatch"></i> ${r.time}</div>
                <div class="pc-info-item"><i class="bi bi-people"></i> Serves ${r.serves}</div>
                <div class="pc-info-item"><i class="bi bi-clock"></i> Submitted ${r.submitted}</div>
                </div>
            </div>
            <div class="pc-actions">
                <input type="checkbox" ${selected.has(r.id)?'checked':''} onchange="toggleSel(this,${r.id})" style="accent-color:var(--gold);width:16px;height:16px;cursor:pointer;margin-bottom:0.5rem;">
                <button class="aib" title="Preview" onclick="openModal(${r.id})"><i class="bi bi-eye"></i></button>
                <button class="aib" title="Edit"><i class="bi bi-pencil"></i></button>
            </div>
            </div>
        </div>
        </div>
        <div class="pc-actions-row">
        <button class="btn btn-approve btn-sm" onclick="approveRecipe(${r.id})">
            <i class="bi bi-check-lg"></i> Approve
        </button>
        <button class="btn btn-reject btn-sm" onclick="rejectRecipe(${r.id})">
            <i class="bi bi-x-lg"></i> Reject
        </button>
        <button class="btn btn-ghost btn-sm" onclick="openModal(${r.id})">
            <i class="bi bi-eye"></i> Preview
        </button>
        <div style="margin-left:auto;display:flex;align-items:center;gap:0.4rem;">
            <span class="priority-dot ${r.priority}"></span>
            <span class="priority-label ${r.priority}">${r.priority.charAt(0).toUpperCase()+r.priority.slice(1)} Priority</span>
        </div>
        </div>
    </div>
    `).join('');
}

// ── Approve / Reject ──
function approveRecipe(id) {
    const card = document.getElementById(`card-${id}`);
    card.classList.add('removing');
    setTimeout(() => {
    recipes = recipes.filter(r => r.id !== id);
    selected.delete(id);
    renderPending();
    updateBulk();
    updateCounts();
    showToast('Recipe approved and published! 🎉', 'success');
    }, 350);
}

function rejectRecipe(id) {
    const card = document.getElementById(`card-${id}`);
    card.classList.add('removing');
    setTimeout(() => {
    recipes = recipes.filter(r => r.id !== id);
    selected.delete(id);
    renderPending();
    updateBulk();
    updateCounts();
    showToast('Recipe rejected and author notified.', 'danger');
    }, 350);
}

function approveAll() {
    if (!recipes.length) return;
    if (!confirm(`Approve all ${recipes.length} pending recipes?`)) return;
    recipes = [];
    selected.clear();
    renderPending();
    updateBulk();
    updateCounts();
    showToast('All recipes approved! 🎉', 'success');
}

function bulkAction(action) {
    if (!selected.size) return;
    const ids = [...selected];
    ids.forEach(id => {
    const card = document.getElementById(`card-${id}`);
    if (card) card.classList.add('removing');
    });
    setTimeout(() => {
    recipes = recipes.filter(r => !ids.includes(r.id));
    selected.clear();
    renderPending();
    updateBulk();
    updateCounts();
    showToast(action === 'approve' ? `${ids.length} recipes approved! 🎉` : `${ids.length} recipes rejected.`, action === 'approve' ? 'success' : 'danger');
    }, 350);
}

function updateCounts() {
    const count = recipes.length;
    document.getElementById('statPending').textContent = count;
    const badge = document.getElementById('sidebarBadge');
    badge.textContent = count;
    badge.style.display = count > 0 ? '' : 'none';
}

// ── Selection ──
function toggleSel(cb, id) {
    if (cb.checked) selected.add(id); else selected.delete(id);
    updateBulk();
}

function clearSel() {
    selected.clear();
    renderPending();
    updateBulk();
}

function updateBulk() {
    document.getElementById('bulkCount').textContent = `${selected.size} selected`;
    document.getElementById('bulkBar').classList.toggle('visible', selected.size > 0);
}

// ── Category filter ──
function filterCat(el, cat) {
    document.querySelectorAll('.cat-nav-item').forEach(e => e.classList.remove('active'));
    el.classList.add('active');
    activeCat = cat;
    document.getElementById('catFilter').value = 'all';
    renderPending();
}

// ── Modal ──
function openModal(id) {
    const r = recipes.find(x => x.id === id);
    if (!r) return;
    document.getElementById('modalImg').textContent = r.emoji;
    document.getElementById('modalTitle').textContent = 'Recipe Preview';
    document.getElementById('modalMeta').innerHTML = `<span class="badge badge-cat">${r.cat}</span> ${priorityBadge(r.priority)}`;
    document.getElementById('modalRecipeTitle').textContent = r.title;
    document.getElementById('modalDesc').textContent = r.desc;
    document.getElementById('modalDetails').innerHTML = `
    <div class="modal-detail-item"><div class="modal-detail-label">Author</div><div class="modal-detail-val">${r.author} · ${r.role}</div></div>
    <div class="modal-detail-item"><div class="modal-detail-label">Cook Time</div><div class="modal-detail-val">${r.time}</div></div>
    <div class="modal-detail-item"><div class="modal-detail-label">Servings</div><div class="modal-detail-val">${r.serves} people</div></div>
    <div class="modal-detail-item"><div class="modal-detail-label">Submitted</div><div class="modal-detail-val">${r.submitted}</div></div>
    `;
    document.getElementById('modalNotes').value = '';
    document.getElementById('modalFooter').innerHTML = `
    <button class="btn btn-ghost" onclick="closeModalDirect()">Cancel</button>
    <button class="btn btn-reject" onclick="closeModalDirect();rejectRecipe(${r.id})"><i class="bi bi-x-lg"></i> Reject</button>
    <button class="btn btn-approve" onclick="closeModalDirect();approveRecipe(${r.id})"><i class="bi bi-check-lg"></i> Approve & Publish</button>
    `;
    document.getElementById('modal').classList.add('open');
}

function closeModal(e) {
    if (e.target === document.getElementById('modal')) closeModalDirect();
}

function closeModalDirect() {
    document.getElementById('modal').classList.remove('open');
}

// ── Sidebar ──
function toggleSidebar() { document.getElementById('sidebar').classList.toggle('open'); }

// ── Toast ──
function showToast(msg, type = 'success') {
    const t = document.createElement('div');
    const bg = type === 'danger' ? 'var(--red)' : type === 'success' ? 'var(--bark-dark)' : 'var(--bark)';
    const col = type === 'danger' ? 'white' : 'var(--gold)';
    t.style.cssText = `position:fixed;bottom:1.5rem;right:1.5rem;z-index:9999;background:${bg};color:${col};padding:0.75rem 1.25rem;border-radius:12px;font-family:'DM Sans',sans-serif;font-size:0.875rem;font-weight:600;box-shadow:var(--shadow-md);animation:fadeUp 0.3s ease both;display:flex;align-items:center;gap:0.5rem;`;
    t.textContent = msg;
    document.body.appendChild(t);
    setTimeout(() => t.remove(), 3500);
}

// Init
renderPending();
