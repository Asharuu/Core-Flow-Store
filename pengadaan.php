<?php
$pageTitle = 'Pengadaan Barang';
require_once __DIR__ . '/config/database.php';

if (!isset($_SESSION['draft_pengadaan'])) {
    $_SESSION['draft_pengadaan'] = [];
}

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_draft') {
    $vendor_id = (int)($_POST['vendor_id'] ?? 0);
    $barang_id = (int)($_POST['barang_id'] ?? 0);
    $jumlah    = (int)($_POST['jumlah'] ?? 0);

    if ($vendor_id <= 0 || $barang_id <= 0 || $jumlah <= 0) {
        $error = 'Pilih vendor, produk, dan isi jumlah pemesanan dengan benar.';
    } else {
        $vStmt = $pdo->prepare("SELECT idvendor, nama_vendor, badan_hukum FROM vendor WHERE idvendor = ?");
        $vStmt->execute([$vendor_id]);
        $vendor = $vStmt->fetch();

        // Harga pengadaan dikunci mengikuti harga master barang saat PO dibuat.
        $bStmt = $pdo->prepare("SELECT b.idbarang, b.nama, b.harga, s.nama_satuan FROM barang b LEFT JOIN satuan s ON b.idsatuan = s.idsatuan WHERE b.idbarang = ?");
        $bStmt->execute([$barang_id]);
        $barang = $bStmt->fetch();

        if (!$vendor || !$barang) {
            $error = 'Data vendor atau produk tidak valid.';
        } else {
            $harga_satuan = (int)$barang['harga'];
            $subtotal = $harga_satuan * $jumlah;

            $_SESSION['draft_pengadaan'][] = [
                'vendor_id'    => $vendor['idvendor'],
                'nama_vendor'  => $vendor['nama_vendor'],
                'badan_hukum'  => $vendor['badan_hukum'],
                'barang_id'    => $barang['idbarang'],
                'nama_barang'  => $barang['nama'],
                'nama_satuan'  => $barang['nama_satuan'] ?? 'Unit',
                'harga_satuan' => $harga_satuan,
                'jumlah'       => $jumlah,
                'subtotal'     => $subtotal
            ];

            $success = "Produk '{$barang['nama']}' ({$jumlah} {$barang['nama_satuan']}) untuk vendor '{$vendor['nama_vendor']}' ditambahkan ke draft.";
        }
    }
}

if (isset($_GET['hapus_draft'])) {
    $idx = (int)$_GET['hapus_draft'];
    if (isset($_SESSION['draft_pengadaan'][$idx])) {
        $itemHapus = $_SESSION['draft_pengadaan'][$idx];
        array_splice($_SESSION['draft_pengadaan'], $idx, 1);
        $success = "Item '{$itemHapus['nama_barang']}' dihapus dari draft.";
    }
}

