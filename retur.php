<?php
$pageTitle = 'Retur Barang ke Vendor';
require_once __DIR__ . '/config/database.php';

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'buat_retur') {
    $iddetail_penerimaan = (int)($_POST['iddetail_penerimaan'] ?? 0);
    $jumlah              = (int)($_POST['jumlah'] ?? 0);
    $alasan              = trim($_POST['alasan'] ?? '');

    if ($iddetail_penerimaan <= 0 || $jumlah <= 0 || $alasan === '') {
        $error = 'Pilih barang penerimaan, isi jumlah retur, dan cantumkan alasan retur dengan lengkap!';
    } else {
        try {
            $pdo->beginTransaction();

            $cekStmt = $pdo->prepare("
                SELECT vdp.id AS iddetail_penerimaan, vdp.`id penerimaan` AS idpenerimaan, vdp.`id barang` AS barang_idbarang, vdp.`jumlah terima` AS jumlah_terima,
                       vp.`id pengadaan` AS idpengadaan, vb.nama AS nama_barang, vb.status AS barang_status,
                       fn_cek_stok(vdp.`id barang`) AS cur_stock,
                       COALESCE((SELECT SUM(vdr.jumlah) FROM v_detail_retur vdr WHERE vdr.`id detail penerimaan` = vdp.id), 0) AS sudah_diretur
                FROM v_detail_penerimaan vdp
                JOIN v_penerimaan vp ON vdp.`id penerimaan` = vp.id
                JOIN v_barang vb ON vdp.`id barang` = vb.id
                WHERE vdp.id = ?
            ");
            $cekStmt->execute([$iddetail_penerimaan]);
            $item = $cekStmt->fetch();

            if (!$item) {
                throw new Exception('Data detail penerimaan tidak ditemukan.');
            }

            if ((int)$item['barang_status'] !== 1) {
                throw new Exception("Produk '{$item['nama_barang']}' berstatus nonaktif dan tidak dapat diretur.");
            }

            $sisaBisaRetur = (int)$item['jumlah_terima'] - (int)$item['sudah_diretur'];
            if ($jumlah > $sisaBisaRetur) {
                throw new Exception("Jumlah retur ({$jumlah}) melebihi sisa jumlah penerimaan yang dapat diretur ({$sisaBisaRetur}).");
            }

            if ($jumlah > (int)$item['cur_stock']) {
                throw new Exception("Stok gudang saat ini ({$item['cur_stock']}) tidak mencukupi untuk diretur sebanyak {$jumlah} unit.");
            }

            $iduser = $_SESSION['user']['iduser'] ?? 3;

            $stmtRetur = $pdo->prepare("INSERT INTO retur (created_at, idpenerimaan, idpengadaan, iduser) VALUES (NOW(), ?, ?, ?)");
            $stmtRetur->execute([$item['idpenerimaan'], $item['idpengadaan'], $iduser]);
            $idretur = (int)$pdo->lastInsertId();

            $stmtDetRetur = $pdo->prepare("INSERT INTO detail_retur (jumlah, alasan, idretur, iddetail_penerimaan) VALUES (?, ?, ?, ?)");
            $stmtDetRetur->execute([$jumlah, $alasan, $idretur, $iddetail_penerimaan]);

            $pdo->commit();
            $success = "Retur #{$idretur} untuk \"{$item['nama_barang']}\" ({$jumlah} unit) berhasil dicatat dan stok gudang telah diperbarui.";
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = 'Gagal memproses retur: ' . $e->getMessage();
        }
    }
}

$preselectedPenerimaan = (int)($_GET['idpenerimaan'] ?? 0);

include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';

$penerimaanItems = $pdo->query("
    SELECT vdp.id AS iddetail_penerimaan, vdp.`id penerimaan` AS idpenerimaan, vdp.`id barang` AS barang_idbarang,
           vdp.`jumlah terima` AS jumlah_terima, vdp.`harga satuan terima` AS harga_satuan_terima,
           vp.`tanggal penerimaan` AS tgl_terima, vp.`id pengadaan` AS idpengadaan,
           vv.nama AS nama_vendor, vb.nama AS nama_barang, vs.nama AS nama_satuan,
           fn_cek_stok(vdp.`id barang`) AS cur_stock,
           COALESCE((SELECT SUM(vdr.jumlah) FROM v_detail_retur vdr WHERE vdr.`id detail penerimaan` = vdp.id), 0) AS sudah_diretur
    FROM v_detail_penerimaan vdp
    JOIN v_penerimaan vp ON vdp.`id penerimaan` = vp.id
    LEFT JOIN v_pengadaan vpo ON vp.`id pengadaan` = vpo.id
    LEFT JOIN v_vendor vv ON vpo.`id vendor` = vv.id
    JOIN v_barang vb ON vdp.`id barang` = vb.id
    LEFT JOIN v_satuan vs ON vb.`id satuan` = vs.id
    WHERE vb.status = 1
    ORDER BY vdp.id DESC
")->fetchAll();

$returHistory = $pdo->query("
    SELECT vrt.id AS idretur, vrt.`tanggal retur` AS created_at, vrt.`id penerimaan` AS idpenerimaan, vrt.`id pengadaan` AS idpengadaan,
           vdr.id AS iddetail_retur, vdr.jumlah, vdr.alasan,
           vb.nama AS nama_barang, vs.nama AS nama_satuan,
           vv.nama AS nama_vendor, vu.`nama user` AS username
    FROM v_detail_retur vdr
    JOIN v_retur vrt ON vdr.`id retur` = vrt.id
    LEFT JOIN v_detail_penerimaan vdp ON vdr.`id detail penerimaan` = vdp.id
    LEFT JOIN v_barang vb ON vdp.`id barang` = vb.id
    LEFT JOIN v_satuan vs ON vb.`id satuan` = vs.id
    LEFT JOIN v_pengadaan vpo ON vrt.`id pengadaan` = vpo.id
    LEFT JOIN v_vendor vv ON vpo.`id vendor` = vv.id
    LEFT JOIN v_user vu ON vrt.`id user` = vu.id
    ORDER BY vrt.id DESC
")->fetchAll();
?>

<div class="c-card-header" style="margin-bottom: var(--space-md);">
  <h1 class="dsp page-title">Retur Barang ke Vendor</h1>
  <span class="mono badge badge-outflow">Petugas: <?= htmlspecialchars($currentUser['username']) ?></span>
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

<div class="c-card c-card--paper2" style="margin-bottom: var(--space-xl);">
  <h2 class="c-card-title" style="margin-bottom: var(--space-md);">Catat Pengembalian (Retur) Barang</h2>

  <?php if (empty($penerimaanItems)): ?>
    <p style="margin: 0; color: var(--color-muted); font-size: var(--text-sm);">
      Belum ada penerimaan barang di gudang yang dapat diretur. Catat penerimaan barang terlebih dahulu.
    </p>
  <?php else: ?>
    <form method="POST" action="retur.php">
      <input type="hidden" name="action" value="buat_retur">

      <div class="form-grid">
        <div class="form-group form-grid-wide">
          <label for="retur-dokumen" class="form-label">Dokumen Penerimaan &amp; Barang</label>
          <select id="retur-dokumen" name="iddetail_penerimaan" class="form-control" required>
            <?php foreach ($penerimaanItems as $pi):
              $sisaRetur = max(0, (int)$pi['jumlah_terima'] - (int)$pi['sudah_diretur']);
            ?>
              <option value="<?= $pi['iddetail_penerimaan'] ?>" <?= $pi['idpenerimaan'] == $preselectedPenerimaan ? 'selected' : '' ?> <?= $sisaRetur <= 0 ? 'disabled' : '' ?>>
                Terima #<?= $pi['idpenerimaan'] ?> (PO #<?= $pi['idpengadaan'] ?>): <?= htmlspecialchars($pi['nama_barang'] ?? '-') ?> | <?= htmlspecialchars($pi['nama_vendor'] ?? '-') ?> (Diterima: <?= $pi['jumlah_terima'] ?>, Bisa Diretur: <?= $sisaRetur ?> <?= htmlspecialchars($pi['nama_satuan'] ?? 'Unit') ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label for="retur-jumlah" class="form-label">Jumlah Diretur (Qty)</label>
          <input type="number" id="retur-jumlah" name="jumlah" class="form-control" value="1" min="1" required>
        </div>

        <div class="form-group">
          <label for="retur-alasan" class="form-label">Alasan Pengembalian</label>
          <input type="text" id="retur-alasan" name="alasan" class="form-control" placeholder="Contoh: Kemasan rusak" maxlength="200" required>
        </div>
      </div>

      <button type="submit" class="btn btn-primary" style="margin-top: var(--space-sm);">
        Simpan Retur Barang
      </button>
    </form>
  <?php endif; ?>
</div>

<div class="c-card">
  <div class="c-card-header">
    <h2 class="c-card-title">Riwayat Retur Barang ke Vendor</h2>
    <span class="mono badge badge-active"><?= count($returHistory) ?> Catatan</span>
  </div>
  <div class="table-responsive">
    <table class="c-table">
      <thead>
        <tr>
          <th>ID Retur</th>
          <th>Waktu Retur</th>
          <th>Ref. Terima</th>
          <th>Vendor</th>
          <th>Barang</th>
          <th>Jumlah Retur</th>
          <th>Alasan</th>
          <th>Petugas</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($returHistory)): ?>
          <tr><td colspan="8" style="text-align:center; padding:1.5rem;">Belum ada riwayat retur barang ke vendor.</td></tr>
        <?php else: ?>
          <?php foreach ($returHistory as $rt): ?>
            <tr>
              <td class="mono">#<?= $rt['idretur'] ?></td>
              <td class="mono"><?= $rt['created_at'] ?></td>
              <td class="mono">#<?= $rt['idpenerimaan'] ?></td>
              <td><strong><?= htmlspecialchars($rt['nama_vendor'] ?? '-') ?></strong></td>
              <td><?= htmlspecialchars($rt['nama_barang'] ?? '-') ?></td>
              <td>
                <span class="mono badge badge-outflow">-<?= $rt['jumlah'] ?> <?= htmlspecialchars($rt['nama_satuan'] ?? 'Unit') ?></span>
              </td>
              <td><?= htmlspecialchars($rt['alasan']) ?></td>
              <td class="mono"><?= htmlspecialchars($rt['username'] ?? '-') ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
