const AV_COLORS = ['#F4C430','#5C3D2E','#22c55e','#3b82f6','#f97316','#a855f7','#ec4899','#ef4444','#14b8a6','#64748b'];
let currentAvColor = '#F4C430';

function toggleSidebar() {
      document.getElementById('sidebar').classList.toggle('open');
    }
    function openModal(id) {
      document.getElementById(id).classList.add('show');
    }
    function closeModal(id) {
      document.getElementById(id).classList.remove('show');
    }
    
    function closeModalOnOverlay(e, id) {
      if (e.target === e.currentTarget) closeModal(id);
    }
    function addAdmin() {
      closeModal('addAdminModal');
      showToast('Admin added successfully', 'green');
    }
    function editRole() {
      closeModal('editRoleModal');
      showToast('Role updated successfully', 'green');
    }
    function removeAdmin(btn) {
      if (confirm('Remove this admin? They will lose all access.')) {
        btn.closest('tr').remove();
        showToast('Admin removed', 'red');
      }
  }
  function showToast(msg, type) {
    const container = document.getElementById('toastContainer');
    const toast = document.createElement('div');
    toast.className = 'toast toast-' + type;
    toast.innerHTML = '<i class="bi bi-' + (type === 'green' ? 'check-circle' : 'exclamation-circle') + '"></i> ' + msg;
    container.appendChild(toast);
    setTimeout(() => { toast.style.opacity = '0'; toast.style.transform = 'translateX(20px)'; setTimeout(() => toast.remove(), 300); }, 3000);
  }

  function openEditAdminModal(adminId, fullName, email, role) {
    document.getElementById('editAdminId').value = adminId;
    document.getElementById('editFullName').value = fullName;
    document.getElementById('editEmail').value = email;
    document.getElementById('editRole').value = role;
    openModal('editAdminModal');
  }