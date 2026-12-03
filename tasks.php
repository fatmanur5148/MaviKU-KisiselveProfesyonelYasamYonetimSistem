<?php
/**
 * Dosya: tasks.php
 * Açıklama: MAVİKU Görev Yönetimi modülü.
 * Kullanıcının görev eklemesini, düzenlemesini, silmesini, durumunu
 * (Yapılacak, Devam Ediyor, Tamamlandı) değiştirmesini ve görevleri
 * tarih, yaşam alanı, proje, öncelik ve durum kriterlerine göre
 * filtrelemesini sağlar. Tüm işlemler çalışma alanı (workspace) izolasyonludur.
 */

require_once __DIR__ . '/includes/init.php';
require_auth($pdo);

$workspaceId = current_workspace_id();
$statusDict = task_statuses();
$priorityDict = task_priorities();
$today = date('Y-m-d');

// Çalışma alanına ait yaşam alanları ve projeler
$areasStmt = $pdo->prepare('SELECT id, name, color FROM areas WHERE workspace_id = :wid ORDER BY is_default DESC, id ASC');
$areasStmt->execute([':wid' => $workspaceId]);
$areas = $areasStmt->fetchAll();

$projectsStmt = $pdo->prepare('SELECT id, name, area_id FROM projects WHERE workspace_id = :wid ORDER BY name ASC');
$projectsStmt->execute([':wid' => $workspaceId]);
$projects = $projectsStmt->fetchAll();

