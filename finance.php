<?php
/**
 * Dosya: finance.php
 * Açıklama: MAVİKU Gelir-Gider Takibi modülü.
 * Kullanıcının kişisel veya iş odaklı temel gelir ve gider hareketlerini
 * (açıklama, tür, tutar, işlem tarihi ve isteğe bağlı yaşam alanı) kaydetmesini,
 * düzenlemesini, silmesini ve dönem bazlı gelir/gider/net fark özetini
 * görmesini sağlar.
 */

require_once __DIR__ . '/includes/init.php';
require_auth($pdo);

$workspaceId = current_workspace_id();
$today = date('Y-m-d');
$currentYm = date('Y-m');

$areasStmt = $pdo->prepare('SELECT id, name, color FROM areas WHERE workspace_id = :wid ORDER BY is_default DESC, id ASC');
$areasStmt->execute([':wid' => $workspaceId]);
$areas = $areasStmt->fetchAll();

// POST İşlemleri
if (is_post()) {
    require_valid_csrf('finance.php');
    $action = isset($_POST['action']) ? (string)$_POST['action'] : '';

    if ($action === 'create' || $action === 'update') {
        $txId = isset($_POST['tx_id']) ? (int)$_POST['tx_id'] : 0;
        $description = isset($_POST['description']) ? trim((string)$_POST['description']) : '';
        $txType = isset($_POST['transaction_type']) ? trim((string)$_POST['transaction_type']) : '';
        $amountRaw = isset($_POST['amount']) ? str_replace(',', '.', trim((string)$_POST['amount'])) : '0';
        $txDate = isset($_POST['transaction_date']) ? trim((string)$_POST['transaction_date']) : '';
        $areaIdRaw = isset($_POST['area_id']) ? trim((string)$_POST['area_id']) : '';
        $areaId = $areaIdRaw !== '' ? (int)$areaIdRaw : null;

        if ($description === '' || mb_strlen($description, 'UTF-8') < 2) {
            set_flash('error', 'İşlem açıklaması en az 2 karakter olmalıdır.');
            redirect('finance.php' . ($action === 'update' ? '?edit=' . $txId : ''));
        }
        if (mb_strlen($description, 'UTF-8') > 200) {
            $description = mb_substr($description, 0, 200, 'UTF-8');
        }

        if (!in_array($txType, ['gelir', 'gider'], true)) {
            set_flash('error', 'İşlem türü gelir veya gider olmalıdır.');
            redirect('finance.php');
        }

        if (!is_numeric($amountRaw) || (float)$amountRaw <= 0) {
            set_flash('error', 'Tutar 0’dan büyük geçerli bir sayı olmalıdır.');
            redirect('finance.php' . ($action === 'update' ? '?edit=' . $txId : ''));
        }
        $amount = round((float)$amountRaw, 2);

        if (!is_valid_date($txDate)) {
            set_flash('error', 'Lütfen geçerli bir işlem tarihi seçin.');
            redirect('finance.php');
        }

        if ($areaId !== null && !find_workspace_area($pdo, $areaId, $workspaceId)) {
            set_flash('error', 'Seçilen yaşam alanı geçersiz.');
            redirect('finance.php');
        }

        if ($action === 'create') {
            $stmt = $pdo->prepare(
                'INSERT INTO financial_transactions (workspace_id, area_id, description, transaction_type, amount, transaction_date)
                 VALUES (:wid, :aid, :description, :tx_type, :amount, :tx_date)'
            );
            $stmt->execute([
                ':wid'         => $workspaceId,
                ':aid'         => $areaId,
                ':description' => $description,
                ':tx_type'     => $txType,
                ':amount'      => number_format($amount, 2, '.', ''),
                ':tx_date'     => $txDate,
            ]);
            set_flash('success', 'Finansal kayıt başarıyla eklendi.');
            redirect('finance.php');
        } else {
            $check = $pdo->prepare('SELECT id FROM financial_transactions WHERE id = :id AND workspace_id = :wid LIMIT 1');
            $check->execute([':id' => $txId, ':wid' => $workspaceId]);
            if (!$check->fetch()) {
                set_flash('error', 'Güncellenecek kayıt bulunamadı.');
                redirect('finance.php');
            }

            $stmt = $pdo->prepare(
                'UPDATE financial_transactions
                 SET area_id = :aid, description = :description, transaction_type = :tx_type,
                     amount = :amount, transaction_date = :tx_date
                 WHERE id = :id AND workspace_id = :wid'
            );
            $stmt->execute([
                ':aid'         => $areaId,
                ':description' => $description,
                ':tx_type'     => $txType,
                ':amount'      => number_format($amount, 2, '.', ''),
                ':tx_date'     => $txDate,
                ':id'          => $txId,
                ':wid'         => $workspaceId,
            ]);
            set_flash('success', 'Finansal kayıt güncellendi.');
            redirect('finance.php');
        }
    } elseif ($action === 'delete') {
        $txId = isset($_POST['tx_id']) ? (int)$_POST['tx_id'] : 0;
        $stmt = $pdo->prepare('DELETE FROM financial_transactions WHERE id = :id AND workspace_id = :wid');
        $stmt->execute([':id' => $txId, ':wid' => $workspaceId]);
        if ($stmt->rowCount() > 0) {
            set_flash('success', 'Finansal kayıt silindi.');
        } else {
            set_flash('error', 'Kayıt bulunamadı.');
        }
        redirect('finance.php');
    }
}

