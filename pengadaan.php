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

    if (!empty($_SESSION['draft_pengadaan'])) {
        $lockedVendorId = (int)$_SESSION['draft_pengadaan'][0]['vendor_id'];
        $lockedVendorName = $_SESSION['draft_pengadaan'][0]['nama_vendor'];
        if ($vendor_id <= 0) {
            $vendor_id = $lockedVendorId;
        }
        if ($vendor_id !== $lockedVendorId) {
            $error = "Satu nota pengadaan hanya untuk satu vendor ({$lockedVendorName}). Kosongkan atau terbitkan draft terlebih dahulu untuk memesan dari vendor lain.";
        }
    }

    if ($error === '' && ($vendor_id <= 0 || $barang_id <= 0 || $jumlah <= 0)) {
        $error = 'Pilih vendor, produk, dan isi jumlah pemesanan dengan benar.';
    } elseif ($error === '') {
        $vStmt = $pdo->prepare("SELECT id AS idvendor, nama AS nama_vendor, badan_hukum, status FROM v_vendor WHERE id = ?");
        $vStmt->execute([$vendor_id]);
        $vendor = $vStmt->fetch();

        $bStmt = $pdo->prepare("SELECT vb.id AS idbarang, vb.nama, vb.harga, vb.status, vs.nama AS nama_satuan FROM v_barang vb LEFT JOIN v_satuan vs ON vb.`id satuan` = vs.id WHERE vb.id = ?");
        $bStmt->execute([$barang_id]);
        $barang = $bStmt->fetch();

        if (!$vendor || $vendor['status'] !== 'A') {
            $error = 'Data vendor tidak valid atau sedang berstatus nonaktif.';
        } elseif (!$barang || (int)$barang['status'] !== 1) {
            $error = $barang
                ? "Produk '{$barang['nama']}' berstatus nonaktif dan tidak dapat ditambahkan ke pengadaan."
                : 'Data produk tidak valid.';
        } else {
            $harga_satuan = (int)$barang['harga'];
            $namaSatuan = $barang['nama_satuan'] ?? 'Unit';
            $existingIdx = null;

            foreach ($_SESSION['draft_pengadaan'] as $idx => $draftItem) {
                if ((int)$draftItem['barang_id'] === (int)$barang['idbarang']) {
                    $existingIdx = $idx;
                    break;
                }
            }

            if ($existingIdx !== null) {
                $newQty = (int)$_SESSION['draft_pengadaan'][$existingIdx]['jumlah'] + $jumlah;
                $_SESSION['draft_pengadaan'][$existingIdx]['harga_satuan'] = $harga_satuan;
                $_SESSION['draft_pengadaan'][$existingIdx]['jumlah'] = $newQty;
                $_SESSION['draft_pengadaan'][$existingIdx]['subtotal'] = $harga_satuan * $newQty;
                $success = "Jumlah '{$barang['nama']}' pada draft diperbarui menjadi {$newQty} {$namaSatuan}.";
            } else {
                $_SESSION['draft_pengadaan'][] = [
                    'vendor_id'    => (int)$vendor['idvendor'],
                    'nama_vendor'  => $vendor['nama_vendor'],
                    'badan_hukum'  => $vendor['badan_hukum'],
                    'barang_id'    => (int)$barang['idbarang'],
                    'nama_barang'  => $barang['nama'],
                    'nama_satuan'  => $namaSatuan,
                    'harga_satuan' => $harga_satuan,
                    'jumlah'       => $jumlah,
                    'subtotal'     => $harga_satuan * $jumlah
                ];
                $success = "Produk '{$barang['nama']}' ({$jumlah} {$namaSatuan}) untuk vendor '{$vendor['nama_vendor']}' ditambahkan ke draft.";
            }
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
        $uniqueVendorIds = array_unique(array_map(function ($item) {
            return (int)$item['vendor_id'];
        }, $_SESSION['draft_pengadaan']));

        if (count($uniqueVendorIds) > 1) {
            $error = 'Draft berisi lebih dari satu vendor. Kosongkan draft atau sisakan barang dari satu vendor saja sebelum menerbitkan pengadaan.';
        } else {
            try {
                $pdo->beginTransaction();

                $user_id = $_SESSION['user']['iduser'] ?? 2;
                $items = $_SESSION['draft_pengadaan'];
                $vId = (int)$items[0]['vendor_id'];
                $vendorName = $items[0]['nama_vendor'];

                $vCheck = $pdo->prepare("SELECT status FROM v_vendor WHERE id = ?");
                $vCheck->execute([$vId]);
                if ($vCheck->fetchColumn() !== 'A') {
                    throw new Exception("Vendor '{$vendorName}' sedang nonaktif dan tidak dapat menerima pengadaan baru.");
                }

                $draftBarangIds = array_values(array_unique(array_map(static function ($item) {
                    return (int)$item['barang_id'];
                }, $items)));
                $placeholders = implode(',', array_fill(0, count($draftBarangIds), '?'));
                $bCheck = $pdo->prepare("SELECT id, nama, status FROM v_barang WHERE id IN ({$placeholders})");
                $bCheck->execute($draftBarangIds);
                $barangStatuses = [];
                foreach ($bCheck->fetchAll() as $bRow) {
                    $barangStatuses[(int)$bRow['id']] = $bRow;
                }
                foreach ($items as $it) {
                    $bid = (int)$it['barang_id'];
                    if (!isset($barangStatuses[$bid]) || (int)$barangStatuses[$bid]['status'] !== 1) {
                        throw new Exception("Produk '{$it['nama_barang']}' berstatus nonaktif. Hapus item tersebut dari draft sebelum menerbitkan pengadaan.");
                    }
                }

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

                $ppn = hitungPpn($pdo, $totalSubtotal);
                $grandTotal = $totalSubtotal + $ppn;
                $pdo->prepare("UPDATE pengadaan SET subtotal_nilai = ?, ppn = ?, total_nilai = ? WHERE idpengadaan = ?")->execute([$totalSubtotal, $ppn, $grandTotal, $idpengadaan]);

                $pdo->commit();

                $_SESSION['draft_pengadaan'] = [];
                $success = "Pengadaan #{$idpengadaan} ke {$vendorName} (" . count($items) . " item, total " . formatRupiah($grandTotal) . ") berhasil diterbitkan.";
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = 'Gagal memproses pengadaan: ' . $e->getMessage();
            }
        }
    }
}

