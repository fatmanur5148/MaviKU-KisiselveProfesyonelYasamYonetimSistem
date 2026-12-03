<?php
/**
 * Dosya: projects.php
 * Açıklama: MAVİKU Proje Yönetimi modülü.
 * Kişisel, akademik veya profesyonel projelerin oluşturulmasını,
 * düzenlenmesini, silinmesini, durumlarının takip edilmesini ve
 * proje detay ekranı üzerinden projeye doğrudan görev bağlanmasını sağlar.
 */

require_once __DIR__ . '/includes/init.php';
require_auth($pdo);

$workspaceId = current_workspace_id();
$projectStatusDict = project_statuses();
$taskStatusDict = task_statuses();
$taskPriorityDict = task_priorities();

$areasStmt = $pdo->prepare('SELECT id, name, color FROM areas WHERE workspace_id = :wid ORDER BY is_default DESC, id ASC');
$areasStmt->execute([':wid' => $workspaceId]);
$areas = $areasStmt->fetchAll();

// POST İşlemleri
if (is_post()) {
    require_valid_csrf('projects.php');
    $action = isset($_POST['action']) ? (string)$_POST['action'] : '';

    if ($action === 'create' || $action === 'update') {
        $projectId = isset($_POST['project_id']) ? (int)$_POST['project_id'] : 0;
        $name = isset($_POST['name']) ? trim((string)$_POST['name']) : '';
        $description = isset($_POST['description']) ? trim((string)$_POST['description']) : '';
        $areaId = isset($_POST['area_id']) ? (int)$_POST['area_id'] : 0;
        $startDate = isset($_POST['start_date']) ? trim((string)$_POST['start_date']) : '';
        $endDate = isset($_POST['end_date']) ? trim((string)$_POST['end_date']) : '';
        $status = isset($_POST['status']) ? trim((string)$_POST['status']) : 'planlandi';

        if ($name === '' || mb_strlen($name, 'UTF-8') < 2) {
            set_flash('error', 'Proje adı en az 2 karakter olmalıdır.');
            redirect('projects.php' . ($action === 'update' ? '?edit=' . $projectId : ''));
        }
        if (mb_strlen($name, 'UTF-8') > 150) {
            $name = mb_substr($name, 0, 150, 'UTF-8');
        }

        if (!find_workspace_area($pdo, $areaId, $workspaceId)) {
            set_flash('error', 'Seçilen yaşam alanı geçersiz.');
            redirect('projects.php');
        }

        if ($startDate !== '' && !is_valid_date($startDate)) {
            set_flash('error', 'Başlangıç tarihi geçersiz.');
            redirect('projects.php');
        }
        if ($endDate !== '' && !is_valid_date($endDate)) {
            set_flash('error', 'Bitiş tarihi geçersiz.');
            redirect('projects.php');
        }
        if ($startDate !== '' && $endDate !== '' && $endDate < $startDate) {
            set_flash('error', 'Bitiş tarihi başlangıç tarihinden önce olamaz.');
            redirect('projects.php' . ($action === 'update' ? '?edit=' . $projectId : ''));
        }

        if (!array_key_exists($status, $projectStatusDict)) {
            $status = 'planlandi';
        }

        if ($action === 'create') {
            $stmt = $pdo->prepare(
                'INSERT INTO projects (workspace_id, area_id, name, description, start_date, end_date, status)
                 VALUES (:wid, :aid, :name, :description, :start_date, :end_date, :status)'
            );
            $stmt->execute([
                ':wid'         => $workspaceId,
                ':aid'         => $areaId,
                ':name'        => $name,
                ':description' => $description !== '' ? $description : null,
                ':start_date'  => $startDate !== '' ? $startDate : null,
                ':end_date'    => $endDate !== '' ? $endDate : null,
                ':status'      => $status,
            ]);
            $newId = (int)$pdo->lastInsertId();
            set_flash('success', '"' . $name . '" projesi oluşturuldu. Şimdi projeye görevler ekleyebilirsiniz.');
            redirect('projects.php?view=' . $newId);
        } else {
            if (!find_workspace_project($pdo, $projectId, $workspaceId)) {
                set_flash('error', 'Düzenlenecek proje bulunamadı.');
                redirect('projects.php');
            }
            $stmt = $pdo->prepare(
                'UPDATE projects
                 SET area_id = :aid, name = :name, description = :description,
                     start_date = :start_date, end_date = :end_date, status = :status
                 WHERE id = :id AND workspace_id = :wid'
            );
            $stmt->execute([
                ':aid'         => $areaId,
                ':name'        => $name,
                ':description' => $description !== '' ? $description : null,
                ':start_date'  => $startDate !== '' ? $startDate : null,
                ':end_date'    => $endDate !== '' ? $endDate : null,
                ':status'      => $status,
                ':id'          => $projectId,
                ':wid'         => $workspaceId,
            ]);
            set_flash('success', 'Proje bilgileri güncellendi.');
            redirect('projects.php?view=' . $projectId);
        }
    } elseif ($action === 'delete') {
        $projectId = isset($_POST['project_id']) ? (int)$_POST['project_id'] : 0;
        $stmt = $pdo->prepare('DELETE FROM projects WHERE id = :id AND workspace_id = :wid');
        $stmt->execute([':id' => $projectId, ':wid' => $workspaceId]);
        if ($stmt->rowCount() > 0) {
            set_flash('success', 'Proje silindi. Projeye bağlı görevler varsa proje bağlantısı kaldırılarak korundu.');
        } else {
            set_flash('error', 'Proje bulunamadı.');
        }
        redirect('projects.php');
    }
}