// Düzenleme modu
$editTx = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM financial_transactions WHERE id = :id AND workspace_id = :wid LIMIT 1');
    $stmt->execute([':id' => (int)$_GET['edit'], ':wid' => $workspaceId]);
    $found = $stmt->fetch();
    if ($found) {
        $editTx = $found;
    }
}

// Filtreler (Varsayılan olarak aktif ay seçilidir; "all" veya boş gönderim tüm ayları gösterir)
if (isset($_GET['month'])) {
    $rawMonth = trim((string)$_GET['month']);
    if ($rawMonth === '' || $rawMonth === 'all') {
        $selectedMonth = 'all';
    } elseif (preg_match('/^\d{4}-\d{2}$/', $rawMonth)) {
        $selectedMonth = $rawMonth;
    } else {
        $selectedMonth = $currentYm;
    }
} else {
    $selectedMonth = $currentYm;
}
$filterType = isset($_GET['type']) ? trim((string)$_GET['type']) : '';
$filterArea = isset($_GET['area_id']) && $_GET['area_id'] !== '' ? (int)$_GET['area_id'] : 0;
$q = isset($_GET['q']) ? trim((string)$_GET['q']) : '';

$where = ['ft.workspace_id = :wid'];
$params = [':wid' => $workspaceId];

if ($selectedMonth !== 'all') {
    $mStart = $selectedMonth . '-01';
    $mEnd = date('Y-m-t', strtotime($mStart));
    $where[] = 'ft.transaction_date BETWEEN :mstart AND :mend';
    $params[':mstart'] = $mStart;
    $params[':mend'] = $mEnd;
}
if (in_array($filterType, ['gelir', 'gider'], true)) {
    $where[] = 'ft.transaction_type = :ftype';
    $params[':ftype'] = $filterType;
}
if ($filterArea > 0) {
    $where[] = 'ft.area_id = :farea';
    $params[':farea'] = $filterArea;
}
if ($q !== '') {
    $where[] = 'ft.description LIKE :q';
    $params[':q'] = '%' . $q . '%';
}

$listSql = 'SELECT ft.*, a.name AS area_name, a.color AS area_color
            FROM financial_transactions ft
            LEFT JOIN areas a ON a.id = ft.area_id
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY ft.transaction_date DESC, ft.id DESC';

$listStmt = $pdo->prepare($listSql);
$listStmt->execute($params);
$transactions = $listStmt->fetchAll();

// Görüntülenen dönem/filtre toplamları
$totalIncome = 0.0;
$totalExpense = 0.0;
foreach ($transactions as $tx) {
    if ($tx['transaction_type'] === 'gelir') {
        $totalIncome += (float)$tx['amount'];
    } else {
        $totalExpense += (float)$tx['amount'];
    }
}
$netBalance = $totalIncome - $totalExpense;
$chartMax = max($totalIncome, $totalExpense, 1);

$openNewModal = isset($_GET['new']) && $_GET['new'] === '1';

