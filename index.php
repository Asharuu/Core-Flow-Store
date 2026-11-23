<?php
$pageTitle = 'Ringkasan Operasional';
require_once __DIR__ . '/config/database.php';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';

$totalBarang = $pdo->query("SELECT COUNT(*) FROM v_barang")->fetchColumn();
$totalVendor = $pdo->query("SELECT COUNT(*) FROM v_vendor")->fetchColumn();
$pendingPO   = $pdo->query("SELECT COUNT(*) FROM v_pengadaan WHERE status = 'P'")->fetchColumn();

$omzetStmt = $pdo->query("SELECT COALESCE(SUM(`total nilai`), 0) AS total_omzet, COUNT(*) AS count_pj FROM v_penjualan");
$omzetRow = $omzetStmt->fetch();
$totalOmzet = $omzetRow['total_omzet'] ?? 0;
$countPj = $omzetRow['count_pj'] ?? 0;

$activeMargin = getActiveMargin($pdo);

$barangStmt = $pdo->query("
    SELECT vb.id AS idbarang, vb.jenis, vb.nama, vb.`id satuan` AS idsatuan, vb.status, vb.harga,
           vs.nama AS nama_satuan,
           fn_cek_stok(vb.id) AS cur_stock
    FROM v_barang vb
    LEFT JOIN v_satuan vs ON vb.`id satuan` = vs.id
    ORDER BY vb.id ASC
");
$barangList = $barangStmt->fetchAll();
$totalStock = array_sum(array_column($barangList, 'cur_stock'));
?>

<div class="c-card c-card--mustard" style="margin-bottom: var(--space-lg); padding: var(--space-lg);">
  <h1 class="dsp page-title" style="line-height: 1;">
    RINGKASAN OPERASIONAL TOKO
  </h1>
  <p style="margin: 0.5rem 0 0; max-width: 65ch; font-size: var(--text-sm);">
    Pantau stok barang, pesanan pengadaan ke vendor, dan transaksi penjualan harian.
  </p>
</div>

<div class="kpi-grid">
  <div class="kpi-card">
    <div class="mono" style="color: var(--color-muted); font-size: 0.75rem;">TOTAL KATALOG BARANG</div>
    <div class="kpi-val"><?= $totalBarang ?></div>
    <div class="mono" style="color: var(--color-accent-2); font-size: 0.75rem;"><?= $totalVendor ?> Vendor Terdaftar</div>
  </div>
  <div class="kpi-card">
    <div class="mono" style="color: var(--color-muted); font-size: 0.75rem;">TOTAL UNIT STOK FISIK</div>
    <div class="kpi-val"><?= number_format($totalStock) ?></div>
    <div class="mono" style="color: var(--color-ink-2); font-size: 0.75rem;">Unit di Gudang</div>
  </div>
  <div class="kpi-card">
    <div class="mono" style="color: var(--color-muted); font-size: 0.75rem;">PO MENUNGGU PENERIMAAN</div>
    <div class="kpi-val" style="color: var(--color-accent-2);"><?= $pendingPO ?></div>
    <div class="mono" style="font-size: 0.75rem;">Pesanan dalam Pengiriman</div>
  </div>
  <div class="kpi-card">
    <div class="mono" style="color: var(--color-muted); font-size: 0.75rem;">MARGIN PENJUALAN AKTIF</div>
    <div class="kpi-val" style="color: var(--color-ink);"><?= $activeMargin ?>%</div>
    <div class="mono" style="color: var(--color-accent-2); font-size: 0.75rem;"><?= $countPj ?> Transaksi Kasir</div>
  </div>
</div>

<div class="shortcut-grid">
  <div class="c-card c-card--paper2" style="padding: var(--space-md);">
    <h2 class="dsp" style="font-size: 1.5rem; margin: 0 0 0.35rem;">PENGADAAN BARANG</h2>
    <p style="font-size: var(--text-sm); margin-bottom: var(--space-md); color: var(--color-ink-2);">
      Buat pesanan (PO) ke vendor atau catat barang masuk untuk memperbarui stok gudang.
    </p>
    <a href="pengadaan.php" class="btn btn-secondary btn-sm">Buat Pesanan PO</a>
  </div>

  <div class="c-card" style="padding: var(--space-md);">
    <h2 class="dsp" style="font-size: 1.5rem; margin: 0 0 0.35rem;">KASIR PENJUALAN (POS)</h2>
    <p style="font-size: var(--text-sm); margin-bottom: var(--space-md); color: var(--color-ink-2);">
      Layani pembelian pelanggan dengan perhitungan otomatis margin dan PPN.
    </p>
    <a href="pos.php" class="btn btn-primary btn-sm">Buka Kasir POS</a>
  </div>
</div>

<div class="c-card">
  <div class="c-card-header">
    <h2 class="c-card-title">STATUS STOK BARANG GUDANG</h2>
    <span class="mono badge badge-active"><?= count($barangList) ?> Barang Terdaftar</span>
  </div>
  <div class="table-responsive">
    <table class="c-table">
      <thead>
        <tr>
          <th>ID</th>
          <th>Nama Barang</th>
          <th>Satuan</th>
          <th>Harga Jual</th>
          <th>Sisa Stok</th>
          <th>Status Stok</th>
          <th>Aksi</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($barangList)): ?>
          <tr><td colspan="7" style="text-align:center; padding:1.5rem;">Belum ada barang terdaftar. Tambahkan produk melalui menu Produk.</td></tr>
        <?php else: ?>
          <?php foreach ($barangList as $b):
            $isAktif = ((int)$b['status'] === 1);
          ?>
            <tr class="<?= !$isAktif ? 'row-inactive' : '' ?>">
              <td class="mono">#<?= $b['idbarang'] ?></td>
              <td><strong><?= htmlspecialchars($b['nama']) ?></strong></td>
              <td><span class="mono"><?= htmlspecialchars($b['nama_satuan'] ?? '-') ?></span></td>
              <td class="mono"><?= formatRupiah($b['harga']) ?></td>
              <td><strong style="font-size: 1.1rem; color: <?= $b['cur_stock'] <= 20 ? 'var(--color-accent-2)' : 'var(--color-ink)' ?>;"><?= $b['cur_stock'] ?></strong></td>
              <td>
                <span class="mono badge <?= $b['cur_stock'] > 20 ? 'badge-inflow' : 'badge-outflow' ?>">
                  <?= $b['cur_stock'] > 20 ? 'Tersedia' : 'Menipis' ?>
                </span>
              </td>
              <td>
                <?php if ($isAktif): ?>
                  <a href="pengadaan.php?idbarang=<?= $b['idbarang'] ?>" class="btn btn-sm btn-secondary">+ Pesan PO</a>
                <?php else: ?>
                  <span class="mono badge badge-outflow">Nonaktif</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