if (isset($_GET['kosongkan_draft'])) {
    $_SESSION['draft_pengadaan'] = [];
    $success = "Daftar pesanan draft dikosongkan.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit_pengadaan') {
    if (empty($_SESSION['draft_pengadaan'])) {
        $error = 'Daftar pesanan masih kosong. Tambahkan minimal 1 barang sebelum menerbitkan pengadaan.';
    } else {
        try {
            $pdo->beginTransaction();

            $user_id = $_SESSION['user']['iduser'] ?? 2;

            // Setiap PO hanya terikat ke satu vendor di skema tabel pengadaan.
            $groupedByVendor = [];
            foreach ($_SESSION['draft_pengadaan'] as $item) {
                $groupedByVendor[$item['vendor_id']][] = $item;
            }

            $createdPoList = [];

            foreach ($groupedByVendor as $vId => $items) {
                // Header dibuat terlebih dahulu dengan nilai 0 sebelum detail masuk.
                $stmtPo = $pdo->prepare("INSERT INTO pengadaan (timestamp, user_iduser, status, vendor_idvendor, subtotal_nilai, ppn, total_nilai) VALUES (NOW(), ?, 'P', ?, 0, 0, 0)");
                $stmtPo->execute([$user_id, $vId]);
                $idpengadaan = (int)$pdo->lastInsertId();

                $totalSubtotal = 0;

                $stmtDet = $pdo->prepare("INSERT INTO detail_pengadaan (harga_satuan, jumlah, sub_total, sisa, idbarang, idpengadaan) VALUES (?, ?, ?, ?, ?, ?)");

                foreach ($items as $it) {
                    $sub = $it['harga_satuan'] * $it['jumlah'];
                    $totalSubtotal += $sub;
                    $stmtDet->execute([$it['harga_satuan'], $it['jumlah'], $sub, $it['jumlah'], $it['barang_id'], $idpengadaan]);
                }

                // Sinkronisasi fallback bila trigger database tidak aktif di lingkungan pengujian.
                $ppn = hitungPpn($pdo, $totalSubtotal);
                $grandTotal = $totalSubtotal + $ppn;
                $pdo->prepare("UPDATE pengadaan SET subtotal_nilai = ?, ppn = ?, total_nilai = ? WHERE idpengadaan = ?")->execute([$totalSubtotal, $ppn, $grandTotal, $idpengadaan]);

                $createdPoList[] = "#{$idpengadaan} ({$items[0]['nama_vendor']})";
            }

            $pdo->commit();

            $_SESSION['draft_pengadaan'] = [];
            $success = "Pengadaan baru diterbitkan: " . implode(', ', $createdPoList) . ".";
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = 'Gagal memproses pengadaan: ' . $e->getMessage();
        }
    }
}

if (isset($_GET['batalkan'])) {
    $idPoBatal = (int)$_GET['batalkan'];
    if ($idPoBatal > 0) {
        try {
            $pdo->beginTransaction();
            $cek = $pdo->prepare("SELECT status FROM pengadaan WHERE idpengadaan = ?");
            $cek->execute([$idPoBatal]);
            $statusPo = $cek->fetchColumn();

            if ($statusPo === 'P') {
                $pdo->prepare("DELETE FROM detail_pengadaan WHERE idpengadaan = ?")->execute([$idPoBatal]);
                $pdo->prepare("DELETE FROM pengadaan WHERE idpengadaan = ?")->execute([$idPoBatal]);
                $pdo->commit();
                $success = "Pengadaan #{$idPoBatal} berhasil dibatalkan dan dihapus.";
            } else {
                $pdo->rollBack();
                $error = "Pengadaan #{$idPoBatal} sudah berstatus selesai dan tidak dapat dibatalkan.";
            }
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = 'Gagal membatalkan pengadaan: ' . $e->getMessage();
        }
    }
}

include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';

$vendors = $pdo->query("SELECT * FROM vendor WHERE status = 'A' ORDER BY nama_vendor ASC")->fetchAll();
$barangs = $pdo->query("SELECT b.*, s.nama_satuan FROM barang b LEFT JOIN satuan s ON b.idsatuan = s.idsatuan ORDER BY b.nama ASC")->fetchAll();

