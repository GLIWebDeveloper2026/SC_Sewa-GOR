<?php
/**
 * Shared Header
 * Expects: $pageTitle (string) set by the including page
 */
if (!isLoggedIn()) {
    redirect('auth/login.php');
}
$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= isset($pageTitle) ? clean($pageTitle) . ' - ' : '' ?>Court Reservation System</title>
<link rel="stylesheet" href="<?= BASE_URL ?>assets/css/style.css">
</head>
<body>
<?php if ($flash): ?>
<div id="flash-data" data-type="<?= clean($flash['type']) ?>" data-message="<?= clean($flash['message']) ?>" style="display:none;"></div>
<?php endif; ?>
<div class="app-wrapper">
<?php include __DIR__ . '/sidebar.php'; ?>
<div class="main-content">
<header class="topbar">
  <div class="topbar-left">
    <button class="menu-toggle" id="menuToggle">☰</button>
    <div class="page-title"><?= isset($pageTitle) ? clean($pageTitle) : 'Dashboard' ?></div>
  </div>
  <div class="topbar-right">
    <div class="user-chip">
      <div class="user-avatar"><?= strtoupper(substr($_SESSION['full_name'] ?? 'U', 0, 1)) ?></div>
      <div>
        <div class="user-name"><?= clean($_SESSION['full_name'] ?? '') ?></div>
        <div class="user-role"><?= clean($_SESSION['role'] ?? '') ?></div>
      </div>
    </div>
    <a href="<?= BASE_URL ?>auth/logout.php" class="btn btn-logout" data-confirm="Yakin ingin logout?">Logout</a>
  </div>
</header>
<main class="content">