// POST İşlemleri
if (is_post()) {
    require_valid_csrf('tasks.php');
    $action = isset($_POST['action']) ? (string)$_POST['action'] : '';

    if ($action === 'create' || $action === 'update') {
        $taskId = isset($_POST['task_id']) ? (int)$_POST['task_id'] : 0;
        $title = isset($_POST['title']) ? trim((string)$_POST['title']) : '';
        $description = isset($_POST['description']) ? trim((string)$_POST['description']) : '';
        $areaId = isset($_POST['area_id']) ? (int)$_POST['area_id'] : 0;
        $projectIdRaw = isset($_POST['project_id']) ? trim((string)$_POST['project_id']) : '';
        $projectId = $projectIdRaw !== '' ? (int)$projectIdRaw : null;
        $dueDate = isset($_POST['due_date']) ? trim((string)$_POST['due_date']) : '';
        $priority = isset($_POST['priority']) ? trim((string)$_POST['priority']) : 'orta';
        $status = isset($_POST['status']) ? trim((string)$_POST['status']) : 'yapilacak';
        $returnTo = isset($_POST['return_to']) ? trim((string)$_POST['return_to']) : '';

        $errorRedirect = strpos($returnTo, 'projects.php?view=') === 0
            ? $returnTo
            : 'tasks.php' . ($action === 'update' ? '?edit=' . $taskId : '');

        if ($title === '' || mb_strlen($title, 'UTF-8') < 2) {
            set_flash('error', 'Görev başlığı en az 2 karakter olmalıdır.');
            redirect($errorRedirect);
        }
        if (mb_strlen($title, 'UTF-8') > 180) {
            $title = mb_substr($title, 0, 180, 'UTF-8');
        }

        if (!find_workspace_area($pdo, $areaId, $workspaceId)) {
            set_flash('error', 'Seçilen yaşam alanı geçersiz veya size ait değil.');
            redirect($errorRedirect);
        }

        if ($projectId !== null && !find_workspace_project($pdo, $projectId, $workspaceId)) {
            set_flash('error', 'Seçilen proje geçersiz veya size ait değil.');
            redirect($errorRedirect);
        }

        if ($dueDate !== '' && !is_valid_date($dueDate)) {
            set_flash('error', 'Lütfen geçerli bir son tarih seçin.');
            redirect($errorRedirect);
        }

        if (!array_key_exists($priority, $priorityDict)) {
            $priority = 'orta';
        }
        if (!array_key_exists($status, $statusDict)) {
            $status = 'yapilacak';
        }

        $completedAt = $status === 'tamamlandi' ? date('Y-m-d H:i:s') : null;

        if ($action === 'create') {
            $stmt = $pdo->prepare(
                'INSERT INTO tasks (workspace_id, area_id, project_id, title, description, due_date, priority, status, completed_at)
                 VALUES (:wid, :aid, :pid, :title, :description, :due_date, :priority, :status, :completed_at)'
            );
            $stmt->execute([
                ':wid'          => $workspaceId,
                ':aid'          => $areaId,
                ':pid'          => $projectId,
                ':title'        => $title,
                ':description'  => $description !== '' ? $description : null,
                ':due_date'     => $dueDate !== '' ? $dueDate : null,
                ':priority'     => $priority,
                ':status'       => $status,
                ':completed_at' => $completedAt,
            ]);
            set_flash('success', 'Görev başarıyla eklendi.');

            // Eğer proje detay sayfasından eklendiyse güvenli biçimde oraya dön
            if (strpos($returnTo, 'projects.php?view=') === 0) {
                redirect($returnTo);
            }
            redirect('tasks.php');
        } else {
            $checkStmt = $pdo->prepare('SELECT id, status, completed_at FROM tasks WHERE id = :id AND workspace_id = :wid LIMIT 1');
            $checkStmt->execute([':id' => $taskId, ':wid' => $workspaceId]);
            $existingTask = $checkStmt->fetch();

            if (!$existingTask) {
                set_flash('error', 'Güncellenecek görev bulunamadı.');
                redirect('tasks.php');
            }

            if ($status === 'tamamlandi') {
                $completedAt = !empty($existingTask['completed_at']) ? $existingTask['completed_at'] : date('Y-m-d H:i:s');
            } else {
                $completedAt = null;
            }

            $stmt = $pdo->prepare(
                'UPDATE tasks
                 SET area_id = :aid, project_id = :pid, title = :title, description = :description,
                     due_date = :due_date, priority = :priority, status = :status, completed_at = :completed_at
                 WHERE id = :id AND workspace_id = :wid'
            );
            $stmt->execute([
                ':aid'          => $areaId,
                ':pid'          => $projectId,
                ':title'        => $title,
                ':description'  => $description !== '' ? $description : null,
                ':due_date'     => $dueDate !== '' ? $dueDate : null,
                ':priority'     => $priority,
                ':status'       => $status,
                ':completed_at' => $completedAt,
                ':id'           => $taskId,
                ':wid'          => $workspaceId,
            ]);
            set_flash('success', 'Görev güncellendi.');
            redirect('tasks.php');
        }
    } elseif ($action === 'change_status') {
        $taskId = isset($_POST['task_id']) ? (int)$_POST['task_id'] : 0;
        $newStatus = isset($_POST['status']) ? trim((string)$_POST['status']) : '';
        if (array_key_exists($newStatus, $statusDict)) {
            $completedAt = $newStatus === 'tamamlandi' ? date('Y-m-d H:i:s') : null;
            $stmt = $pdo->prepare(
                'UPDATE tasks SET status = :status, completed_at = :completed_at WHERE id = :id AND workspace_id = :wid'
            );
            $stmt->execute([
                ':status'       => $newStatus,
                ':completed_at' => $completedAt,
                ':id'           => $taskId,
                ':wid'          => $workspaceId,
            ]);
            set_flash('success', 'Görev durumu güncellendi.');
        }
        redirect('tasks.php');
    } elseif ($action === 'delete') {
        $taskId = isset($_POST['task_id']) ? (int)$_POST['task_id'] : 0;
        $stmt = $pdo->prepare('DELETE FROM tasks WHERE id = :id AND workspace_id = :wid');
        $stmt->execute([':id' => $taskId, ':wid' => $workspaceId]);
        if ($stmt->rowCount() > 0) {
            set_flash('success', 'Görev silindi.');
        } else {
            set_flash('error', 'Görev bulunamadı.');
        }
        redirect('tasks.php');
    }
}

// Düzenleme modu kontrolü
$editTask = null;
if (isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    $stmt = $pdo->prepare('SELECT * FROM tasks WHERE id = :id AND workspace_id = :wid LIMIT 1');
    $stmt->execute([':id' => $editId, ':wid' => $workspaceId]);
    $found = $stmt->fetch();
    if ($found) {
        $editTask = $found;
    }
}

// Filtre parametreleri
$q = isset($_GET['q']) ? trim((string)$_GET['q']) : '';
$filterArea = isset($_GET['area_id']) && $_GET['area_id'] !== '' ? (int)$_GET['area_id'] : 0;
$filterProject = isset($_GET['project_id']) && $_GET['project_id'] !== '' ? (int)$_GET['project_id'] : 0;
$filterPriority = isset($_GET['priority']) ? trim((string)$_GET['priority']) : '';
$filterStatus = isset($_GET['status']) ? trim((string)$_GET['status']) : '';
$dateFilter = isset($_GET['date_filter']) ? trim((string)$_GET['date_filter']) : '';
$exactDate = isset($_GET['exact_date']) ? trim((string)$_GET['exact_date']) : '';

