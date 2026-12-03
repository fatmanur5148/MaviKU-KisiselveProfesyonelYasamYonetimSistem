<?php
/**
 * Dosya: areas.php
 * Açıklama: MAVİKU Yaşam Alanları ve Kategoriler yönetim modülü.
 * Kullanıcının eğitim, iş hayatı, projeler, özel yaşam gibi alanlarını
 * görüntülemesini, yeni alan eklemesini, mevcut alanların ad/renk/ikon
 * bilgilerini güncellemesini ve kullanılmayan alanları silmesini sağlar.
 */

require_once __DIR__ . '/includes/init.php';
require_auth($pdo);

$workspaceId = current_workspace_id();
$palette = area_color_palette();
$iconOptions = area_icon_options();

// POST İşlemleri (Ekle, Düzenle, Sil)
if (is_post()) {
    require_valid_csrf('areas.php');
    $action = isset($_POST['action']) ? (string)$_POST['action'] : '';

    if ($action === 'create' || $action === 'update') {
        $areaId = isset($_POST['area_id']) ? (int)$_POST['area_id'] : 0;
        $name = isset($_POST['name']) ? trim((string)$_POST['name']) : '';
        $description = isset($_POST['description']) ? trim((string)$_POST['description']) : '';
        $color = isset($_POST['color']) ? trim((string)$_POST['color']) : '#3B9AE1';
        $icon = isset($_POST['icon']) ? trim((string)$_POST['icon']) : 'compass';

        if (!array_key_exists($color, $palette)) {
            $color = '#3B9AE1';
        }
        if (!array_key_exists($icon, $iconOptions)) {
            $icon = 'compass';
        }

        if ($name === '' || mb_strlen($name, 'UTF-8') < 2) {
            set_flash('error', 'Yaşam alanı adı en az 2 karakter olmalıdır.');
            redirect('areas.php' . ($action === 'update' ? '?edit=' . $areaId : ''));
        }
        if (mb_strlen($name, 'UTF-8') > 100) {
            set_flash('error', 'Yaşam alanı adı en fazla 100 karakter olabilir.');
            redirect('areas.php');
        }
        if (mb_strlen($description, 'UTF-8') > 255) {
            $description = mb_substr($description, 0, 255, 'UTF-8');
        }

        if ($action === 'create') {
            $stmt = $pdo->prepare(
                'INSERT INTO areas (workspace_id, name, description, color, icon, is_default)
                 VALUES (:wid, :name, :description, :color, :icon, 0)'
            );
            $stmt->execute([
                ':wid'         => $workspaceId,
                ':name'        => $name,
                ':description' => $description !== '' ? $description : null,
                ':color'       => $color,
                ':icon'        => $icon,
            ]);
            set_flash('success', '"' . $name . '" yaşam alanı başarıyla oluşturuldu.');
            redirect('areas.php');
        } else {
            $existing = find_workspace_area($pdo, $areaId, $workspaceId);
            if (!$existing) {
                set_flash('error', 'Düzenlenecek yaşam alanı bulunamadı.');
                redirect('areas.php');
            }
            $stmt = $pdo->prepare(
                'UPDATE areas
                 SET name = :name, description = :description, color = :color, icon = :icon
                 WHERE id = :id AND workspace_id = :wid'
            );
            $stmt->execute([
                ':name'        => $name,
                ':description' => $description !== '' ? $description : null,
                ':color'       => $color,
                ':icon'        => $icon,
                ':id'          => $areaId,
                ':wid'         => $workspaceId,
            ]);
            set_flash('success', '"' . $name . '" yaşam alanı güncellendi.');
            redirect('areas.php');
        }
    } elseif ($action === 'delete') {
        $areaId = isset($_POST['area_id']) ? (int)$_POST['area_id'] : 0;
        $existing = find_workspace_area($pdo, $areaId, $workspaceId);

        if (!$existing) {
            set_flash('error', 'Silinecek yaşam alanı bulunamadı.');
            redirect('areas.php');
        }

        // Çalışma alanında en az 1 yaşam alanı kalmasını sağla
        $countAreasStmt = $pdo->prepare('SELECT COUNT(*) FROM areas WHERE workspace_id = :wid');
        $countAreasStmt->execute([':wid' => $workspaceId]);
        if ((int)$countAreasStmt->fetchColumn() <= 1) {
            set_flash('warning', 'Çalışma alanınızda en az bir yaşam alanı bulunmalıdır.');
            redirect('areas.php');
        }

        // Bağlı görev veya proje var mı kontrol et
        $taskCountStmt = $pdo->prepare('SELECT COUNT(*) FROM tasks WHERE area_id = :aid AND workspace_id = :wid');
        $taskCountStmt->execute([':aid' => $areaId, ':wid' => $workspaceId]);
        $linkedTasks = (int)$taskCountStmt->fetchColumn();

        $projCountStmt = $pdo->prepare('SELECT COUNT(*) FROM projects WHERE area_id = :aid AND workspace_id = :wid');
        $projCountStmt->execute([':aid' => $areaId, ':wid' => $workspaceId]);
        $linkedProjects = (int)$projCountStmt->fetchColumn();

        if ($linkedTasks > 0 || $linkedProjects > 0) {
            set_flash(
                'warning',
                'Bu alana bağlı ' . $linkedTasks . ' görev ve ' . $linkedProjects . ' proje bulunduğu için silinemez. Önce bu kayıtları başka bir alana taşıyabilirsiniz.'
            );
            redirect('areas.php');
        }

        $delStmt = $pdo->prepare('DELETE FROM areas WHERE id = :id AND workspace_id = :wid');
        $delStmt->execute([':id' => $areaId, ':wid' => $workspaceId]);
        set_flash('success', '"' . $existing['name'] . '" yaşam alanı silindi.');
        redirect('areas.php');
    }
}

