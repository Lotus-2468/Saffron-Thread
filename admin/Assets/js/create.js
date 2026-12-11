// ── Image Preview ──
function previewImage(e) {
    const file = e.target.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = (ev) => {
    document.getElementById('previewImg').src = ev.target.result;
    document.getElementById('imgPreview').style.display = 'block';
    document.getElementById('uploadArea').style.display = 'none';
    };
    reader.readAsDataURL(file);
}

function removeImage() {
    document.getElementById('previewImg').src = '';
    document.getElementById('imgPreview').style.display = 'none';
    document.getElementById('uploadArea').style.display = 'block';
}

// ── Difficulty ──
function setDiff(btn) {
    document.querySelectorAll('.diff-btn').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
}

// ── Status dot color ──
function updateStatusDot(sel) {
    const dot = sel.previousElementSibling;
    const colors = { published: 'var(--green)', draft: 'var(--text-muted)', pending: '#f97316' };
    dot.style.background = colors[sel.value] || 'var(--green)';
}

// ── Ingredients ──
function addIngredient() {
    const list = document.getElementById('ingredientsList');
    const count = list.children.length + 1;

    const div = document.createElement('div');
    div.className = 'dynamic-item';

    div.innerHTML = `
        <span class="item-number">${count}</span>
        <input
            type="text"
            name="ingredients[]"
            placeholder="e.g. 1 cup milk"
            style="flex:1;"
        />
        <button type="button" class="remove-item-btn" onclick="removeItem(this)">
            <i class="bi bi-trash3"></i>
        </button>
    `;

    list.appendChild(div);
    div.querySelector('input').focus();
    renumberItems('ingredientsList');
}

// ── Steps ──
function addStep() {
    const list = document.getElementById('stepsList');
    const count = list.children.length + 1;

    const div = document.createElement('div');
    div.className = 'dynamic-item';
    div.style.alignItems = 'flex-start';

    div.innerHTML = `
        <span class="item-number" style="margin-top:0.6rem;">${count}</span>

        <textarea
            name="steps[]"
            placeholder="Describe this step clearly..."
            style="flex:1;min-height:72px;"
        ></textarea>

        <button type="button" class="remove-item-btn" onclick="removeItem(this)" style="margin-top:0.6rem;">
            <i class="bi bi-trash3"></i>
        </button>
    `;

    list.appendChild(div);
    div.querySelector('textarea').focus();
    renumberItems('stepsList');
}

function removeItem(btn) {
    const item = btn.closest('.dynamic-item');
    const list = item.parentElement;
    if (list.children.length <= 1) return;
    item.remove();
    renumberItems(list.id);
}

function renumberItems(listId) {
    const list = document.getElementById(listId);
    if (!list) return;
    list.querySelectorAll('.item-number').forEach((el, i) => el.textContent = i + 1);
}

// ── Tags ──
function handleTagInput(e) {
    if (e.key === 'Enter' || e.key === ',') {
    e.preventDefault();
    const input = e.target;
    const val = input.value.trim().replace(',', '');
    if (!val) return;
    const chip = document.createElement('span');
    chip.className = 'tag-chip';
    chip.innerHTML = `${val} <button onclick="removeTag(this)">✕</button>`;
    input.before(chip);
    input.value = '';
    }
}

function removeTag(btn) {
    btn.closest('.tag-chip').remove();
}

// ── Toolbar ──
document.querySelectorAll('.toolbar-btn').forEach(btn => {
    btn.addEventListener('click', () => {
    btn.classList.toggle('active');
    });
});

// ── Publish / Draft / Discard ──
function publishRecipe() {
    showToast('Recipe published successfully! 🎉', 'success');
}

function saveDraft() {
    showToast('Draft saved.', 'info');
}

function discardRecipe() {
    if (confirm('Discard this recipe? All unsaved changes will be lost.')) {
    window.location.href = 'recipes.php';
    }
}

// ── Toast ──
function showToast(msg, type) {
    const t = document.createElement('div');
    t.style.cssText = `
    position:fixed; bottom:1.5rem; right:1.5rem; z-index:9999;
    background:${type === 'success' ? 'var(--bark-dark)' : 'var(--bark)'};
    color:var(--gold); padding:0.75rem 1.25rem; border-radius:12px;
    font-family:'DM Sans',sans-serif; font-size:0.875rem; font-weight:600;
    box-shadow:var(--shadow-md); animation:fadeUp 0.3s ease both;
    display:flex; align-items:center; gap:0.5rem;
    `;
    t.textContent = msg;
    document.body.appendChild(t);
    setTimeout(() => t.remove(), 3000);
}