$pageTitle = 'Gelir - Gider Takibi';
$activeNav = 'finance';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header">
  <div class="page-title-wrap">
    <h1>Gelir - Gider Takibi</h1>
    <p class="page-subtitle">Temel finansal hareketlerini kaydet ve aylık nakit dengeni takip et.</p>
  </div>
  <div class="page-actions">
    <button type="button" class="btn btn-primary" data-modal-open="createTxModal">+ Yeni İşlem Ekle</button>
  </div>
</div>

<!-- Dönem Özet Kartları -->
<section class="kpi-grid" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
  <div class="kpi-card">
    <div>
      <div class="kpi-label">Toplam Gelir</div>
      <div class="kpi-value text-mint" style="font-size:1.45rem;"><?php echo e(format_money_tr($totalIncome)); ?></div>
      <div class="kpi-hint"><?php echo $selectedMonth === 'all' ? 'Tüm zamanlar' : e(format_month_year_tr($selectedMonth)); ?></div>
    </div>
    <div class="kpi-icon mint"><?php echo render_area_icon('star', 22); ?></div>
  </div>

  <div class="kpi-card">
    <div>
      <div class="kpi-label">Toplam Gider</div>
      <div class="kpi-value text-coral" style="font-size:1.45rem;"><?php echo e(format_money_tr($totalExpense)); ?></div>
      <div class="kpi-hint"><?php echo $selectedMonth === 'all' ? 'Tüm zamanlar' : e(format_month_year_tr($selectedMonth)); ?></div>
    </div>
    <div class="kpi-icon coral"><?php echo render_area_icon('anchor', 22); ?></div>
  </div>

  <div class="kpi-card">
    <div>
      <div class="kpi-label">Net Fark</div>
      <div class="kpi-value" style="font-size:1.45rem; color: <?php echo $netBalance >= 0 ? '#1ea88f' : '#e76f51'; ?>;">
        <?php echo e(format_money_tr($netBalance)); ?>
      </div>
      <div class="kpi-hint">Gelir - Gider dengesi</div>
    </div>
    <div class="kpi-icon teal"><?php echo render_area_icon('compass', 22); ?></div>
  </div>
</section>

<!-- Gelir / Gider Görsel Karşılaştırma Çubuğu -->
<section class="card" style="margin-bottom:20px;">
  <div class="card-header" style="margin-bottom:10px;">
    <h3 class="card-title">Dönem Dağılımı</h3>
    <span class="badge badge-sky">
      <?php echo $selectedMonth === 'all' ? 'Tüm Tarihler' : e(format_month_year_tr($selectedMonth)); ?>
    </span>
  </div>
  <div class="form-grid">
    <div class="chart-row">
      <div class="chart-row-head">
        <span>Gelir</span>
        <span class="text-mint fw-bold"><?php echo e(format_money_tr($totalIncome)); ?></span>
      </div>
      <div class="progress-track">
        <div class="progress-fill" style="width: <?php echo $totalIncome > 0 ? round(($totalIncome / $chartMax) * 100) : 0; ?>%; background: linear-gradient(90deg, #2ec4b6, #1ea88f);"></div>
      </div>
    </div>

    <div class="chart-row">
      <div class="chart-row-head">
        <span>Gider</span>
        <span class="text-coral fw-bold"><?php echo e(format_money_tr($totalExpense)); ?></span>
      </div>
      <div class="progress-track">
        <div class="progress-fill" style="width: <?php echo $totalExpense > 0 ? round(($totalExpense / $chartMax) * 100) : 0; ?>%; background: linear-gradient(90deg, #f4a261, #e76f51);"></div>
      </div>
    </div>
  </div>
</section>

