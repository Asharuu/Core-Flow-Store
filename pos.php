<?php
$pageTitle = 'Kasir Penjualan';
require_once __DIR__ . '/config/database.php';

$successReceipt = null;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'checkout') {
    $itemsPost = $_POST['items'] ?? [];
    $selectedItems = [];

    foreach ($itemsPost as $idb => $qty) {
        $qty = (int)$qty;
        if ($qty > 0) {
            $selectedItems[(int)$idb] = $qty;
        }
    }

    if (empty($selectedItems)) {
        $error = 'Keranjang belanja masih kosong. Silakan tentukan jumlah barang yang ingin dibeli.';
    } else {
        try {
            $pdo->beginTransaction();

            $marginStmt = $pdo->query("SELECT idmargin_penjualan, persen FROM margin_penjualan WHERE status = 1 ORDER BY updated_at DESC LIMIT 1");
            $marginRow = $marginStmt->fetch();
            $idmargin = $marginRow ? (int)$marginRow['idmargin_penjualan'] : 1;
            $persenMargin = $marginRow ? (float)$marginRow['persen'] : 12.5;

            // Cek ketersediaan stok fisik sebelum checkout
            foreach ($selectedItems as $idb => $qty) {
                $curStok = getItemCurrentStock($pdo, $idb);
                if ($curStok < $qty) {
                    $bNama = $pdo->query("SELECT nama FROM barang WHERE idbarang = {$idb}")->fetchColumn();
                    throw new Exception("Stok untuk '{$bNama}' tidak mencukupi! Sisa stok fisik di gudang: {$curStok}, diminta: {$qty}.");
                }
            }

            $subtotalBase = 0;
            $receiptItems = [];

            foreach ($selectedItems as $idb => $qty) {
                $bStmt = $pdo->prepare("SELECT idbarang, nama, harga FROM barang WHERE idbarang = ?");
                $bStmt->execute([$idb]);
                $b = $bStmt->fetch();

                if (!$b) continue;

                $harga = (int)$b['harga'];
                $sub = $harga * $qty;
                $subtotalBase += $sub;

                $receiptItems[] = [
                    'idbarang' => $b['idbarang'],
                    'nama'     => $b['nama'],
                    'harga'    => $harga,
                    'qty'      => $qty,
                    'subtotal' => $sub
                ];
            }

            $marginNominal = (int) round($subtotalBase * ($persenMargin / 100));
            $subtotalWithMargin = $subtotalBase + $marginNominal;
            $ppn = hitungPpn($pdo, $subtotalWithMargin);
            $grandTotal = $subtotalWithMargin + $ppn;

            // 1. Header Penjualan dibuat terlebih dahulu (AUTO_INCREMENT otomatis, nominal 0 di awal)
            $iduser = $_SESSION['user']['iduser'] ?? 4;

            $stmtPj = $pdo->prepare("INSERT INTO penjualan (created_at, subtotal_nilai, ppn, total_nilai, iduser, idmargin_penjualan) VALUES (NOW(), 0, 0, 0, ?, ?)");
            $stmtPj->execute([$iduser, $idmargin]);
            $idpenjualan = (int)$pdo->lastInsertId();

            // 2. Insert item ke detail_penjualan (AUTO_INCREMENT otomatis)
            $detStmt = $pdo->prepare("INSERT INTO detail_penjualan (harga_satuan, jumlah, subtotal, penjualan_idpenjualan, idbarang) VALUES (?, ?, ?, ?, ?)");

            foreach ($receiptItems as $it) {
                $detStmt->execute([$it['harga'], $it['qty'], $it['subtotal'], $idpenjualan, $it['idbarang']]);
            }

            // 3. Update total header penjualan setelah seluruh detail_penjualan ada (ter-fill dari detail)
            $pdo->prepare("UPDATE penjualan SET subtotal_nilai = ?, ppn = ?, total_nilai = ? WHERE idpenjualan = ?")
                ->execute([$subtotalBase, $ppn, $grandTotal, $idpenjualan]);

            $pdo->commit();

            $successReceipt = [
                'orderId'    => $idpenjualan,
                'kasir'      => $_SESSION['user']['username'] ?? 'rahel_kasir',
                'timestamp'  => date('Y-m-d H:i:s'),
                'items'      => $receiptItems,
                'subtotal'   => $subtotalBase,
                'margin'     => $marginNominal,
                'persenMargin' => $persenMargin,
                'ppn'        => $ppn,
                'grandTotal' => $grandTotal
            ];
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = 'Terjadi kendala saat memproses transaksi: ' . $e->getMessage();
        }
    }
}