// Düzenleme veya Detay Görünümü Kontrolü
$editProject = null;
if (isset($_GET['edit'])) {
    $found = find_workspace_project($pdo, (int)$_GET['edit'], $workspaceId);
    if ($found) {
        $editProject = $found;
    }
}

$viewProject = null;
$viewProjectTasks = [];
if (isset($_GET['view'])) {
    $viewId = (int)$_GET['view'];
    $vpStmt = $pdo->prepare(
        'SELECT p.*, a.name AS area_name, a.color AS area_color
         FROM projects p
         INNER JOIN areas a ON a.id = p.area_id
         WHERE p.id = :id AND p.workspace_id = :wid
         LIMIT 1'
    );
    $vpStmt->execute([':id' => $viewId, ':wid' => $workspaceId]);
    $vp = $vpStmt->fetch();

    if ($vp) {
        $viewProject = $vp;
        $vptStmt = $pdo->prepare(
            'SELECT t.*, a.name AS area_name, a.color AS area_color
             FROM tasks t
             INNER JOIN areas a ON a.id = t.area_id
             WHERE t.project_id = :pid AND t.workspace_id = :wid
             ORDER BY (t.status = "tamamlandi") ASC, t.due_date IS NULL ASC, t.due_date ASC, t.id DESC'
        );
        $vptStmt->execute([':pid' => $viewId, ':wid' => $workspaceId]);
        $viewProjectTasks = $vptStmt->fetchAll();
    }
}

// Filtreleme
$q = isset($_GET['q']) ? trim((string)$_GET['q']) : '';
$filterArea = isset($_GET['area_id']) && $_GET['area_id'] !== '' ? (int)$_GET['area_id'] : 0;
$filterStatus = isset($_GET['status']) ? trim((string)$_GET['status']) : '';

$where = ['p.workspace_id = :wid'];
$params = [':wid' => $workspaceId];

if ($q !== '') {
    $where[] = '(p.name LIKE :q1 OR p.description LIKE :q2)';
    $params[':q1'] = '%' . $q . '%';
    $params[':q2'] = '%' . $q . '%';
}
if ($filterArea > 0) {
    $where[] = 'p.area_id = :area_id';
    $params[':area_id'] = $filterArea;
}
if ($filterStatus !== '' && array_key_exists($filterStatus, $projectStatusDict)) {
    $where[] = 'p.status = :status';
    $params[':status'] = $filterStatus;
}

$listSql = 'SELECT p.*, a.name AS area_name, a.color AS area_color,
                   COUNT(t.id) AS total_tasks,
                   COALESCE(SUM(CASE WHEN t.status = "tamamlandi" THEN 1 ELSE 0 END), 0) AS done_tasks
            FROM projects p
            INNER JOIN areas a ON a.id = p.area_id
            LEFT JOIN tasks t ON t.project_id = p.id AND t.workspace_id = p.workspace_id
            WHERE ' . implode(' AND ', $where) . '
            GROUP BY p.id, a.name, a.color
            ORDER BY FIELD(p.status, "devam_ediyor", "planlandi", "beklemede", "tamamlandi"), p.end_date IS NULL ASC, p.end_date ASC, p.id DESC';

$listStmt = $pdo->prepare($listSql);
$listStmt->execute($params);
$projectsList = $listStmt->fetchAll();