// Dinamik ama tamamen parametreli (prepared) sorgu oluşturma
$where = ['t.workspace_id = :wid'];
$params = [':wid' => $workspaceId];

if ($q !== '') {
    $where[] = '(t.title LIKE :q1 OR t.description LIKE :q2)';
    $params[':q1'] = '%' . $q . '%';
    $params[':q2'] = '%' . $q . '%';
}
if ($filterArea > 0) {
    $where[] = 't.area_id = :area_id';
    $params[':area_id'] = $filterArea;
}
if ($filterProject > 0) {
    $where[] = 't.project_id = :project_id';
    $params[':project_id'] = $filterProject;
}
if ($filterPriority !== '' && array_key_exists($filterPriority, $priorityDict)) {
    $where[] = 't.priority = :priority';
    $params[':priority'] = $filterPriority;
}
if ($filterStatus !== '' && array_key_exists($filterStatus, $statusDict)) {
    $where[] = 't.status = :status';
    $params[':status'] = $filterStatus;
}

if ($exactDate !== '' && is_valid_date($exactDate)) {
    $where[] = 't.due_date = :exact_date';
    $params[':exact_date'] = $exactDate;
} elseif ($dateFilter === 'today') {
    $where[] = 't.due_date = :df_today';
    $params[':df_today'] = $today;
} elseif ($dateFilter === 'week') {
    $where[] = 't.due_date BETWEEN :df_start AND :df_end';
    $params[':df_start'] = $today;
    $params[':df_end'] = date('Y-m-d', strtotime('+7 days'));
} elseif ($dateFilter === 'overdue') {
    $where[] = 't.status <> "tamamlandi" AND t.due_date IS NOT NULL AND t.due_date < :df_overdue';
    $params[':df_overdue'] = $today;
} elseif ($dateFilter === 'nodate') {
    $where[] = 't.due_date IS NULL';
}

$sql = 'SELECT t.*, a.name AS area_name, a.color AS area_color, p.name AS project_name
        FROM tasks t
        INNER JOIN areas a ON a.id = t.area_id
        LEFT JOIN projects p ON p.id = t.project_id
        WHERE ' . implode(' AND ', $where) . '
        ORDER BY (t.status = "tamamlandi") ASC, t.due_date IS NULL ASC, t.due_date ASC, FIELD(t.priority, "yuksek", "orta", "dusuk"), t.id DESC';

$listStmt = $pdo->prepare($sql);
$listStmt->execute($params);
$tasks = $listStmt->fetchAll();

$openNewModal = isset($_GET['new']) && $_GET['new'] === '1';

$pageTitle = 'Görevler';
$activeNav = 'tasks';
require_once __DIR__ . '/includes/header.php';
?>

<div class="page-header">
  <div class="page-title-wrap">
    <h1>Görev Yönetimi</h1>
    <p class="page-subtitle">Günlük ve uzun vadeli sorumluluklarını tarih, alan, öncelik ve duruma göre yönet.</p>
  </div>
  <div class="page-actions">
    <button type="button" class="btn btn-primary" data-modal-open="createTaskModal">+ Yeni Görev</button>
  </div>
</div>

