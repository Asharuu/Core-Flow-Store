<?php
$pageTitle = 'Buku Mutasi Kartu Stok';
require_once __DIR__ . '/config/database.php';

function renderKartuStokRows(array $logs, bool $hasActiveFilter): string
{
    ob_start();
    if (empty($logs)) {
        $emptyMessage = $hasActiveFilter
            ? 'Tidak ada catatan mutasi untuk filter yang dipilih. Ubah pilihan produk atau jenis mutasi, atau klik Reset.'
            : 'Belum ada catatan mutasi stok. Lakukan penerimaan barang atau penjualan untuk mencatat mutasi.';
        ?>
        <tr>
          <td colspan="8" style="text-align:center; padding:2rem;"><?= htmlspecialchars($emptyMessage) ?></td>
        </tr>
        <?php
    } else {
        foreach ($logs as $k) {
            $jenis = $k['jenis_transaksi'] ?? '';
            $badgeClass = $jenis === 'M' ? 'badge-inflow' : 'badge-outflow';
            $badgeLabel = $jenis === 'M' ? 'Masuk' : ($jenis === 'R' ? 'Retur' : 'Keluar');
            $masuk = (int)($k['masuk'] ?? 0);
            $keluar = (int)($k['keluar'] ?? 0);
            ?>
            <tr>
              <td class="mono">#<?= htmlspecialchars((string)($k['idkartu_stok'] ?? '')) ?></td>
              <td class="mono"><?= htmlspecialchars((string)($k['created_at'] ?? '')) ?></td>
              <td><strong><?= htmlspecialchars($k['nama_barang'] ?? '-') ?></strong></td>
              <td>
                <span class="mono badge <?= $badgeClass ?>">
                  <?= $badgeLabel ?>
                </span>
              </td>
              <td class="mono text-inflow">
                <?= $masuk > 0 ? '+' . $masuk : '-' ?>
              </td>
              <td class="mono" style="color:var(--color-accent-2); font-weight:800;">
                <?= $keluar > 0 ? '-' . $keluar : '-' ?>
              </td>
              <td class="mono" style="font-size:1.15rem; font-weight:900;">
                <?= htmlspecialchars((string)($k['stock'] ?? '0')) ?>
              </td>
              <td class="mono">
                #<?= htmlspecialchars((string)($k['idtransaksi'] ?? '')) ?>
              </td>
            </tr>
            <?php
        }
    }
    return ob_get_clean();
}

$filterBarang = max(0, (int)($_GET['idbarang'] ?? 0));
$rawJenis = trim($_GET['jenis'] ?? '');
$filterJenis = in_array($rawJenis, ['M', 'K', 'R'], true) ? $rawJenis : '';
$hasActiveFilter = ($filterBarang > 0 || $filterJenis !== '');
$isAjax = isset($_GET['ajax']) && $_GET['ajax'] === '1';

$logs = [];
$queryError = '';

