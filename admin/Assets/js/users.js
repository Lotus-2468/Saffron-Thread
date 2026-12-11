
let editingId  = null;
let activeRoleFilter = 'all';

function roleBadge(r) {
    const m = {Admin:'badge-admin', Editor:'badge-editor', Contributor:'badge-contributor'};
    return `<span class="badge ${m[r]||'badge-contributor'}">${r}</span>`;
}

function statusBadge(s) {
    const m = {Active:'badge-active', Inactive:'badge-inactive', Suspended:'badge-suspended'};
    return `<span class="badge ${m[s]||'badge-inactive'}">${s}</span>`;
}

function avatarClass(r) {
    return r==='Admin'?'admin':r==='Editor'?'editor':'contributor';
}

function getFiltered() {
    const s = document.getElementById('userSearch').value.toLowerCase();
    const r = document.getElementById('roleFilter').value;
    return users.filter(u => {
    const ms = u.name.toLowerCase().includes(s) || u.email.toLowerCase().includes(s);
    const mr = (r==='all'&&activeRoleFilter==='all') || u.role===r || (activeRoleFilter!=='all'&&activeRoleFilter!=='active'&&activeRoleFilter!=='suspended'&&u.role===activeRoleFilter) || (activeRoleFilter==='active'&&u.status==='Active') || (activeRoleFilter==='suspended'&&u.status==='Suspended');
    return ms && mr;
    });
}

function renderUsers() {
    const data = getFiltered();
    const tbody = document.getElementById('userTableBody');
    if (!data.length) {
    tbody.innerHTML = `<tr><td colspan="7" style="text-align:center;padding:2.5rem;color:var(--text-muted);font-size:0.875rem;"><i class="bi bi-people" style="font-size:2rem;display:block;margin-bottom:0.5rem;opacity:0.3;"></i>No users found.</td></tr>`;
    return;
    }
    tbody.innerHTML = data.map(u => `
    <tr>
        <td><input type="checkbox" style="accent-color:var(--gold);cursor:pointer;"></td>
        <td>
        <div class="user-cell">
            <div class="user-av ${avatarClass(u.role)}">${u.initials}</div>
            <div><div class="user-name">${u.name}</div><div class="user-email">${u.email}</div></div>
        </div>
        </td>
        <td>${roleBadge(u.role)}</td>
        <td><span class="recipes-count">${u.recipes}</span></td>
        <td>${statusBadge(u.status)}</td>
        <td><span class="last-active">${u.lastActive}</span></td>
        <td>
        <div style="display:flex;gap:0.3rem;">
            <button class="aib" title="Edit" onclick="openEdit(${u.id})"><i class="bi bi-pencil"></i></button>
            <button class="aib suspend" title="${u.status==='Suspended'?'Unsuspend':'Suspend'}" onclick="toggleSuspend(${u.id})"><i class="bi bi-slash-circle"></i></button>
            <button class="aib del" title="Delete" onclick="deleteUser(${u.id})"><i class="bi bi-trash3"></i></button>
        </div>
        </td>
    </tr>
    `).join('');

    document.getElementById('totalUsers').textContent = users.length;
    document.getElementById('activeUsers').textContent = users.filter(u=>u.status==='Active').length;
    document.getElementById('editorCount').textContent = users.filter(u=>u.role==='Editor').length;
    document.getElementById('contribCount').textContent = users.filter(u=>u.role==='Contributor').length;
}

function filterRole(el, role) {
    document.querySelectorAll('.cat-nav-item').forEach(e=>e.classList.remove('active'));
    el.classList.add('active');
    activeRoleFilter = role;
    document.getElementById('roleFilter').value = 'all';
    renderUsers();
}

function toggleAll(cb) {
    document.querySelectorAll('#userTableBody input[type="checkbox"]').forEach(c=>c.checked=cb.checked);
}

function toggleSuspend(id) {
    const u = users.find(x=>x.id===id);
    if (!u) return;
    u.status = u.status==='Suspended'?'Active':'Suspended';
    renderUsers();
    showToast(`${u.name} ${u.status==='Suspended'?'suspended':'reactivated'}.`, u.status==='Suspended'?'danger':'success');
}

