// ── DATA ──
let categories = [
    {id:1, name:'Main Courses', slug:'main-courses', desc:'Hearty mains that satisfy every craving.',        icon:'🍽️', color:'#F4C430', count:82,  active:true},
    {id:2, name:'Desserts',     slug:'desserts',     desc:'Sweet finishes and indulgent treats.',             icon:'🍰', color:'#f97316', count:54,  active:true},
    {id:3, name:'Salads',       slug:'salads',       desc:'Fresh, vibrant salads for every occasion.',        icon:'🥗', color:'#3b82f6', count:47,  active:true},
    {id:4, name:'Breakfast',    slug:'breakfast',    desc:'Rise and shine with these morning favourites.',    icon:'🌅', color:'#22c55e', count:38,  active:true},
    {id:5, name:'Appetizers',   slug:'appetizers',   desc:'Perfect starters to kick off any meal.',          icon:'🥨', color:'#a855f7', count:17,  active:true},
    {id:6, name:'Soups',        slug:'soups',        desc:'Warm and comforting soups for every season.',     icon:'🍲', color:'#ec4899', count:10,  active:false},
];

const ICONS = ['🍽️','🥗','🍰','🌅','🥨','🍲','🥘','🍞','🍓','🥞','🍗','🥙','🍩','🥚','🧆','🫕','🫔','🫛','🫙','🧁'];
const COLORS = ['#F4C430','#f97316','#3b82f6','#22c55e','#a855f7','#ec4899','#ef4444','#14b8a6','#8b5cf6','#f59e0b','#5C3D2E','#64748b'];

let editingId  = null;
let deleteId   = null;
let totalRecipes = categories.reduce((a,c) => a + c.count, 0);

// ── RENDER ICON PICKER ──
function buildIconPicker() {
    const p = document.getElementById('iconPicker');
    p.innerHTML = ICONS.map(e => `
    <div class="icon-opt ${document.getElementById('catIcon').value===e?'selected':''}" onclick="selectIcon(this,'${e}')">${e}</div>
    `).join('');
}

function selectIcon(el, emoji) {
    document.querySelectorAll('.icon-opt').forEach(e => e.classList.remove('selected'));
    el.classList.add('selected');
    document.getElementById('catIcon').value = emoji;
}

// ── RENDER COLOR PICKER ──
function buildColorPicker() {
    const p = document.getElementById('colorPicker');
    const current = document.getElementById('catColor').value;
    p.innerHTML = COLORS.map(c => `
    <div class="color-opt ${current===c?'selected':''}" style="background:${c};" onclick="selectColor(this,'${c}')"></div>
    `).join('');
}

function selectColor(el, color) {
    document.querySelectorAll('.color-opt').forEach(e => e.classList.remove('selected'));
    el.classList.add('selected');
    document.getElementById('catColor').value = color;
}

// ── AUTO SLUG ──
function autoSlug() {
    const name = document.getElementById('catName').value;
    document.getElementById('catSlug').value = name.toLowerCase().replace(/[^a-z0-9]+/g,'-').replace(/^-|-$/g,'');
}

// ── RENDER TABLE ──
function renderTable() {
    const search = document.getElementById('catSearch').value.toLowerCase();
    const tbody  = document.getElementById('catTableBody');
    const data   = categories.filter(c => c.name.toLowerCase().includes(search) || c.slug.includes(search));
    const max    = Math.max(...categories.map(c => c.count), 1);

    if (!data.length) {
    tbody.innerHTML = `<tr class="empty-row"><td colspan="6"><i class="bi bi-tags" style="font-size:2rem;display:block;margin-bottom:0.5rem;opacity:0.3;"></i>No categories found.</td></tr>`;
    return;
    }

    tbody.innerHTML = data.map(c => `
    <tr draggable="true" data-id="${c.id}" ondragstart="dragStart(event,${c.id})" ondragover="dragOver(event)" ondrop="drop(event,${c.id})" ondragleave="dragLeave(event)">
        <td><i class="bi bi-grip-vertical" style="color:var(--text-muted);font-size:0.9rem;cursor:grab;"></i></td>
        <td>
        <div class="cat-icon-cell">
            <div class="cat-icon" style="background:${c.color}20;border-color:${c.color}40;">${c.icon}</div>
            <div class="cat-name-cell">
            <div class="cat-name">${c.name}</div>
            <div class="cat-slug">/${c.slug}</div>
            </div>
        </div>
        </td>
        <td style="font-family:'Playfair Display',serif;font-size:1rem;font-weight:700;color:var(--bark-dark);">${c.count}</td>
        <td>
        <div class="progress-wrap">
            <div class="progress-track">
            <div class="progress-fill" style="width:${Math.round(c.count/max*100)}%;background:${c.color};"></div>
            </div>
            <div class="progress-label">${Math.round(c.count/totalRecipes*100)}% of total</div>
        </div>
        </td>
        <td>
        <label class="switch">
            <input type="checkbox" ${c.active?'checked':''} onchange="toggleActive(${c.id},this)">
            <span class="slider"></span>
        </label>
        </td>
        <td>
        <div class="cat-actions">
            <button class="aib" title="Edit" onclick="editCategory(${c.id})"><i class="bi bi-pencil"></i></button>
            <button class="aib" title="View recipes"><i class="bi bi-eye"></i></button>
            <button class="aib del" title="Delete" onclick="openDeleteModal(${c.id})"><i class="bi bi-trash3"></i></button>
        </div>
        </td>
    </tr>
    `).join('');

    document.getElementById('totalCats').textContent = categories.length;
    document.getElementById('activeCatCount').textContent = categories.filter(c=>c.active).length;
}