// Düzenleme modu için seçili alan
$editArea = null;
if (isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    $found = find_workspace_area($pdo, $editId, $workspaceId);
    if ($found) {
        $editArea = $found;
    }
}

// Alanları görev ve proje sayılarıyla listele
$areasStmt = $pdo->prepare(
    'SELECT a.*,
            (SELECT COUNT(*) FROM tasks t WHERE t.area_id = a.id AND t.workspace_id = a.workspace_id) AS task_count,
            (SELECT COUNT(*) FROM tasks t2 WHERE t2.area_id = a.id AND t2.workspace_id = a.workspace_id AND t2.status <> "tamamlandi") AS open_task_count,
            (SELECT COUNT(*) FROM projects p WHERE p.area_id = a.id AND p.workspace_id = a.workspace_id) AS project_count
     FROM areas a
     WHERE a.workspace_id = :wid
     ORDER BY a.is_default DESC, a.id ASC'
);
$areasStmt->execute([':wid' => $workspaceId]);
$areas = $areasStmt->fetchAll();

$pageTitle = 'Yaşam Alanları';
$activeNav = 'areas';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header">
  <div class="page-title-wrap">
    <h1>Yaşam Alanları ve Kategoriler</h1>
    <p class="page-subtitle">Görevlerini, projelerini ve finans hareketlerini yaşam alanlarına göre düzenli tut.</p>
  </div>
  <div class="page-actions">
    <button type="button" class="btn btn-primary" data-modal-open="createAreaModal">+ Yeni Yaşam Alanı</button>
  </div>
</div>

<?php if ($editArea !== null): ?>
  <!-- Seçili Alanı Düzenleme Kartı -->
  <section class="card" style="margin-bottom:22px; border-color:var(--sea-blue);">
    <div class="card-header">
      <h3 class="card-title">Yaşam Alanını Düzenle: <?php echo e($editArea['name']); ?></h3>
      <a href="areas.php" class="btn btn-secondary btn-sm">İptal</a>
    </div>

    <form method="post" action="areas.php">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="area_id" value="<?php echo (int)$editArea['id']; ?>">

      <div class="form-grid">
        <div class="form-group">
          <label for="edit_name" class="form-label">Alan Adı</label>
          <input type="text" id="edit_name" name="name" class="form-control" value="<?php echo e($editArea['name']); ?>" required>
        </div>

        <div class="form-group">
          <label for="edit_icon" class="form-label">İkon</label>
          <select id="edit_icon" name="icon" class="form-control">
            <?php foreach ($iconOptions as $iKey => $iLabel): ?>
              <option value="<?php echo e($iKey); ?>" <?php echo $editArea['icon'] === $iKey ? 'selected' : ''; ?>>
                <?php echo e($iLabel); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group full">
          <label for="edit_description" class="form-label">Açıklama</label>
          <input type="text" id="edit_description" name="description" class="form-control" value="<?php echo e($editArea['description']); ?>" placeholder="Bu alanda neleri takip edeceksiniz?">
        </div>

        <div class="form-group full">
          <label class="form-label">Renk Tonu</label>
          <div class="color-swatch-grid">
            <?php foreach ($palette as $hex => $label): ?>
              <label class="swatch-option" title="<?php echo e($label); ?>">
                <input type="radio" name="color" value="<?php echo e($hex); ?>" <?php echo $editArea['color'] === $hex ? 'checked' : ''; ?>>
                <span class="swatch-circle" style="background: <?php echo e($hex); ?>;"></span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <button type="submit" class="btn btn-primary">Değişiklikleri Kaydet</button>
    </form>
  </section>