<?php if ($editTx !== null): ?>
  <section class="card" style="margin-bottom:22px; border-color:var(--sea-blue);">
    <div class="card-header">
      <h3 class="card-title">Finansal İşlemi Düzenle</h3>
      <a href="finance.php" class="btn btn-secondary btn-sm">İptal</a>
    </div>

    <form method="post" action="finance.php">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="tx_id" value="<?php echo (int)$editTx['id']; ?>">

      <div class="form-grid">
        <div class="form-group full">
          <label for="edit_f_desc" class="form-label">İşlem Açıklaması *</label>
          <input type="text" id="edit_f_desc" name="description" class="form-control" value="<?php echo e($editTx['description']); ?>" required>
        </div>

        <div class="form-group">
          <label for="edit_f_type" class="form-label">İşlem Türü *</label>
          <select id="edit_f_type" name="transaction_type" class="form-control" required>
            <option value="gelir" <?php echo $editTx['transaction_type'] === 'gelir' ? 'selected' : ''; ?>>Gelir (+)</option>
            <option value="gider" <?php echo $editTx['transaction_type'] === 'gider' ? 'selected' : ''; ?>>Gider (-)</option>
          </select>
        </div>

        <div class="form-group">
          <label for="edit_f_amount" class="form-label">Tutar (₺) *</label>
          <input type="number" step="0.01" min="0.01" id="edit_f_amount" name="amount" class="form-control" value="<?php echo e($editTx['amount']); ?>" required>
        </div>

        <div class="form-group">
          <label for="edit_f_date" class="form-label">İşlem Tarihi *</label>
          <input type="date" id="edit_f_date" name="transaction_date" class="form-control" value="<?php echo e($editTx['transaction_date']); ?>" required>
        </div>

        <div class="form-group">
          <label for="edit_f_area" class="form-label">İlgili Yaşam Alanı (İsteğe Bağlı)</label>
          <select id="edit_f_area" name="area_id" class="form-control">
            <option value="">-- Alan Seçilmedi --</option>
            <?php foreach ($areas as $area): ?>
              <option value="<?php echo (int)$area['id']; ?>" <?php echo (int)$editTx['area_id'] === (int)$area['id'] ? 'selected' : ''; ?>>
                <?php echo e($area['name']); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <button type="submit" class="btn btn-primary">Değişiklikleri Kaydet</button>
    </form>
  </section>
<?php endif; ?>

<!-- Filtre Çubuğu -->
<form method="get" action="finance.php" class="filter-bar">
  <div class="filter-item">
    <label for="ff_month">Dönem (Ay)</label>
    <input
      type="month"
      id="ff_month"
      name="month"
      class="form-control"
      value="<?php echo $selectedMonth === 'all' ? '' : e($selectedMonth); ?>"
    >
  </div>

  <div class="filter-item">
    <label for="ff_type">İşlem Türü</label>
    <select id="ff_type" name="type" class="form-control">
      <option value="">Tümü</option>
      <option value="gelir" <?php echo $filterType === 'gelir' ? 'selected' : ''; ?>>Gelir</option>
      <option value="gider" <?php echo $filterType === 'gider' ? 'selected' : ''; ?>>Gider</option>
    </select>
  </div>

  <div class="filter-item">
    <label for="ff_area">Yaşam Alanı</label>
    <select id="ff_area" name="area_id" class="form-control">
      <option value="">Tüm Alanlar</option>
      <?php foreach ($areas as $area): ?>
        <option value="<?php echo (int)$area['id']; ?>" <?php echo $filterArea === (int)$area['id'] ? 'selected' : ''; ?>>
          <?php echo e($area['name']); ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="filter-item" style="flex:1.4 1 180px;">
    <label for="ff_q">Açıklama Ara</label>
    <input type="text" id="ff_q" name="q" class="form-control" value="<?php echo e($q); ?>" placeholder="Açıklama içinde ara...">
  </div>

  <div class="filter-actions">
    <button type="submit" class="btn btn-primary btn-sm">Filtrele</button>
    <a href="finance.php?month=all" class="btn btn-secondary btn-sm">Tüm Aylar</a>
    <a href="finance.php" class="btn btn-secondary btn-sm">Bu Ay</a>
  </div>
</form>

