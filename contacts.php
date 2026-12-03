<?php
/**
 * Dosya: contacts.php
 * Açıklama: MAVİKU Kişi ve İletişim Yönetimi modülü.
 * İş ve kişisel yaşamda iletişim kurulan müşteri, tedarikçi, iş bağlantısı
 * ve diğer kişilerin ad soyad, telefon, e-posta, tür ve not bilgilerini
 * güvenli şekilde ekleme, düzenleme, silme, arama ve filtreleme imkânı sunar.
 */

require_once __DIR__ . '/includes/init.php';
require_auth($pdo);

$workspaceId = current_workspace_id();
$typeDict = contact_types();

$createErrors = [];
$editErrors = [];
$openCreateModal = false;
$createOld = [
    'full_name'    => '',
    'phone'        => '',
    'email'        => '',
    'contact_type' => 'diger',
    'notes'        => '',
];
$editContact = null;

// POST İşlemleri
if (is_post()) {
    require_valid_csrf('contacts.php');
    $action = isset($_POST['action']) ? (string)$_POST['action'] : '';

    if ($action === 'create' || $action === 'update') {
        $contactId = isset($_POST['contact_id']) ? (int)$_POST['contact_id'] : 0;
        $fullName = isset($_POST['full_name']) ? trim((string)$_POST['full_name']) : '';
        $phone = isset($_POST['phone']) ? trim((string)$_POST['phone']) : '';
        $email = isset($_POST['email']) ? trim((string)$_POST['email']) : '';
        $contactType = isset($_POST['contact_type']) ? trim((string)$_POST['contact_type']) : 'diger';
        $notes = isset($_POST['notes']) ? trim((string)$_POST['notes']) : '';

        $formErrors = [];

        if ($fullName === '' || mb_strlen($fullName, 'UTF-8') < 2) {
            $formErrors[] = 'Ad soyad en az 2 karakter olmalıdır.';
        } elseif (mb_strlen($fullName, 'UTF-8') > 140) {
            $fullName = mb_substr($fullName, 0, 140, 'UTF-8');
        }

        if ($phone !== '') {
            $digitsOnly = preg_replace('/\D+/', '', $phone);
            if (!preg_match('/^[0-9+\-\s()]+$/', $phone)) {
                $formErrors[] = 'Telefon numarasında yalnızca rakam ve +, -, boşluk, parantez kullanılabilir.';
            } elseif (strlen($digitsOnly) < 10) {
                $formErrors[] = 'Telefon numarası en az 10 rakam olmalıdır.';
            } elseif (strlen($digitsOnly) > 15) {
                $formErrors[] = 'Telefon numarası en fazla 15 rakam olabilir.';
            }
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $formErrors[] = 'Lütfen geçerli bir e-posta adresi girin veya alanı boş bırakın.';
        }

        if (!array_key_exists($contactType, $typeDict)) {
            $contactType = 'diger';
        }

        if ($action === 'create') {
            if (!empty($formErrors)) {
                $createErrors = $formErrors;
                $openCreateModal = true;
                $createOld = [
                    'full_name'    => $fullName,
                    'phone'        => $phone,
                    'email'        => $email,
                    'contact_type' => $contactType,
                    'notes'        => $notes,
                ];
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO contacts (workspace_id, full_name, phone, email, contact_type, notes)
                     VALUES (:wid, :full_name, :phone, :email, :contact_type, :notes)'
                );
                $stmt->execute([
                    ':wid'          => $workspaceId,
                    ':full_name'    => $fullName,
                    ':phone'        => $phone !== '' ? $phone : null,
                    ':email'        => $email !== '' ? $email : null,
                    ':contact_type' => $contactType,
                    ':notes'        => $notes !== '' ? $notes : null,
                ]);
                set_flash('success', '"' . $fullName . '" kişi kaydı eklendi.');
                redirect('contacts.php');
            }
        } else {
            $check = $pdo->prepare('SELECT id FROM contacts WHERE id = :id AND workspace_id = :wid LIMIT 1');
            $check->execute([':id' => $contactId, ':wid' => $workspaceId]);
            if (!$check->fetch()) {
                set_flash('error', 'Düzenlenecek kişi kaydı bulunamadı.');
                redirect('contacts.php');
            }

            if (!empty($formErrors)) {
                $editErrors = $formErrors;
                $editContact = [
                    'id'           => $contactId,
                    'full_name'    => $fullName,
                    'phone'        => $phone,
                    'email'        => $email,
                    'contact_type' => $contactType,
                    'notes'        => $notes,
                ];
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE contacts
                     SET full_name = :full_name, phone = :phone, email = :email,
                         contact_type = :contact_type, notes = :notes
                     WHERE id = :id AND workspace_id = :wid'
                );
                $stmt->execute([
                    ':full_name'    => $fullName,
                    ':phone'        => $phone !== '' ? $phone : null,
                    ':email'        => $email !== '' ? $email : null,
                    ':contact_type' => $contactType,
                    ':notes'        => $notes !== '' ? $notes : null,
                    ':id'           => $contactId,
                    ':wid'          => $workspaceId,
                ]);
                set_flash('success', '"' . $fullName . '" kişi kaydı güncellendi.');
                redirect('contacts.php');
            }
        }
    } elseif ($action === 'delete') {
        $contactId = isset($_POST['contact_id']) ? (int)$_POST['contact_id'] : 0;
        $stmt = $pdo->prepare('DELETE FROM contacts WHERE id = :id AND workspace_id = :wid');
        $stmt->execute([':id' => $contactId, ':wid' => $workspaceId]);
        if ($stmt->rowCount() > 0) {
            set_flash('success', 'Kişi kaydı silindi.');
        } else {
            set_flash('error', 'Kişi kaydı bulunamadı.');
        }
        redirect('contacts.php');
    }
}