$openNewModal = isset($_GET['new']) && $_GET['new'] === '1';

$pageTitle = 'Projeler';
$activeNav = 'projects';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header">
  <div class="page-title-wrap">
    <h1>Proje Yönetimi</h1>
    <p class="page-subtitle">Projelerini yaşam alanlarına göre organize et ve projelere bağlı görevleri takip et.</p>
  </div>
  <div class="page-actions">
    <button type="button" class="btn btn-primary" data-modal-open="createProjectModal">+ Yeni Proje</button>
  </div>
</div>

<?php if ($viewProject !== null): ?>
  <?php
    $vpTotal = count($viewProjectTasks);
    $vpDone = 0;
    foreach ($viewProjectTasks as $vt) {
        if ($vt['status'] === 'tamamlandi') {
            $vpDone++;
        }
    }
    $vpPct = $vpTotal > 0 ? round(($vpDone / $vpTotal) * 100) : 0;
    $vpsInfo = isset($projectStatusDict[$viewProject['status']]) ? $projectStatusDict[$viewProject['status']] : ['label' => $viewProject['status'], 'badge' => 'badge-soft'];
  ?>
  <!-- Proje Detay ve Bağlı Görevler Paneli -->
  <section class="card" style="margin-bottom:24px; border-color:var(--sea-turquoise);">
    <div class="card-header">
      <div>
        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
          <h2 style="margin:0; font-size:1.3rem;"><?php echo e($viewProject['name']); ?></h2>
          <span class="badge <?php echo e($vpsInfo['badge']); ?>"><?php echo e($vpsInfo['label']); ?></span>
          <span class="badge badge-soft">
            <span class="area-dot" style="background: <?php echo e($viewProject['area_color']); ?>;"></span>
            <?php echo e($viewProject['area_name']); ?>
          </span>
        </div>
        <div class="text-muted" style="font-size:0.86rem; margin-top:6px;">
          Başlangıç: <?php echo e(format_date_tr($viewProject['start_date'])); ?>
          &middot; Bitiş: <?php echo e(format_date_tr($viewProject['end_date'])); ?>
        </div>
      </div>

      <div class="inline-actions">
        <a href="projects.php?edit=<?php echo (int)$viewProject['id']; ?>" class="btn btn-secondary btn-sm">Projeyi Düzenle</a>
        <a href="projects.php" class="btn btn-secondary btn-sm">Detayı Kapat</a>
      </div>
    </div>

    <?php if (!empty($viewProject['description'])): ?>
      <p style="margin:0 0 16px; color:var(--sea-ink-soft);"><?php echo nl2br(e($viewProject['description'])); ?></p>
    <?php endif; ?>

    <div style="margin-bottom:20px;">
      <div style="display:flex; justify-content:space-between; font-size:0.86rem; font-weight:700; margin-bottom:6px;">
        <span>Proje İlerlemesi</span>
        <span><?php echo $vpDone; ?> / <?php echo $vpTotal; ?> görev tamamlandı (%<?php echo $vpPct; ?>)</span>
      </div>
      <div class="progress-track">
        <div class="progress-fill" style="width: <?php echo $vpPct; ?>%;"></div>
      </div>
    </div>

    <div class="dashboard-grid">
      <!-- Projeye Bağlı Görevler Listesi -->
      <div class="col-span-7">
        <h3 style="margin:0 0 12px; font-size:1rem;">Projeye Bağlı Görevler</h3>
        <?php if (empty($viewProjectTasks)): ?>
          <div class="empty-state" style="padding:20px; border:1px dashed var(--sea-border); border-radius:14px;">
            <p style="margin:0;">Bu projeye henüz görev bağlanmadı. Sağdaki formdan hemen ekleyebilirsiniz.</p>
          </div>
        <?php else: ?>
          <div class="task-list">
            <?php foreach ($viewProjectTasks as $vt): ?>
              <?php
                $isDone = $vt['status'] === 'tamamlandi';
                $tpInfo = isset($taskPriorityDict[$vt['priority']]) ? $taskPriorityDict[$vt['priority']] : ['label' => $vt['priority'], 'badge' => 'badge-soft'];
                $tsInfo = isset($taskStatusDict[$vt['status']]) ? $taskStatusDict[$vt['status']] : ['label' => $vt['status'], 'badge' => 'badge-soft'];
              ?>
              <div class="task-row <?php echo $isDone ? 'is-done' : ''; ?>">
                <div class="task-row-left">
                  <button
                    type="button"
                    class="task-check-btn js-quick-toggle-task <?php echo $isDone ? 'checked' : ''; ?>"
                    data-task-id="<?php echo (int)$vt['id']; ?>"
                    data-status="<?php echo e($vt['status']); ?>"
                    title="Durumu değiştir"
                  ><?php echo $isDone ? '&#10003;' : ''; ?></button>
                  <div>
                    <div class="task-title-text"><?php echo e($vt['title']); ?></div>
                    <div class="task-meta">
                      <span class="badge <?php echo e($tpInfo['badge']); ?>"><?php echo e($tpInfo['label']); ?></span>
                      <span class="badge <?php echo e($tsInfo['badge']); ?>"><?php echo e($tsInfo['label']); ?></span>
                      <?php if (!empty($vt['due_date'])): ?>
                        <span>Son: <?php echo e(format_date_tr($vt['due_date'])); ?></span>
                      <?php endif; ?>
                    </div>
                  </div>
                </div>
                <a href="tasks.php?edit=<?php echo (int)$vt['id']; ?>" class="btn btn-secondary btn-sm">Düzenle</a>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <!-- Projeye Doğrudan Görev Ekleme Formu -->
      <div class="col-span-5">
        <div style="background:var(--sea-surface-tint); border:1px solid var(--sea-border); border-radius:14px; padding:16px;">
          <h3 style="margin:0 0 12px; font-size:1rem;">Bu Projeye Görev Ekle</h3>
          <form method="post" action="tasks.php">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="create">
            <input type="hidden" name="area_id" value="<?php echo (int)$viewProject['area_id']; ?>">
            <input type="hidden" name="project_id" value="<?php echo (int)$viewProject['id']; ?>">
            <input type="hidden" name="return_to" value="projects.php?view=<?php echo (int)$viewProject['id']; ?>">
            <input type="hidden" name="status" value="yapilacak">

            <div class="form-group">
              <label for="pt_title" class="form-label">Görev Başlığı *</label>
              <input type="text" id="pt_title" name="title" class="form-control" placeholder="Projeye ait görev..." required>
            </div>

            <div class="form-grid">
              <div class="form-group">
                <label for="pt_due" class="form-label">Son Tarih</label>
                <input type="date" id="pt_due" name="due_date" class="form-control">
              </div>

              <div class="form-group">
                <label for="pt_priority" class="form-label">Öncelik</label>
                <select id="pt_priority" name="priority" class="form-control">
                  <?php foreach ($taskPriorityDict as $pk => $pi): ?>
                    <option value="<?php echo e($pk); ?>" <?php echo $pk === 'orta' ? 'selected' : ''; ?>><?php echo e($pi['label']); ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>

            <div class="form-group">
              <label for="pt_desc" class="form-label">Açıklama</label>
              <textarea id="pt_desc" name="description" class="form-control" style="min-height:66px;" placeholder="İsteğe bağlı açıklama..."></textarea>
            </div>

            <button type="submit" class="btn btn-primary btn-sm btn-block">+ Projeye Görev Ekle</button>
          </form>
        </div>
      </div>
    </div>
  </section>