$poList = $pdo->query("
    SELECT p.*, v.nama_vendor, u.username,
           GROUP_CONCAT(CONCAT(b.nama, ' (', d.jumlah, ' ', IFNULL(s.nama_satuan, 'Unit'), ')') SEPARATOR '<br>') AS rincian_barang,
           SUM(IFNULL(d.jumlah, 0)) AS total_pesan,
           SUM(IFNULL(d.sisa, d.jumlah)) AS total_sisa
    FROM pengadaan p
    LEFT JOIN vendor v ON p.vendor_idvendor = v.idvendor
    LEFT JOIN user u ON p.user_iduser = u.iduser
    LEFT JOIN detail_pengadaan d ON p.idpengadaan = d.idpengadaan
    LEFT JOIN barang b ON d.idbarang = b.idbarang
    LEFT JOIN satuan s ON b.idsatuan = s.idsatuan
    GROUP BY p.idpengadaan
    ORDER BY p.idpengadaan DESC
")->fetchAll();

$preselectedBarang = (int)($_GET['idbarang'] ?? ($barangs[0]['idbarang'] ?? 0));
?>

<div class="c-card-header" style="margin-bottom: var(--space-md);">
  <h1 class="dsp page-title">Pengadaan Barang</h1>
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

<div class="c-card c-card--paper2" style="margin-bottom: var(--space-lg);">
  <div class="c-card-header">
    <h2 class="c-card-title">Tambah Barang ke Draft</h2>
    <span class="mono badge">Harga Master</span>
  </div>

  <form method="POST" action="pengadaan.php">
    <input type="hidden" name="action" value="add_draft">

    <div class="form-grid">
      <div class="form-group">
        <label for="vendor-select" class="form-label">Vendor</label>
        <select name="vendor_id" id="vendor-select" class="form-control" required>
          <?php foreach ($vendors as $v): ?>
            <option value="<?= $v['idvendor'] ?>">
              <?= htmlspecialchars($v['nama_vendor']) ?> (<?= $v['badan_hukum'] === 'P' ? 'PT' : ($v['badan_hukum'] === 'C' ? 'CV' : 'UD') ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label for="barang-select" class="form-label">Produk</label>
        <select name="barang_id" id="barang-select" class="form-control" required>
          <?php foreach ($barangs as $b): ?>
            <option value="<?= $b['idbarang'] ?>" data-harga="<?= (int)$b['harga'] ?>" <?= $b['idbarang'] == $preselectedBarang ? 'selected' : '' ?>>
              <?= htmlspecialchars($b['nama']) ?> (Harga Master: <?= formatRupiah($b['harga']) ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label for="harga-beli" class="form-label">Harga Satuan (Rp)</label>
        <input type="number" name="harga_satuan" id="harga-beli" class="form-control" readonly required>
      </div>

      <div class="form-group">
        <label for="jumlah-pesan" class="form-label">Jumlah (Qty)</label>
        <input type="number" name="jumlah" id="jumlah-pesan" class="form-control" value="10" min="1" required>
      </div>
    </div>

    <button type="submit" class="btn btn-secondary" style="margin-top: var(--space-sm);">
      + Tambah ke Draft
    </button>
  </form>
</div>

<div class="c-card c-card--draft" style="margin-bottom: var(--space-xl);">
  <div class="c-card-header">
    <div>
      <h2 class="c-card-title">Daftar Pesanan Sementara (Draft)</h2>
      <small style="color: var(--color-muted);">Barang yang akan dipesan sebelum diterbitkan ke vendor.</small>
    </div>
    <span class="mono badge badge-active"><?= count($_SESSION['draft_pengadaan']) ?> Item</span>
  </div>

  <?php if (empty($_SESSION['draft_pengadaan'])): ?>
    <div style="text-align: center; padding: 2rem; color: var(--color-muted);">
      <p style="margin: 0; font-size: 1.05rem;">Belum ada barang di draft.</p>
      <small>Tambahkan produk di atas untuk membuat pesanan.</small>
    </div>
  <?php else: ?>
    <div class="table-responsive" style="margin-top: var(--space-sm);">
      <table class="c-table">
        <thead>
          <tr>
            <th>No</th>
            <th>Vendor Tujuan</th>
            <th>Nama Barang</th>
            <th style="text-align:right;">Harga Satuan</th>
            <th style="text-align:center;">Jumlah (Qty)</th>
            <th style="text-align:right;">Subtotal</th>
            <th style="text-align:center;">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php
          $draftTotal = 0;
          foreach ($_SESSION['draft_pengadaan'] as $idx => $it):
            $draftTotal += $it['subtotal'];
          ?>
            <tr>
              <td class="mono"><?= $idx + 1 ?></td>
              <td><strong><?= htmlspecialchars($it['nama_vendor']) ?></strong></td>
              <td><?= htmlspecialchars($it['nama_barang']) ?></td>
              <td class="mono" style="text-align:right;"><?= formatRupiah($it['harga_satuan']) ?></td>
              <td class="mono" style="text-align:center;"><strong><?= $it['jumlah'] ?></strong> <?= htmlspecialchars($it['nama_satuan']) ?></td>
              <td class="mono" style="text-align:right;"><strong><?= formatRupiah($it['subtotal']) ?></strong></td>
              <td style="text-align:center;">
                <a href="pengadaan.php?hapus_draft=<?= $idx ?>" class="btn btn-sm btn-danger" title="Hapus <?= htmlspecialchars($it['nama_barang']) ?> dari draft">
                  Hapus
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr style="background: var(--color-paper-2); font-weight: bold;">
            <td colspan="5" style="text-align: right;">Total Estimasi Pembelian (Sebelum PPN):</td>
            <td class="mono" style="text-align: right;"><?= formatRupiah($draftTotal) ?></td>
            <td></td>
          </tr>
        </tfoot>
      </table>
    </div>

    <div class="btn-row-group" style="display: flex; justify-content: flex-end; margin-top: var(--space-md);">
      <a href="pengadaan.php?kosongkan_draft=1" class="btn btn-secondary">
        Kosongkan Draft
      </a>
      <form method="POST" action="pengadaan.php" style="margin: 0;">
        <input type="hidden" name="action" value="submit_pengadaan">
        <button type="submit" class="btn btn-primary">
          Terbitkan Pengadaan
        </button>
      </form>
    </div>
  <?php endif; ?>
</div>

<div class="c-card">
  <div class="c-card-header">
    <h2 class="c-card-title">Riwayat Pengadaan</h2>
    <span class="mono badge badge-active"><?= count($poList) ?> Transaksi</span>
  </div>
  <div class="table-responsive">
    <table class="c-table">
      <thead>
        <tr>
          <th>ID Pengadaan</th>
          <th>Tanggal</th>
          <th>Vendor</th>
          <th>Rincian Barang</th>
          <th>Status Pengiriman</th>
          <th>Total Biaya (+PPN)</th>
          <th style="text-align:center;">Tindakan</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($poList)): ?>
          <tr><td colspan="7" style="text-align:center; padding:1.5rem;">Belum ada riwayat transaksi pengadaan.</td></tr>
        <?php else: ?>
          <?php foreach ($poList as $po): ?>
            <tr>
              <td class="mono">#<?= $po['idpengadaan'] ?></td>
              <td class="mono"><?= $po['timestamp'] ?></td>
              <td><strong><?= htmlspecialchars($po['nama_vendor']) ?></strong></td>
              <td><?= $po['rincian_barang'] ?? '-' ?></td>
              <td>
                <?php if ($po['status'] === 'S' || (int)$po['total_sisa'] === 0): ?>
                  <span class="mono badge badge-inflow">Diterima Lengkap</span>
                <?php elseif ((int)$po['total_sisa'] < (int)$po['total_pesan']): ?>
                  <span class="mono badge badge-pending">
                    Sebagian Diterima (Sisa: <?= $po['total_sisa'] ?>)
                  </span>
                <?php else: ?>
                  <span class="mono badge badge-pending">Menunggu Kedatangan</span>
                <?php endif; ?>
              </td>
              <td class="mono"><strong><?= formatRupiah($po['total_nilai']) ?></strong></td>
              <td style="text-align:center;">
                <?php if ($po['status'] === 'P'): ?>
                  <div class="btn-row-group">
                    <a href="penerimaan.php?terima=<?= $po['idpengadaan'] ?>" class="btn btn-sm btn-secondary">
                      Terima Barang
                    </a>
                    <a href="pengadaan.php?batalkan=<?= $po['idpengadaan'] ?>" class="btn btn-sm btn-danger" title="Batalkan Pengadaan #<?= $po['idpengadaan'] ?>">
                      Batal
                    </a>
                  </div>
                <?php else: ?>
                  <span class="mono" style="color:var(--color-muted); font-size: 0.85rem;">Selesai</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
  const select = document.getElementById('barang-select');
  const hargaInput = document.getElementById('harga-beli');
  if (select && hargaInput) {
    const updateHarga = () => {
      const opt = select.options[select.selectedIndex];
      if (opt && opt.dataset.harga) {
        hargaInput.value = opt.dataset.harga;
      }
    };
    select.addEventListener('change', updateHarga);
    updateHarga();
  }
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