try {
    if ($filterBarang > 0) {
        $stmt = $pdo->prepare("CALL sp_kartu_stok_barang(?)");
        $stmt->execute([$filterBarang]);
        $logs = $stmt->fetchAll();
        $stmt->closeCursor();

        if ($filterJenis !== '') {
            $logs = array_values(array_filter($logs, static function ($row) use ($filterJenis) {
                return ($row['jenis_transaksi'] ?? '') === $filterJenis;
            }));
        }
    } else {
        $sql = "
            SELECT vk.id AS idkartu_stok, vk.`jenis transaksi` AS jenis_transaksi, vk.masuk, vk.keluar, vk.stok AS stock,
                   vk.`tanggal transaksi` AS created_at, vk.`id transaksi` AS idtransaksi, vk.`id barang` AS idbarang,
                   vb.nama AS nama_barang, vs.nama AS nama_satuan
            FROM v_kartu_stok vk
            LEFT JOIN v_barang vb ON vk.`id barang` = vb.id
            LEFT JOIN v_satuan vs ON vb.`id satuan` = vs.id
            WHERE 1=1
        ";
        $params = [];

        if ($filterJenis !== '') {
            $sql .= " AND vk.`jenis transaksi` = ?";
            $params[] = $filterJenis;
        }

        $sql .= " ORDER BY vk.id DESC LIMIT 100";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $logs = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    $queryError = 'Gagal memuat data mutasi stok. Periksa koneksi database atau coba lagi.';
}

if ($isAjax) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    if ($queryError !== '') {
        http_response_code(500);
        echo json_encode([
            'ok' => false,
            'error' => $queryError,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode([
        'ok' => true,
        'count' => count($logs),
        'countLabel' => count($logs) . ' Catatan Terakhir',
        'rowsHtml' => renderKartuStokRows($logs, $hasActiveFilter),
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$barangOptions = [];
try {
    $barangOptions = $pdo->query("SELECT id AS idbarang, nama, status FROM v_barang ORDER BY nama ASC")->fetchAll();
} catch (PDOException $e) {
    if ($queryError === '') {
        $queryError = 'Gagal memuat daftar produk filter. Muat ulang halaman untuk mencoba lagi.';
    }
}

include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/sidebar.php';
?>

<div class="c-card-header" style="margin-bottom: var(--space-md);">
  <h1 class="dsp page-title">Buku Mutasi Kartu Stok</h1>
  <span id="filter-count-badge" class="mono badge <?= $queryError !== '' ? 'badge-outflow' : 'badge-active' ?>">
    <?= $queryError !== '' ? 'Gagal Memuat' : count($logs) . ' Catatan Terakhir' ?>
  </span>
</div>

<div class="c-card c-card--paper2" style="margin-bottom: var(--space-lg);">
  <form id="kartu-stok-filter-form" method="GET" action="kartu-stok.php" class="filter-row filter-row--ledger">
    <div class="form-group filter-field" style="margin:0;">
      <label for="filter-barang" class="form-label">Pilih Produk</label>
      <select id="filter-barang" name="idbarang" class="form-control">
        <option value="0">Semua Barang</option>
        <?php foreach ($barangOptions as $bo): ?>
          <option value="<?= (int)$bo['idbarang'] ?>" <?= (int)$bo['idbarang'] === $filterBarang ? 'selected' : '' ?>>
            <?= htmlspecialchars($bo['nama']) ?><?= (int)($bo['status'] ?? 1) === 0 ? ' (Nonaktif)' : '' ?>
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
      <noscript>
        <button type="submit" class="btn btn-secondary">Filter Data</button>
      </noscript>
      <a href="kartu-stok.php" id="filter-reset-btn" class="btn btn-primary">Reset</a>
    </div>
  </form>
</div>

<div id="kartu-stok-live" class="sr-only" aria-live="polite" aria-atomic="true"></div>

<div id="kartu-stok-error" class="c-card c-card--error" role="alert" style="margin-bottom: var(--space-md);" <?= $queryError === '' ? 'hidden' : '' ?>>
  <div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap: var(--space-sm);">
    <span id="kartu-stok-error-text"><?= htmlspecialchars($queryError) ?></span>
    <button type="button" id="filter-retry-btn" class="btn btn-sm btn-secondary">Coba Lagi</button>
  </div>
</div>

<div class="c-card">
  <div id="kartu-stok-table-wrap" class="table-responsive" aria-busy="false">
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
      <tbody id="kartu-stok-tbody">
        <?php if ($queryError !== ''): ?>
          <tr>
            <td colspan="8" style="text-align:center; padding:2rem;">Data belum dapat ditampilkan. Klik Coba Lagi untuk memuat ulang.</td>
          </tr>
        <?php else: ?>
          <?= renderKartuStokRows($logs, $hasActiveFilter) ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<script>
  (function () {
    const form = document.getElementById('kartu-stok-filter-form');
    const selectBarang = document.getElementById('filter-barang');
    const selectJenis = document.getElementById('filter-jenis');
    const resetBtn = document.getElementById('filter-reset-btn');
    const retryBtn = document.getElementById('filter-retry-btn');
    const tbody = document.getElementById('kartu-stok-tbody');
    const tableWrap = document.getElementById('kartu-stok-table-wrap');
    const countBadge = document.getElementById('filter-count-badge');
    const errorBox = document.getElementById('kartu-stok-error');
    const errorText = document.getElementById('kartu-stok-error-text');
    const liveRegion = document.getElementById('kartu-stok-live');

    if (!form || !selectBarang || !selectJenis || !tbody || !tableWrap || !countBadge) {
      return;
    }

    let activeController = null;
    let requestSeq = 0;

    function buildFilterParams() {
      const params = new URLSearchParams();
      const idBarang = selectBarang.value || '0';
      const jenis = selectJenis.value || '';

      if (idBarang !== '0') {
        params.set('idbarang', idBarang);
      }
      if (jenis !== '') {
        params.set('jenis', jenis);
      }
      return params;
    }

    function setBadgeState(variantClass, text) {
      countBadge.classList.remove('badge-active', 'badge-pending', 'badge-outflow');
      countBadge.classList.add(variantClass);
      countBadge.textContent = text;
    }

    function setError(message) {
      if (!errorBox || !errorText) return;
      if (message) {
        errorText.textContent = message;
        errorBox.hidden = false;
      } else {
        errorText.textContent = '';
        errorBox.hidden = true;
      }
    }

    async function applyFilters(syncUrl) {
      if (activeController) {
        activeController.abort();
      }

      const controller = new AbortController();
      activeController = controller;
      const seq = ++requestSeq;

      const params = buildFilterParams();
      const pageQuery = params.toString();
      const nextPageUrl = pageQuery ? `kartu-stok.php?${pageQuery}` : 'kartu-stok.php';

      if (syncUrl && window.history && typeof window.history.replaceState === 'function') {
        window.history.replaceState(null, '', nextPageUrl);
      }

      params.set('ajax', '1');
      const fetchUrl = `kartu-stok.php?${params.toString()}`;

      setError('');
      tableWrap.setAttribute('aria-busy', 'true');
      tableWrap.classList.add('is-loading');
      setBadgeState('badge-pending', 'Memuat Data...');

      try {
        const response = await fetch(fetchUrl, {
          method: 'GET',
          headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
          },
          signal: controller.signal
        });

        const data = await response.json().catch(() => null);
        if (!response.ok || !data || !data.ok) {
          throw new Error((data && data.error) ? data.error : 'Gagal memuat data mutasi stok.');
        }

        if (seq !== requestSeq) return;

        tbody.innerHTML = data.rowsHtml;
        setBadgeState('badge-active', data.countLabel);
        if (liveRegion) {
          liveRegion.textContent = `Menampilkan ${data.count} catatan mutasi stok.`;
        }
      } catch (err) {
        if (err && err.name === 'AbortError') {
          return;
        }
        if (seq !== requestSeq) return;

        const msg = (err && err.message) ? err.message : 'Gagal memuat data mutasi stok. Periksa koneksi atau coba lagi.';
        setError(msg);
        setBadgeState('badge-outflow', 'Gagal Memuat');
        if (liveRegion) {
          liveRegion.textContent = msg;
        }
      } finally {
        if (seq === requestSeq) {
          tableWrap.setAttribute('aria-busy', 'false');
          tableWrap.classList.remove('is-loading');
          activeController = null;
        }
      }
    }

    selectBarang.addEventListener('change', function () {
      applyFilters(true);
    });

    selectJenis.addEventListener('change', function () {
      applyFilters(true);
    });

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      applyFilters(true);
    });

    if (resetBtn) {
      resetBtn.addEventListener('click', function (e) {
        if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) {
          return;
        }
        e.preventDefault();
        selectBarang.value = '0';
        selectJenis.value = '';
        selectBarang.dispatchEvent(new Event('neo-select:sync'));
        selectJenis.dispatchEvent(new Event('neo-select:sync'));
        applyFilters(true);
      });
    }

    if (retryBtn) {
      retryBtn.addEventListener('click', function () {
        if (selectBarang.options.length <= 1) {
          window.location.reload();
          return;
        }
        applyFilters(false);
      });
    }
  })();
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