<?php endif; ?>

<?php if ($editProject !== null): ?>
  <!-- Proje Düzenleme Kartı -->
  <section class="card" style="margin-bottom:22px; border-color:var(--sea-blue);">
    <div class="card-header">
      <h3 class="card-title">Projeyi Düzenle: <?php echo e($editProject['name']); ?></h3>
      <a href="projects.php" class="btn btn-secondary btn-sm">İptal</a>
    </div>

    <form method="post" action="projects.php">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="project_id" value="<?php echo (int)$editProject['id']; ?>">

      <div class="form-grid">
        <div class="form-group">
          <label for="edit_p_name" class="form-label">Proje Adı *</label>
          <input type="text" id="edit_p_name" name="name" class="form-control" value="<?php echo e($editProject['name']); ?>" required>
        </div>

        <div class="form-group">
          <label for="edit_p_area" class="form-label">İlgili Yaşam Alanı *</label>
          <select id="edit_p_area" name="area_id" class="form-control" required>
            <?php foreach ($areas as $area): ?>
              <option value="<?php echo (int)$area['id']; ?>" <?php echo (int)$editProject['area_id'] === (int)$area['id'] ? 'selected' : ''; ?>>
                <?php echo e($area['name']); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label for="edit_p_start" class="form-label">Başlangıç Tarihi</label>
          <input type="date" id="edit_p_start" name="start_date" class="form-control" value="<?php echo e($editProject['start_date']); ?>">
        </div>

        <div class="form-group">
          <label for="edit_p_end" class="form-label">Bitiş Tarihi</label>
          <input type="date" id="edit_p_end" name="end_date" class="form-control" value="<?php echo e($editProject['end_date']); ?>">
        </div>

        <div class="form-group">
          <label for="edit_p_status" class="form-label">Proje Durumu</label>
          <select id="edit_p_status" name="status" class="form-control">
            <?php foreach ($projectStatusDict as $sk => $si): ?>
              <option value="<?php echo e($sk); ?>" <?php echo $editProject['status'] === $sk ? 'selected' : ''; ?>>
                <?php echo e($si['label']); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group full">
          <label for="edit_p_desc" class="form-label">Açıklama</label>
          <textarea id="edit_p_desc" name="description" class="form-control"><?php echo e($editProject['description']); ?></textarea>
        </div>
      </div>

      <button type="submit" class="btn btn-primary">Değişiklikleri Kaydet</button>
    </form>
  </section>
