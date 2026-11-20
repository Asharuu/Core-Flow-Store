<?php
$pageTitle = 'Buku Mutasi Kartu Stok';
require_once __DIR__ . '/config/database.php';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';

$filterBarang = (int)($_GET['idbarang'] ?? 0);
$filterJenis  = trim($_GET['jenis'] ?? '');

if ($filterBarang > 0) {
    $stmt = $pdo->prepare("CALL sp_kartu_stok_barang(?)");
    $stmt->execute([$filterBarang]);
    $logs = $stmt->fetchAll();
    $stmt->closeCursor();

    if ($filterJenis !== '') {
        $logs = array_values(array_filter($logs, function ($row) use ($filterJenis) {
            return $row['jenis_transaksi'] === $filterJenis;
        }));
    }
} else {
    $sql = "
        SELECT k.*, b.nama AS nama_barang, s.nama_satuan
        FROM kartu_stok k
        LEFT JOIN barang b ON k.idbarang = b.idbarang
        LEFT JOIN satuan s ON b.idsatuan = s.idsatuan
        WHERE 1=1
    ";
    $params = [];

    if ($filterJenis !== '') {
        $sql .= " AND k.jenis_transaksi = ?";
        $params[] = $filterJenis;
    }

    $sql .= " ORDER BY k.idkartu_stok DESC LIMIT 100";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $logs = $stmt->fetchAll();
}

$barangOptions = $pdo->query("SELECT idbarang, nama FROM barang ORDER BY nama ASC")->fetchAll();
?>

<div class="c-card-header" style="margin-bottom: var(--space-md);">
  <h1 class="dsp page-title">Buku Mutasi Kartu Stok</h1>
  <span class="mono badge badge-active"><?= count($logs) ?> Catatan Terakhir</span>
</div>

<div class="c-card c-card--paper2" style="margin-bottom: var(--space-lg);">
  <form method="GET" action="kartu-stok.php" class="filter-row">
    <div class="form-group filter-field" style="margin:0;">
      <label for="filter-barang" class="form-label">Pilih Produk</label>
      <select id="filter-barang" name="idbarang" class="form-control">
        <option value="0">Semua Barang</option>
        <?php foreach ($barangOptions as $bo): ?>
          <option value="<?= $bo['idbarang'] ?>" <?= $bo['idbarang'] == $filterBarang ? 'selected' : '' ?>>
            <?= htmlspecialchars($bo['nama']) ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="form-group filter-field" style="margin:0;">
      <label for="filter-jenis" class="form-label">Jenis Mutasi</label>
      <select id="filter-jenis" name="jenis" class="form-control">
        <option value="">Semua Aliran Stok</option>
        <option value="M" <?= $filterJenis === 'M' ? 'selected' : '' ?>>Barang Masuk (Penerimaan)</option>
        <option value="K" <?= $filterJenis === 'K' ? 'selected' : '' ?>>Barang Keluar (Penjualan)</option>
        <option value="R" <?= $filterJenis === 'R' ? 'selected' : '' ?>>Retur ke Vendor</option>
      </select>
    </div>

    <div class="btn-row-group">
      <button type="submit" class="btn btn-secondary">Filter Data</button>
      <a href="kartu-stok.php" class="btn btn-primary">Reset</a>
    </div>
  </form>
</div>

<div class="c-card">
  <div class="table-responsive">
    <table class="c-table">
      <thead>
        <tr>
          <th>ID Mutasi</th>
          <th>Waktu Transaksi</th>
          <th>Nama Barang</th>
          <th>Jenis Aliran</th>
          <th>Masuk (+)</th>
          <th>Keluar (-)</th>
          <th>Sisa Stok</th>
          <th>Ref. Transaksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($logs)): ?>
          <tr><td colspan="8" style="text-align:center; padding:2rem;">Belum ada catatan mutasi stok. Lakukan penerimaan barang atau penjualan untuk mencatat mutasi.</td></tr>
        <?php else: ?>
          <?php foreach ($logs as $k): ?>
            <tr>
              <td class="mono">#<?= $k['idkartu_stok'] ?></td>
              <td class="mono"><?= $k['created_at'] ?></td>
              <td><strong><?= htmlspecialchars($k['nama_barang'] ?? '-') ?></strong></td>
              <td>
                <span class="mono badge <?= $k['jenis_transaksi'] === 'M' ? 'badge-inflow' : 'badge-outflow' ?>">
                  <?= $k['jenis_transaksi'] === 'M' ? 'Masuk' : ($k['jenis_transaksi'] === 'R' ? 'Retur' : 'Keluar') ?>
                </span>
              </td>
              <td class="mono text-inflow">
                <?= $k['masuk'] > 0 ? "+{$k['masuk']}" : '-' ?>
              </td>
              <td class="mono" style="color:var(--color-accent-2); font-weight:800;">
                <?= $k['keluar'] > 0 ? "-{$k['keluar']}" : '-' ?>
              </td>
              <td class="mono" style="font-size:1.15rem; font-weight:900;">
                <?= $k['stock'] ?>
              </td>
              <td class="mono">
                #<?= $k['idtransaksi'] ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
