// ── Data ──
const recipes = [
    { id:1,  emoji:'🍞', title:'60-Minute Homemade Bread',          cat:'Appetizers',  author:'James K.',  time:'1 hr',       status:'published', date:'May 7, 2025',  featured:true  },
    { id:2,  emoji:'🥗', title:'Paleo Grilled Chicken Salad',       cat:'Salads',      author:'Amara S.',  time:'45 min',     status:'pending',   date:'May 7, 2025',  featured:false },
    { id:3,  emoji:'🍰', title:'Gâteau Marbré Chocolat-Vanille',    cat:'Desserts',    author:'Ngozi A.',  time:'2 hrs',      status:'published', date:'May 5, 2025',  featured:true  },
    { id:4,  emoji:'🍓', title:'Strawberry Banana Smoothie',        cat:'Breakfast',   author:'Kyle D.',   time:'10 min',     status:'pending',   date:'May 6, 2025',  featured:false },
    { id:5,  emoji:'🥘', title:'Real Italian Pasta',                cat:'Main Courses',author:'James K.',  time:'2 hrs 30 min',status:'published',date:'May 4, 2025',  featured:false },
    { id:6,  emoji:'🥗', title:'Italian Mozzarella & Tomato Salad', cat:'Salads',      author:'Amara S.',  time:'20 min',     status:'draft',     date:'May 3, 2025',  featured:false },
    { id:7,  emoji:'🍗', title:'Chicken with French Fries',         cat:'Main Courses',author:'Ngozi A.',  time:'1 hr 5 min', status:'published', date:'May 2, 2025',  featured:false },
    { id:8,  emoji:'🍌', title:'Banana with Chocolate Sauce',       cat:'Desserts',    author:'Kyle D.',   time:'30 min',     status:'published', date:'May 1, 2025',  featured:true  },
    { id:9,  emoji:'🌅', title:'Classic French Croissant',          cat:'Breakfast',   author:'James K.',  time:'3 hrs',      status:'draft',     date:'Apr 30, 2025', featured:false },
    { id:10, emoji:'🍲', title:'Hearty Tomato Basil Soup',          cat:'Soups',       author:'Amara S.',  time:'50 min',     status:'published', date:'Apr 28, 2025', featured:false },
];

const statusBadge = { published: 'badge-approved', pending: 'badge-pending', draft: 'badge-draft' };
const statusLabel = { published: 'Published', pending: 'Pending', draft: 'Draft' };

let selected = new Set();
let currentView = 'table';

// ── Render Table ──
function renderTable(data) {
    const tbody = document.getElementById('recipesBody');
    tbody.innerHTML = data.map(r => `
    <tr data-id="${r.id}">
        <td><input type="checkbox" class="row-check" data-id="${r.id}" onchange="toggleSelect(${r.id},this)"></td>
        <td>
        <div class="recipe-thumb">
            <div class="recipe-img">${r.emoji}</div>
            <div>
            <div class="recipe-title-cell">${r.title}</div>
            <div class="recipe-meta-cell">
                ${r.featured ? '<span class="badge badge-cat" style="font-size:0.65rem;padding:1px 6px;">⭐ Featured</span>' : ''}
            </div>
            </div>
        </div>
        </td>
        <td><span class="badge badge-cat">${r.cat}</span></td>
        <td>
        <div class="author-cell">
            <div class="author-ava">${r.author.charAt(0)}</div>
            <span style="font-size:0.82rem;color:var(--text-sub);">${r.author}</span>
        </div>
        </td>
        <td style="font-size:0.82rem;color:var(--text-muted);white-space:nowrap;"><i class="bi bi-stopwatch" style="margin-right:3px;"></i>${r.time}</td>
        <td><span class="badge ${statusBadge[r.status]}">${statusLabel[r.status]}</span></td>
        <td style="font-size:0.78rem;color:var(--text-muted);white-space:nowrap;">${r.date}</td>
        <td>
        <div class="action-cell">
            <button class="icon-btn" title="View" onclick="viewRecipe(${r.id})"><i class="bi bi-eye"></i></button>
            <button class="icon-btn" title="Edit" onclick="editRecipe(${r.id})"><i class="bi bi-pencil"></i></button>
            <div class="dropdown">
            <button class="icon-btn" title="More" onclick="toggleDropdown(this)"><i class="bi bi-three-dots-vertical"></i></button>
            <div class="dropdown-menu">
                <a class="dropdown-item" href="#"><i class="bi bi-star"></i> Feature</a>
                <a class="dropdown-item" href="#"><i class="bi bi-check-circle"></i> Approve</a>
                <a class="dropdown-item" href="#"><i class="bi bi-archive"></i> Archive</a>
                <div class="dropdown-divider"></div>
                <a class="dropdown-item danger" href="#" onclick="deleteRecipe(${r.id})"><i class="bi bi-trash3"></i> Delete</a>
            </div>
            </div>
        </div>
        </td>
    </tr>
    `).join('');
}

