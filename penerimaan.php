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

            $check = $pdo->prepare("SELECT * FROM pengadaan WHERE idpengadaan = ? AND status = 'P'");
            $check->execute([$idpengadaan]);
            $po = $check->fetch();

            if (!$po) {
                throw new Exception("Pengadaan #{$idpengadaan} tidak ditemukan atau sudah selesai diterima (status S).");
            }

            $detPoStmt = $pdo->prepare("SELECT * FROM detail_pengadaan WHERE idpengadaan = ?");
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

                if ($qty > $curSisa) {
                    throw new Exception("Jumlah terima ({$qty}) melebihi sisa pesanan ({$curSisa}) untuk barang ID #{$curDetail['idbarang']}.");
                }

                if ($hargaTerima <= 0) {
                    $hargaTerima = (int)$curDetail['harga_satuan'];
                }

                $subtotalTerima = $qty * $hargaTerima;

                $stmtDetTerima->execute([
                    $idpenerimaan,
                    $curDetail['idbarang'],
                    $qty,
                    $hargaTerima,
                    $subtotalTerima
                ]);

                // Cegah pengurangan ganda bila trigger trg_kartu_stok_penerimaan sudah memotong sisa.
                $sisaDbSekarang = (int)$pdo->query("SELECT sisa FROM detail_pengadaan WHERE iddetail_pengadaan = {$iddetail}")->fetchColumn();
                if ($sisaDbSekarang === $curSisa) {
                    $stmtUpdateSisa->execute([$qty, $iddetail]);
                }

                // Harga faktur aktual baru memengaruhi harga master barang setelah penerimaan dicatat.
                $stmtUpdateHargaBarang->execute([$hargaTerima, $curDetail['idbarang']]);

                // Fallback kartu stok bila trigger database belum terpasang.
                $cekTriggerKS = $pdo->query("SELECT 1 FROM kartu_stok WHERE idtransaksi = {$idpenerimaan} AND idbarang = {$curDetail['idbarang']} AND jenis_transaksi = 'M'")->fetch();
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

            $cekSisaStmt = $pdo->prepare("SELECT IFNULL(SUM(sisa), 0) FROM detail_pengadaan WHERE idpengadaan = ?");
            $cekSisaStmt->execute([$idpengadaan]);
            $sisaSeluruhnya = (int)$cekSisaStmt->fetchColumn();

            if ($sisaSeluruhnya <= 0) {
                $pdo->prepare("UPDATE pengadaan SET status = 'S' WHERE idpengadaan = ?")->execute([$idpengadaan]);
                $statusMsg = "Pengadaan #{$idpengadaan} selesai (Status S).";
            } else {
                // Status tetap P selama masih ada sisa unit yang belum diterima.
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
    SELECT p.*, v.nama_vendor, u.username,
           GROUP_CONCAT(CONCAT(b.nama, ' (Sisa: ', IFNULL(d.sisa, d.jumlah), ' ', IFNULL(s.nama_satuan, 'Unit'), ')') SEPARATOR '<br>') AS rincian_sisa,
           SUM(IFNULL(d.sisa, d.jumlah)) AS total_sisa
    FROM pengadaan p
    LEFT JOIN vendor v ON p.vendor_idvendor = v.idvendor
    LEFT JOIN user u ON p.user_iduser = u.iduser
    LEFT JOIN detail_pengadaan d ON p.idpengadaan = d.idpengadaan
    LEFT JOIN barang b ON d.idbarang = b.idbarang
    LEFT JOIN satuan s ON b.idsatuan = s.idsatuan
    WHERE p.status = 'P'
    GROUP BY p.idpengadaan
    HAVING total_sisa > 0
    ORDER BY p.idpengadaan DESC
")->fetchAll();

$selectedPoDetails = [];
$selectedPoHeader = null;
if ($autoSelectId > 0) {
    $selH = $pdo->prepare("
        SELECT p.*, v.nama_vendor, v.badan_hukum
        FROM pengadaan p 
        LEFT JOIN vendor v ON p.vendor_idvendor = v.idvendor 
        WHERE p.idpengadaan = ? AND p.status = 'P'
    ");
    $selH->execute([$autoSelectId]);
    $selectedPoHeader = $selH->fetch();

    if ($selectedPoHeader) {
        $selD = $pdo->prepare("
            SELECT d.*, b.nama AS nama_barang, b.harga AS harga_master_barang, s.nama_satuan
            FROM detail_pengadaan d
            LEFT JOIN barang b ON d.idbarang = b.idbarang
            LEFT JOIN satuan s ON b.idsatuan = s.idsatuan
            WHERE d.idpengadaan = ? AND (d.sisa > 0 OR d.sisa IS NULL)
        ");
        $selD->execute([$autoSelectId]);
        $selectedPoDetails = $selD->fetchAll();
    }
}

$receivedHistory = $pdo->query("
    SELECT r.*, p.idpengadaan, v.nama_vendor, u.username,
           (SELECT COUNT(*) FROM detail_penerimaan dp WHERE dp.idpenerimaan = r.idpenerimaan) AS item_count,
           (SELECT IFNULL(SUM(jumlah_terima), 0) FROM detail_penerimaan dp WHERE dp.idpenerimaan = r.idpenerimaan) AS total_qty_terima
    FROM penerimaan r
    LEFT JOIN pengadaan p ON r.idpengadaan = p.idpengadaan
    LEFT JOIN vendor v ON p.vendor_idvendor = v.idvendor
    LEFT JOIN user u ON r.iduser = u.iduser
    ORDER BY r.idpenerimaan DESC LIMIT 15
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
  <div class="c-card c-card--paper2" style="margin-bottom: var(--space-xl); border: 2px solid var(--color-ink);">
    <div class="c-card-header">
      <div>
        <span class="mono badge badge-active">Form Penerimaan</span>
        <h2 class="c-card-title" style="margin-top: 0.35rem;">Pengadaan #<?= $selectedPoHeader['idpengadaan'] ?>: <?= htmlspecialchars($selectedPoHeader['nama_vendor']) ?></h2>
      </div>
      <a href="penerimaan.php" class="btn btn-sm btn-secondary">Tutup</a>
    </div>

    <form method="POST" action="penerimaan.php">
      <input type="hidden" name="action" value="proses_penerimaan">
      <input type="hidden" name="idpengadaan" value="<?= $selectedPoHeader['idpengadaan'] ?>">

      <div class="table-responsive" style="margin-top: var(--space-sm);">
        <table class="c-table">
          <thead>
            <tr>
              <th>Produk</th>
              <th style="text-align:center;">Dipesan</th>
              <th style="text-align:center;">Sisa</th>
              <th style="min-width: 150px;">Jumlah Diterima</th>
              <th style="min-width: 190px;">Harga Beli Aktual (Rp)</th>
              <th style="text-align:right;">Subtotal Terima</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($selectedPoDetails as $it):
              $sisaIt = isset($it['sisa']) ? (int)$it['sisa'] : (int)$it['jumlah'];
              $detId = (int)$it['iddetail_pengadaan'];
            ?>
              <tr>
                <td>
                  <strong><?= htmlspecialchars($it['nama_barang']) ?></strong>
                  <div class="mono" style="font-size:0.75rem; color:var(--color-muted);">
                    PO: <?= formatRupiah($it['harga_satuan']) ?> | Master: <?= formatRupiah($it['harga_master_barang']) ?>
                  </div>
                </td>
                <td class="mono" style="text-align:center;"><?= $it['jumlah'] ?> <?= htmlspecialchars($it['nama_satuan'] ?? 'Unit') ?></td>
                <td class="mono text-pending" style="text-align:center;"><?= $sisaIt ?> <?= htmlspecialchars($it['nama_satuan'] ?? 'Unit') ?></td>
                <td>
                  <input type="number"
                         id="qty-terima-<?= $detId ?>"
                         name="terima[<?= $detId ?>][jumlah]"
                         class="form-control mono inp-qty"
                         value="<?= $sisaIt ?>"
                         min="0"
                         max="<?= $sisaIt ?>"
                         data-id="<?= $detId ?>"
                         aria-label="Jumlah diterima untuk <?= htmlspecialchars($it['nama_barang']) ?>"
                         required>
                  <small style="color:var(--color-muted);">Maks: <?= $sisaIt ?></small>
                </td>
                <td>
                  <input type="number"
                         id="harga-terima-<?= $detId ?>"
                         name="terima[<?= $detId ?>][harga]"
                         class="form-control mono inp-harga"
                         value="<?= $it['harga_satuan'] ?>"
                         min="100"
                         data-id="<?= $detId ?>"
                         aria-label="Harga beli aktual untuk <?= htmlspecialchars($it['nama_barang']) ?>"
                         required>
                </td>
                <td class="mono" style="text-align:right; font-weight:bold;" id="subtotal-display-<?= $detId ?>">
                  <?= formatRupiah($sisaIt * $it['harga_satuan']) ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <div style="display:flex; justify-content:flex-end; align-items:center; margin-top:var(--space-md); padding-top:var(--space-md); border-top:1px solid var(--color-ink-2);">
        <button type="submit" class="btn btn-primary">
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
