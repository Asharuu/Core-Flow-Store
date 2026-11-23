<?php
$pageTitle = 'Vendor';
require_once __DIR__ . '/config/database.php';

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'tambah_vendor') {
    $nama  = trim($_POST['nama_vendor'] ?? '');
    $badan = trim($_POST['badan_hukum'] ?? 'P');

    if ($nama === '') {
        $error = 'Nama vendor wajib diisi!';
    } else {
        try {
            $stmt = $pdo->prepare("INSERT INTO vendor (nama_vendor, badan_hukum, status) VALUES (?, ?, 'A')");
            $stmt->execute([$nama, $badan]);
            $success = "Vendor \"{$nama}\" berhasil ditambahkan!";
        } catch (Exception $e) {
            $error = 'Gagal menambah vendor: ' . $e->getMessage();
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_vendor') {
    $idvendor = (int)($_POST['idvendor'] ?? 0);
    $nama     = trim($_POST['nama_vendor'] ?? '');
    $badan    = trim($_POST['badan_hukum'] ?? 'P');
    $status   = trim($_POST['status'] ?? 'A');

    if ($idvendor <= 0 || $nama === '') {
        $error = 'Data update vendor tidak valid!';
    } else {
        try {
            $stmt = $pdo->prepare("UPDATE vendor SET nama_vendor = ?, badan_hukum = ?, status = ? WHERE idvendor = ?");
            $stmt->execute([$nama, $badan, $status, $idvendor]);
            $success = "Data vendor #{$idvendor} (\"{$nama}\") berhasil diperbarui!";
        } catch (Exception $e) {
            $error = 'Gagal mengupdate vendor: ' . $e->getMessage();
        }
    }
}

if (isset($_GET['hapus'])) {
    $idHapus = (int)$_GET['hapus'];
    if ($idHapus > 0) {
        try {
            $stmt = $pdo->prepare("DELETE FROM vendor WHERE idvendor = ?");
            $stmt->execute([$idHapus]);
            $success = "Vendor #{$idHapus} berhasil dihapus permanen dari database!";
        } catch (PDOException $e) {
            $stmtSoft = $pdo->prepare("UPDATE vendor SET status = 'N' WHERE idvendor = ?");
            $stmtSoft->execute([$idHapus]);
            $success = "Vendor #{$idHapus} memiliki riwayat transaksi PO, status otomatis diubah menjadi NON-AKTIF (Soft Delete).";
        }
    }
}

$editVendor = null;
if (isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    $stmtEdit = $pdo->prepare("SELECT id AS idvendor, nama AS nama_vendor, badan_hukum, status FROM v_vendor WHERE id = ?");
    $stmtEdit->execute([$editId]);
    $editVendor = $stmtEdit->fetch();
}

include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';

$vendors = $pdo->query("SELECT id, nama, badan_hukum, status
                        FROM v_vendor
                        ORDER BY id ASC")->fetchAll();
?>

<div class="c-card-header" style="margin-bottom: var(--space-md);">
  <h1 class="dsp page-title">Data Vendor</h1>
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

<?php if ($editVendor): ?>
  <div class="c-card c-card--mustard" style="margin-bottom: var(--space-xl); border: 2px solid var(--color-ink);">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:var(--space-sm); margin-bottom:var(--space-sm);">
      <h2 class="c-card-title">Edit Vendor #<?= $editVendor['idvendor'] ?></h2>
      <a href="vendor.php" class="btn btn-sm btn-secondary">Batal</a>
    </div>

    <form method="POST" action="vendor.php">
      <input type="hidden" name="action" value="update_vendor">
      <input type="hidden" name="idvendor" value="<?= $editVendor['idvendor'] ?>">

      <div class="form-grid">
        <div class="form-group">
          <label for="edit-nama-vendor" class="form-label">Nama Vendor</label>
          <input type="text" id="edit-nama-vendor" name="nama_vendor" class="form-control" value="<?= htmlspecialchars($editVendor['nama_vendor']) ?>" required>
        </div>
        <div class="form-group">
          <label for="edit-badan-hukum" class="form-label">Badan Hukum</label>
          <select id="edit-badan-hukum" name="badan_hukum" class="form-control" required>
            <option value="P" <?= $editVendor['badan_hukum'] === 'P' ? 'selected' : '' ?>>Perseroan Terbatas (PT)</option>
            <option value="C" <?= $editVendor['badan_hukum'] === 'C' ? 'selected' : '' ?>>Persekutuan Komanditer (CV)</option>
            <option value="U" <?= $editVendor['badan_hukum'] === 'U' ? 'selected' : '' ?>>Usaha Dagang (UD) / Perorangan</option>
          </select>
        </div>
        <div class="form-group">
          <label for="edit-status-vendor" class="form-label">Status</label>
          <select id="edit-status-vendor" name="status" class="form-control" required>
            <option value="A" <?= $editVendor['status'] === 'A' ? 'selected' : '' ?>>Aktif</option>
            <option value="N" <?= $editVendor['status'] === 'N' ? 'selected' : '' ?>>Nonaktif</option>
          </select>
        </div>
      </div>
      <button type="submit" class="btn btn-secondary" style="margin-top:var(--space-sm);">Simpan Perubahan</button>
    </form>
  </div>
<?php else: ?>
  <div class="c-card c-card--paper2" style="margin-bottom: var(--space-xl);">
    <h2 class="c-card-title" style="margin-bottom: var(--space-md);">Tambah Vendor Baru</h2>
    <form method="POST" action="vendor.php">
      <input type="hidden" name="action" value="tambah_vendor">
      <div class="form-grid">
        <div class="form-group">
          <label for="add-nama-vendor" class="form-label">Nama Vendor</label>
          <input type="text" id="add-nama-vendor" name="nama_vendor" class="form-control" placeholder="Contoh: PT Sumber Pangan Makmur" required>
        </div>
        <div class="form-group">
          <label for="add-badan-hukum" class="form-label">Badan Hukum</label>
          <select id="add-badan-hukum" name="badan_hukum" class="form-control" required>
            <option value="P">Perseroan Terbatas (PT)</option>
            <option value="C">Persekutuan Komanditer (CV)</option>
            <option value="U">Usaha Dagang (UD) / Perorangan</option>
          </select>
        </div>
      </div>
      <button type="submit" class="btn btn-primary" style="margin-top:var(--space-sm);">Simpan Vendor</button>
    </form>
  </div>
<?php endif; ?>

<div class="c-card">
  <div class="c-card-header">
    <h2 class="c-card-title">Daftar Vendor</h2>
    <span class="mono badge badge-active"><?= count($vendors) ?> Vendor Terdaftar</span>
  </div>

  <div class="table-responsive">
    <table class="c-table">
      <thead>
        <tr>
          <th>ID Vendor</th>
          <th>Nama Vendor</th>
          <th>Badan Hukum</th>
          <th>Status</th>
          <th style="text-align:center;">Tindakan</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($vendors)): ?>
          <tr><td colspan="5" style="text-align:center; padding:1.5rem;">Belum ada vendor terdaftar. Tambahkan vendor melalui formulir di atas.</td></tr>
        <?php else: ?>
          <?php foreach ($vendors as $v):
            $vId = $v['id'] ?? $v['idvendor'];
            $vNama = $v['nama'] ?? $v['nama_vendor'];
          ?>
            <tr class="<?= $v['status'] === 'N' ? 'row-inactive' : '' ?>">
              <td class="mono">#<?= $vId ?></td>
              <td><strong><?= htmlspecialchars($vNama) ?></strong></td>
              <td>
                <span class="mono badge">
                  <?= $v['badan_hukum'] === 'P' ? 'PT' : ($v['badan_hukum'] === 'C' ? 'CV' : 'UD / Perorangan') ?>
                </span>
              </td>
              <td>
                <span class="mono badge <?= $v['status'] === 'A' ? 'badge-inflow' : 'badge-outflow' ?>">
                  <?= $v['status'] === 'A' ? 'Aktif' : 'Nonaktif' ?>
                </span>
              </td>
              <td style="text-align:center;">
                <div class="btn-row-group">
                  <a href="vendor.php?edit=<?= $vId ?>" class="btn btn-sm btn-secondary">
                    Edit
                  </a>
                  <a href="vendor.php?hapus=<?= $vId ?>" class="btn btn-sm btn-danger" title="Hapus <?= htmlspecialchars($vNama) ?>">
                    Hapus
                  </a>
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
