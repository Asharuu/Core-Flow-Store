<?php
require_once __DIR__ . '/../config/database.php';

try {
    $allRoles = $pdo->query("SELECT id, nama FROM v_role ORDER BY id ASC")->fetchAll();
} catch (Exception $e) {
    $allRoles = [
        ['id' => 1, 'nama' => 'Admin'],
        ['id' => 2, 'nama' => 'Staff Pengadaan'],
        ['id' => 3, 'nama' => 'Staff Gudang'],
        ['id' => 4, 'nama' => 'Kasir'],
        ['id' => 5, 'nama' => 'Supervisor'],
    ];
}

$menus = [
    [
        'file'  => 'index.php',
        'label' => 'Ringkasan Toko',
        'roles' => ['Admin', 'Staff Pengadaan', 'Staff Gudang', 'Kasir', 'Supervisor']
    ],
    [
        'file'  => 'pos.php',
        'label' => 'Kasir Penjualan',
        'roles' => ['Admin', 'Kasir']
    ],
    [
        'file'  => 'pengadaan.php',
        'label' => 'Pengadaan Barang',
        'roles' => ['Admin', 'Staff Pengadaan', 'Supervisor']
    ],
    [
        'file'  => 'penerimaan.php',
        'label' => 'Penerimaan Gudang',
        'roles' => ['Admin', 'Staff Gudang']
    ],
    [
        'file'  => 'retur.php',
        'label' => 'Retur Barang',
        'roles' => ['Admin', 'Staff Gudang', 'Staff Pengadaan', 'Supervisor']
    ],
    [
        'file'  => 'kartu-stok.php',
        'label' => 'Buku Kartu Stok',
        'roles' => ['Admin', 'Staff Gudang', 'Staff Pengadaan', 'Supervisor', 'Kasir']
    ],
    [
        'file'  => 'produk.php',
        'label' => 'Produk',
        'roles' => ['Admin', 'Staff Pengadaan', 'Staff Gudang']
    ],
    [
        'file'  => 'vendor.php',
        'label' => 'Vendor',
        'roles' => ['Admin', 'Staff Pengadaan']
    ],
    [
        'file'  => 'margin-penjualan.php',
        'label' => 'Margin Penjualan',
        'roles' => ['Admin', 'Supervisor']
    ],
];
?>
<aside class="dash-sidebar" aria-label="Panel Navigasi">
  <button type="button" id="mobile-nav-toggle" class="mobile-nav-toggle" aria-expanded="false" aria-controls="sidebar-nav">
    <span>Menu Navigasi (<?= htmlspecialchars($currentRole) ?>)</span>
    <span id="mobile-nav-label">Buka</span>
  </button>

  <div id="sidebar-nav" class="sidebar-nav">
    <nav aria-label="Menu Utama" style="display: flex; flex-direction: column; gap: var(--space-xs);">
      <div class="sidebar-title">Menu Utama</div>

      <?php foreach ($menus as $m): ?>
        <?php
        $isAllowed = in_array($currentRole, $m['roles']) || !in_array($currentRole, ['Staff Pengadaan', 'Staff Gudang', 'Kasir', 'Supervisor']);
        ?>
        <?php if ($isAllowed): ?>
          <?php $isActive = ($currentPage === $m['file']) ? 'active' : ''; ?>
          <a href="<?= $m['file'] ?>" class="nav-item <?= $isActive ?>"<?= $isActive ? ' aria-current="page"' : '' ?>>
            <span><?= htmlspecialchars($m['label']) ?></span>
          </a>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>

    <div class="sidebar-role-panel">
      <label for="role-switcher-select" class="sidebar-title" style="margin-top: 0; padding-left: 0; border-bottom: none; display: block;">
        Ganti Peran (Role)
      </label>

      <div>
        <select id="role-switcher-select" class="sidebar-role-select" onchange="handleRoleSwitch(this.value)">
          <optgroup label="Pilih Peran:">
            <?php foreach ($allRoles as $r): ?>
              <option value="<?= htmlspecialchars($r['nama']) ?>" <?= $currentRole === $r['nama'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($r['nama']) ?><?= $currentRole === $r['nama'] ? ' (Aktif)' : '' ?>
              </option>
            <?php endforeach; ?>
          </optgroup>
          <optgroup label="Aksi:">
            <option value="__tambah__">Tambah Role Baru...</option>
          </optgroup>
        </select>
      </div>

      <details id="dropdown-tambah-role" class="dropdown-tambah-role" <?= (isset($_GET['role_status']) && $_GET['role_status'] !== 'success') ? 'open' : '' ?>>
        <summary>
          <span>Tambah Role</span>
          <span class="arrow-indicator" aria-hidden="true">+</span>
        </summary>
        <div class="dropdown-tambah-role-body">
          <form method="POST" action="tambah-role.php">
            <input type="hidden" name="redirect" value="<?= htmlspecialchars($_SERVER['REQUEST_URI'] ?? 'index.php') ?>">
            <label for="input-nama-role" class="form-label" style="font-size: 0.7rem; color: var(--color-ink);">
              Nama Role Baru
            </label>
            <input type="text" id="input-nama-role" name="nama_role" placeholder="Contoh: Manager" class="form-control" style="font-size: 0.85rem; padding: 0.45rem 0.6rem; margin-bottom: 0.45rem; background: var(--color-surface-focus);" required>
            <button type="submit" class="btn btn-sm btn-primary" style="width: 100%;">
              Simpan Role
            </button>
          </form>
        </div>
      </details>

      <?php if (isset($_GET['role_status'])): ?>
        <?php if ($_GET['role_status'] === 'success'): ?>
          <div role="status" style="background: #bbf7d0; color: #14532d; border: 1.5px solid #14532d; padding: 0.4rem 0.55rem; font-family: var(--font-label); font-size: 0.72rem; margin-top: 0.2rem;">
            Role <strong><?= htmlspecialchars($_GET['role_name'] ?? '') ?></strong> aktif.
          </div>
        <?php elseif ($_GET['role_status'] === 'exists'): ?>
          <div role="alert" style="background: #fed7aa; color: #7c2d12; border: 1.5px solid #7c2d12; padding: 0.4rem 0.55rem; font-family: var(--font-label); font-size: 0.72rem; margin-top: 0.2rem;">
            Role <strong><?= htmlspecialchars($_GET['role_name'] ?? '') ?></strong> sudah ada.
          </div>
        <?php elseif ($_GET['role_status'] === 'error'): ?>
          <div role="alert" style="background: #fecdd3; color: #881337; border: 1.5px solid #881337; padding: 0.4rem 0.55rem; font-family: var(--font-label); font-size: 0.72rem; margin-top: 0.2rem;">
            Gagal menyimpan role baru.
          </div>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>

  <script>
  function handleRoleSwitch(val) {
    if (val === '__tambah__') {
      const el = document.getElementById('dropdown-tambah-role');
      if (el) {
        el.open = true;
        const input = document.getElementById('input-nama-role');
        if (input) input.focus();
      }
    } else {
      window.location.href = 'switch-role.php?role=' + encodeURIComponent(val) + '&redirect=' + encodeURIComponent(window.location.pathname);
    }
  }

  (function () {
    const toggle = document.getElementById('mobile-nav-toggle');
    const nav = document.getElementById('sidebar-nav');
    const label = document.getElementById('mobile-nav-label');
    if (!toggle || !nav) return;

    function setOpen(open) {
      nav.classList.toggle('is-open', open);
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (label) label.textContent = open ? 'Tutup' : 'Buka';
    }

    toggle.addEventListener('click', function () {
      setOpen(!nav.classList.contains('is-open'));
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && nav.classList.contains('is-open')) {
        setOpen(false);
        toggle.focus();
      }
    });
  })();
  </script>
</aside>

<main id="main-content" class="main-content" tabindex="-1">