<?php endif; ?>

<!-- Filtre Çubuğu -->
<form method="get" action="projects.php" class="filter-bar">
  <div class="filter-item" style="flex:1.5 1 200px;">
    <label for="pf_q">Proje Ara</label>
    <input type="text" id="pf_q" name="q" class="form-control" value="<?php echo e($q); ?>" placeholder="Proje adı veya açıklama...">
  </div>

  <div class="filter-item">
    <label for="pf_area">Yaşam Alanı</label>
    <select id="pf_area" name="area_id" class="form-control">
      <option value="">Tüm Alanlar</option>
      <?php foreach ($areas as $area): ?>
        <option value="<?php echo (int)$area['id']; ?>" <?php echo $filterArea === (int)$area['id'] ? 'selected' : ''; ?>>
          <?php echo e($area['name']); ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="filter-item">
    <label for="pf_status">Durum</label>
    <select id="pf_status" name="status" class="form-control">
      <option value="">Tümü</option>
      <?php foreach ($projectStatusDict as $sk => $si): ?>
        <option value="<?php echo e($sk); ?>" <?php echo $filterStatus === $sk ? 'selected' : ''; ?>>
          <?php echo e($si['label']); ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="filter-actions">
    <button type="submit" class="btn btn-primary btn-sm">Filtrele</button>
    <a href="projects.php" class="btn btn-secondary btn-sm">Temizle</a>
  </div>
</form>

<!-- Proje Kartları -->
<?php if (empty($projectsList)): ?>
  <section class="card">
    <div class="empty-state">
      <div class="empty-state-icon"><?php echo render_area_icon('layers', 26); ?></div>
      <h4>Henüz proje bulunmuyor</h4>
      <p>Kişisel, akademik veya iş projelerini oluşturup görevlerini tek çatı altında toplayabilirsin.</p>
      <button type="button" class="btn btn-primary btn-sm" data-modal-open="createProjectModal">+ İlk Projeyi Oluştur</button>
    </div>
  </section>
