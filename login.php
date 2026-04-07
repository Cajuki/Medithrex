<?php
/**
 * Fichima Medical — login.php
 * ============================================================
 * THREE panels in one file:
 *   TAB 1 → User Login      (role = 'user'  → index.php)
 *   TAB 2 → User Register   (creates role = 'user')
 *   TAB 3 → Admin Login     (role = 'admin' → admin/index.php)
 *
 * Uses the SAME users table and SAME session keys as the
 * admin panel (admin/includes/auth.php expects admin_id,
 * admin_role, admin_name — set exactly here on admin login).
 *
 * CSS:  admin/assets/css/admin.css  (all classes already defined)
 * DB:   db.php  (same $pdo used by admin pages)
 * ============================================================
 */

if (session_status() === PHP_SESSION_NONE) session_start();

require_once 'db.php';

/* ── Redirect already-logged-in visitors ────────────────── */
if (!empty($_SESSION['admin_id']) && ($_SESSION['admin_role'] ?? '') === 'admin') {
    header('Location:admin.php'); exit;
}
if (!empty($_SESSION['user_id'])) {
    header('Location:index.php'); exit;
}

/* ── CSRF helpers (standalone, no auth.php dependency) ───── */
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
function verifyCsrfHere(string $t): bool {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $t);
}
$csrf = '<input type="hidden" name="csrf_token" value="'
      . htmlspecialchars($_SESSION['csrf_token']) . '">';

/* ── Rate limiting (per session) ─────────────────────────── */
function rateLimited(string $key, int $max, int $window): bool {
    $now      = time();
    $hits     = array_filter($_SESSION[$key] ?? [], fn($t) => ($now - $t) < $window);
    if (count($hits) >= $max) return true;
    $hits[]            = $now;
    $_SESSION[$key]    = array_values($hits);
    return false;
}

/* ── State variables ─────────────────────────────────────── */
$activeTab     = $_GET['tab'] ?? 'login';   // login | register | admin
$loginError    = '';
$registerError = '';
$loginEmail    = '';
$regValues     = [];
$flashMsg      = '';
$flashType     = 'info';