// Düzenleme modu (POST doğrulama hatası yoksa GET'ten yükle)
if ($editContact === null && isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM contacts WHERE id = :id AND workspace_id = :wid LIMIT 1');
    $stmt->execute([':id' => (int)$_GET['edit'], ':wid' => $workspaceId]);
    $found = $stmt->fetch();
    if ($found) {
        $editContact = $found;
    }
}

// Arama ve filtreleme
$q = isset($_GET['q']) ? trim((string)$_GET['q']) : '';
$filterType = isset($_GET['contact_type']) ? trim((string)$_GET['contact_type']) : '';

$where = ['workspace_id = :wid'];
$params = [':wid' => $workspaceId];

if ($q !== '') {
    $where[] = '(full_name LIKE :q1 OR phone LIKE :q2 OR email LIKE :q3 OR notes LIKE :q4)';
    $params[':q1'] = '%' . $q . '%';
    $params[':q2'] = '%' . $q . '%';
    $params[':q3'] = '%' . $q . '%';
    $params[':q4'] = '%' . $q . '%';
}
if ($filterType !== '' && array_key_exists($filterType, $typeDict)) {
    $where[] = 'contact_type = :ctype';
    $params[':ctype'] = $filterType;
}

$listStmt = $pdo->prepare(
    'SELECT * FROM contacts WHERE ' . implode(' AND ', $where) . ' ORDER BY full_name ASC, id DESC'
);
$listStmt->execute($params);
$contacts = $listStmt->fetchAll();

$pageTitle = 'Kişiler';
$activeNav = 'contacts';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header">
  <div class="page-title-wrap">
    <h1>Kişi ve İletişim Yönetimi</h1>
    <p class="page-subtitle">Müşteri, tedarikçi, iş bağlantısı ve kişisel iletişim kayıtlarını düzenli tut.</p>
  </div>
  <div class="page-actions">
    <button type="button" class="btn btn-primary" data-modal-open="createContactModal">+ Yeni Kişi</button>
  </div>
</div>