<!-- İşlemler Tablosu -->
<section class="card">
  <div class="card-header">
    <h3 class="card-title">Gelir ve Gider Kayıtları</h3>
    <span class="badge badge-sky"><?php echo count($transactions); ?> işlem</span>
  </div>

  <?php if (empty($transactions)): ?>
    <div class="empty-state">
      <div class="empty-state-icon"><?php echo render_area_icon('compass', 26); ?></div>
      <h4>Seçili dönem için finansal kayıt bulunamadı</h4>
      <p>Gelir veya gider kaydı ekleyerek bütçeni takip etmeye başlayabilirsin.</p>
      <button type="button" class="btn btn-primary btn-sm" data-modal-open="createTxModal">+ İlk Kaydı Ekle</button>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="sea-table">
        <thead>
          <tr>
            <th>Tarih</th>
            <th>Açıklama</th>
            <th>Yaşam Alanı</th>
            <th>Tür</th>
            <th style="text-align:right;">Tutar</th>
            <th style="text-align:right;">İşlemler</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($transactions as $tx): ?>
            <?php $isIncome = $tx['transaction_type'] === 'gelir'; ?>
            <tr>
              <td class="text-muted"><?php echo e(format_date_tr($tx['transaction_date'])); ?></td>
              <td class="fw-bold"><?php echo e($tx['description']); ?></td>
              <td>
                <?php if (!empty($tx['area_name'])): ?>
                  <span style="display:inline-flex; align-items:center; gap:6px;">
                    <span class="area-dot" style="background: <?php echo e($tx['area_color']); ?>;"></span>
                    <?php echo e($tx['area_name']); ?>
                  </span>
                <?php else: ?>
                  <span class="text-muted">-</span>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge <?php echo $isIncome ? 'badge-mint' : 'badge-coral'; ?>">
                  <?php echo $isIncome ? 'Gelir' : 'Gider'; ?>
                </span>
              </td>
              <td style="text-align:right; font-weight:800; color: <?php echo $isIncome ? '#1ea88f' : '#e76f51'; ?>;">
                <?php echo ($isIncome ? '+' : '-') . e(format_money_tr($tx['amount'])); ?>
              </td>
              <td style="text-align:right; white-space:nowrap;">
                <div class="inline-actions">
                  <a href="finance.php?edit=<?php echo (int)$tx['id']; ?>" class="btn btn-secondary btn-sm">Düzenle</a>
                  <form method="post" action="finance.php" class="js-confirm-delete" data-confirm="Bu finansal kaydı silmek istediğinize emin misiniz?">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="tx_id" value="<?php echo (int)$tx['id']; ?>">
                    <button type="submit" class="btn btn-danger btn-sm">Sil</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<!-- Yeni İşlem Modalı -->
<div id="createTxModal" class="modal-backdrop <?php echo $openNewModal ? 'open' : ''; ?>" role="dialog" aria-modal="true" aria-labelledby="createTxTitle">
  <div class="modal-box">
    <div class="modal-header">
      <h3 id="createTxTitle">Yeni Gelir / Gider Kaydı</h3>
      <button type="button" class="modal-close" data-modal-close aria-label="Kapat">&times;</button>
    </div>

    <form method="post" action="finance.php">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="action" value="create">

      <div class="form-grid">
        <div class="form-group full">
          <label for="new_f_desc" class="form-label">İşlem Açıklaması *</label>
          <input type="text" id="new_f_desc" name="description" class="form-control" placeholder="Örn: Freelance web tasarım ödemesi" required>
        </div>

        <div class="form-group">
          <label for="new_f_type" class="form-label">İşlem Türü *</label>
          <select id="new_f_type" name="transaction_type" class="form-control" required>
            <option value="gelir">Gelir (+)</option>
            <option value="gider">Gider (-)</option>
          </select>
        </div>

        <div class="form-group">
          <label for="new_f_amount" class="form-label">Tutar (₺) *</label>
          <input type="number" step="0.01" min="0.01" id="new_f_amount" name="amount" class="form-control" placeholder="0.00" required>
        </div>

        <div class="form-group">
          <label for="new_f_date" class="form-label">İşlem Tarihi *</label>
          <input type="date" id="new_f_date" name="transaction_date" class="form-control" value="<?php echo e($today); ?>" required>
        </div>

        <div class="form-group">
          <label for="new_f_area" class="form-label">İlgili Yaşam Alanı (İsteğe Bağlı)</label>
          <select id="new_f_area" name="area_id" class="form-control">
            <option value="">-- Alan Seçilmedi --</option>
            <?php foreach ($areas as $area): ?>
              <option value="<?php echo (int)$area['id']; ?>"><?php echo e($area['name']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:12px;">
        <button type="button" class="btn btn-secondary" data-modal-close>Vazgeç</button>
        <button type="submit" class="btn btn-primary">Kaydet</button>
      </div>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