<?php else: ?>
  <section class="cards-grid">
    <?php foreach ($projectsList as $proj): ?>
      <?php
        $totalT = (int)$proj['total_tasks'];
        $doneT = (int)$proj['done_tasks'];
        $pct = $totalT > 0 ? round(($doneT / $totalT) * 100) : 0;
        $psInfo = isset($projectStatusDict[$proj['status']]) ? $projectStatusDict[$proj['status']] : ['label' => $proj['status'], 'badge' => 'badge-soft'];
      ?>
      <article class="card card-hover" style="display:flex; flex-direction:column; justify-content:space-between;">
        <div>
          <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:10px; margin-bottom:8px;">
            <a href="projects.php?view=<?php echo (int)$proj['id']; ?>" style="font-size:1.08rem; font-weight:800; color:var(--sea-ink);">
              <?php echo e($proj['name']); ?>
            </a>
            <span class="badge <?php echo e($psInfo['badge']); ?>"><?php echo e($psInfo['label']); ?></span>
          </div>

          <div style="display:flex; align-items:center; gap:6px; font-size:0.82rem; font-weight:600; color:var(--sea-ink-soft); margin-bottom:10px;">
            <span class="area-dot" style="background: <?php echo e($proj['area_color']); ?>;"></span>
            <span><?php echo e($proj['area_name']); ?></span>
          </div>

          <p class="text-muted" style="font-size:0.88rem; min-height:40px; margin:0 0 12px;">
            <?php echo !empty($proj['description']) ? e(mb_strimwidth($proj['description'], 0, 110, '...', 'UTF-8')) : 'Açıklama eklenmemiş.'; ?>
          </p>

          <div class="text-muted" style="font-size:0.8rem; margin-bottom:10px;">
            <?php if (!empty($proj['start_date']) || !empty($proj['end_date'])): ?>
              Tarih: <?php echo e(format_date_tr($proj['start_date'], '-')); ?> &rarr; <?php echo e(format_date_tr($proj['end_date'], '-')); ?>
            <?php else: ?>
              Tarih aralığı belirtilmedi
            <?php endif; ?>
          </div>

          <div style="margin-bottom:16px;">
            <div style="display:flex; justify-content:space-between; font-size:0.8rem; font-weight:700; margin-bottom:5px;">
              <span>Görevler</span>
              <span><?php echo $doneT; ?> / <?php echo $totalT; ?> (%<?php echo $pct; ?>)</span>
            </div>
            <div class="progress-track">
              <div class="progress-fill" style="width: <?php echo $pct; ?>%;"></div>
            </div>
          </div>
        </div>

        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; padding-top:12px; border-top:1px solid var(--sea-border);">
          <div class="inline-actions">
            <a href="projects.php?view=<?php echo (int)$proj['id']; ?>" class="btn btn-primary btn-sm">Görevler</a>
            <a href="projects.php?edit=<?php echo (int)$proj['id']; ?>" class="btn btn-secondary btn-sm">Düzenle</a>
          </div>

          <form method="post" action="projects.php" class="js-confirm-delete" data-confirm="&quot;<?php echo e($proj['name']); ?>&quot; projesini silmek istediğinize emin misiniz?">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="project_id" value="<?php echo (int)$proj['id']; ?>">
            <button type="submit" class="btn btn-danger btn-sm">Sil</button>
          </form>
        </div>
      </article>
    <?php endforeach; ?>
  </section>
<?php endif; ?>

<!-- Yeni Proje Oluşturma Modalı -->
<div id="createProjectModal" class="modal-backdrop <?php echo $openNewModal ? 'open' : ''; ?>" role="dialog" aria-modal="true" aria-labelledby="createProjectTitle">
  <div class="modal-box">
    <div class="modal-header">
      <h3 id="createProjectTitle">Yeni Proje Oluştur</h3>
      <button type="button" class="modal-close" data-modal-close aria-label="Kapat">&times;</button>
    </div>

    <form method="post" action="projects.php">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="action" value="create">

      <div class="form-grid">
        <div class="form-group full">
          <label for="new_p_name" class="form-label">Proje Adı *</label>
          <input type="text" id="new_p_name" name="name" class="form-control" placeholder="Örn: Web Programlama Final Projesi" required>
        </div>

        <div class="form-group">
          <label for="new_p_area" class="form-label">İlgili Yaşam Alanı *</label>
          <select id="new_p_area" name="area_id" class="form-control" required>
            <?php foreach ($areas as $area): ?>
              <option value="<?php echo (int)$area['id']; ?>"><?php echo e($area['name']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label for="new_p_status" class="form-label">Proje Durumu</label>
          <select id="new_p_status" name="status" class="form-control">
            <?php foreach ($projectStatusDict as $sk => $si): ?>
              <option value="<?php echo e($sk); ?>"><?php echo e($si['label']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label for="new_p_start" class="form-label">Başlangıç Tarihi</label>
          <input type="date" id="new_p_start" name="start_date" class="form-control" value="<?php echo e(date('Y-m-d')); ?>">
        </div>

        <div class="form-group">
          <label for="new_p_end" class="form-label">Bitiş Tarihi</label>
          <input type="date" id="new_p_end" name="end_date" class="form-control">
        </div>

        <div class="form-group full">
          <label for="new_p_desc" class="form-label">Açıklama</label>
          <textarea id="new_p_desc" name="description" class="form-control" placeholder="Projenin kapsamı ve hedefleri..."></textarea>
        </div>
      </div>

      <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:12px;">
        <button type="button" class="btn btn-secondary" data-modal-close>Vazgeç</button>
        <button type="submit" class="btn btn-primary">Projeyi Oluştur</button>
      </div>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