include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';

$barangList = $pdo->query("
    SELECT b.*, s.nama_satuan,
           fn_cek_stok(b.idbarang) AS cur_stock
    FROM barang b
    LEFT JOIN satuan s ON b.idsatuan = s.idsatuan
    ORDER BY b.nama ASC
")->fetchAll();

$activeMargin = getActiveMargin($pdo);
?>

<div class="c-card-header" style="margin-bottom: var(--space-md);">
  <h1 class="dsp page-title">KASIR PENJUALAN (POS)</h1>
  <span class="mono badge badge-active">Kasir: <?= htmlspecialchars($currentUser['username']) ?></span>
</div>

<?php if ($error): ?>
  <div class="c-card c-card--error" role="alert" style="margin-bottom:var(--space-md); padding:0.75rem 1rem;">
    <strong>Gagal:</strong> <?= htmlspecialchars($error) ?>
  </div>
<?php endif; ?>

<?php if ($successReceipt): ?>
  <div class="c-card c-card--mustard" role="status" style="margin-bottom: var(--space-lg);">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:var(--space-sm);">
      <div>
        <div class="mono" style="font-weight:700; font-size:0.75rem;">TRANSAKSI SELESAI</div>
        <h2 class="dsp" style="font-size:1.6rem; margin:0.2rem 0;">NOTA PEMBAYARAN #<?= $successReceipt['orderId'] ?></h2>
        <p style="margin:0; font-size:var(--text-sm);">Stok barang otomatis berkurang di kartu stok.</p>
      </div>
      <div>
        <button type="button" onclick="window.print()" class="btn btn-secondary btn-sm">Cetak Struk</button>
      </div>
    </div>

    <div class="receipt-paper">
      <div style="text-align:center; border-bottom:1px dashed var(--color-ink); padding-bottom:0.5rem; margin-bottom:0.5rem;">
        <div class="dsp" style="font-size:1.4rem;">CORE-FLOW STORE</div>
        <div>Bukti Pembayaran Kasir #<?= $successReceipt['orderId'] ?></div>
        <small style="color:var(--color-muted);"><?= $successReceipt['timestamp'] ?> | Kasir: <?= htmlspecialchars($successReceipt['kasir']) ?></small>
      </div>
      <?php foreach ($successReceipt['items'] as $it): ?>
        <div style="display:flex; justify-content:space-between; margin:0.25rem 0;">
          <span><?= htmlspecialchars($it['nama']) ?> x <?= $it['qty'] ?></span>
          <span><?= formatRupiah($it['subtotal']) ?></span>
        </div>
      <?php endforeach; ?>
      <div style="border-top:1px dashed var(--color-ink); margin-top:0.5rem; padding-top:0.5rem;">
        <div style="display:flex; justify-content:space-between;">
          <span>Subtotal:</span>
          <span><?= formatRupiah($successReceipt['subtotal']) ?></span>
        </div>
        <div style="display:flex; justify-content:space-between;">
          <span>Margin Toko (<?= $successReceipt['persenMargin'] ?>%):</span>
          <span>+<?= formatRupiah($successReceipt['margin']) ?></span>
        </div>
        <div style="display:flex; justify-content:space-between;">
          <span>PPN (11%):</span>
          <span>+<?= formatRupiah($successReceipt['ppn']) ?></span>
        </div>
        <div style="display:flex; justify-content:space-between; font-weight:800; font-size:1rem; border-top:1px dashed var(--color-ink); margin-top:0.35rem; padding-top:0.35rem;">
          <span>Total Akhir:</span>
          <span><?= formatRupiah($successReceipt['grandTotal']) ?></span>
        </div>
      </div>
    </div>
  </div>
<?php endif; ?>

<form method="POST" action="pos.php">
  <input type="hidden" name="action" value="checkout">

  <div class="pos-container">
    <div>
      <div class="mono" style="margin-bottom:var(--space-xs); font-weight:700; font-size:0.8rem;">
        PILIH PRODUK &amp; JUMLAH BELI
      </div>
      <?php if (empty($barangList)): ?>
        <div class="c-card" style="text-align:center; padding:2rem; color:var(--color-muted);">
          Belum ada produk di katalog. Tambahkan produk di menu Produk.
        </div>
      <?php else: ?>
        <div class="product-grid">
          <?php foreach ($barangList as $b): ?>
            <div class="product-card">
              <div>
                <span class="mono badge <?= $b['cur_stock'] > 20 ? 'badge-inflow' : 'badge-outflow' ?>">
                  Stok: <?= $b['cur_stock'] ?>
                </span>
                <h2 class="product-card__name"><?= htmlspecialchars($b['nama']) ?></h2>
                <span class="mono" style="color:var(--color-muted); font-size:0.75rem;"><?= htmlspecialchars($b['nama_satuan'] ?? '-') ?></span>
              </div>
              <div style="margin-top:0.6rem;">
                <div class="product-card__price"><?= formatRupiah($b['harga']) ?></div>
                <div style="display:flex; align-items:center; gap:0.4rem; margin-top:0.4rem;">
                  <label for="pos-qty-<?= $b['idbarang'] ?>" class="mono" style="font-size:0.75rem;">Qty:</label>
                  <input type="number" id="pos-qty-<?= $b['idbarang'] ?>" name="items[<?= $b['idbarang'] ?>]" value="0" min="0" max="<?= max(0, $b['cur_stock']) ?>" class="form-control" style="padding:0.3rem; text-align:center; font-weight:800;" <?= $b['cur_stock'] <= 0 ? 'disabled' : '' ?>>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>

    <div>
      <div class="c-card c-card--oxblood" style="padding: var(--space-lg);">
        <h2 class="dsp" style="font-size:1.5rem; margin:0 0 var(--space-sm); color:var(--color-paper);">
          RINGKASAN TRANSAKSI
        </h2>
        <p style="font-size:var(--text-sm); margin-bottom:var(--space-md); color:var(--color-paper-2);">
          Tentukan jumlah pembelian pada daftar produk di samping sebelum menyelesaikan transaksi.
        </p>

        <div style="border-top:1px dashed var(--color-paper-3); padding-top:var(--space-sm); font-size:var(--text-sm);">
          <div style="display:flex; justify-content:space-between; margin-bottom:0.3rem;">
            <span>Margin Penjualan:</span>
            <span class="mono" style="color:var(--color-accent); font-weight:800;"><?= $activeMargin ?>%</span>
          </div>
          <div style="display:flex; justify-content:space-between;">
            <span>Tarif PPN:</span>
            <span class="mono" style="color:var(--color-accent); font-weight:800;">11%</span>
          </div>
        </div>

        <button type="submit" class="btn btn-primary" style="width:100%; margin-top:var(--space-lg); font-size:1.15rem; padding:0.7rem;">
          Bayar &amp; Selesaikan Transaksi
        </button>
      </div>
    </div>
  </div>
</form>

<?php include __DIR__ . '/includes/footer.php'; ?>
