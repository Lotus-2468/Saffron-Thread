<?php
  session_start();
  include_once "./includes/db.php";
  include_once "./includes/auth.php";

  // ─── Super admin only ───
  if ($_SESSION['admin_role'] !== 'super_admin') {
    header('Location: dashboard.php');
    exit;
  }

  $errors  = [];
  $success = '';

  if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $action = $_POST['action'] ?? '';

      // ─── ADD ADMIN ───
      if ($action === 'add') {

          $full_name = trim($_POST['full_name'] ?? '');
          $email     = trim($_POST['email']     ?? '');
          $password  = $_POST['password']       ?? '';
          $role      = $_POST['role']           ?? '';

          // Validate
          if (empty($full_name)) {
              $errors[] = "Full name is required.";
          }
          if (empty($email)) {
              $errors[] = "Email address is required.";
          } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
              $errors[] = "Please enter a valid email address.";
          }
          if (empty($password)) {
              $errors[] = "Password is required.";
          } elseif (strlen($password) < 8) {
              $errors[] = "Password must be at least 8 characters.";
          }
          if (!in_array($role, ['admin', 'super_admin'])) {
              $errors[] = "Please select a valid role.";
          }

          // Check email not already taken
          if (empty($errors)) {
            $stmt = $db->prepare("SELECT admin_id FROM admins WHERE email = ?");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
              $errors[] = "An admin with this email already exists.";
            }
          }

          // Insert
          if (empty($errors)) {
              $hashed = password_hash($password, PASSWORD_DEFAULT);
              $stmt   = $db->prepare("
                  INSERT INTO admins (full_name, email, password, role)
                  VALUES (?, ?, ?, ?)
              ");
              $stmt->execute([$full_name, $email, $hashed, $role]);
              $success = "Admin \"$full_name\" added successfully.";
          }
      }

      // ─── EDIT ADMIN ───
        elseif ($action === 'edit') {
          $admin_id  = (int)($_POST['admin_id'] ?? 0);
          $full_name = trim($_POST['full_name'] ?? '');
          $email     = trim($_POST['email']     ?? '');
          $new_role  = $_POST['role']           ?? '';

          if (empty($full_name)) {
              $errors[] = "Full name is required.";
          }
          if (empty($email)) {
              $errors[] = "Email address is required.";
          } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
              $errors[] = "Please enter a valid email address.";
          }
          if (!in_array($new_role, ['admin', 'super_admin'])) {
              $errors[] = "Please select a valid role.";
          }

          // Prevent changing your own role (name/email edits to self are fine)
          $isSelf = $admin_id === (int)$_SESSION['admin_id'];
          if ($isSelf && $new_role !== $_SESSION['admin_role']) {
              $errors[] = "You cannot change your own role.";
          }

          // Check email isn't taken by a *different* admin
          if (empty($errors)) {
              $stmt = $db->prepare("SELECT admin_id FROM admins WHERE email = ? AND admin_id != ?");
              $stmt->execute([$email, $admin_id]);
              if ($stmt->fetch()) {
                  $errors[] = "Another admin is already using this email.";
              }
          }

          if (empty($errors) && $admin_id > 0) {
              $stmt = $db->prepare("
                  UPDATE admins
                  SET full_name = ?, email = ?, role = ?
                  WHERE admin_id = ?
              ");
              $stmt->execute([$full_name, $email, $new_role, $admin_id]);

              // Keep session name in sync if editing yourself
              if ($isSelf) {
                  $_SESSION['admin_name'] = $full_name;
              }

              $success = "Admin \"$full_name\" updated successfully.";
          }
        }

      // ─── REMOVE ADMIN ───
      elseif ($action === 'remove') {
          $admin_id = (int)($_POST['admin_id'] ?? 0);

          // Prevent super admin from removing themselves
          if ($admin_id === (int)$_SESSION['admin_id']) {
              $errors[] = "You cannot remove yourself.";

          } elseif ($admin_id > 0) {
              $stmt = $db->prepare("DELETE FROM admins WHERE admin_id = ? AND role != 'super_admin'");
              $stmt->execute([$admin_id]);
              $success = "Admin removed successfully.";
          }
      }
  }

  // ─── Fetch all admins ───
  $admins = $db->query("
      SELECT admin_id, full_name, email, role, created_at
      FROM admins
      ORDER BY created_at ASC
  ")->fetchAll();

  // Search Bar
  $search = $_GET['q'] ?? '';
  if ($search) {
      $searchTerm = '%' . $search . '%';
      $stmt = $db->prepare("
          SELECT admin_id, full_name, email, role, created_at
          FROM admins
          WHERE full_name LIKE ? OR email LIKE ? OR role LIKE ?
          ORDER BY created_at ASC
      ");
      $stmt->execute([$searchTerm, $searchTerm, $searchTerm]);
      $admins = $stmt->fetchAll();
  }

  // function getInitials(string $fullName): string {
  //   $parts = preg_split('/\s+/', trim($fullName));
  //   $initials = strtoupper(($parts[0][0] ?? '') . ($parts[count($parts) - 1][0] ?? ''));
  //   return $initials ?: '?';
  // }
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Admin Profile — Saffron Thread Admin</title>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link rel="shortcut icon" href="../Project Assets/favicon-thread.svg" type="image/x-icon">
  <link rel="stylesheet" href="./Assets/css/admin.css">
</head>
<body>

  <!-- SIDEBAR -->
  <?php include 'sidebar.php';?>

  <div class="layout">

    <!-- TOPBAR -->
    <header class="topbar">
      <button class="topbar-menu-btn" onclick="toggleSidebar()">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="18" x2="21" y2="18"/>
        </svg>
      </button>
      <span class="topbar-title">Admins & Roles</span>

      <div class="topbar-search">
        <form method="GET" action="admin.php" style="display:flex;align-items:center;gap:.5rem;width:100%;">
          <i class="bi bi-search"></i>
          <input type="text" name="q" placeholder="Search by name, email or role..."
            value="<?= htmlspecialchars($search ?? '') ?>"/>
        </form>
        </div>

      <div class="topbar-right">
        <div class="topbar-profile"><?php echo getInitials($_SESSION['admin_name']); ?></div>
      </div>
    </header>

    <div class="content">

      <!-- Breadcrumb -->
      <div style="margin-bottom:1.25rem; font-size:.78rem; color:var(--text-muted);">
        <a href="#" style="color:var(--text-sub); text-decoration:none;">Dashboard</a>
        <i class="bi bi-chevron-right" style="font-size:.65rem; margin:0 .4rem;"></i>
        <span style="color:var(--bark-dark); font-weight:500;">Admins & Roles</span>
      </div>

      <div class="section-header">
        <div>
          <h2>Admins & Roles</h2>
          <p>Manage who has access to this admin panel.</p>
        </div>
        <button class="btn btn-primary" onclick="openModal('addAdminModal')">
          <i class="bi bi-plus-lg"></i> Add Admin
        </button>
      </div>

      <!-- SUCCESS -->
      <?php if ($success): ?>
        <div class="alert alert-success" style="margin-bottom:20px">
          <i class="bi bi-info-circle"></i>
          <!-- <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20,6 9,17 4,12"/></svg> -->
          <div><?= htmlspecialchars($success) ?></div>
        </div>
      <?php endif; ?>

      <!-- ERRORS -->
      <?php if (!empty($errors)): ?>
        <div class="alert alert-error" style="margin-bottom:20px">
          <i class="bi bi-info-circle"></i>
          <!-- <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg> -->
          <div>
            <?php foreach ($errors as $error): ?>
              <div><?php echo htmlspecialchars($error) ?></div>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <!-- Search -->
       <?php if ($search !== ''): ?>
          <div style="margin-bottom:1rem; font-size:.82rem; color:var(--text-muted);">
            Showing results for "<strong><?= htmlspecialchars($search) ?></strong>"
            — <a href="admin.php" style="color:var(--bark);">clear search</a>
          </div>
        <?php endif; ?>

        <?php if ($search !== '' && empty($admins)): ?>
          <div class="alert">
            <i class="bi bi-info-circle"></i>
            <div>No admins matched "<?= htmlspecialchars($search) ?>".</div>
          </div>
        <?php endif; ?>

      <div class="alert">
        <i class="bi bi-info-circle"></i>
        <div>Only <strong>Super Admins</strong> can add, remove, or change the role of other admins.</div>
      </div>

      <!-- ADMIN TABLE -->
      <div class="card" style="margin-bottom:1.5rem;">
        <div class="table-wrap">
          <table>
            <thead>
              <tr>
                <th>User</th>
                <th>Email</th>
                <th>Role</th>
                <th>Status</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($admins as $admin): ?>
                <tr>
                  <td>
                    <div style="display:flex;align-items:center;gap:12px">
                      <div class="admin-avatar" style="background:linear-gradient(135deg,var(--gold),var(--orange));color:var(--bark-dark)"><?php echo strtoupper(substr($_SESSION['admin_name'], 0, 2)) ?></div>
                      <div>
                        <div style="font-weight:600;font-size:.88rem;color:var(--bark-dark)"><?php echo htmlspecialchars(($admin['full_name'] ?? '')) ?></div>
                        <div style="font-size:.75rem;color:var(--text-muted)"><?= $admin['admin_id'] === (int)$_SESSION['admin_id'] ? 'You' : 'Added ' . date('M j', strtotime($admin['created_at'])) ?></div>
                      </div>
                    </div>
                  </td>
                  <td style="color:var(--text-sub);font-size:.82rem"><?php echo htmlspecialchars($admin['email']) ?></td>
                  <td>
                    <?php if ($admin['role'] === 'super_admin'): ?>
                      <span class="badge badge-super">Super Admin</span>
                    <?php else: ?>
                      <span class="badge badge-admin">Admin</span>
                    <?php endif; ?>
                  </td>
                  <td style="color:var(--text-muted);font-size:.78rem">
                      <?= date('M j, Y', strtotime($admin['created_at'])) ?>
                    </td>
                    <td> 
                      <?php if ($admin['admin_id'] === (int)$_SESSION['admin_id']): ?>
                        <!-- Current logged in admin — no actions -->
                        <span style="font-size:.77rem;color:var(--text-muted)">— Owner —</span>
                      <?php else: ?>
                        <div style="display:flex;gap:6px">
                      <?php endif; ?>
                        <form method="POST" style="display:inline;">
                          <input type="hidden" name="action" value="edit">
                          <input type="hidden" name="admin_id" value="<?= $admin['admin_id'] ?>">
                          <button type="button" class="btn btn-ghost btn-sm"
                            onclick="openEditAdminModal(<?= $admin['admin_id'] ?>, '<?= htmlspecialchars($admin['full_name'], ENT_QUOTES) ?>', '<?= htmlspecialchars($admin['email'], ENT_QUOTES) ?>', '<?= $admin['role'] ?>')">
                            Edit
                          </button> 
                        </form>
                        <form method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to remove this admin?');">
                          <input type="hidden" name="action" value="remove">
                          <input type="hidden" name="admin_id" value="<?= $admin['admin_id'] ?>">
                          <button type="submit" class="btn btn-danger btn-sm">Remove</button>
                        </form>
                </tr>
              <?php endforeach;?>
            </tbody>
          </table>
        </div>
      </div>

      <!-- PERMISSIONS TABLE -->
      <div class="card">
        <div class="card-header">
          <div class="card-title"><i class="bi bi-shield-check"></i> Role Permissions</div>
        </div>
        <div class="table-wrap">
          <table class="perm-table">
            <thead>
              <tr>
                <th>Permission</th>
                <th style="text-align:center">Super Admin</th>
                <th style="text-align:center">Admin</th>
                <th style="text-align:center">Editor</th>
              </tr>
            </thead>
            <tbody>
              <tr>
                <td style="color:var(--text-sub);font-size:.85rem">Approve / Decline Recipes</td>
                <td><i class="bi bi-check-circle-fill perm-check"></i></td>
                <td><i class="bi bi-check-circle-fill perm-check"></i></td>
                <td><span class="perm-dash">—</span></td>
              </tr>
              <tr>
                <td style="color:var(--text-sub);font-size:.85rem">Create & Edit Recipes</td>
                <td><i class="bi bi-check-circle-fill perm-check"></i></td>
                <td><i class="bi bi-check-circle-fill perm-check"></i></td>
                <td><i class="bi bi-check-circle-fill perm-check"></i></td>
              </tr>
              <tr>
                <td style="color:var(--text-sub);font-size:.85rem">Manage Categories</td>
                <td><i class="bi bi-check-circle-fill perm-check"></i></td>
                <td><i class="bi bi-check-circle-fill perm-check"></i></td>
                <td><span class="perm-dash">—</span></td>
              </tr>
              <tr>
                <td style="color:var(--text-sub);font-size:.85rem">Add / Remove Admins</td>
                <td><i class="bi bi-check-circle-fill perm-check"></i></td>
                <td><span class="perm-dash">—</span></td>
                <td><span class="perm-dash">—</span></td>
              </tr>
              <tr>
                <td style="color:var(--text-sub);font-size:.85rem">Manage Users</td>
                <td><i class="bi bi-check-circle-fill perm-check"></i></td>
                <td><i class="bi bi-check-circle-fill perm-check"></i></td>
                <td><span class="perm-dash">—</span></td>
              </tr>
              <tr>
                <td style="color:var(--text-sub);font-size:.85rem">View Analytics</td>
                <td><i class="bi bi-check-circle-fill perm-check"></i></td>
                <td><i class="bi bi-check-circle-fill perm-check"></i></td>
                <td><span class="perm-dash">—</span></td>
              </tr>
              <tr>
                <td style="color:var(--text-sub);font-size:.85rem">Site Settings</td>
                <td><i class="bi bi-check-circle-fill perm-check"></i></td>
                <td><span class="perm-dash">—</span></td>
                <td><span class="perm-dash">—</span></td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

    </div>
  </div>

  <!-- MODAL: Add Admin -->
  <div class="modal-overlay" id="addAdminModal" onclick="closeModalOnOverlay(event,'addAdminModal')">
  <div class="modal">
    <div class="modal-header">
      <div class="modal-title">Add New Admin</div>
      <div class="modal-close" onclick="closeModal('addAdminModal')">✕</div>
    </div>
    <form method="POST" action="admin.php">
      <input type="hidden" name="action" value="add"/>
      <div class="form-grid">

        <div class="form-group full">
          <label>Full Name <span class="required">*</span></label>
          <input type="text" name="full_name" placeholder="e.g. John Smith"/>
        </div>

        <div class="form-group full">
          <label>Email Address <span class="required">*</span></label>
          <input type="email" name="email" placeholder="john@blog.com"/>
        </div>

        <div class="form-group full">
          <label>Role <span class="required">*</span></label>
          <select name="role">
            <option value="">— Select Role —</option>
            <option value="admin">Admin</option>
            <option value="super_admin">Super Admin</option>
          </select>
        </div>

        <div class="form-group full">
          <label>Temporary Password <span class="required">*</span></label>
          <input type="password" name="password" placeholder="Min. 8 characters"/>
        </div>

      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('addAdminModal')">Cancel</button>
        <button type="submit" class="btn btn-primary">Add Admin</button>
      </div>
    </form>
  </div>
</div>

<!-- MODAL: Edit Admin -->
<div class="modal-overlay" id="editAdminModal" onclick="closeModalOnOverlay(event,      'editAdminModal')">
  <div class="modal">
    <div class="modal-header">
      <div class="modal-title">Edit Admin</div>
      <div class="modal-close" onclick="closeModal('editAdminModal')">✕</div>
    </div>
    <form method="POST" action="admin.php">
      <input type="hidden" name="action" value="edit"/>
      <input type="hidden" name="admin_id" id="editAdminId"/>
      <div class="form-grid">

        <div class="form-group full">
          <label>Full Name <span class="required">*</span></label>
          <input type="text" name="full_name" id="editFullName"/>
        </div>

        <div class="form-group full">
          <label>Email Address <span class="required">*</span></label>
          <input type="email" name="email" id="editEmail"/>
        </div>

        <div class="form-group full">
          <label>Role <span class="required">*</span></label>
          <select name="role" id="editRole">
            <option value="admin">Admin</option>
            <option value="super_admin">Super Admin</option>
          </select>
        </div>

      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-ghost" onclick="closeModal('editAdminModal')">Cancel</button>
        <button type="submit" class="btn btn-primary" onclick="closeModal('editAdminModal')">Save Changes</button>
      </div>
    </form>
  </div>
</div>

  <!-- TOAST CONTAINER -->
  <div class="toast-container" id="toastContainer"></div>

  <script src="./Assets/js/admin.js"></script>
</body>
</html>