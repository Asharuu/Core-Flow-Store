<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user'])) {
    $_SESSION['user'] = [
        'iduser'    => 1,
        'username'  => 'admin_utama',
        'idrole'    => 1,
        'role_name' => 'Admin'
    ];
    $_SESSION['role'] = 'Admin';
}

$currentUser = $_SESSION['user'];
$currentRole = $_SESSION['role'] ?? 'Admin';
$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover" />
  <title><?= htmlspecialchars($pageTitle ?? 'Core-Flow Store') ?> | Core-Flow Store</title>
  <link rel="stylesheet" href="tokens.css?v=<?= filemtime(__DIR__ . '/../tokens.css') ?>" />
  <link rel="stylesheet" href="styles.css?v=<?= filemtime(__DIR__ . '/../styles.css') ?>" />
</head>
<body>
  <a href="#main-content" class="skip-link">Lewati ke konten utama</a>

  <header class="topbar">
    <div class="topbar__inner">
      <div class="brand-wrap">
        <a href="index.php" class="brand-logo" aria-label="Beranda Core-Flow Store">
          CORE-FLOW <span class="highlight">STORE</span>
        </a>
        <div class="brand-tagline">
          SISTEM OPERASIONAL TOKO &amp; GUDANG
        </div>
      </div>

      <div class="topbar__meta">
        <div class="role-badge" title="Peran pengguna aktif">
          <span style="font-weight: 800;"><?= strtoupper(htmlspecialchars($currentRole)) ?></span>
          <span style="font-size: 0.78em;">(<?= htmlspecialchars($currentUser['username']) ?>)</span>
        </div>

        <a href="logout.php" class="btn btn-sm btn-secondary" title="Keluar dari akun">
          Keluar
        </a>
      </div>
    </div>
  </header>

  <div class="dash-shell">