if (isset($_GET['batalkan'])) {
    $idPoBatal = (int)$_GET['batalkan'];
    if ($idPoBatal > 0) {
        try {
            $pdo->beginTransaction();
            $cek = $pdo->prepare("SELECT status FROM v_pengadaan WHERE id = ?");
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

$vendors = $pdo->query("SELECT id AS idvendor, nama AS nama_vendor, badan_hukum, status FROM v_vendor WHERE status = 'A' ORDER BY nama ASC")->fetchAll();
$barangs = $pdo->query("SELECT vb.id AS idbarang, vb.jenis, vb.nama, vb.`id satuan` AS idsatuan, vb.status, vb.harga, vs.nama AS nama_satuan FROM v_barang vb LEFT JOIN v_satuan vs ON vb.`id satuan` = vs.id WHERE vb.status = 1 ORDER BY vb.nama ASC")->fetchAll();

function groupPengadaanStatusRows(array $spRows): array
{
    $grouped = [];
    foreach ($spRows as $row) {
        $idPo = (int)$row['idpengadaan'];
        if (!isset($grouped[$idPo])) {
            $grouped[$idPo] = [
                'idpengadaan'    => $idPo,
                'timestamp'      => $row['timestamp'],
                'status'         => $row['status'],
                'subtotal_nilai' => $row['subtotal_nilai'],
                'ppn'            => $row['ppn'],
                'total_nilai'    => $row['total_nilai'],
                'nama_vendor'    => $row['nama_vendor'],
                'username'       => $row['username'],
                'items'          => [],
                'total_pesan'    => 0,
                'total_sisa'     => 0,
            ];
        }
        if (!empty($row['iddetail_pengadaan'])) {
            $satuan = $row['nama_satuan'] ?: 'Unit';
            $grouped[$idPo]['items'][] = htmlspecialchars((string)($row['nama_barang'] ?? '-'))
                . ' (' . (int)$row['jumlah'] . ' ' . htmlspecialchars((string)$satuan) . ')';
            $grouped[$idPo]['total_pesan'] += (int)($row['jumlah'] ?? 0);
            $grouped[$idPo]['total_sisa'] += (int)($row['sisa'] ?? $row['jumlah'] ?? 0);
        }
    }

    $result = [];
    foreach ($grouped as $po) {
        $po['rincian_barang'] = !empty($po['items']) ? implode('<br>', $po['items']) : '-';
        unset($po['items']);
        $result[] = $po;
    }
    return $result;
}

$rawStatus = strtoupper(trim($_GET['status'] ?? ''));
$filterStatus = in_array($rawStatus, ['P', 'S'], true) ? $rawStatus : '';
$poList = [];
$poQueryError = '';

try {
    if ($filterStatus !== '') {
        $stmtSp = $pdo->prepare("CALL sp_pengadaan_status(?)");
        $stmtSp->execute([$filterStatus]);
        $spRows = $stmtSp->fetchAll();
        $stmtSp->closeCursor();
        $poList = groupPengadaanStatusRows($spRows);
    } else {
        $poList = $pdo->query("
            SELECT vp.id AS idpengadaan, vp.`tanggal pengadaan` AS timestamp, vp.`id user` AS user_iduser, vp.status,
                   vp.`id vendor` AS vendor_idvendor, vp.`subtotal nilai` AS subtotal_nilai, vp.ppn, vp.`total nilai` AS total_nilai,
                   vv.nama AS nama_vendor, vu.`nama user` AS username,
                   GROUP_CONCAT(CONCAT(vb.nama, ' (', vd.jumlah, ' ', IFNULL(vs.nama, 'Unit'), ')') SEPARATOR '<br>') AS rincian_barang,
                   SUM(IFNULL(vd.jumlah, 0)) AS total_pesan,
                   SUM(IFNULL(vd.sisa, vd.jumlah)) AS total_sisa
            FROM v_pengadaan vp
            LEFT JOIN v_vendor vv ON vp.`id vendor` = vv.id
            LEFT JOIN v_user vu ON vp.`id user` = vu.id
            LEFT JOIN v_detail_pengadaan vd ON vp.id = vd.`id pengadaan`
            LEFT JOIN v_barang vb ON vd.`id barang` = vb.id
            LEFT JOIN v_satuan vs ON vb.`id satuan` = vs.id
            GROUP BY vp.id, vp.`tanggal pengadaan`, vp.`id user`, vp.status, vp.`id vendor`, vp.`subtotal nilai`, vp.ppn, vp.`total nilai`, vv.nama, vu.`nama user`
            ORDER BY vp.id DESC
        ")->fetchAll();
    }
} catch (PDOException $e) {
    $poQueryError = $filterStatus !== ''
        ? 'Gagal memuat data pengadaan berdasarkan status. Pastikan stored procedure sp_pengadaan_status sudah dibuat di database.'
        : 'Gagal memuat riwayat pengadaan dari database.';
}

$requestedBarang = (int)($_GET['idbarang'] ?? 0);
$activeBarangIds = array_map(static function ($b) {
    return (int)$b['idbarang'];
}, $barangs);

if ($requestedBarang > 0 && in_array($requestedBarang, $activeBarangIds, true)) {
    $preselectedBarang = $requestedBarang;
} else {
    $preselectedBarang = (int)($barangs[0]['idbarang'] ?? 0);
    if ($requestedBarang > 0 && $error === '') {
        $reqCheck = $pdo->prepare("SELECT nama, status FROM v_barang WHERE id = ?");
        $reqCheck->execute([$requestedBarang]);
        $reqRow = $reqCheck->fetch();
        if ($reqRow && (int)$reqRow['status'] !== 1) {
            $error = "Produk '{$reqRow['nama']}' sedang nonaktif dan tidak dapat dibuatkan pengadaan baru.";
        }
    }
}

$inactiveDraftIds = [];
if (!empty($_SESSION['draft_pengadaan'])) {
    $draftIds = array_values(array_unique(array_map(static function ($item) {
        return (int)$item['barang_id'];
    }, $_SESSION['draft_pengadaan'])));
    $ph = implode(',', array_fill(0, count($draftIds), '?'));
    $dStmt = $pdo->prepare("SELECT id, status FROM v_barang WHERE id IN ({$ph})");
    $dStmt->execute($draftIds);
    $foundActive = [];
    foreach ($dStmt->fetchAll() as $dr) {
        if ((int)$dr['status'] === 1) {
            $foundActive[(int)$dr['id']] = true;
        }
    }
    foreach ($draftIds as $did) {
        if (!isset($foundActive[$did])) {
            $inactiveDraftIds[$did] = true;
        }
    }
}
$hasInactiveDraftItems = !empty($inactiveDraftIds);

$uniqueDraftVendors = [];
foreach ($_SESSION['draft_pengadaan'] as $draftItem) {
    $vid = (int)$draftItem['vendor_id'];
    $uniqueDraftVendors[$vid] = [
        'vendor_id'   => $vid,
        'nama_vendor' => $draftItem['nama_vendor'],
        'badan_hukum' => $draftItem['badan_hukum'] ?? 'P',
    ];
}

$hasMixedLegacyVendors = count($uniqueDraftVendors) > 1;
$activeDraftVendor = count($uniqueDraftVendors) === 1 ? reset($uniqueDraftVendors) : null;

$lockedVendorInList = false;
if ($activeDraftVendor) {
    foreach ($vendors as $v) {
        if ((int)$v['idvendor'] === $activeDraftVendor['vendor_id']) {
            $lockedVendorInList = true;
            break;
        }
    }
}

$draftTotal = 0;
foreach ($_SESSION['draft_pengadaan'] as $it) {
    $draftTotal += (int)$it['subtotal'];
}
$draftPpn = !empty($_SESSION['draft_pengadaan']) ? hitungPpn($pdo, $draftTotal) : 0;
$draftGrandTotal = $draftTotal + $draftPpn;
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
    <div style="display:flex; flex-wrap:wrap; gap:0.4rem; align-items:center;">
      <?php if ($activeDraftVendor): ?>
        <span class="mono badge badge-active">Vendor: <?= htmlspecialchars($activeDraftVendor['nama_vendor']) ?></span>
      <?php endif; ?>
      <span class="mono badge">Harga Master</span>
    </div>
  </div>

  <?php if (empty($vendors) || empty($barangs)): ?>
    <p style="margin: 0; color: var(--color-muted); font-size: var(--text-sm);">
      Pastikan minimal satu vendor aktif dan satu produk tersedia sebelum membuat pengadaan.
    </p>
  <?php else: ?>
    <form method="POST" action="pengadaan.php">
      <input type="hidden" name="action" value="add_draft">

      <div class="form-grid">
        <div class="form-group">
          <label for="vendor-select" class="form-label">Vendor</label>
          <?php if ($activeDraftVendor): ?>
            <input type="hidden" name="vendor_id" value="<?= $activeDraftVendor['vendor_id'] ?>">
            <select id="vendor-select" class="form-control" disabled aria-describedby="vendor-lock-hint">
              <?php if (!$lockedVendorInList): ?>
                <option value="<?= $activeDraftVendor['vendor_id'] ?>" selected>
                  <?= htmlspecialchars($activeDraftVendor['nama_vendor']) ?> (<?= $activeDraftVendor['badan_hukum'] === 'P' ? 'PT' : ($activeDraftVendor['badan_hukum'] === 'C' ? 'CV' : 'UD') ?>)
                </option>
              <?php endif; ?>
              <?php foreach ($vendors as $v): ?>
                <option value="<?= $v['idvendor'] ?>" <?= (int)$v['idvendor'] === $activeDraftVendor['vendor_id'] ? 'selected' : '' ?>>
                  <?= htmlspecialchars($v['nama_vendor']) ?> (<?= $v['badan_hukum'] === 'P' ? 'PT' : ($v['badan_hukum'] === 'C' ? 'CV' : 'UD') ?>)
                </option>
              <?php endforeach; ?>
            </select>
            <small id="vendor-lock-hint" style="display:block; margin-top:0.35rem; color:var(--color-muted); font-size:0.78rem;">
              Satu nota hanya untuk satu vendor. Kosongkan draft untuk ganti vendor.
            </small>
          <?php else: ?>
            <select name="vendor_id" id="vendor-select" class="form-control" required>
              <?php foreach ($vendors as $v): ?>
                <option value="<?= $v['idvendor'] ?>">
                  <?= htmlspecialchars($v['nama_vendor']) ?> (<?= $v['badan_hukum'] === 'P' ? 'PT' : ($v['badan_hukum'] === 'C' ? 'CV' : 'UD') ?>)
                </option>
              <?php endforeach; ?>
            </select>
          <?php endif; ?>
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

      <button type="submit" class="btn btn-secondary" style="margin-top: var(--space-sm);" <?= $hasMixedLegacyVendors ? 'disabled' : '' ?>>
        + Tambah ke Draft
      </button>
    </form>
  <?php endif; ?>
</div>

<div class="c-card c-card--draft" style="margin-bottom: var(--space-xl);">
  <div class="c-card-header">
    <div>
      <h2 class="c-card-title">Daftar Pesanan Sementara (Draft)</h2>
      <?php if ($activeDraftVendor): ?>
        <small style="color: var(--color-muted);">
          Nota pengadaan untuk <strong><?= htmlspecialchars($activeDraftVendor['nama_vendor']) ?></strong> (<?= $activeDraftVendor['badan_hukum'] === 'P' ? 'PT' : ($activeDraftVendor['badan_hukum'] === 'C' ? 'CV' : 'UD') ?>).
        </small>
      <?php else: ?>
        <small style="color: var(--color-muted);">
          Satu nota pengadaan untuk satu vendor dengan beberapa barang.
        </small>
      <?php endif; ?>
    </div>
    <span class="mono badge badge-active"><?= count($_SESSION['draft_pengadaan']) ?> Item</span>
  </div>

  <?php if ($hasMixedLegacyVendors): ?>
    <div class="c-card c-card--error" role="alert" style="margin-bottom:var(--space-md); padding:0.75rem 1rem;">
      <strong>Perhatian:</strong> Draft lama berisi barang dari beberapa vendor. Hapus item atau klik <strong>Kosongkan Draft</strong> hingga hanya tersisa satu vendor.
    </div>
  <?php endif; ?>

  <?php if ($hasInactiveDraftItems): ?>
    <div class="c-card c-card--error" role="alert" style="margin-bottom:var(--space-md); padding:0.75rem 1rem;">
      <strong>Perhatian:</strong> Draft berisi produk berstatus nonaktif. Hapus item nonaktif dari draft sebelum menerbitkan pengadaan.
    </div>
  <?php endif; ?>

  <?php if (empty($_SESSION['draft_pengadaan'])): ?>
    <div style="text-align: center; padding: 2rem; color: var(--color-muted);">
      <p style="margin: 0; font-size: 1.05rem;">Belum ada barang di draft.</p>
      <small>Pilih satu vendor dan tambahkan barang melalui formulir di atas.</small>
    </div>
  <?php else: ?>
    <?php $colSpanSummary = $hasMixedLegacyVendors ? 5 : 4; ?>
    <div class="table-responsive" style="margin-top: var(--space-sm);">
      <table class="c-table">
        <thead>
          <tr>
            <th>No</th>
            <?php if ($hasMixedLegacyVendors): ?>
              <th>Vendor Tujuan</th>
            <?php endif; ?>
            <th>Nama Barang</th>
            <th style="text-align:right;">Harga Satuan</th>
            <th style="text-align:center;">Jumlah (Qty)</th>
            <th style="text-align:right;">Subtotal</th>
            <th style="text-align:center;">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($_SESSION['draft_pengadaan'] as $idx => $it):
            $isInactiveDraft = isset($inactiveDraftIds[(int)$it['barang_id']]);
          ?>
            <tr class="<?= $isInactiveDraft ? 'row-inactive' : '' ?>">
              <td class="mono"><?= $idx + 1 ?></td>
              <?php if ($hasMixedLegacyVendors): ?>
                <td><strong><?= htmlspecialchars($it['nama_vendor']) ?></strong></td>
              <?php endif; ?>
              <td>
                <?= htmlspecialchars($it['nama_barang']) ?>
                <?php if ($isInactiveDraft): ?>
                  <span class="mono badge badge-outflow" style="margin-left:0.35rem;">Nonaktif</span>
                <?php endif; ?>
              </td>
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
          <tr style="background: var(--color-paper-2);">
            <td colspan="<?= $colSpanSummary ?>" style="text-align: right; font-weight: 700;">Subtotal Estimasi Pembelian:</td>
            <td class="mono" style="text-align: right; font-weight: 700;"><?= formatRupiah($draftTotal) ?></td>
            <td></td>
          </tr>
          <tr style="background: var(--color-paper-2);">
            <td colspan="<?= $colSpanSummary ?>" style="text-align: right; font-weight: 700;">Estimasi PPN (11%):</td>
            <td class="mono" style="text-align: right; font-weight: 700;"><?= formatRupiah($draftPpn) ?></td>
            <td></td>
          </tr>
          <tr style="background: var(--color-accent); color: var(--color-ink); font-weight: 800;">
            <td colspan="<?= $colSpanSummary ?>" style="text-align: right;">Total Estimasi Pengadaan (+PPN 11%):</td>
            <td class="mono" style="text-align: right; font-size: 0.95rem;"><?= formatRupiah($draftGrandTotal) ?></td>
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
        <button type="submit" class="btn btn-primary" <?= ($hasMixedLegacyVendors || $hasInactiveDraftItems) ? 'disabled' : '' ?>>
          Terbitkan Pengadaan
        </button>
      </form>
    </div>
  <?php endif; ?>
</div>

<div class="c-card" id="riwayat-pengadaan">
  <div class="c-card-header">
    <h2 class="c-card-title">Riwayat Pengadaan</h2>
    <span class="mono badge <?= $poQueryError !== '' ? 'badge-outflow' : 'badge-active' ?>">
      <?= $poQueryError !== '' ? 'Gagal Memuat' : count($poList) . ' Transaksi' ?>
    </span>
  </div>

  <nav aria-label="Filter status pengadaan" class="btn-row-group" style="margin-bottom: var(--space-md);">
    <a href="pengadaan.php#riwayat-pengadaan" class="btn btn-sm <?= $filterStatus === '' ? 'btn-primary' : 'btn-secondary' ?>"<?= $filterStatus === '' ? ' aria-current="page"' : '' ?>>Semua</a>
    <a href="pengadaan.php?status=P#riwayat-pengadaan" class="btn btn-sm <?= $filterStatus === 'P' ? 'btn-primary' : 'btn-secondary' ?>"<?= $filterStatus === 'P' ? ' aria-current="page"' : '' ?>>Proses (P)</a>
    <a href="pengadaan.php?status=S#riwayat-pengadaan" class="btn btn-sm <?= $filterStatus === 'S' ? 'btn-primary' : 'btn-secondary' ?>"<?= $filterStatus === 'S' ? ' aria-current="page"' : '' ?>>Selesai (S)</a>
  </nav>

  <?php if ($poQueryError !== ''): ?>
    <div class="c-card c-card--error" role="alert" style="margin-bottom: var(--space-md);">
      <strong>Gagal:</strong> <?= htmlspecialchars($poQueryError) ?>
    </div>
  <?php endif; ?>

  <div class="table-responsive">
    <table class="c-table">
      <thead>
        <tr>
          <th>ID Pengadaan</th>
          <th>Tanggal</th>
          <th>Vendor</th>
          <th>Rincian Barang</th>
          <th>Status Pengiriman</th>
          <th style="text-align:right;">Subtotal &amp; PPN (11%)</th>
          <th style="text-align:right;">Total Biaya</th>
          <th style="text-align:center;">Tindakan</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($poList)): ?>
          <?php
          $emptyPoMessage = 'Belum ada riwayat transaksi pengadaan.';
          if ($filterStatus === 'P') {
              $emptyPoMessage = 'Belum ada pengadaan yang berstatus Proses (P).';
          } elseif ($filterStatus === 'S') {
              $emptyPoMessage = 'Belum ada pengadaan yang berstatus Selesai (S).';
          }
          ?>
          <tr><td colspan="8" style="text-align:center; padding:1.5rem;"><?= htmlspecialchars($emptyPoMessage) ?></td></tr>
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
              <td class="mono" style="text-align:right; white-space:nowrap;">
                <div><?= formatRupiah($po['subtotal_nilai']) ?></div>
                <div style="font-size:0.74rem; color:var(--color-muted);">PPN 11%: <?= formatRupiah($po['ppn']) ?></div>
              </td>
              <td class="mono" style="text-align:right; white-space:nowrap;"><strong><?= formatRupiah($po['total_nilai']) ?></strong></td>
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