<?php if ($editTask !== null): ?>
  <!-- Görev Düzenleme Kartı -->
  <section class="card" style="margin-bottom:22px; border-color:var(--sea-blue);">
    <div class="card-header">
      <h3 class="card-title">Görevi Düzenle</h3>
      <a href="tasks.php" class="btn btn-secondary btn-sm">İptal</a>
    </div>

    <form method="post" action="tasks.php">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="task_id" value="<?php echo (int)$editTask['id']; ?>">

      <div class="form-grid">
        <div class="form-group full">
          <label for="edit_title" class="form-label">Görev Başlığı *</label>
          <input type="text" id="edit_title" name="title" class="form-control" value="<?php echo e($editTask['title']); ?>" required>
        </div>

        <div class="form-group">
          <label for="edit_area_id" class="form-label">Yaşam Alanı *</label>
          <select id="edit_area_id" name="area_id" class="form-control" required>
            <?php foreach ($areas as $area): ?>
              <option value="<?php echo (int)$area['id']; ?>" <?php echo (int)$editTask['area_id'] === (int)$area['id'] ? 'selected' : ''; ?>>
                <?php echo e($area['name']); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label for="edit_project_id" class="form-label">Bağlı Proje (İsteğe Bağlı)</label>
          <select id="edit_project_id" name="project_id" class="form-control">
            <option value="">-- Proje Bağlantısı Yok --</option>
            <?php foreach ($projects as $proj): ?>
              <option value="<?php echo (int)$proj['id']; ?>" <?php echo (int)$editTask['project_id'] === (int)$proj['id'] ? 'selected' : ''; ?>>
                <?php echo e($proj['name']); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label for="edit_due_date" class="form-label">Son Tarih</label>
          <input type="date" id="edit_due_date" name="due_date" class="form-control" value="<?php echo e($editTask['due_date']); ?>">
        </div>

        <div class="form-group">
          <label for="edit_priority" class="form-label">Öncelik Seviyesi</label>
          <select id="edit_priority" name="priority" class="form-control">
            <?php foreach ($priorityDict as $pKey => $pInfo): ?>
              <option value="<?php echo e($pKey); ?>" <?php echo $editTask['priority'] === $pKey ? 'selected' : ''; ?>>
                <?php echo e($pInfo['label']); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label for="edit_status" class="form-label">Görev Durumu</label>
          <select id="edit_status" name="status" class="form-control">
            <?php foreach ($statusDict as $sKey => $sInfo): ?>
              <option value="<?php echo e($sKey); ?>" <?php echo $editTask['status'] === $sKey ? 'selected' : ''; ?>>
                <?php echo e($sInfo['label']); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label">Oluşturulma Tarihi</label>
          <input type="text" class="form-control" value="<?php echo e(format_date_tr($editTask['created_at'])); ?>" disabled>
        </div>

        <div class="form-group full">
          <label for="edit_desc" class="form-label">Açıklama</label>
          <textarea id="edit_desc" name="description" class="form-control"><?php echo e($editTask['description']); ?></textarea>
        </div>
      </div>

      <button type="submit" class="btn btn-primary">Değişiklikleri Kaydet</button>
    </form>
  </section>
<?php endif; ?>

<!-- Filtre Çubuğu -->
<form method="get" action="tasks.php" class="filter-bar">
  <div class="filter-item" style="flex: 1.5 1 200px;">
    <label for="f_q">Ara</label>
    <input type="text" id="f_q" name="q" class="form-control" value="<?php echo e($q); ?>" placeholder="Görev başlığı veya açıklama...">
  </div>

  <div class="filter-item">
    <label for="f_area">Yaşam Alanı</label>
    <select id="f_area" name="area_id" class="form-control">
      <option value="">Tüm Alanlar</option>
      <?php foreach ($areas as $area): ?>
        <option value="<?php echo (int)$area['id']; ?>" <?php echo $filterArea === (int)$area['id'] ? 'selected' : ''; ?>>
          <?php echo e($area['name']); ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="filter-item">
    <label for="f_project">Proje</label>
    <select id="f_project" name="project_id" class="form-control">
      <option value="">Tüm Projeler</option>
      <?php foreach ($projects as $proj): ?>
        <option value="<?php echo (int)$proj['id']; ?>" <?php echo $filterProject === (int)$proj['id'] ? 'selected' : ''; ?>>
          <?php echo e($proj['name']); ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="filter-item">
    <label for="f_priority">Öncelik</label>
    <select id="f_priority" name="priority" class="form-control">
      <option value="">Tümü</option>
      <?php foreach ($priorityDict as $pKey => $pInfo): ?>
        <option value="<?php echo e($pKey); ?>" <?php echo $filterPriority === $pKey ? 'selected' : ''; ?>>
          <?php echo e($pInfo['label']); ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="filter-item">
    <label for="f_status">Durum</label>
    <select id="f_status" name="status" class="form-control">
      <option value="">Tümü</option>
      <?php foreach ($statusDict as $sKey => $sInfo): ?>
        <option value="<?php echo e($sKey); ?>" <?php echo $filterStatus === $sKey ? 'selected' : ''; ?>>
          <?php echo e($sInfo['label']); ?>
        </option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="filter-item">
    <label for="f_date">Tarih Aralığı</label>
    <select id="f_date" name="date_filter" class="form-control">
      <option value="">Tüm Tarihler</option>
      <option value="today" <?php echo $dateFilter === 'today' ? 'selected' : ''; ?>>Bugün</option>
      <option value="week" <?php echo $dateFilter === 'week' ? 'selected' : ''; ?>>Önümüzdeki 7 Gün</option>
      <option value="overdue" <?php echo $dateFilter === 'overdue' ? 'selected' : ''; ?>>Süresi Geçmiş</option>
      <option value="nodate" <?php echo $dateFilter === 'nodate' ? 'selected' : ''; ?>>Tarihsizler</option>
    </select>
  </div>

  <div class="filter-item">
    <label for="f_exact_date">Belirli Gün</label>
    <input type="date" id="f_exact_date" name="exact_date" class="form-control" value="<?php echo e($exactDate); ?>">
  </div>

  <div class="filter-actions">
    <button type="submit" class="btn btn-primary btn-sm">Filtrele</button>
    <a href="tasks.php" class="btn btn-secondary btn-sm">Temizle</a>
  </div>