function deleteUser(id) {
    const u = users.find(x=>x.id===id);
    if (!u||!confirm(`Delete ${u.name}? This cannot be undone.`)) return;
    users = users.filter(x=>x.id!==id);
    renderUsers();
    showToast(`${u.name} removed.`,'danger');
}

function openEdit(id) {
    const u = users.find(x=>x.id===id);
    if (!u) return;
    editingId = id;
    const [fn,...rest] = u.name.split(' ');
    document.getElementById('editFname').value = fn;
    document.getElementById('editLname').value = rest.join(' ');
    document.getElementById('editEmail').value = u.email;
    document.getElementById('editRole').value  = u.role;
    document.getElementById('editActive').checked = u.status!=='Suspended';
    document.getElementById('editFullName').textContent  = u.name;
    document.getElementById('editUserEmail').textContent = u.email;
    const av = document.getElementById('editAvatar');
    av.textContent = u.initials;
    av.className = `user-av ${avatarClass(u.role)}`;
    av.style.cssText = 'width:52px;height:52px;font-size:1rem;border-radius:50%;';
    document.getElementById('editModal').classList.add('open');
}

function saveEdit() {
    const u = users.find(x=>x.id===editingId);
    if (!u) return;
    const fn = document.getElementById('editFname').value.trim();
    const ln = document.getElementById('editLname').value.trim();
    u.name   = `${fn} ${ln}`.trim();
    u.email  = document.getElementById('editEmail').value.trim();
    u.role   = document.getElementById('editRole').value;
    u.status = document.getElementById('editActive').checked ? 'Active' : 'Suspended';
    u.initials = (fn[0]||(u.name[0]||'?')).toUpperCase() + (ln[0]||'').toUpperCase();
    closeEditDirect();
    renderUsers();
    showToast(`${u.name} updated.`,'success');
}

function suspendFromModal() {
    const u = users.find(x=>x.id===editingId);
    if (!u) return;
    u.status = 'Suspended';
    closeEditDirect();
    renderUsers();
    showToast(`${u.name} suspended.`,'danger');
}

function closeEdit(e) { if(e.target===document.getElementById('editModal')) closeEditDirect(); }
function closeEditDirect() { document.getElementById('editModal').classList.remove('open'); editingId=null; }

function openInviteModal() { document.getElementById('invName').focus(); }

function selectRole(el, role) {
    document.querySelectorAll('.role-pill').forEach(p=>p.className='role-pill');
    el.classList.add(`active-${role.toLowerCase()}`);
    document.getElementById('invRole').value = role;
}

function inviteUser() {
    const name  = document.getElementById('invName').value.trim();
    const email = document.getElementById('invEmail').value.trim();
    const role  = document.getElementById('invRole').value;
    if (!name||!email) { showToast('Please fill in name and email.','danger'); return; }
    const initials = name.split(' ').map(w=>w[0]).join('').toUpperCase().slice(0,2);
    users.push({id:Date.now(),name,email,role,status:'Active',recipes:0,lastActive:'Just now',initials});
    document.getElementById('invName').value='';
    document.getElementById('invEmail').value='';
    renderUsers();
    showToast(`Invitation sent to ${email}!`,'success');
}

function toggleSidebar(){document.getElementById('sidebar').classList.toggle('open');}

function showToast(msg,type='success'){
    const t=document.createElement('div');
    const bg=type==='danger'?'var(--red)':type==='info'?'var(--bark)':'var(--bark-dark)';
    const col=type==='danger'?'white':'var(--gold)';
    t.style.cssText=`position:fixed;bottom:1.5rem;right:1.5rem;z-index:9999;background:${bg};color:${col};padding:0.75rem 1.25rem;border-radius:12px;font-family:'DM Sans',sans-serif;font-size:0.875rem;font-weight:600;box-shadow:var(--shadow-md);animation:fadeUp 0.3s ease both;`;
    t.textContent=msg;
    document.body.appendChild(t);
    setTimeout(()=>t.remove(),3000);
}

renderUsers();
