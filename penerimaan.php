<?php
$pageTitle = 'Penerimaan Barang Gudang';
require_once __DIR__ . '/config/database.php';

$success = '';
$error = '';

$autoSelectId = (int)($_GET['terima'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'proses_penerimaan') {
    $idpengadaan = (int)($_POST['idpengadaan'] ?? 0);
    $itemsTerima = $_POST['terima'] ?? [];

    if ($idpengadaan <= 0 || empty($itemsTerima)) {
        $error = 'ID Pengadaan atau rincian item penerimaan tidak valid.';
    } else {
        try {
            $pdo->beginTransaction();

            $check = $pdo->prepare("SELECT id AS idpengadaan, `tanggal pengadaan` AS timestamp, `id user` AS user_iduser, status, `id vendor` AS vendor_idvendor, `subtotal nilai` AS subtotal_nilai, ppn, `total nilai` AS total_nilai FROM v_pengadaan WHERE id = ? AND status = 'P'");
            $check->execute([$idpengadaan]);
            $po = $check->fetch();

            if (!$po) {
                throw new Exception("Pengadaan #{$idpengadaan} tidak ditemukan atau sudah selesai diterima (status S).");
            }

            $detPoStmt = $pdo->prepare("
                SELECT vd.id AS iddetail_pengadaan, vd.`harga satuan` AS harga_satuan, vd.jumlah, vd.`sub total` AS sub_total,
                       vd.sisa, vd.`id barang` AS idbarang, vd.`id pengadaan` AS idpengadaan,
                       vb.nama AS nama_barang, vb.harga AS harga_master_barang, vb.status AS barang_status
                FROM v_detail_pengadaan vd
                LEFT JOIN v_barang vb ON vd.`id barang` = vb.id
                WHERE vd.`id pengadaan` = ?
            ");
            $detPoStmt->execute([$idpengadaan]);
            $existingDetails = [];
            foreach ($detPoStmt->fetchAll() as $d) {
                $existingDetails[$d['iddetail_pengadaan']] = $d;
            }

            $iduser = $_SESSION['user']['iduser'] ?? 3;

            $stmtTerima = $pdo->prepare("INSERT INTO penerimaan (created_at, status, idpengadaan, iduser) VALUES (NOW(), 'A', ?, ?)");
            $stmtTerima->execute([$idpengadaan, $iduser]);
            $idpenerimaan = (int)$pdo->lastInsertId();

            $stmtDetTerima = $pdo->prepare("INSERT INTO detail_penerimaan (idpenerimaan, barang_idbarang, jumlah_terima, harga_satuan_terima, sub_total_terima) VALUES (?, ?, ?, ?, ?)");
            $stmtUpdateSisa = $pdo->prepare("UPDATE detail_pengadaan SET sisa = GREATEST(0, sisa - ?) WHERE iddetail_pengadaan = ?");
            $stmtUpdateHargaBarang = $pdo->prepare("UPDATE barang SET harga = ? WHERE idbarang = ?");

            $totalItemDiterima = 0;
            $itemsProcessedCount = 0;

            foreach ($itemsTerima as $iddetail => $vals) {
                $iddetail = (int)$iddetail;
                $qty = (int)($vals['jumlah'] ?? 0);
                $hargaTerima = (int)($vals['harga'] ?? 0);

                if (!isset($existingDetails[$iddetail])) {
                    continue;
                }

                $curDetail = $existingDetails[$iddetail];
                $curSisa = isset($curDetail['sisa']) ? (int)$curDetail['sisa'] : (int)$curDetail['jumlah'];

                if ($qty <= 0) {
                    continue;
                }

                if ((int)($curDetail['barang_status'] ?? 0) !== 1) {
                    $namaBrg = $curDetail['nama_barang'] ?? ('#' . $curDetail['idbarang']);
                    throw new Exception("Produk '{$namaBrg}' berstatus nonaktif dan tidak dapat diterima ke gudang.");
                }

                if ($qty > $curSisa) {
                    throw new Exception("Jumlah terima ({$qty}) melebihi sisa pesanan ({$curSisa}) untuk barang ID #{$curDetail['idbarang']}.");
                }

                if ($hargaTerima <= 0) {
                    $hargaMaster = (int)($curDetail['harga_master_barang'] ?? 0);
                    $hargaTerima = $hargaMaster > 0 ? $hargaMaster : (int)$curDetail['harga_satuan'];
                }

                $subtotalTerima = $qty * $hargaTerima;

                $stmtDetTerima->execute([
                    $idpenerimaan,
                    $curDetail['idbarang'],
                    $qty,
                    $hargaTerima,
                    $subtotalTerima
                ]);

                $sisaDbSekarang = (int)$pdo->query("SELECT sisa FROM v_detail_pengadaan WHERE id = {$iddetail}")->fetchColumn();
                if ($sisaDbSekarang === $curSisa) {
                    $stmtUpdateSisa->execute([$qty, $iddetail]);
                }

                $stmtUpdateHargaBarang->execute([$hargaTerima, $curDetail['idbarang']]);

                $cekTriggerKS = $pdo->query("SELECT 1 FROM v_kartu_stok WHERE `id transaksi` = {$idpenerimaan} AND `id barang` = {$curDetail['idbarang']} AND `jenis transaksi` = 'M'")->fetch();
                if (!$cekTriggerKS) {
                    $stokLama = getItemCurrentStock($pdo, $curDetail['idbarang']);
                    $stokBaru = $stokLama + $qty;
                    $pdo->prepare("INSERT INTO kartu_stok (jenis_transaksi, masuk, keluar, stock, created_at, idtransaksi, idbarang) VALUES ('M', ?, 0, ?, NOW(), ?, ?)")
                        ->execute([$qty, $stokBaru, $idpenerimaan, $curDetail['idbarang']]);
                }

                $totalItemDiterima += $qty;
                $itemsProcessedCount++;
            }

            if ($itemsProcessedCount === 0) {
                throw new Exception("Masukkan minimal 1 barang dengan jumlah diterima lebih dari 0.");
            }

            $cekSisaStmt = $pdo->prepare("SELECT IFNULL(SUM(sisa), 0) FROM v_detail_pengadaan WHERE `id pengadaan` = ?");
            $cekSisaStmt->execute([$idpengadaan]);
            $sisaSeluruhnya = (int)$cekSisaStmt->fetchColumn();

            if ($sisaSeluruhnya <= 0) {
                $pdo->prepare("UPDATE pengadaan SET status = 'S' WHERE idpengadaan = ?")->execute([$idpengadaan]);
                $statusMsg = "Pengadaan #{$idpengadaan} selesai (Status S).";
            } else {
                $pdo->prepare("UPDATE pengadaan SET status = 'P' WHERE idpengadaan = ?")->execute([$idpengadaan]);
                $statusMsg = "Pengadaan #{$idpengadaan} masih memiliki sisa {$sisaSeluruhnya} unit.";
            }

            $pdo->commit();
            $success = "Penerimaan #{$idpenerimaan} berhasil dicatat ({$totalItemDiterima} unit diterima). {$statusMsg}";
            $autoSelectId = 0;
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = 'Gagal memproses penerimaan: ' . $e->getMessage();
        }
    }
}

include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';

$pendingPOs = $pdo->query("
    SELECT vp.id AS idpengadaan, vp.`tanggal pengadaan` AS timestamp, vp.`id user` AS user_iduser, vp.status,
           vp.`id vendor` AS vendor_idvendor, vp.`subtotal nilai` AS subtotal_nilai, vp.ppn, vp.`total nilai` AS total_nilai,
           vv.nama AS nama_vendor, vu.`nama user` AS username,
           GROUP_CONCAT(CONCAT(vb.nama, ' (Sisa: ', IFNULL(vd.sisa, vd.jumlah), ' ', IFNULL(vs.nama, 'Unit'), ')') SEPARATOR '<br>') AS rincian_sisa,
           SUM(IFNULL(vd.sisa, vd.jumlah)) AS total_sisa
    FROM v_pengadaan vp
    LEFT JOIN v_vendor vv ON vp.`id vendor` = vv.id
    LEFT JOIN v_user vu ON vp.`id user` = vu.id
    LEFT JOIN v_detail_pengadaan vd ON vp.id = vd.`id pengadaan`
    LEFT JOIN v_barang vb ON vd.`id barang` = vb.id
    LEFT JOIN v_satuan vs ON vb.`id satuan` = vs.id
    WHERE vp.status = 'P'
    GROUP BY vp.id, vp.`tanggal pengadaan`, vp.`id user`, vp.status, vp.`id vendor`, vp.`subtotal nilai`, vp.ppn, vp.`total nilai`, vv.nama, vu.`nama user`
    HAVING total_sisa > 0
    ORDER BY vp.id DESC
")->fetchAll();

$selectedPoDetails = [];
$selectedPoHeader = null;
if ($autoSelectId > 0) {
    $selH = $pdo->prepare("
        SELECT vp.id AS idpengadaan, vp.`tanggal pengadaan` AS timestamp, vp.`id user` AS user_iduser, vp.status,
               vp.`id vendor` AS vendor_idvendor, vp.`subtotal nilai` AS subtotal_nilai, vp.ppn, vp.`total nilai` AS total_nilai,
               vv.nama AS nama_vendor, vv.badan_hukum
        FROM v_pengadaan vp
        LEFT JOIN v_vendor vv ON vp.`id vendor` = vv.id
        WHERE vp.id = ? AND vp.status = 'P'
    ");
    $selH->execute([$autoSelectId]);
    $selectedPoHeader = $selH->fetch();

    if ($selectedPoHeader) {
        $selD = $pdo->prepare("
            SELECT vd.id AS iddetail_pengadaan, vd.`harga satuan` AS harga_satuan, vd.jumlah, vd.`sub total` AS sub_total,
                   vd.sisa, vd.`id barang` AS idbarang, vd.`id pengadaan` AS idpengadaan,
                   vb.nama AS nama_barang, vb.harga AS harga_master_barang, vb.status AS barang_status, vs.nama AS nama_satuan
            FROM v_detail_pengadaan vd
            LEFT JOIN v_barang vb ON vd.`id barang` = vb.id
            LEFT JOIN v_satuan vs ON vb.`id satuan` = vs.id
            WHERE vd.`id pengadaan` = ? AND (vd.sisa > 0 OR vd.sisa IS NULL)
        ");
        $selD->execute([$autoSelectId]);
        $selectedPoDetails = $selD->fetchAll();
    }
}

$receivedHistory = $pdo->query("
    SELECT vr.id AS idpenerimaan, vr.`tanggal penerimaan` AS created_at, vr.status, vr.`id pengadaan` AS idpengadaan, vr.`id user` AS iduser,
           vv.nama AS nama_vendor, vu.`nama user` AS username,
           (SELECT COUNT(*) FROM v_detail_penerimaan vdp WHERE vdp.`id penerimaan` = vr.id) AS item_count,
           (SELECT IFNULL(SUM(vdp.`jumlah terima`), 0) FROM v_detail_penerimaan vdp WHERE vdp.`id penerimaan` = vr.id) AS total_qty_terima
    FROM v_penerimaan vr
    LEFT JOIN v_pengadaan vp ON vr.`id pengadaan` = vp.id
    LEFT JOIN v_vendor vv ON vp.`id vendor` = vv.id
    LEFT JOIN v_user vu ON vr.`id user` = vu.id
    ORDER BY vr.id DESC LIMIT 15
")->fetchAll();
?>

<div class="c-card-header" style="margin-bottom: var(--space-md);">
  <h1 class="dsp page-title">Penerimaan Barang</h1>
  <span class="mono badge badge-inflow">Petugas: <?= htmlspecialchars($currentUser['username']) ?></span>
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

<?php if ($selectedPoHeader && !empty($selectedPoDetails)): ?>
  <?php
  $hasActiveReceivableItems = false;
  $hasInactivePoItems = false;
  foreach ($selectedPoDetails as $itCheck) {
      if ((int)($itCheck['barang_status'] ?? 1) === 1) {
          $hasActiveReceivableItems = true;
      } else {
          $hasInactivePoItems = true;
      }
  }
  ?>
  <div class="c-card c-card--paper2" style="margin-bottom: var(--space-xl); border: 2px solid var(--color-ink);">
    <div class="c-card-header">
      <div>
        <span class="mono badge badge-active">Form Penerimaan</span>
        <h2 class="c-card-title" style="margin-top: 0.35rem;">Pengadaan #<?= $selectedPoHeader['idpengadaan'] ?>: <?= htmlspecialchars($selectedPoHeader['nama_vendor']) ?></h2>
      </div>
      <a href="penerimaan.php" class="btn btn-sm btn-secondary">Tutup</a>
    </div>

    <?php if ($hasInactivePoItems): ?>
      <div class="c-card c-card--error" role="alert" style="margin-bottom:var(--space-md); padding:0.75rem 1rem;">
        <strong>Perhatian:</strong> Item bertanda <strong>Nonaktif</strong> tidak dapat diterima sebelum diaktifkan kembali di menu Produk.
      </div>
    <?php endif; ?>

    <form method="POST" action="penerimaan.php">
      <input type="hidden" name="action" value="proses_penerimaan">
      <input type="hidden" name="idpengadaan" value="<?= $selectedPoHeader['idpengadaan'] ?>">

      <div class="table-responsive" style="margin-top: var(--space-sm);">
        <table class="c-table c-table--form">
          <thead>
            <tr>
              <th>Produk</th>
              <th style="text-align:center;">Dipesan</th>
              <th style="text-align:center;">Sisa</th>
              <th style="min-width: 110px;">Jumlah Diterima</th>
              <th style="min-width: 135px;">Harga Beli Aktual (Rp)</th>
              <th style="text-align:right;">Subtotal Terima</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($selectedPoDetails as $it):
              $sisaIt = isset($it['sisa']) ? (int)$it['sisa'] : (int)$it['jumlah'];
              $detId = (int)$it['iddetail_pengadaan'];
              $isItemActive = ((int)($it['barang_status'] ?? 1) === 1);
              $defaultQty = $isItemActive ? $sisaIt : 0;
              $hargaMasterDefault = ((int)($it['harga_master_barang'] ?? 0) > 0) ? (int)$it['harga_master_barang'] : (int)$it['harga_satuan'];
            ?>
              <tr class="<?= !$isItemActive ? 'row-inactive' : '' ?>">
                <td>
                  <strong><?= htmlspecialchars($it['nama_barang']) ?></strong>
                  <?php if (!$isItemActive): ?>
                    <span class="mono badge badge-outflow" style="margin-left:0.35rem;">Nonaktif</span>
                  <?php endif; ?>
                  <div style="font-family:var(--font-label); font-size:0.75rem; letter-spacing:0.02em; color:var(--color-muted); line-height:1.5; margin-top:0.2rem; white-space:nowrap;">
                    <div>Harga Pesan: <?= formatRupiah($it['harga_satuan']) ?></div>
                    <div>Harga Aktual: <?= formatRupiah($it['harga_master_barang']) ?></div>
                  </div>
                </td>
                <td class="mono" style="text-align:center;"><?= $it['jumlah'] ?> <?= htmlspecialchars($it['nama_satuan'] ?? 'Unit') ?></td>
                <td class="mono text-pending" style="text-align:center;"><?= $sisaIt ?> <?= htmlspecialchars($it['nama_satuan'] ?? 'Unit') ?></td>
                <td>
                  <input type="number"
                         id="qty-terima-<?= $detId ?>"
                         name="terima[<?= $detId ?>][jumlah]"
                         class="form-control mono inp-qty"
                         value="<?= $defaultQty ?>"
                         min="0"
                         max="<?= $isItemActive ? $sisaIt : 0 ?>"
                         data-id="<?= $detId ?>"
                         aria-label="Jumlah diterima untuk <?= htmlspecialchars($it['nama_barang']) ?>"
                         <?= !$isItemActive ? 'disabled' : 'required' ?>>
                  <small style="color:var(--color-muted);">
                    <?= $isItemActive ? "Maks: {$sisaIt}" : 'Nonaktif (terkunci 0)' ?>
                  </small>
                </td>
                <td>
                  <input type="number"
                         id="harga-terima-<?= $detId ?>"
                         name="terima[<?= $detId ?>][harga]"
                         class="form-control mono inp-harga"
                         value="<?= $hargaMasterDefault ?>"
                         min="100"
                         data-id="<?= $detId ?>"
                         aria-label="Harga beli aktual untuk <?= htmlspecialchars($it['nama_barang']) ?>"
                         <?= !$isItemActive ? 'disabled' : 'required' ?>>
                </td>
                <td class="mono" style="text-align:right; font-weight:bold;" id="subtotal-display-<?= $detId ?>">
                  <?= formatRupiah($defaultQty * $hargaMasterDefault) ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <div style="display:flex; justify-content:flex-end; align-items:center; margin-top:var(--space-md); padding-top:var(--space-md); border-top:1px solid var(--color-ink-2);">
        <button type="submit" class="btn btn-primary" <?= !$hasActiveReceivableItems ? 'disabled' : '' ?>>
          Simpan Penerimaan
        </button>
      </div>
    </form>
  </div>
<?php endif; ?>

<div class="c-card" style="margin-bottom: var(--space-xl);">
  <div class="c-card-header">
    <h2 class="c-card-title">Antrean Penerimaan Barang (<?= count($pendingPOs) ?>)</h2>
  </div>

  <?php if (empty($pendingPOs)): ?>
    <div style="text-align: center; padding: 2.5rem; color: var(--color-muted);">
      <div class="dsp" style="font-size: 1.5rem; margin-bottom: 0.4rem;">Tidak Ada Antrean</div>
      <p style="margin: 0; font-size: var(--text-sm);">Semua pengadaan barang telah diterima.</p>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="c-table">
        <thead>
          <tr>
            <th>ID Pengadaan</th>
            <th>Tanggal Pesan</th>
            <th>Vendor</th>
            <th>Rincian Barang &amp; Sisa</th>
            <th>Sisa Pending</th>
            <th style="text-align:center;">Tindakan</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($pendingPOs as $po): ?>
            <tr style="<?= $po['idpengadaan'] == $autoSelectId ? 'background:var(--color-paper-2); font-weight:bold;' : '' ?>">
              <td class="mono">#<?= $po['idpengadaan'] ?></td>
              <td class="mono"><?= $po['timestamp'] ?></td>
              <td><strong><?= htmlspecialchars($po['nama_vendor']) ?></strong></td>
              <td><?= $po['rincian_sisa'] ?? '-' ?></td>
              <td>
                <span class="mono badge badge-pending"><?= $po['total_sisa'] ?? 0 ?> Unit Belum Diterima</span>
              </td>
              <td style="text-align:center;">
                <a href="penerimaan.php?terima=<?= $po['idpengadaan'] ?>" class="btn btn-sm btn-primary">
                  Proses Penerimaan
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<div class="c-card">
  <div class="c-card-header">
    <h2 class="c-card-title">Riwayat Penerimaan</h2>
    <span class="mono badge badge-active"><?= count($receivedHistory) ?> Catatan</span>
  </div>
  <div class="table-responsive">
    <table class="c-table">
      <thead>
        <tr>
          <th>ID Terima</th>
          <th>Waktu Penerimaan</th>
          <th>ID Pengadaan</th>
          <th>Vendor</th>
          <th>Jumlah Diterima</th>
          <th>Petugas Penerima</th>
          <th>Status</th>
          <th style="text-align:center;">Tindakan</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($receivedHistory)): ?>
          <tr><td colspan="8" style="text-align:center; padding:1.2rem;">Belum ada riwayat penerimaan barang.</td></tr>
        <?php else: ?>
          <?php foreach ($receivedHistory as $rh): ?>
            <tr>
              <td class="mono">#<?= $rh['idpenerimaan'] ?></td>
              <td class="mono"><?= $rh['created_at'] ?></td>
              <td class="mono">#<?= $rh['idpengadaan'] ?></td>
              <td><strong><?= htmlspecialchars($rh['nama_vendor'] ?? '-') ?></strong></td>
              <td class="mono"><span class="badge badge-inflow">+<?= $rh['total_qty_terima'] ?? 0 ?> Unit</span></td>
              <td class="mono"><?= htmlspecialchars($rh['username'] ?? '-') ?></td>
              <td><span class="mono badge badge-inflow">Diterima</span></td>
              <td style="text-align:center;">
                <a href="retur.php?idpenerimaan=<?= $rh['idpenerimaan'] ?>" class="btn btn-sm btn-secondary">
                  Retur Barang
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
  function calculateRowSubtotals() {
    const qtyInputs = document.querySelectorAll('.inp-qty');
    qtyInputs.forEach(input => {
      const id = input.dataset.id;
      const hargaInput = document.querySelector(`.inp-harga[data-id="${id}"]`);
      const display = document.getElementById(`subtotal-display-${id}`);
      if (hargaInput && display) {
        const qty = parseInt(input.value) || 0;
        const harga = parseInt(hargaInput.value) || 0;
        const sub = qty * harga;
        display.innerText = 'Rp ' + sub.toLocaleString('id-ID');
      }
    });
  }

  document.querySelectorAll('.inp-qty, .inp-harga').forEach(input => {
    input.addEventListener('input', calculateRowSubtotals);
  });
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