<?php endif; ?>

<!-- Alan Kartları Izgarası -->
<section class="cards-grid">
  <?php foreach ($areas as $area): ?>
    <article class="card card-hover" style="display:flex; flex-direction:column; justify-content:space-between;">
      <div>
        <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:12px; margin-bottom:12px;">
          <div style="display:flex; align-items:center; gap:12px;">
            <div style="width:44px; height:44px; border-radius:14px; background: <?php echo e($area['color']); ?>22; color: <?php echo e($area['color']); ?>; display:flex; align-items:center; justify-content:center; flex-shrink:0;">
              <?php echo render_area_icon($area['icon'], 22); ?>
            </div>
            <div>
              <h3 style="margin:0; font-size:1.08rem;"><?php echo e($area['name']); ?></h3>
              <?php if ((int)$area['is_default'] === 1): ?>
                <span class="badge badge-sky" style="margin-top:4px;">Varsayılan Alan</span>
              <?php else: ?>
                <span class="badge badge-teal" style="margin-top:4px;">Özel Alan</span>
              <?php endif; ?>
            </div>
          </div>
        </div>

        <p class="text-muted" style="font-size:0.89rem; min-height:42px; margin:0 0 14px;">
          <?php echo !empty($area['description']) ? e($area['description']) : 'Bu alan için henüz açıklama eklenmedi.'; ?>
        </p>

        <div style="display:flex; flex-wrap:wrap; gap:8px; margin-bottom:16px;">
          <a href="tasks.php?area_id=<?php echo (int)$area['id']; ?>" class="badge badge-soft">
            <?php echo (int)$area['task_count']; ?> Görev (<?php echo (int)$area['open_task_count']; ?> açık)
          </a>
          <a href="projects.php?area_id=<?php echo (int)$area['id']; ?>" class="badge badge-soft">
            <?php echo (int)$area['project_count']; ?> Proje
          </a>
        </div>
      </div>

      <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; padding-top:12px; border-top:1px solid var(--sea-border);">
        <a href="areas.php?edit=<?php echo (int)$area['id']; ?>" class="btn btn-secondary btn-sm">Düzenle</a>

        <form method="post" action="areas.php" class="js-confirm-delete" data-confirm="&quot;<?php echo e($area['name']); ?>&quot; yaşam alanını silmek istediğinize emin misiniz?">
          <?php echo csrf_field(); ?>
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="area_id" value="<?php echo (int)$area['id']; ?>">
          <button type="submit" class="btn btn-danger btn-sm">Sil</button>
        </form>
      </div>
    </article>
  <?php endforeach; ?>
</section>

<!-- Yeni Yaşam Alanı Ekleme Modalı -->
<div id="createAreaModal" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="createAreaTitle">
  <div class="modal-box">
    <div class="modal-header">
      <h3 id="createAreaTitle">Yeni Yaşam Alanı Oluştur</h3>
      <button type="button" class="modal-close" data-modal-close aria-label="Kapat">&times;</button>
    </div>

    <form method="post" action="areas.php">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="action" value="create">

      <div class="form-group">
        <label for="create_area_name" class="form-label">Alan Adı *</label>
        <input type="text" id="create_area_name" name="name" class="form-control" placeholder="Örn: Spor ve Sağlık" required>
      </div>

      <div class="form-group">
        <label for="create_area_icon" class="form-label">İkon</label>
        <select id="create_area_icon" name="icon" class="form-control">
          <?php foreach ($iconOptions as $iKey => $iLabel): ?>
            <option value="<?php echo e($iKey); ?>"><?php echo e($iLabel); ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="form-group">
        <label for="create_area_desc" class="form-label">Açıklama</label>
        <input type="text" id="create_area_desc" name="description" class="form-control" placeholder="Kısa bir açıklama yazabilirsiniz...">
      </div>

      <div class="form-group">
        <label class="form-label">Renk Seçimi</label>
        <div class="color-swatch-grid">
          <?php $firstColor = true; ?>
          <?php foreach ($palette as $hex => $label): ?>
            <label class="swatch-option" title="<?php echo e($label); ?>">
              <input type="radio" name="color" value="<?php echo e($hex); ?>" <?php echo $firstColor ? 'checked' : ''; ?>>
              <span class="swatch-circle" style="background: <?php echo e($hex); ?>;"></span>
            </label>
            <?php $firstColor = false; ?>
          <?php endforeach; ?>
        </div>
      </div>

      <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:16px;">
        <button type="button" class="btn btn-secondary" data-modal-close>Vazgeç</button>
        <button type="submit" class="btn btn-primary">Alanı Oluştur</button>
      </div>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
