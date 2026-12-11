<?php
    session_start();
    require_once "./includes/db.php";
 
    $errors = [];

    $email = '';
    $pswd = '';

    if($_SERVER["REQUEST_METHOD"] == "POST"){
      $email = trim($_POST["email"] ?? '');
      $pswd = $_POST["password"] ?? '';

      if(empty($email)){
        $errors[] = "Email address is required";
      }else if(!filter_var($email, FILTER_VALIDATE_EMAIL)){
        $errors[] = "Please enter a valid email address";
      }

      if(empty($pswd)){
        $errors[] = "Password is required";
      }

      if(empty($errors)){
        $stmt = $db->prepare("SELECT admin_id, full_name, password, role FROM admins WHERE email = ?");
        $stmt->execute([$email]);
        $admin = $stmt->fetch();

        if(!$admin){
            password_verify($pswd, $admin["password"]); // dummy hash, burns equivalent time
            $errors[] = "Invalid Email or password";
          } elseif(!password_verify($pswd, $admin["password"])){
            $errors[] = "Invalid Email or password";
          }
      }

      //   if(!adminExists($email, $db) || !password_verify($pswd, $admin["password"])){
      //     $errors[] = "Invalid Email or password";
      //   }

      //   if(!$admin){
      //     $errors[] = "Invalid Email or password";
      //   }
      // }

      if(empty($errors)){
        session_regenerate_id(true);
        $_SESSION['admin_id'] = $admin['admin_id'];
        $_SESSION['admin_name'] = $admin['full_name'];
        $_SESSION['admin_role'] = $admin['role'];

        header("Location: dashboard.php");
        exit;
      }


    }



?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Admin-Login</title>
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
  <link rel="shortcut icon" href="../Project Assets/favicon-thread.svg" type="image/x-icon">
  <link rel="stylesheet" href="./Assets/css/login.css">
</head>
<body>

  <!-- Floating dots background -->
  <div class="bg-dots" id="bgDots"></div>

  <div class="login-wrap">

    <!-- Brand -->
    <div class="login-brand">
        <img src="../Project Assets/favicon-thread.svg" type="image/x-icon">
      <!-- <div class="login-brand-icon"></div> -->
      <h1>Saffron Thread</h1>
      <p>Recipe Management System</p>
    </div>

    <!-- Card -->
    <div class="login-card">
      <div class="card-accent"></div>

      <div class="card-body">
        <div class="card-heading">
          <h2>Welcome back</h2>
          <p>Sign in to your admin account to continue.</p>
        </div>

        <!-- Alert -->
        <div class="alert alert-error" id="alertBox">
          <i class="bi bi-exclamation-circle"></i>
          <span id="alertMsg">Invalid email or password. Please try again.</span>
        </div>

        <?php
        
        if(!empty($errors)){ ?>

        <div class="error-box ">
            <?php foreach($errors as $error) {?>
            <p><?php echo htmlspecialchars($error); ?></p>
            <?php } ?>
        </div>
        <?php } ?>

        <!-- Form -->
        <form method="POST" id="loginForm" novalidate>

          <!-- Email -->
          <div class="form-group">
            <label for="email">Email Address</label>
            <div class="input-wrap">
              <i class="bi bi-envelope input-icon"></i>
              <input
                type="email"
                id="email"
                name="email"
                placeholder="admin@saffronthread.com"
                value="<?php echo htmlspecialchars($email ?? ''); ?>"
                autocomplete="email"
                oninput="clearError('email')"
              />
            </div>
            <div class="field-error" id="emailError">
              <!-- <i class="bi bi-exclamation-circle"></i> -->
              <!-- <span>Please enter a valid email address.</span> -->
            </div>
          </div>

          <!-- Password -->
          <div class="form-group">
            <label for="password">Password</label>
            <div class="input-wrap">
              <i class="bi bi-lock input-icon"></i>
              <input
                type="password"
                id="password"
                name="password"
                placeholder="••••••••••"
                autocomplete="current-password"
                oninput="clearError('password')"
              />
              <button type="button" class="pw-toggle" id="pwToggle" onclick="togglePw()" title="Show/hide password">
                <i class="bi bi-eye" id="pwIcon"></i>
              </button>
            </div>
            <div class="field-error" id="passwordError">
              <!-- <i class="bi bi-exclamation-circle"></i> -->
              <!-- <span>Password must be at least 6 characters.</span> -->
            </div>
          </div>

          <!-- Remember + Forgot -->
          <div class="form-row-between">
            <label class="remember-label">
              <input type="checkbox" id="remember" />
              Remember me
            </label>
            <a href="forgot-password.php" class="forgot-link">Forgot password?</a>
          </div>

          <!-- Submit -->
          <button type="submit" class="btn-login" >
            <div class="spinner"></div>
            <span class="btn-text">Sign In</span>
            <i class="bi bi-arrow-right"></i>
          </button>

        </form>

        <!-- Divider
        <div class="divider">
          <div class="divider-line"></div>
          <div class="divider-text">or continue with</div>
          <div class="divider-line"></div>
        </div>

        SSO
        <div class="sso-grid">
          <button class="sso-btn" onclick="ssoLogin('Google')">
            <svg width="16" height="16" viewBox="0 0 24 24"><path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/><path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/><path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z"/><path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/></svg>
            Google
          </button>
          <button class="sso-btn" onclick="ssoLogin('Microsoft')">
            <svg width="16" height="16" viewBox="0 0 24 24"><path fill="#f25022" d="M1 1h10v10H1z"/><path fill="#00a4ef" d="M13 1h10v10H13z"/><path fill="#7fba00" d="M1 13h10v10H1z"/><path fill="#ffb900" d="M13 13h10v10H13z"/></svg>
            Microsoft
          </button>
        </div>

      </div> -->

      <!-- Card Footer -->
      <div class="card-footer">
        Don't have an account? <a href="request-access.php">Request access →</a>
      </div>
    </div>

    <!-- Below card -->
    <div class="below-card">
      <a href="../index.php">← Back to website</a>
      &nbsp;·&nbsp;
      <a href="privacy.php">Privacy Policy</a>
    </div>

  </div>

  <script src="./Assets/js/login.js"></script>
  
</body>
</html>