/* ── External flash (redirect ?msg= or ?error=) ─────────── */
if (!empty($_GET['msg'])) {
    $flashMsg  = htmlspecialchars($_GET['msg']);
    $flashType = 'success';
} elseif (!empty($_GET['error'])) {
    $flashMsg  = htmlspecialchars($_GET['error']);
    $flashType = 'error';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_id'] ?? '') === 'login') {
    $activeTab  = 'login';
    $loginEmail = trim($_POST['email']    ?? '');
    $password   = trim($_POST['password'] ?? '');

    if (!verifyCsrfHere($_POST['csrf_token'] ?? '')) {
        $loginError = 'Security check failed. Please refresh and try again.';
    } elseif (empty($loginEmail) || empty($password)) {
        $loginError = 'Please enter your email address and password.';
    } elseif (!filter_var($loginEmail, FILTER_VALIDATE_EMAIL)) {
        $loginError = 'Please enter a valid email address.';
    } elseif (rateLimited('login_rate', 5, 300)) {
        $loginError = 'Too many attempts. Please wait a few minutes and try again.';
    } else {
        try {
            $stmt = $pdo->prepare("
                SELECT id, first_name, last_name, email, password, role, is_active
                FROM users WHERE email = :e AND deleted_at IS NULL LIMIT 1
            ");
            $stmt->execute([':e' => $loginEmail]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($password, $user['password'])) {
                $loginError = 'Invalid email address or password.';
                sleep(1);
            } elseif (!$user['is_active']) {
                $loginError = 'Your account has been deactivated. Please contact support.';
            } else {
                session_regenerate_id(true);
                $_SESSION['last_regen'] = time();

                if ($user['role'] === 'admin') {
                    /* ─── Admin session (same keys auth.php expects) ─── */
                    $_SESSION['admin_id']    = (int)$user['id'];
                    $_SESSION['admin_name']  = $user['first_name'] . ' ' . $user['last_name'];
                    $_SESSION['admin_email'] = $user['email'];
                    $_SESSION['admin_role']  = 'admin';
                    header('Location:admin.php'); exit;
                } else {
                    /* ─── Regular user session ─── */
                    $_SESSION['user_id']    = (int)$user['id'];
                    $_SESSION['user_name']  = $user['first_name'] . ' ' . $user['last_name'];
                    $_SESSION['user_email'] = $user['email'];
                    $_SESSION['user_role']  = 'user';
                    $redir = filter_var($_GET['redirect'] ?? '', FILTER_SANITIZE_URL);
                    $redir = ($redir && strpos($redir, '//') === false) ? $redir : 'index.php';
                    header('Location: ' . $redir); exit;
                }
            }
        } catch (PDOException $e) {
            error_log('[Login] ' . $e->getMessage());
            $loginError = 'A system error occurred. Please try again.';
        }
    }
}

/* ══════════════════════════════════════════════════════════
   HANDLE POST — USER REGISTER  (form_id = register)
══════════════════════════════════════════════════════════ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_id'] ?? '') === 'register') {
    $activeTab = 'register';

    $regValues = [
        'first_name' => trim($_POST['reg_first'] ?? ''),
        'last_name'  => trim($_POST['reg_last']  ?? ''),
        'email'      => trim($_POST['reg_email'] ?? ''),
        'phone'      => trim($_POST['reg_phone'] ?? ''),
    ];
    $pw  = $_POST['reg_password'] ?? '';
    $pw2 = $_POST['reg_confirm']  ?? '';

    if (!verifyCsrfHere($_POST['csrf_token'] ?? '')) {
        $registerError = 'Security check failed. Please refresh and try again.';
    } elseif (strlen($regValues['first_name']) < 2) {
        $registerError = 'First name must be at least 2 characters.';
    } elseif (strlen($regValues['last_name']) < 2) {
        $registerError = 'Last name must be at least 2 characters.';
    } elseif (!filter_var($regValues['email'], FILTER_VALIDATE_EMAIL)) {
        $registerError = 'Please enter a valid email address.';
    } elseif (strlen($pw) < 8) {
        $registerError = 'Password must be at least 8 characters long.';
    } elseif (!preg_match('/[A-Z]/', $pw) || !preg_match('/[0-9]/', $pw)) {
        $registerError = 'Password must contain at least one uppercase letter and one number.';
    } elseif ($pw !== $pw2) {
        $registerError = 'Passwords do not match.';
    } elseif (empty($_POST['terms'])) {
        $registerError = 'You must agree to the Terms of Use to register.';
    } elseif (rateLimited('register_rate', 3, 3600)) {
        $registerError = 'Too many registration attempts. Please try again later.';
    } else {
        try {
            $chk = $pdo->prepare("SELECT id FROM users WHERE email=:e AND deleted_at IS NULL LIMIT 1");
            $chk->execute([':e' => $regValues['email']]);
            if ($chk->fetch()) {
                $registerError = 'An account with this email already exists.';
            } else {
                $hash = password_hash($pw, PASSWORD_BCRYPT, ['cost' => 12]);
                $ins  = $pdo->prepare("
                    INSERT INTO users
                        (first_name, last_name, email, password, phone, role, is_active, created_at, updated_at)
                    VALUES (:fn, :ln, :email, :pw, :phone, 'user', 1, NOW(), NOW())
                ");
                $ins->execute([
                    ':fn'    => substr($regValues['first_name'], 0, 60),
                    ':ln'    => substr($regValues['last_name'],  0, 60),
                    ':email' => $regValues['email'],
                    ':pw'    => $hash,
                    ':phone' => $regValues['phone'] ? substr($regValues['phone'], 0, 30) : null,
                ]);
                /* Auto-login */
                session_regenerate_id(true);
                $_SESSION['user_id']    = (int)$pdo->lastInsertId();
                $_SESSION['user_name']  = $regValues['first_name'] . ' ' . $regValues['last_name'];
                $_SESSION['user_email'] = $regValues['email'];
                $_SESSION['user_role']  = 'user';
                $_SESSION['last_regen'] = time();
                header('Location: index.php?welcome=1'); exit;
            }
        } catch (PDOException $e) {
            error_log('[Register] ' . $e->getMessage());
            $registerError = 'Registration failed. Please try again.';
        }
    }
}

