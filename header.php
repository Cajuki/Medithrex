<?php
/**
 * Fichima Medical Admin — admin/includes/header.php
 * Top navbar + HTML head. Included at top of every admin page.
 * Expects: $pageTitle (string), $activePage (string)
 */

$admin = currentAdmin();
$pageTitle = $pageTitle ?? 'Dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= htmlspecialchars($pageTitle) ?> | Fichima Medical Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,300;9..40,400;9..40,500;9..40,600;9..40,700&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" />
  <link rel="stylesheet" href="admin.css" />
  <?php if (!empty($extraCss)) echo $extraCss; ?>
</head>
<body class="admin-body">

<!-- ═══ SIDEBAR ═══ -->
<aside class="admin-sidebar" id="admin-sidebar">
  <div class="sidebar-brand">
    <div class="sidebar-brand__icon"><i class="fa-solid fa-heart-pulse"></i></div>
    <div>
      <span class="sidebar-brand__name">Fichima</span>
      <span class="sidebar-brand__sub">Admin Panel</span>
    </div>
  </div>

  <nav class="sidebar-nav">
    <div class="sidebar-nav__group">
      <span class="sidebar-nav__group-label">Main</span>
      <a href="admin.php"
         class="sidebar-nav__link <?= ($activePage ?? '') === 'dashboard' ? 'active' : '' ?>">
        <i class="fa-solid fa-gauge-high"></i> Dashboard
      </a>
    </div>

    <div class="sidebar-nav__group">
      <span class="sidebar-nav__group-label">Catalogue</span>
      <a href="ad_products.php"
         class="sidebar-nav__link <?= ($activePage ?? '') === 'products' ? 'active' : '' ?>">
        <i class="fa-solid fa-box-medical"></i> Products
      </a>
      <a href="ad_categories.php"
         class="sidebar-nav__link <?= ($activePage ?? '') === 'categories' ? 'active' : '' ?>">
        <i class="fa-solid fa-tags"></i> Categories
      </a>
    </div>

    <div class="sidebar-nav__group">
      <span class="sidebar-nav__group-label">Sales</span>
      <a href="orders.php"
         class="sidebar-nav__link <?= ($activePage ?? '') === 'orders' ? 'active' : '' ?>">
        <i class="fa-solid fa-cart-shopping"></i> Orders
      </a>
      <a href="ad-quotes.php"
         class="sidebar-nav__link <?= ($activePage ?? '') === 'quotes' ? 'active' : '' ?>">
        <i class="fa-regular fa-file-lines"></i> Quote Requests
      </a>
    </div>

    <div class="sidebar-nav__group">
      <span class="sidebar-nav__group-label">Community</span>
      <a href="ad_users.php"
         class="sidebar-nav__link <?= ($activePage ?? '') === 'users' ? 'active' : '' ?>">
        <i class="fa-solid fa-users"></i> Users
      </a>
      <a href="newsletter.php"
         class="sidebar-nav__link <?= ($activePage ?? '') === 'newsletter' ? 'active' : '' ?>">
        <i class="fa-solid fa-envelope-open-text"></i> Newsletter
      </a>
    </div>

    <div class="sidebar-nav__group">
      <span class="sidebar-nav__group-label">System</span>
      <a href="settings.php"
         class="sidebar-nav__link <?= ($activePage ?? '') === 'settings' ? 'active' : '' ?>">
        <i class="fa-solid fa-gear"></i> Settings
      </a>
      <a href="logout.php" class="sidebar-nav__link sidebar-nav__link--danger">
        <i class="fa-solid fa-arrow-right-from-bracket"></i> Logout
      </a>
    </div>
  </nav>
</aside>

<!-- ═══ MAIN WRAPPER ═══ -->
<div class="admin-main" id="admin-main">

  <!-- Top Navbar -->
  <header class="admin-topbar">
    <div class="topbar-left">
      <button class="topbar-toggle" id="sidebar-toggle" aria-label="Toggle sidebar">
        <i class="fa-solid fa-bars"></i>
      </button>
      <div class="topbar-breadcrumb">
        <span class="topbar-breadcrumb__site">
          <a href="index.php" target="_blank" rel="noopener">
            <i class="fa-solid fa-arrow-up-right-from-square"></i> View Site
          </a>
        </span>
        <span class="topbar-breadcrumb__sep">/</span>
        <span class="topbar-breadcrumb__page"><?= htmlspecialchars($pageTitle) ?></span>
      </div>
    </div>
    <div class="topbar-right">
      <div class="topbar-admin">
        <div class="topbar-admin__avatar"><?= $admin['avatar_letter'] ?></div>
        <div class="topbar-admin__info">
          <span class="topbar-admin__name"><?= htmlspecialchars($admin['name']) ?></span>
          <span class="topbar-admin__role">Administrator</span>
        </div>
        <div class="topbar-admin__dropdown">
          <a href="settings.php"><i class="fa-solid fa-gear"></i> Settings</a>
          <a href="logout.php"><i class="fa-solid fa-arrow-right-from-bracket"></i> Logout</a>
        </div>
      </div>
    </div>
  </header>

  <!-- Page Content starts here -->
  <div class="admin-content">
    <?php if (!empty($_SESSION['flash_success'])): ?>
      <div class="alert alert--success" id="page-flash">
        <i class="fa-solid fa-circle-check"></i>
        <?= htmlspecialchars($_SESSION['flash_success']) ?>
        <button type="button" class="alert__close" onclick="this.parentElement.remove()">
          <i class="fa-solid fa-xmark"></i>
        </button>
      </div>
      <?php unset($_SESSION['flash_success']); ?>
    <?php endif; ?>
    <?php if (!empty($_SESSION['flash_error'])): ?>
      <div class="alert alert--error" id="page-flash">
        <i class="fa-solid fa-circle-exclamation"></i>
        <?= htmlspecialchars($_SESSION['flash_error']) ?>
        <button type="button" class="alert__close" onclick="this.parentElement.remove()">
          <i class="fa-solid fa-xmark"></i>
        </button>
      </div>
      <?php unset($_SESSION['flash_error']); ?>
    <?php endif; ?>
    <script src="admin.js"></script>