<?php if ($editContact !== null): ?>
  <section class="card" style="margin-bottom:22px; border-color:var(--sea-blue);">
    <div class="card-header">
      <h3 class="card-title">Kişiyi Düzenle: <?php echo e($editContact['full_name']); ?></h3>
      <a href="contacts.php" class="btn btn-secondary btn-sm">İptal</a>
    </div>

    <?php if (!empty($editErrors)): ?>
      <div class="flash-stack">
        <?php foreach ($editErrors as $err): ?>
          <div class="alert alert-error" role="alert"><?php echo e($err); ?></div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <form method="post" action="contacts.php">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="contact_id" value="<?php echo (int)$editContact['id']; ?>">

      <div class="form-grid">
        <div class="form-group">
          <label for="edit_c_name" class="form-label">Ad Soyad *</label>
          <input type="text" id="edit_c_name" name="full_name" class="form-control" value="<?php echo e($editContact['full_name']); ?>" required>
        </div>

        <div class="form-group">
          <label for="edit_c_type" class="form-label">Kişi Türü</label>
          <select id="edit_c_type" name="contact_type" class="form-control">
            <?php foreach ($typeDict as $tk => $ti): ?>
              <option value="<?php echo e($tk); ?>" <?php echo $editContact['contact_type'] === $tk ? 'selected' : ''; ?>>
                <?php echo e($ti['label']); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label for="edit_c_phone" class="form-label">Telefon</label>
          <input
            type="tel"
            id="edit_c_phone"
            name="phone"
            class="form-control"
            inputmode="tel"
            maxlength="25"
            pattern="[0-9+\-\s()]{7,25}"
            title="Yalnızca rakam ve +, -, boşluk, parantez girilebilir (10-15 rakam)."
            value="<?php echo e($editContact['phone']); ?>"
          >
        </div>

        <div class="form-group">
          <label for="edit_c_email" class="form-label">E-posta</label>
          <input type="email" id="edit_c_email" name="email" class="form-control" value="<?php echo e($editContact['email']); ?>">
        </div>

        <div class="form-group full">
          <label for="edit_c_notes" class="form-label">Açıklama / Not</label>
          <textarea id="edit_c_notes" name="notes" class="form-control"><?php echo e($editContact['notes']); ?></textarea>
        </div>
      </div>

      <button type="submit" class="btn btn-primary">Değişiklikleri Kaydet</button>
    </form>
  </section>
<?php endif; ?>

<!-- Filtre Çubuğu -->
<form method="get" action="contacts.php" class="filter-bar">
  <div class="filter-item" style="flex:1.6 1 220px;">
    <label for="cf_q">Kişi Ara</label>
    <input type="text" id="cf_q" name="q" class="form-control" value="<?php echo e($q); ?>" placeholder="Ad soyad, telefon, e-posta veya not...">
  </div>

  <div class="filter-item">
    <label for="cf_type">Kişi Türü</label>
    <select id="cf_type" name="contact_type" class="form-control">
      <option value="">Tümü</option>
      <?php foreach ($typeDict as $tk => $ti): ?>
        <option value="<?php echo e($tk); ?>" <?php echo $filterType === $tk ? 'selected' : ''; ?>>
          <?php echo e($ti['label']); ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="filter-actions">
    <button type="submit" class="btn btn-primary btn-sm">Filtrele</button>
    <a href="contacts.php" class="btn btn-secondary btn-sm">Temizle</a>
  </div>
</form>