</form>

<!-- Görev Listesi -->
<section class="card">
  <div class="card-header">
    <h3 class="card-title">Görev Listesi</h3>
    <span class="badge badge-sky"><?php echo count($tasks); ?> kayıt</span>
  </div>

  <?php if (empty($tasks)): ?>
    <div class="empty-state">
      <div class="empty-state-icon"><?php echo render_area_icon('compass', 26); ?></div>
      <h4>Gösterilecek görev bulunamadı</h4>
      <p>Filtreleri temizleyebilir veya yeni bir görev ekleyerek planlamaya başlayabilirsin.</p>
      <button type="button" class="btn btn-primary btn-sm" data-modal-open="createTaskModal">+ Yeni Görev Ekle</button>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="sea-table">
        <thead>
          <tr>
            <th>Görev</th>
            <th>Yaşam Alanı / Proje</th>
            <th>Son Tarih</th>
            <th>Öncelik</th>
            <th>Durum</th>
            <th>Oluşturulma</th>
            <th style="text-align:right;">İşlemler</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($tasks as $task): ?>
            <?php
              $isDone = $task['status'] === 'tamamlandi';
              $isOverdue = !$isDone && !empty($task['due_date']) && $task['due_date'] < $today;
              $pInfo = isset($priorityDict[$task['priority']]) ? $priorityDict[$task['priority']] : ['label' => $task['priority'], 'badge' => 'badge-soft'];
            ?>
            <tr>
              <td>
                <div style="display:flex; align-items:flex-start; gap:10px;">
                  <button
                    type="button"
                    class="task-check-btn js-quick-toggle-task <?php echo $isDone ? 'checked' : ''; ?>"
                    data-task-id="<?php echo (int)$task['id']; ?>"
                    data-status="<?php echo e($task['status']); ?>"
                    title="<?php echo $isDone ? 'Yapılacak yap' : 'Tamamlandı yap'; ?>"
                  ><?php echo $isDone ? '&#10003;' : ''; ?></button>
                  <div>
                    <div class="fw-bold" style="<?php echo $isDone ? 'text-decoration:line-through; color:var(--sea-ink-muted);' : ''; ?>">
                      <?php echo e($task['title']); ?>
                    </div>
                    <?php if (!empty($task['description'])): ?>
                      <div class="text-muted" style="font-size:0.82rem; margin-top:2px;">
                        <?php echo e(mb_strimwidth($task['description'], 0, 90, '...', 'UTF-8')); ?>
                      </div>
                    <?php endif; ?>
                  </div>
                </div>
              </td>

              <td>
                <div style="display:inline-flex; align-items:center; gap:6px; font-weight:600;">
                  <span class="area-dot" style="background: <?php echo e($task['area_color']); ?>;"></span>
                  <span><?php echo e($task['area_name']); ?></span>
                </div>
                <?php if (!empty($task['project_name'])): ?>
                  <div class="text-muted" style="font-size:0.8rem; margin-top:2px;">
                    Proje: <?php echo e($task['project_name']); ?>
                  </div>
                <?php endif; ?>
              </td>

              <td>
                <?php if (!empty($task['due_date'])): ?>
                  <span class="<?php echo $isOverdue ? 'badge badge-coral' : 'text-muted'; ?>">
                    <?php echo e(format_date_tr($task['due_date'])); ?>
                  </span>
                <?php else: ?>
                  <span class="text-muted">-</span>
                <?php endif; ?>
              </td>

              <td>
                <span class="badge <?php echo e($pInfo['badge']); ?>"><?php echo e($pInfo['label']); ?></span>
              </td>

              <td>
                <form method="post" action="tasks.php" style="margin:0;">
                  <?php echo csrf_field(); ?>
                  <input type="hidden" name="action" value="change_status">
                  <input type="hidden" name="task_id" value="<?php echo (int)$task['id']; ?>">
                  <select name="status" class="form-control" style="padding:5px 8px; font-size:0.82rem; min-width:128px;" onchange="this.form.submit()">
                    <?php foreach ($statusDict as $sKey => $sInfo): ?>
                      <option value="<?php echo e($sKey); ?>" <?php echo $task['status'] === $sKey ? 'selected' : ''; ?>>
                        <?php echo e($sInfo['label']); ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </form>
              </td>

              <td class="text-muted" style="font-size:0.82rem;">
                <?php echo e(format_date_tr($task['created_at'])); ?>
              </td>

              <td style="text-align:right; white-space:nowrap;">
                <div class="inline-actions">
                  <a href="tasks.php?edit=<?php echo (int)$task['id']; ?>" class="btn btn-secondary btn-sm">Düzenle</a>
                  <form method="post" action="tasks.php" class="js-confirm-delete" data-confirm="Bu görevi silmek istediğinize emin misiniz?">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="task_id" value="<?php echo (int)$task['id']; ?>">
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

