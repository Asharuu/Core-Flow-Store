<?php
$pageTitle = 'Margin Penjualan';
require_once __DIR__ . '/config/database.php';

$success = '';
$error = '';

if (isset($_GET['aktifkan'])) {
    $idm = (int)$_GET['aktifkan'];
    try {
        $pdo->beginTransaction();
        $pdo->query("UPDATE margin_penjualan SET status = 0");
        $stmt = $pdo->prepare("UPDATE margin_penjualan SET status = 1, updated_at = NOW() WHERE idmargin_penjualan = ?");
        $stmt->execute([$idm]);
        $pdo->commit();
        $success = "Margin #{$idm} berhasil diaktifkan sebagai tarif profit utama kasir!";
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = 'Gagal mengaktifkan margin: ' . $e->getMessage();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'tambah_margin') {
    $persen = (float)($_POST['persen'] ?? 0);

    if ($persen <= 0) {
        $error = 'Persentase margin harus lebih besar dari 0!';
    } else {
        try {
            $iduser = $_SESSION['user']['iduser'] ?? 1;
            $stmt = $pdo->prepare("INSERT INTO margin_penjualan (persen, status, iduser, created_at, updated_at) VALUES (?, 0, ?, NOW(), NOW())");
            $stmt->execute([$persen, $iduser]);
            $success = "Skema margin baru ({$persen}%) berhasil ditambahkan!";
        } catch (Exception $e) {
            $error = 'Gagal menambah margin: ' . $e->getMessage();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_margin') {
    $idmargin = (int)($_POST['idmargin_penjualan'] ?? 0);
    $persen   = (float)($_POST['persen'] ?? 0);

    if ($idmargin <= 0 || $persen <= 0) {
        $error = 'Data update margin tidak valid!';
    } else {
        try {
            $stmt = $pdo->prepare("UPDATE margin_penjualan SET persen = ?, updated_at = NOW() WHERE idmargin_penjualan = ?");
            $stmt->execute([$persen, $idmargin]);
            $success = "Tarif margin #{$idmargin} berhasil diubah menjadi {$persen}%!";
        } catch (Exception $e) {
            $error = 'Gagal mengupdate margin: ' . $e->getMessage();
        }
    }
}

if (isset($_GET['hapus'])) {
    $idHapus = (int)$_GET['hapus'];
    if ($idHapus > 0) {
        try {
            $cekAktif = $pdo->prepare("SELECT status FROM v_margin_penjualan WHERE id = ?");
            $cekAktif->execute([$idHapus]);
            $isAktif = $cekAktif->fetchColumn();

            if ($isAktif == 1) {
                $error = "Margin #{$idHapus} sedang aktif digunakan oleh kasir dan tidak boleh dihapus! Aktifkan tarif lain terlebih dahulu.";
            } else {
                $stmt = $pdo->prepare("DELETE FROM margin_penjualan WHERE idmargin_penjualan = ?");
                $stmt->execute([$idHapus]);
                $success = "Skema margin #{$idHapus} berhasil dihapus dari database!";
            }
        } catch (PDOException $e) {
            $error = "Margin #{$idHapus} sudah tercatat dalam riwayat transaksi kasir dan tidak dapat dihapus demi integritas data audit.";
        }
    }
}

$editMargin = null;
if (isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    $stmtEdit = $pdo->prepare("SELECT id AS idmargin_penjualan, `Dibuat pada` AS created_at, persen, status, `id user` AS iduser, `Diperbarui pada` AS updated_at FROM v_margin_penjualan WHERE id = ?");
    $stmtEdit->execute([$editId]);
    $editMargin = $stmtEdit->fetch();
}

include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';

$margins = $pdo->query("
    SELECT vm.id AS idmargin_penjualan,
           vm.persen,
           vm.status,
           vm.`Dibuat pada` AS created_at,
           vm.`Diperbarui pada` AS updated_at,
           vu.`nama user` AS username
    FROM v_margin_penjualan vm
    LEFT JOIN v_user vu ON vm.`id user` = vu.id
    ORDER BY vm.id DESC
")->fetchAll();

$currentActive = getActiveMargin($pdo);
?>

<div class="c-card-header" style="margin-bottom: var(--space-md);">
  <h1 class="dsp page-title">Margin Penjualan Toko</h1>
  <span class="mono badge badge-inflow">Margin Aktif Kasir: <?= $currentActive ?>%</span>
</div>

<?php if ($success): ?>
  <div class="c-card c-card--mustard" role="status" style="margin-bottom:var(--space-md);">
    <strong>Berhasil:</strong> <?= htmlspecialchars($success) ?>
  </div>
<?php endif; ?>

<?php if ($error): ?>
  <div class="c-card c-card--error" role="alert" style="margin-bottom:var(--space-md);">
    <strong>Gagal:</strong> <?= htmlspecialchars($error) ?>
  </div>
<?php endif; ?>

<?php if ($editMargin): ?>
  <div class="c-card c-card--mustard" style="margin-bottom: var(--space-xl); border: 2px solid var(--color-ink);">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:var(--space-sm); margin-bottom:var(--space-sm);">
      <h2 class="c-card-title">Edit Tarif Margin #<?= $editMargin['idmargin_penjualan'] ?></h2>
      <a href="margin-penjualan.php" class="btn btn-sm btn-secondary">Batal</a>
    </div>

    <form method="POST" action="margin-penjualan.php" class="filter-row">
      <input type="hidden" name="action" value="update_margin">
      <input type="hidden" name="idmargin_penjualan" value="<?= $editMargin['idmargin_penjualan'] ?>">

      <div class="form-group filter-field" style="margin:0; max-width:300px;">
        <label for="edit-persen-margin" class="form-label">Persentase Laba / Margin (%)</label>
        <input type="number" id="edit-persen-margin" name="persen" step="0.1" class="form-control" value="<?= $editMargin['persen'] ?>" required>
      </div>
      <button type="submit" class="btn btn-secondary">Simpan Perubahan</button>
    </form>
  </div>
<?php else: ?>
  <div class="c-card c-card--paper2" style="margin-bottom: var(--space-xl);">
    <h2 class="c-card-title" style="margin-bottom: var(--space-md);">Tambah Skema Tarif Baru</h2>
    <form method="POST" action="margin-penjualan.php" class="filter-row">
      <input type="hidden" name="action" value="tambah_margin">
      <div class="form-group filter-field" style="margin:0; max-width:300px;">
        <label for="add-persen-margin" class="form-label">Persentase Laba / Margin (%)</label>
        <input type="number" id="add-persen-margin" name="persen" step="0.1" class="form-control" placeholder="Contoh: 18.5" required>
      </div>
      <button type="submit" class="btn btn-primary">Simpan Skema Margin</button>
    </form>
  </div>
<?php endif; ?>

<div class="c-card">
  <div class="c-card-header">
    <h2 class="c-card-title">Daftar Skema Margin Toko</h2>
    <span class="mono badge badge-active"><?= count($margins) ?> Skema Terdaftar</span>
  </div>

  <div class="table-responsive">
    <table class="c-table">
      <thead>
        <tr>
          <th>ID</th>
          <th>Tarif Persen</th>
          <th>Status Penerapan</th>
          <th>Ditetapkan Oleh</th>
          <th>Terakhir Diperbarui</th>
          <th style="text-align:center;">Tindakan</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($margins)): ?>
          <tr><td colspan="6" style="text-align:center; padding:1.5rem;">Belum ada skema margin penjualan. Tambahkan skema baru melalui formulir di atas.</td></tr>
        <?php else: ?>
          <?php foreach ($margins as $m): ?>
            <tr style="<?= $m['status'] == 1 ? 'background:var(--color-paper-2); font-weight:bold;' : '' ?>">
              <td class="mono">#<?= $m['idmargin_penjualan'] ?></td>
              <td><strong style="font-size:1.25rem;"><?= $m['persen'] ?>%</strong></td>
              <td>
                <span class="mono badge <?= $m['status'] == 1 ? 'badge-inflow' : 'badge' ?>">
                  <?= $m['status'] == 1 ? 'Aktif (Kasir)' : 'Tidak Aktif' ?>
                </span>
              </td>
              <td class="mono"><?= htmlspecialchars($m['username'] ?? 'admin') ?></td>
              <td class="mono"><?= $m['updated_at'] ?></td>
              <td style="text-align:center;">
                <div class="btn-row-group">
                  <?php if ($m['status'] != 1): ?>
                    <a href="margin-penjualan.php?aktifkan=<?= $m['idmargin_penjualan'] ?>" class="btn btn-sm btn-primary">
                      Aktifkan
                    </a>
                  <?php else: ?>
                    <span class="mono" style="color:var(--color-accent-2); font-weight:800; padding:0.2rem 0.5rem;">[Aktif]</span>
                  <?php endif; ?>

                  <a href="margin-penjualan.php?edit=<?= $m['idmargin_penjualan'] ?>" class="btn btn-sm btn-secondary">
                    Edit
                  </a>

                  <?php if ($m['status'] != 1): ?>
                    <a href="margin-penjualan.php?hapus=<?= $m['idmargin_penjualan'] ?>" class="btn btn-sm btn-danger" title="Hapus skema margin <?= $m['persen'] ?>%">
                      Hapus
                    </a>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