<!-- Kişiler Listesi -->
<section class="card">
  <div class="card-header">
    <h3 class="card-title">Kişi Rehberi</h3>
    <span class="badge badge-sky"><?php echo count($contacts); ?> kişi</span>
  </div>

  <?php if (empty($contacts)): ?>
    <div class="empty-state">
      <div class="empty-state-icon"><?php echo render_area_icon('briefcase', 26); ?></div>
      <h4>Kişi kaydı bulunamadı</h4>
      <p>İletişim kurduğun müşteri, tedarikçi ve iş bağlantılarını buradan ekleyebilirsin.</p>
      <button type="button" class="btn btn-primary btn-sm" data-modal-open="createContactModal">+ Yeni Kişi Ekle</button>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="sea-table">
        <thead>
          <tr>
            <th>Ad Soyad</th>
            <th>Kişi Türü</th>
            <th>Telefon</th>
            <th>E-posta</th>
            <th>Not</th>
            <th style="text-align:right;">İşlemler</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($contacts as $c): ?>
            <?php $tInfo = isset($typeDict[$c['contact_type']]) ? $typeDict[$c['contact_type']] : ['label' => $c['contact_type'], 'badge' => 'badge-soft']; ?>
            <tr>
              <td class="fw-bold"><?php echo e($c['full_name']); ?></td>
              <td><span class="badge <?php echo e($tInfo['badge']); ?>"><?php echo e($tInfo['label']); ?></span></td>
              <td>
                <?php if (!empty($c['phone'])): ?>
                  <a href="tel:<?php echo e($c['phone']); ?>"><?php echo e($c['phone']); ?></a>
                <?php else: ?>
                  <span class="text-muted">-</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if (!empty($c['email'])): ?>
                  <a href="mailto:<?php echo e($c['email']); ?>"><?php echo e($c['email']); ?></a>
                <?php else: ?>
                  <span class="text-muted">-</span>
                <?php endif; ?>
              </td>
              <td class="text-muted" style="max-width:260px;">
                <?php echo !empty($c['notes']) ? e(mb_strimwidth($c['notes'], 0, 80, '...', 'UTF-8')) : '-'; ?>
              </td>
              <td style="text-align:right; white-space:nowrap;">
                <div class="inline-actions">
                  <a href="contacts.php?edit=<?php echo (int)$c['id']; ?>" class="btn btn-secondary btn-sm">Düzenle</a>
                  <form method="post" action="contacts.php" class="js-confirm-delete" data-confirm="&quot;<?php echo e($c['full_name']); ?>&quot; kişisini silmek istediğinize emin misiniz?">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="contact_id" value="<?php echo (int)$c['id']; ?>">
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

<!-- Yeni Kişi Modalı -->
<div id="createContactModal" class="modal-backdrop <?php echo $openCreateModal ? 'open' : ''; ?>" role="dialog" aria-modal="true" aria-labelledby="createContactTitle">
  <div class="modal-box">
    <div class="modal-header">
      <h3 id="createContactTitle">Yeni Kişi Ekle</h3>
      <button type="button" class="modal-close" data-modal-close aria-label="Kapat">&times;</button>
    </div>

    <?php if (!empty($createErrors)): ?>
      <div class="flash-stack">
        <?php foreach ($createErrors as $err): ?>
          <div class="alert alert-error" role="alert"><?php echo e($err); ?></div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <form method="post" action="contacts.php">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="action" value="create">

      <div class="form-grid">
        <div class="form-group">
          <label for="new_c_name" class="form-label">Ad Soyad *</label>
          <input
            type="text"
            id="new_c_name"
            name="full_name"
            class="form-control"
            value="<?php echo e($createOld['full_name']); ?>"
            placeholder="Örn: Fatmanur ATEŞ"
            required
          >
        </div>

        <div class="form-group">
          <label for="new_c_type" class="form-label">Kişi Türü</label>
          <select id="new_c_type" name="contact_type" class="form-control">
            <?php foreach ($typeDict as $tk => $ti): ?>
              <option value="<?php echo e($tk); ?>" <?php echo $createOld['contact_type'] === $tk ? 'selected' : ''; ?>>
                <?php echo e($ti['label']); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label for="new_c_phone" class="form-label">Telefon</label>
          <input
            type="tel"
            id="new_c_phone"
            name="phone"
            class="form-control"
            inputmode="tel"
            maxlength="25"
            pattern="[0-9+\-\s()]{7,25}"
            title="Yalnızca rakam ve +, -, boşluk, parantez girilebilir (10-15 rakam)."
            value="<?php echo e($createOld['phone']); ?>"
            placeholder="05xx xxx xx xx"
          >
        </div>

        <div class="form-group">
          <label for="new_c_email" class="form-label">E-posta</label>
          <input type="email" id="new_c_email" name="email" class="form-control" value="<?php echo e($createOld['email']); ?>" placeholder="kisi@ornek.com">
        </div>

        <div class="form-group full">
          <label for="new_c_notes" class="form-label">Açıklama / Not</label>
          <textarea id="new_c_notes" name="notes" class="form-control" placeholder="Firma bilgisi, görüşme notları..."><?php echo e($createOld['notes']); ?></textarea>
        </div>
      </div>

      <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:12px;">
        <button type="button" class="btn btn-secondary" data-modal-close>Vazgeç</button>
        <button type="submit" class="btn btn-primary">Kişiyi Kaydet</button>
      </div>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