/* ══════════════════════════════════════════════════════════
   HANDLE POST — ADMIN LOGIN  (form_id = admin_login)
══════════════════════════════════════════════════════════ */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_id'] ?? '') === 'admin_login') {
    $activeTab  = 'admin';
    $loginEmail = trim($_POST['email']    ?? '');
    $password   = trim($_POST['password'] ?? '');

    if (!verifyCsrfHere($_POST['csrf_token'] ?? '')) {
        $loginError = 'Security check failed. Please refresh and try again.';
    } elseif (empty($loginEmail) || empty($password)) {
        $loginError = 'Please enter your email and password.';
    } elseif (!filter_var($loginEmail, FILTER_VALIDATE_EMAIL)) {
        $loginError = 'Please enter a valid email address.';
    } elseif (rateLimited('admin_login_rate', 5, 300)) {
        $loginError = 'Too many attempts. Please wait a few minutes.';
    } else {
        try {
            $stmt = $pdo->prepare("
                SELECT id, first_name, last_name, email, password, role, is_active
                FROM users WHERE email = :e AND deleted_at IS NULL LIMIT 1
            ");
            $stmt->execute([':e' => $loginEmail]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($password, $user['password'])) {
                $loginError = 'Invalid email address or password.';
                sleep(1);
            } elseif ($user['role'] !== 'admin') {
                $loginError = 'Access denied. You do not have admin privileges.';
            } elseif (!$user['is_active']) {
                $loginError = 'Your account has been deactivated. Contact support.';
            } else {
                session_regenerate_id(true);
                $_SESSION['admin_id']    = (int)$user['id'];
                $_SESSION['admin_name']  = $user['first_name'] . ' ' . $user['last_name'];
                $_SESSION['admin_email'] = $user['email'];
                $_SESSION['admin_role']  = 'admin';
                $_SESSION['last_regen']  = time();
                header('Location: admin/index.php'); exit;
            }
        } catch (PDOException $e) {
            error_log('[AdminLogin] ' . $e->getMessage());
            $loginError = 'A system error occurred. Please try again.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>
    <?php
      if ($activeTab === 'register') echo 'Create Account';
      elseif ($activeTab === 'admin') echo 'Admin Sign In';
      else echo 'Sign In';
    ?>
    | Fichima Medical
  </title>

  <!-- Google Fonts (same as rest of project) -->
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600;9..40,700&display=swap"
        rel="stylesheet" />

  <!-- Font Awesome (same CDN as uploaded file) -->
  <link rel="stylesheet"
        href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />

  <!--
    UNIFIED STYLESHEET — same file the uploaded login.php used.
    All classes (.login-page, .login-card, .form-control, .btn--primary,
    .alert--error, .form-group, .mb-16, .mb-20 …) are already defined here.
  -->
  <link rel="stylesheet" href="admin.css" />

  <style>
    /* ── Extra styles for the new tab UI ───────────────────
       Only classes NOT already in admin.css are defined here.
       Everything reuses existing tokens from admin.css :root.
    ── ─────────────────────────────────────────────────── */

    /* Widen the card so register form fits comfortably */
    .login-card { max-width: 480px; }

    /* ── Tab bar ──────────────────────────────────────────── */
    .auth-tabs {
      display: grid;
      grid-template-columns: 1fr 1fr;
      background: var(--grey-100);
      border-radius: var(--radius-lg);
      padding: 4px;
      gap: 4px;
      margin-bottom: 24px;
    }
    .auth-tab {
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 7px;
      padding: 9px 12px;
      font-family: var(--font);
      font-size: .85rem;
      font-weight: 600;
      color: var(--text-muted);
      background: transparent;
      border: none;
      border-radius: var(--radius-md);
      cursor: pointer;
      transition: all .18s ease;
    }
    .auth-tab.active {
      background: #fff;
      color: var(--primary);
      box-shadow: 0 1px 4px rgba(0,0,0,.1);
    }
    .auth-tab:not(.active):hover { color: var(--text-dark); }

    /* ── Admin tab — separated by a thin divider ──────────── */
    .auth-admin-tab-wrap {
      text-align: center;
      margin-bottom: 20px;
      padding-bottom: 20px;
      border-bottom: 1px dashed var(--border);
    }
    .auth-admin-tab-btn {
      display: inline-flex;
      align-items: center;
      gap: 7px;
      padding: 6px 16px;
      font-family: var(--font);
      font-size: .78rem;
      font-weight: 700;
      color: var(--text-muted);
      background: var(--grey-50);
      border: 1.5px solid var(--border);
      border-radius: var(--radius-full);
      cursor: pointer;
      transition: all .18s;
      letter-spacing: .01em;
    }
    .auth-admin-tab-btn:hover,
    .auth-admin-tab-btn.active {
      background: #0a2540;
      color: #fff;
      border-color: #0a2540;
    }

    /* ── Panel sections ───────────────────────────────────── */
    .auth-panel { display: none; }
    .auth-panel.active {
      display: block;
      animation: authPanelIn .22s ease;
    }
    @keyframes authPanelIn {
      from { opacity: 0; transform: translateY(8px); }
      to   { opacity: 1; transform: translateY(0); }
    }

    /* ── Section heading ──────────────────────────────────── */
    .auth-heading {
      font-size: 1.1rem;
      font-weight: 700;
      color: var(--text-dark);
      margin-bottom: 4px;
      letter-spacing: -.01em;
    }
    .auth-subheading {
      font-size: .83rem;
      color: var(--text-muted);
      margin-bottom: 20px;
      line-height: 1.5;
    }

    /* ── Admin panel badge ────────────────────────────────── */
    .admin-panel-badge {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      background: #0a2540;
      color: #fff;
      padding: 4px 12px;
      border-radius: var(--radius-full);
      font-size: .72rem;
      font-weight: 700;
      text-transform: uppercase;
      letter-spacing: .07em;
      margin-bottom: 16px;
    }

    /* ── Two-column row for first/last name ───────────────── */
    .form-row-2 {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 12px;
    }

    /* ── Password input with eye icon ─────────────────────── */
    .pw-wrap { position: relative; }
    .pw-wrap .form-control { padding-right: 42px; }
    .pw-toggle {
      position: absolute;
      right: 11px; top: 50%;
      transform: translateY(-50%);
      background: none; border: none;
      color: var(--grey-400);
      cursor: pointer; font-size: .9rem;
      display: flex; align-items: center;
      transition: color .15s;
      padding: 4px;
    }
    .pw-toggle:hover { color: var(--primary); }

    /* ── Password strength meter ──────────────────────────── */
    .pw-meter { margin-top: 6px; }
    .pw-meter__bar {
      height: 3px;
      background: var(--grey-200);
      border-radius: 3px;
      overflow: hidden;
      margin-bottom: 3px;
    }
    .pw-meter__fill {
      height: 100%; width: 0%;
      border-radius: 3px;
      transition: width .3s ease, background .3s ease;
    }
    .pw-meter__label { font-size: .72rem; color: var(--text-muted); }

    /* ── Terms checkbox row ───────────────────────────────── */
    .form-terms {
      display: flex;
      align-items: flex-start;
      gap: 9px;
      font-size: .82rem;
      color: var(--text-muted);
      line-height: 1.5;
      margin-bottom: 18px;
    }
    .form-terms input[type="checkbox"] {
      width: 15px; height: 15px;
      flex-shrink: 0;
      margin-top: 2px;
      accent-color: var(--primary);
      cursor: pointer;
    }
    .form-terms a { color: var(--primary); text-decoration: underline; }

    /* ── "Switch tab" helper links ────────────────────────── */
    .auth-switch {
      text-align: center;
      margin-top: 16px;
      font-size: .82rem;
      color: var(--text-muted);
    }
    .auth-switch a {
      color: var(--primary);
      font-weight: 600;
      cursor: pointer;
      text-decoration: none;
    }
    .auth-switch a:hover { text-decoration: underline; }

    /* ── Admin login uses a dark button ───────────────────── */
    .btn--admin-dark {
      background: #0a2540;
      color: #fff;
      border-color: #0a2540;
    }
    .btn--admin-dark:hover:not(:disabled) {
      background: #0d3264;
      box-shadow: 0 3px 12px rgba(10,37,64,.35);
    }

    /* ── Spinner inside submit button ─────────────────────── */
    .btn-spinner {
      display: none;
      width: 15px; height: 15px;
      border: 2px solid rgba(255,255,255,.35);
      border-top-color: #fff;
      border-radius: 50%;
      animation: spin .6s linear infinite;
    }
    @keyframes spin { to { transform: rotate(360deg); } }
    .btn.is-loading .btn-label  { display: none; }
    .btn.is-loading .btn-spinner{ display: inline-block; }

    /* ── Responsive ───────────────────────────────────────── */
    @media (max-width: 520px) {
      .login-card { padding: 28px 18px; }
      .form-row-2 { grid-template-columns: 1fr; gap: 0; }
    }
  </style>
</head>

<!-- login-page class already in admin.css:
     min-height:100vh; display:flex; align-items:center;
     justify-content:center; background: blue gradient -->
<body class="login-page">

<div class="login-card">

  <!-- ── Brand (same markup as uploaded file) ─────────────── -->
  <div class="login-card__brand">
    <div class="login-card__brand-icon">
      <i class="fa-solid fa-heart-pulse"></i>
    </div>
    <span class="login-card__brand-name">Fichima Medical</span>
  </div>

  <!-- ── Global flash message (session expired, logged out) ── -->
  <?php if ($flashMsg): ?>
    <div class="alert alert--<?= $flashType === 'success' ? 'success' : ($flashType === 'error' ? 'error' : 'info') ?> mb-20">
      <i class="fa-solid fa-<?= $flashType === 'success' ? 'circle-check' : ($flashType === 'error' ? 'circle-exclamation' : 'circle-info') ?>"></i>
      <?= $flashMsg ?>
    </div>
  <?php endif; ?>

  <!-- ══════════════════════════════════════════════════════
       TAB BAR  — User Login | Create Account
  ══════════════════════════════════════════════════════ -->
  <div class="auth-tabs" role="tablist">
    <button type="button" role="tab"
            class="auth-tab <?= $activeTab === 'login' ? 'active' : '' ?>"
            id="tab-btn-login"
            aria-selected="<?= $activeTab === 'login' ? 'true' : 'false' ?>"
            aria-controls="panel-login"
            onclick="switchTab('login')">
      <i class="fa-solid fa-arrow-right-to-bracket"></i> Sign In
    </button>
    <button type="button" role="tab"
            class="auth-tab <?= $activeTab === 'register' ? 'active' : '' ?>"
            id="tab-btn-register"
            aria-selected="<?= $activeTab === 'register' ? 'true' : 'false' ?>"
            aria-controls="panel-register"
            onclick="switchTab('register')">
      <i class="fa-solid fa-user-plus"></i> Create Account
    </button>
  </div>

  <!-- Admin tab — below the user tabs, visually separated -->
  <div class="auth-admin-tab-wrap">
    <button type="button"
            class="auth-admin-tab-btn <?= $activeTab === 'admin' ? 'active' : '' ?>"
            id="tab-btn-admin"
            onclick="switchTab('admin')"
            aria-label="Switch to Admin Panel login">
      <i class="fa-solid fa-shield-halved"></i>
      Admin Panel Login
      <i class="fa-solid fa-chevron-right" style="font-size:.6rem;opacity:.5"></i>
    </button>
  </div>


  <!-- ══════════════════════════════════════════════════════
       PANEL 1 — USER LOGIN
  ══════════════════════════════════════════════════════ -->
  <div id="panel-login" role="tabpanel" aria-labelledby="tab-btn-login"
       class="auth-panel <?= $activeTab === 'login' ? 'active' : '' ?>">

    <h2 class="auth-heading">Welcome back</h2>
    <p class="auth-subheading">Sign in to browse products and track your orders.</p>

    <?php if ($loginError && $activeTab === 'login'): ?>
      <div class="alert alert--error mb-20">
        <i class="fa-solid fa-circle-exclamation"></i>
        <?= htmlspecialchars($loginError) ?>
      </div>
    <?php endif; ?>

    <form method="POST" action="login.php" id="form-login" novalidate>
      <?= $csrf ?>
      <input type="hidden" name="form_id" value="login" />

      <div class="form-group mb-16">
        <label class="form-label" for="login_email">Email Address</label>
        <input type="email" id="login_email" name="email"
               class="form-control"
               placeholder="jane@hospital.co.ke"
               value="<?= $activeTab === 'login' ? htmlspecialchars($loginEmail) : '' ?>"
               required autocomplete="email" />
      </div>

      <div class="form-group mb-16">
        <label class="form-label" for="login_password">Password</label>
        <div class="pw-wrap">
          <input type="password" id="login_password" name="password"
                 class="form-control"
                 placeholder="••••••••"
                 required autocomplete="current-password" />
          <button type="button" class="pw-toggle"
                  onclick="togglePw('login_password','eye1')"
                  aria-label="Show/hide password">
            <i class="fa-regular fa-eye" id="eye1"></i>
          </button>
        </div>
      </div>

      <div style="text-align:right;margin-top:-6px;margin-bottom:18px;">
        <a href="forgot-password.php"
           style="font-size:.8rem;color:var(--primary);font-weight:600;">
          Forgot password?
        </a>
      </div>

      <button type="submit" class="btn btn--primary"
              style="width:100%;justify-content:center;padding:11px"
              id="login-submit-btn">
        <span class="btn-label">
          <i class="fa-solid fa-arrow-right-to-bracket"></i> Sign In
        </span>
        <span class="btn-spinner"></span>
      </button>
    </form>

    <p class="auth-switch">
      Don't have an account?
      <a onclick="switchTab('register')">Create one →</a>
    </p>
  </div><!-- /panel-login -->


  <!-- ══════════════════════════════════════════════════════
       PANEL 2 — USER REGISTER
  ══════════════════════════════════════════════════════ -->
  <div id="panel-register" role="tabpanel" aria-labelledby="tab-btn-register"
       class="auth-panel <?= $activeTab === 'register' ? 'active' : '' ?>">

    <h2 class="auth-heading">Create your account</h2>
    <p class="auth-subheading">
      Join Fichima Medical to browse our catalogue and request quotes.
    </p>

    <?php if ($registerError && $activeTab === 'register'): ?>
      <div class="alert alert--error mb-20">
        <i class="fa-solid fa-circle-exclamation"></i>
        <?= htmlspecialchars($registerError) ?>
      </div>
    <?php endif; ?>

    <form method="POST" action="login.php?tab=register"
          id="form-register" novalidate>
      <?= $csrf ?>
      <input type="hidden" name="form_id" value="register" />

      <!-- First + Last name side by side -->
      <div class="form-row-2">
        <div class="form-group mb-16">
          <label class="form-label" for="reg_first">
            First Name <span class="req">*</span>
          </label>
          <input type="text" id="reg_first" name="reg_first"
                 class="form-control"
                 placeholder="Jane"
                 value="<?= htmlspecialchars($regValues['first_name'] ?? '') ?>"
                 required maxlength="60" autocomplete="given-name" />
        </div>
        <div class="form-group mb-16">
          <label class="form-label" for="reg_last">
            Last Name <span class="req">*</span>
          </label>
          <input type="text" id="reg_last" name="reg_last"
                 class="form-control"
                 placeholder="Wanjiku"
                 value="<?= htmlspecialchars($regValues['last_name'] ?? '') ?>"
                 required maxlength="60" autocomplete="family-name" />
        </div>
      </div>

      <div class="form-group mb-16">
        <label class="form-label" for="reg_email">
          Email Address <span class="req">*</span>
        </label>
        <input type="email" id="reg_email" name="reg_email"
               class="form-control"
               placeholder="jane@hospital.co.ke"
               value="<?= htmlspecialchars($regValues['email'] ?? '') ?>"
               required maxlength="180" autocomplete="email" />
      </div>

      <div class="form-group mb-16">
        <label class="form-label" for="reg_phone">Phone Number</label>
        <input type="tel" id="reg_phone" name="reg_phone"
               class="form-control"
               placeholder="+254 700 000 000"
               value="<?= htmlspecialchars($regValues['phone'] ?? '') ?>"
               maxlength="30" autocomplete="tel" />
      </div>

      <div class="form-group mb-16">
        <label class="form-label" for="reg_password">
          Password <span class="req">*</span>
        </label>
        <div class="pw-wrap">
          <input type="password" id="reg_password" name="reg_password"
                 class="form-control"
                 placeholder="Min. 8 chars, 1 uppercase, 1 number"
                 required minlength="8" autocomplete="new-password"
                 oninput="updateStrength(this.value)" />
          <button type="button" class="pw-toggle"
                  onclick="togglePw('reg_password','eye2')"
                  aria-label="Show/hide password">
            <i class="fa-regular fa-eye" id="eye2"></i>
          </button>
        </div>
        <!-- Password strength bar -->
        <div class="pw-meter">
          <div class="pw-meter__bar">
            <div class="pw-meter__fill" id="pw-fill"></div>
          </div>
          <span class="pw-meter__label" id="pw-label"></span>
        </div>
      </div>

      <div class="form-group mb-16">
        <label class="form-label" for="reg_confirm">
          Confirm Password <span class="req">*</span>
        </label>
        <div class="pw-wrap">
          <input type="password" id="reg_confirm" name="reg_confirm"
                 class="form-control"
                 placeholder="Re-enter your password"
                 required autocomplete="new-password" />
          <button type="button" class="pw-toggle"
                  onclick="togglePw('reg_confirm','eye3')"
                  aria-label="Show/hide confirm password">
            <i class="fa-regular fa-eye" id="eye3"></i>
          </button>
        </div>
      </div>

      <!-- Terms checkbox -->
      <label class="form-terms">
        <input type="checkbox" name="terms" id="terms-check" required />
        <span>
          I agree to the
          <a href="terms.php" target="_blank" rel="noopener">Terms of Use</a>
          and
          <a href="privacy.php" target="_blank" rel="noopener">Privacy Policy</a>
        </span>
      </label>

      <button type="submit" class="btn btn--primary"
              style="width:100%;justify-content:center;padding:11px"
              id="register-submit-btn">
        <span class="btn-label">
          <i class="fa-solid fa-user-plus"></i> Create Account
        </span>
        <span class="btn-spinner"></span>
      </button>
    </form>

    <p class="auth-switch">
      Already have an account?
      <a onclick="switchTab('login')">Sign in →</a>
    </p>
  </div><!-- /panel-register -->


  <!-- ══════════════════════════════════════════════════════
       PANEL 3 — ADMIN LOGIN
       Exact same form as the uploaded file, untouched.
  ══════════════════════════════════════════════════════ -->
  <div id="panel-admin" role="tabpanel"
       class="auth-panel <?= $activeTab === 'admin' ? 'active' : '' ?>">

    <!-- Admin badge -->
    <div class="admin-panel-badge">
      <i class="fa-solid fa-shield-halved"></i> Admin Access
    </div>

    <h2 class="auth-heading">Admin Sign In</h2>
    <p class="auth-subheading" style="margin-bottom:10px">
      Enter your credentials to access the dashboard.
    </p>

    <!-- Identical to uploaded file's error block -->
    <?php if ($loginError && $activeTab === 'admin'): ?>
      <div class="alert alert--error mb-20">
        <i class="fa-solid fa-circle-exclamation"></i>
        <?= htmlspecialchars($loginError) ?>
      </div>
    <?php endif; ?>

    <!--
      form_id = admin_login (so PHP routes to the admin handler)
      All other HTML is identical to the uploaded login.php form.
    -->
    <form method="POST" action="login.php?tab=admin" novalidate>
      <?= $csrf ?>
      <input type="hidden" name="form_id" value="admin_login" />

      <div class="form-group mb-16">
        <label class="form-label" for="admin_email">Email Address</label>
        <input
          type="email" id="admin_email" name="email" class="form-control"
          placeholder="admin@fichimamedical.com"
          value="<?= $activeTab === 'admin' ? htmlspecialchars($loginEmail) : '' ?>"
          required autocomplete="email"
        />
      </div>

      <div class="form-group mb-16">
        <label class="form-label" for="admin_password">Password</label>
        <!-- Exact same structure as the uploaded file -->
        <div style="position:relative">
          <input
            type="password" id="admin_password" name="password" class="form-control"
            placeholder="••••••••"
            required autocomplete="current-password"
            style="padding-right:40px"
          />
          <button type="button" id="toggle-pw"
                  style="position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;color:#94a3b8;cursor:pointer;font-size:.9rem">
            <i class="fa-regular fa-eye" id="pw-icon"></i>
          </button>
        </div>
      </div>

      <!-- Dark button to distinguish admin from user login -->
      <button type="submit" class="btn btn--primary btn--admin-dark"
              style="width:100%;justify-content:center;padding:11px">
        <i class="fa-solid fa-arrow-right-to-bracket"></i>
        Sign In to Admin Panel
      </button>
    </form>

    <p class="auth-switch" style="margin-top:14px">
      <a onclick="switchTab('login')" style="color:var(--text-muted)">
        ← Back to user sign in
      </a>
    </p>
  </div><!-- /panel-admin -->


  <!-- Back-to-website link (same as uploaded file) -->
  <p style="text-align:center;margin-top:20px;font-size:.8rem;color:#94a3b8">
    <a href="index.php" style="color:#1a5cc8">← Back to website</a>
  </p>

</div><!-- /login-card -->


<script>
/* ============================================================
   TAB SWITCHING
   Shows/hides panels and syncs the tab buttons + URL param.
============================================================ */
function switchTab(name) {
  /* Deactivate all panels */
  document.querySelectorAll('.auth-panel').forEach(el => el.classList.remove('active'));

  /* Deactivate all tab buttons */
  document.querySelectorAll('.auth-tab, .auth-admin-tab-btn').forEach(btn => {
    btn.classList.remove('active');
    btn.setAttribute('aria-selected', 'false');
  });

  /* Activate target panel */
  const panel = document.getElementById('panel-' + name);
  if (panel) panel.classList.add('active');

  /* Activate correct button */
  const btn = document.getElementById('tab-btn-' + name);
  if (btn) { btn.classList.add('active'); btn.setAttribute('aria-selected', 'true'); }

  /* Update ?tab= without page reload */
  const url = new URL(window.location.href);
  url.searchParams.set('tab', name);
  history.replaceState(null, '', url.toString());

  /* Focus first visible input */
  setTimeout(() => {
    panel?.querySelector('input:not([type="hidden"])')?.focus();
  }, 60);
}

/* ============================================================
   PASSWORD SHOW / HIDE
   Works for any input/icon pair (same logic as uploaded file).
============================================================ */
function togglePw(inputId, iconId) {
  const inp  = document.getElementById(inputId);
  const icon = document.getElementById(iconId);
  if (!inp) return;
  const hidden  = inp.type === 'password';
  inp.type      = hidden ? 'text' : 'password';
  if (icon) icon.className = 'fa-regular ' + (hidden ? 'fa-eye-slash' : 'fa-eye');
}

/* Admin panel toggle (same as uploaded file — kept for compatibility) */
document.getElementById('toggle-pw')?.addEventListener('click', () => {
  const inp  = document.getElementById('admin_password');
  const icon = document.getElementById('pw-icon');
  if (!inp) return;
  inp.type = inp.type === 'password' ? 'text' : 'password';
  if (icon) icon.className = 'fa-regular ' + (inp.type === 'password' ? 'fa-eye' : 'fa-eye-slash');
});

/* ============================================================
   PASSWORD STRENGTH METER
============================================================ */
function updateStrength(val) {
  const fill  = document.getElementById('pw-fill');
  const label = document.getElementById('pw-label');
  if (!fill || !label) return;

  let score = 0;
  if (val.length >= 8)               score++;
  if (val.length >= 12)              score++;
  if (/[A-Z]/.test(val))             score++;
  if (/[0-9]/.test(val))             score++;
  if (/[^A-Za-z0-9]/.test(val))      score++;

  const levels = [
    { w: '0%',   c: 'transparent', t: '' },
    { w: '25%',  c: '#dc2626',     t: 'Weak' },
    { w: '50%',  c: '#d97706',     t: 'Fair' },
    { w: '70%',  c: '#16a34a',     t: 'Good' },
    { w: '85%',  c: '#16a34a',     t: 'Strong' },
    { w: '100%', c: '#0d9488',     t: 'Very strong' },
  ];
  const lv = levels[Math.min(score, 5)];
  fill.style.width      = val.length === 0 ? '0%' : lv.w;
  fill.style.background = lv.c;
  label.textContent     = lv.t;
  label.style.color     = lv.c;
}

/* ============================================================
   FORM SUBMIT — show loading spinner, basic client validation
============================================================ */
function handleSubmit(formId, btnId) {
  const form = document.getElementById(formId);
  const btn  = document.getElementById(btnId);
  if (!form || !btn) return;

  form.addEventListener('submit', function (e) {
    let valid = true;

    /* Mark empty required fields */
    this.querySelectorAll('[required]').forEach(f => {
      f.classList.remove('is-invalid');
      if (!f.value.trim()) {
        f.classList.add('is-invalid');
        valid = false;
      }
    });

    /* Password match check for register */
    if (formId === 'form-register') {
      const p1 = document.getElementById('reg_password').value;
      const p2 = document.getElementById('reg_confirm').value;
      if (p1 && p2 && p1 !== p2) {
        document.getElementById('reg_confirm').classList.add('is-invalid');
        valid = false;
      }
      if (!document.getElementById('terms-check').checked) valid = false;
    }

    if (!valid) { e.preventDefault(); return; }

    /* Show spinner */
    btn.classList.add('is-loading');
    btn.disabled = true;
  });
}

handleSubmit('form-login',    'login-submit-btn');
handleSubmit('form-register', 'register-submit-btn');

/* ============================================================
   BOOT — initialise correct panel based on PHP / URL ?tab=
============================================================ */
(function () {
  const tab = new URLSearchParams(window.location.search).get('tab') || '<?= $activeTab ?>';
  /* Only call if not already shown by PHP's class logic */
  const activePanel = document.querySelector('.auth-panel.active');
  if (!activePanel || activePanel.id !== 'panel-' + tab) {
    switchTab(tab);
  }
})();
</script>
</body>
</html>