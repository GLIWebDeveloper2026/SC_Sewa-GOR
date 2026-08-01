<?php
$currentPage = basename($_SERVER['PHP_SELF']);
$currentDir  = basename(dirname($_SERVER['PHP_SELF']));

function navActive($dirMatch, $currentDir) {
    return $dirMatch === $currentDir ? 'active' : '';
}
?>
<aside class="sidebar" id="sidebar">
  <div class="sidebar-brand">
    <div class="logo-icon">TM</div>
    <span>Gor Tunas Muda</span>
  </div>
  <nav class="sidebar-nav">
    <a href="<?= BASE_URL ?>dashboard.php" class="nav-item <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>">
      <span class="icon">▦</span> Dashboard
    </a>

    <div class="nav-section-title">Master Data</div>
    <a href="<?= BASE_URL ?>customers/index.php" class="nav-item <?= navActive('customers', $currentDir) ?>">
      <span class="icon">☺</span> Customers
    </a>
    <a href="<?= BASE_URL ?>court_types/index.php" class="nav-item <?= navActive('court_types', $currentDir) ?>">
      <span class="icon">◲</span> Court Types
    </a>
    <a href="<?= BASE_URL ?>courts/index.php" class="nav-item <?= navActive('courts', $currentDir) ?>">
      <span class="icon">▣</span> Courts
    </a>
    <a href="<?= BASE_URL ?>pricing_rules/index.php" class="nav-item <?= navActive('pricing_rules', $currentDir) ?>">
      <span class="icon">$</span> Pricing Rules
    </a>

    <div class="nav-section-title">Reservation</div>
    <a href="<?= BASE_URL ?>bookings/index.php" class="nav-item <?= navActive('bookings', $currentDir) ?>">
      <span class="icon">▤</span> Bookings
    </a>
    <a href="<?= BASE_URL ?>recurring/index.php" class="nav-item <?= navActive('recurring', $currentDir) ?>">
      <span class="icon">⟳</span> Recurring Booking
    </a>
    <a href="<?= BASE_URL ?>payments/index.php" class="nav-item <?= navActive('payments', $currentDir) ?>">
      <span class="icon">◈</span> Payments
    </a>
    <a href="<?= BASE_URL ?>events/index.php" class="nav-item <?= navActive('events', $currentDir) ?>">
      <span class="icon">★</span> Events
    </a>

    <div class="nav-section-title">Approval</div>
    <a href="<?= BASE_URL ?>cancellation/index.php" class="nav-item <?= navActive('cancellation', $currentDir) ?>">
      <span class="icon">⊘</span> Cancellation
    </a>
    <a href="<?= BASE_URL ?>approval_logs/index.php" class="nav-item <?= navActive('approval_logs', $currentDir) ?>">
      <span class="icon">☑</span> Approval Logs
    </a>
  </nav>
</aside>