// ── Render Grid ──
function renderGrid(data) {
    const grid = document.getElementById('gridView');
    grid.innerHTML = data.map(r => `
    <div class="recipe-card">
        <div class="recipe-card-img">
        ${r.emoji}
        <div class="card-status"><span class="badge ${statusBadge[r.status]}">${statusLabel[r.status]}</span></div>
        </div>
        <div class="recipe-card-body">
        <div class="recipe-card-title">${r.title}</div>
        <div class="recipe-card-meta">
            <span><i class="bi bi-stopwatch"></i> ${r.time}</span>
            <span><i class="bi bi-tag"></i> ${r.cat}</span>
        </div>
        <div class="recipe-card-footer">
            <div class="author-cell">
            <div class="author-ava">${r.author.charAt(0)}</div>
            <span style="font-size:0.75rem;color:var(--text-sub);">${r.author}</span>
            </div>
            <div style="display:flex;gap:0.3rem;">
            <button class="icon-btn" title="Edit" onclick="editRecipe(${r.id})"><i class="bi bi-pencil"></i></button>
            <button class="icon-btn danger" title="Delete" onclick="deleteRecipe(${r.id})"><i class="bi bi-trash3"></i></button>
            </div>
        </div>
        </div>
    </div>
    `).join('');
}

// ── Init ──
renderTable(recipes);
renderGrid(recipes);

// ── View Toggle ──
function setView(v) {
    currentView = v;
    const tableView = document.getElementById('tableView');
    const gridView  = document.getElementById('gridView');
    document.getElementById('tableViewBtn').classList.toggle('active', v === 'table');
    document.getElementById('gridViewBtn').classList.toggle('active',  v === 'grid');
    tableView.style.display = v === 'table' ? 'block' : 'none';
    gridView.style.display  = v === 'grid'  ? 'grid'  : 'none';
}

// ── Filter Table ──
function filterTable() {
    const q = document.getElementById('recipeSearch').value.toLowerCase();
    const filtered = recipes.filter(r =>
    r.title.toLowerCase().includes(q) ||
    r.cat.toLowerCase().includes(q) ||
    r.author.toLowerCase().includes(q)
    );
    renderTable(filtered);
    renderGrid(filtered);
    document.getElementById('resultCount').textContent = `Showing ${filtered.length} of ${recipes.length}`;
}

// ── Category Filter ──
function filterCat(btn, cat) {
    document.querySelectorAll('.cat-nav-item').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    const filtered = cat === 'all' ? recipes : recipes.filter(r => r.cat.toLowerCase().replace(' ','').includes(cat.replace(' ','')));
    renderTable(filtered);
    renderGrid(filtered);
}

// ── Selection ──
function toggleSelect(id, cb) {
    cb.checked ? selected.add(id) : selected.delete(id);
    updateBulkBar();
}

function toggleSelectAll(cb) {
    document.querySelectorAll('.row-check').forEach(c => {
    c.checked = cb.checked;
    cb.checked ? selected.add(+c.dataset.id) : selected.delete(+c.dataset.id);
    });
    updateBulkBar();
}

function selectAll() {
    document.getElementById('selectAllBox').checked = true;
    toggleSelectAll(document.getElementById('selectAllBox'));
}

function clearSelection() {
    selected.clear();
    document.querySelectorAll('.row-check').forEach(c => c.checked = false);
    document.getElementById('selectAllBox').checked = false;
    updateBulkBar();
}

function updateBulkBar() {
    const bar = document.getElementById('bulkBar');
    document.getElementById('bulkCount').textContent = `${selected.size} selected`;
    bar.classList.toggle('visible', selected.size > 0);
}

// ── Actions ──
function viewRecipe(id) { showToast('Opening recipe preview...', 'info'); }
function editRecipe(id) { window.location.href = `create-recipe.php?id=${id}`; }

function deleteRecipe(id) {
    if (confirm('Delete this recipe? This cannot be undone.')) {
    showToast('Recipe deleted.', 'danger');
    }
}

function bulkApprove() { showToast(`${selected.size} recipes approved.`, 'success'); clearSelection(); }
function bulkDelete()  {
    if (confirm(`Delete ${selected.size} recipes? This cannot be undone.`)) {
    showToast(`${selected.size} recipes deleted.`, 'danger');
    clearSelection();
    }
}

// ── Dropdown ──
function toggleDropdown(btn) {
    const menu = btn.nextElementSibling;
    document.querySelectorAll('.dropdown-menu.open').forEach(m => { if (m !== menu) m.classList.remove('open'); });
    menu.classList.toggle('open');
}

document.addEventListener('click', e => {
    if (!e.target.closest('.dropdown')) {
    document.querySelectorAll('.dropdown-menu.open').forEach(m => m.classList.remove('open'));
    }
});

// ── Sidebar ──
function toggleSidebar() { document.getElementById('sidebar').classList.toggle('open'); }

// ── Toast ──
function showToast(msg, type) {
    const colors = { success:'var(--bark-dark)', info:'var(--bark)', danger:'#7f1d1d' };
    const t = document.createElement('div');
    t.style.cssText = `position:fixed;bottom:1.5rem;right:1.5rem;z-index:9999;background:${colors[type]||'var(--bark)'};color:var(--gold);padding:0.75rem 1.25rem;border-radius:12px;font-family:'DM Sans',sans-serif;font-size:0.875rem;font-weight:600;box-shadow:var(--shadow-md);animation:fadeUp 0.3s ease both;`;
    t.textContent = msg;
    document.body.appendChild(t);
    setTimeout(() => t.remove(), 3000);
}