<!-- Yeni Görev Oluşturma Modalı -->
<div id="createTaskModal" class="modal-backdrop <?php echo $openNewModal ? 'open' : ''; ?>" role="dialog" aria-modal="true" aria-labelledby="createTaskTitle">
  <div class="modal-box">
    <div class="modal-header">
      <h3 id="createTaskTitle">Yeni Görev Oluştur</h3>
      <button type="button" class="modal-close" data-modal-close aria-label="Kapat">&times;</button>
    </div>

    <form method="post" action="tasks.php">
      <?php echo csrf_field(); ?>
      <input type="hidden" name="action" value="create">

      <div class="form-grid">
        <div class="form-group full">
          <label for="new_title" class="form-label">Görev Başlığı *</label>
          <input type="text" id="new_title" name="title" class="form-control" placeholder="Örn: Haftalık proje raporunu tamamla" required>
        </div>

        <div class="form-group">
          <label for="new_area_id" class="form-label">Yaşam Alanı *</label>
          <select id="new_area_id" name="area_id" class="form-control" required>
            <?php foreach ($areas as $area): ?>
              <option value="<?php echo (int)$area['id']; ?>"><?php echo e($area['name']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label for="new_project_id" class="form-label">Bağlı Proje (İsteğe Bağlı)</label>
          <select id="new_project_id" name="project_id" class="form-control">
            <option value="">-- Proje Bağlantısı Yok --</option>
            <?php foreach ($projects as $proj): ?>
              <option value="<?php echo (int)$proj['id']; ?>"><?php echo e($proj['name']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label for="new_due_date" class="form-label">Son Tarih</label>
          <input type="date" id="new_due_date" name="due_date" class="form-control" value="<?php echo e($today); ?>">
        </div>

        <div class="form-group">
          <label for="new_priority" class="form-label">Öncelik Seviyesi</label>
          <select id="new_priority" name="priority" class="form-control">
            <?php foreach ($priorityDict as $pKey => $pInfo): ?>
              <option value="<?php echo e($pKey); ?>" <?php echo $pKey === 'orta' ? 'selected' : ''; ?>>
                <?php echo e($pInfo['label']); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group full">
          <label for="new_status" class="form-label">Görev Durumu</label>
          <select id="new_status" name="status" class="form-control">
            <?php foreach ($statusDict as $sKey => $sInfo): ?>
              <option value="<?php echo e($sKey); ?>"><?php echo e($sInfo['label']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group full">
          <label for="new_desc" class="form-label">Açıklama</label>
          <textarea id="new_desc" name="description" class="form-control" placeholder="Görevle ilgili notlar veya alt adımlar..."></textarea>
        </div>
      </div>

      <div style="display:flex; justify-content:flex-end; gap:10px; margin-top:12px;">
        <button type="button" class="btn btn-secondary" data-modal-close>Vazgeç</button>
        <button type="submit" class="btn btn-primary">Görevi Kaydet</button>
      </div>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