// ── TOGGLE ACTIVE ──
function toggleActive(id, cb) {
    const cat = categories.find(c => c.id === id);
    if (cat) { cat.active = cb.checked; renderTable(); showToast(`${cat.name} ${cat.active?'enabled':'disabled'}.`); }
}

// ── SAVE CATEGORY ──
function saveCategory() {
    const name  = document.getElementById('catName').value.trim();
    const slug  = document.getElementById('catSlug').value.trim();
    const desc  = document.getElementById('catDesc').value.trim();
    const icon  = document.getElementById('catIcon').value;
    const color = document.getElementById('catColor').value;
    const active = document.getElementById('catActive').checked;

    if (!name) { document.getElementById('catName').focus(); showToast('Please enter a category name.','danger'); return; }

    if (editingId !== null) {
    const cat = categories.find(c => c.id === editingId);
    if (cat) { Object.assign(cat, {name, slug, desc, icon, color, active}); }
    showToast(`"${name}" updated successfully!`,'success');
    } else {
    categories.push({ id: Date.now(), name, slug: slug||name.toLowerCase().replace(/[^a-z0-9]+/g,'-'), desc, icon, color, count:0, active });
    showToast(`"${name}" created!`,'success');
    }

    resetForm();
    renderTable();
}

// ── EDIT ──
function editCategory(id) {
    const cat = categories.find(c => c.id === id);
    if (!cat) return;
    editingId = id;
    document.getElementById('catName').value  = cat.name;
    document.getElementById('catSlug').value  = cat.slug;
    document.getElementById('catDesc').value  = cat.desc;
    document.getElementById('catIcon').value  = cat.icon;
    document.getElementById('catColor').value = cat.color;
    document.getElementById('catActive').checked = cat.active;
    document.getElementById('formTitle').textContent  = 'Edit Category';
    document.getElementById('saveBtnText').textContent = 'Update Category';
    document.getElementById('cancelEditBtn').style.display = '';
    buildIconPicker();
    buildColorPicker();
    document.getElementById('formCard').scrollIntoView({behavior:'smooth',block:'nearest'});
}

function openAddModal() {
    resetForm();
    document.getElementById('catName').focus();
}

function resetForm() {
    editingId = null;
    ['catName','catSlug','catDesc'].forEach(id => document.getElementById(id).value = '');
    document.getElementById('catIcon').value  = '🍽️';
    document.getElementById('catColor').value = '#F4C430';
    document.getElementById('catActive').checked = true;
    document.getElementById('formTitle').textContent   = 'Add Category';
    document.getElementById('saveBtnText').textContent  = 'Save Category';
    document.getElementById('cancelEditBtn').style.display = 'none';
    buildIconPicker();
    buildColorPicker();
}

// ── DELETE ──
function openDeleteModal(id) {
    deleteId = id;
    const cat = categories.find(c => c.id === id);
    if (!cat) return;
    document.getElementById('deleteIcon').textContent = cat.icon;
    document.getElementById('deleteName').textContent = cat.name;
    document.getElementById('deleteInfo').textContent = `${cat.count} recipes will become uncategorised.`;
    document.getElementById('deleteModal').classList.add('open');
}

function confirmDelete() {
    const cat = categories.find(c => c.id === deleteId);
    if (cat) {
    categories = categories.filter(c => c.id !== deleteId);
    renderTable();
    showToast(`"${cat.name}" deleted.`,'danger');
    }
    closeDeleteModalDirect();
}

function closeDeleteModal(e) { if (e.target === document.getElementById('deleteModal')) closeDeleteModalDirect(); }
function closeDeleteModalDirect() { document.getElementById('deleteModal').classList.remove('open'); deleteId = null; }

// ── DRAG & DROP ──
let dragId = null;
function dragStart(e, id) { dragId = id; e.dataTransfer.effectAllowed = 'move'; }
function dragOver(e) { e.preventDefault(); e.currentTarget.classList.add('drag-over'); }
function dragLeave(e) { e.currentTarget.classList.remove('drag-over'); }
function drop(e, targetId) {
    e.currentTarget.classList.remove('drag-over');
    if (dragId === targetId) return;
    const fromIdx = categories.findIndex(c => c.id === dragId);
    const toIdx   = categories.findIndex(c => c.id === targetId);
    const [moved] = categories.splice(fromIdx, 1);
    categories.splice(toIdx, 0, moved);
    renderTable();
    showToast('Order saved.','info');
}

// ── SIDEBAR ──
function toggleSidebar() { document.getElementById('sidebar').classList.toggle('open'); }

// ── TOAST ──
function showToast(msg, type='success') {
    const t = document.createElement('div');
    const bg  = type==='danger' ? 'var(--red)' : type==='info' ? 'var(--bark)' : 'var(--bark-dark)';
    const col = type==='danger' ? 'white' : 'var(--gold)';
    t.style.cssText = `position:fixed;bottom:1.5rem;right:1.5rem;z-index:9999;background:${bg};color:${col};padding:0.75rem 1.25rem;border-radius:12px;font-family:'DM Sans',sans-serif;font-size:0.875rem;font-weight:600;box-shadow:var(--shadow-md);animation:fadeUp 0.3s ease both;`;
    t.textContent = msg;
    document.body.appendChild(t);
    setTimeout(() => t.remove(), 3000);
}

// ── INIT ──
buildIconPicker();
buildColorPicker();
renderTable();
