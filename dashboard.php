<?php
/**
 * Dosya: dashboard.php
 * Açıklama: MAVİKU Ana Panel (Dashboard) ekranı.
 * Kullanıcının oturum açtıktan sonra karşılaştığı merkezî ekrandır.
 * Bugünün görevleri, yaklaşan görevler, süresi geçmiş görevler, tamamlanan
 * görevler, aktif projeler, yaşam alanlarına göre görev dağılımı ve aylık
 * gelir-gider özetini tek bakışta sunar.
 */

require_once __DIR__ . '/includes/init.php';
require_auth($pdo);

$workspaceId = current_workspace_id();
$user = current_user();
$today = date('Y-m-d');
$nextWeek = date('Y-m-d', strtotime('+7 days'));
$monthStart = date('Y-m-01');
$monthEnd = date('Y-m-t');
$currentYm = date('Y-m');

// Hızlı notlar tablosunu hazırla ve hızlı not işlemlerini yönet
ensure_quick_notes_table($pdo);

if (is_post()) {
    require_valid_csrf('dashboard.php');
    $action = isset($_POST['action']) ? (string)$_POST['action'] : '';

    if ($action === 'quick_note_add') {
        $content = isset($_POST['content']) ? trim((string)$_POST['content']) : '';
        if ($content === '') {
            set_flash('error', 'Lütfen kaydetmek için kısa bir not yazın.');
            redirect('dashboard.php#quick-note-box');
        }
        if (mb_strlen($content, 'UTF-8') > 500) {
            $content = mb_substr($content, 0, 500, 'UTF-8');
        }
        $insNote = $pdo->prepare(
            'INSERT INTO quick_notes (workspace_id, content) VALUES (:wid, :content)'
        );
        $insNote->execute([
            ':wid'     => $workspaceId,
            ':content' => $content,
        ]);
        set_flash('success', 'Hızlı not anında kaydedildi.');
        redirect('dashboard.php#quick-note-box');
    } elseif ($action === 'quick_note_pin') {
        $noteId = isset($_POST['note_id']) ? (int)$_POST['note_id'] : 0;
        $pinStmt = $pdo->prepare(
            'UPDATE quick_notes SET is_pinned = 1 - is_pinned WHERE id = :id AND workspace_id = :wid'
        );
        $pinStmt->execute([':id' => $noteId, ':wid' => $workspaceId]);
        redirect('dashboard.php#quick-note-box');
    } elseif ($action === 'quick_note_to_task') {
        $noteId = isset($_POST['note_id']) ? (int)$_POST['note_id'] : 0;
        $noteStmt = $pdo->prepare(
            'SELECT id, content FROM quick_notes WHERE id = :id AND workspace_id = :wid LIMIT 1'
        );
        $noteStmt->execute([':id' => $noteId, ':wid' => $workspaceId]);
        $noteRow = $noteStmt->fetch();

        if ($noteRow) {
            $areaStmt = $pdo->prepare(
                'SELECT id FROM areas WHERE workspace_id = :wid ORDER BY is_default DESC, id ASC LIMIT 1'
            );
            $areaStmt->execute([':wid' => $workspaceId]);
            $defaultAreaId = (int)$areaStmt->fetchColumn();

            if ($defaultAreaId > 0) {
                $fullText = $noteRow['content'];
                $taskTitle = mb_strlen($fullText, 'UTF-8') > 180
                    ? mb_substr($fullText, 0, 177, 'UTF-8') . '...'
                    : $fullText;
                $taskDesc = mb_strlen($fullText, 'UTF-8') > 180 ? $fullText : null;

                $pdo->beginTransaction();
                try {
                    $taskIns = $pdo->prepare(
                        'INSERT INTO tasks (workspace_id, area_id, title, description, due_date, priority, status)
                         VALUES (:wid, :aid, :title, :description, :due_date, "orta", "yapilacak")'
                    );
                    $taskIns->execute([
                        ':wid'         => $workspaceId,
                        ':aid'         => $defaultAreaId,
                        ':title'       => $taskTitle,
                        ':description' => $taskDesc,
                        ':due_date'    => $today,
                    ]);

                    $delNote = $pdo->prepare('DELETE FROM quick_notes WHERE id = :id AND workspace_id = :wid');
                    $delNote->execute([':id' => $noteId, ':wid' => $workspaceId]);

                    $pdo->commit();
                    set_flash('success', 'Hızlı not bugünün görevlerine aktarıldı.');
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    set_flash('error', 'Not göreve dönüştürülürken bir hata oluştu.');
                }
            } else {
                set_flash('warning', 'Notu göreve aktarmak için önce en az bir yaşam alanı oluşturmalısınız.');
            }
        }
        redirect('dashboard.php#quick-note-box');
    } elseif ($action === 'quick_note_delete') {
        $noteId = isset($_POST['note_id']) ? (int)$_POST['note_id'] : 0;
        $delNote = $pdo->prepare('DELETE FROM quick_notes WHERE id = :id AND workspace_id = :wid');
        $delNote->execute([':id' => $noteId, ':wid' => $workspaceId]);
        if ($delNote->rowCount() > 0) {
            set_flash('success', 'Hızlı not silindi.');
        }
        redirect('dashboard.php#quick-note-box');
    }
}

// 0. Hızlı notları getir
$quickNotesStmt = $pdo->prepare(
    'SELECT * FROM quick_notes WHERE workspace_id = :wid ORDER BY is_pinned DESC, id DESC LIMIT 12'
);
$quickNotesStmt->execute([':wid' => $workspaceId]);
$quickNotes = $quickNotesStmt->fetchAll();

// 1. Genel görev sayıları
$taskStatsStmt = $pdo->prepare(
    'SELECT
        COUNT(*) AS total_count,
        COALESCE(SUM(CASE WHEN status = "tamamlandi" THEN 1 ELSE 0 END), 0) AS completed_count,
        COALESCE(SUM(CASE WHEN status <> "tamamlandi" AND due_date = :today_a THEN 1 ELSE 0 END), 0) AS today_pending_count,
        COALESCE(SUM(CASE WHEN status <> "tamamlandi" AND due_date IS NOT NULL AND due_date < :today_b THEN 1 ELSE 0 END), 0) AS overdue_count
     FROM tasks
     WHERE workspace_id = :wid'
);
$taskStatsStmt->execute([
    ':today_a' => $today,
    ':today_b' => $today,
    ':wid'     => $workspaceId,
]);
$taskStats = $taskStatsStmt->fetch();

// 2. Bugünün görevleri
$todayTasksStmt = $pdo->prepare(
    'SELECT t.*, a.name AS area_name, a.color AS area_color, p.name AS project_name
     FROM tasks t
     INNER JOIN areas a ON a.id = t.area_id
     LEFT JOIN projects p ON p.id = t.project_id
     WHERE t.workspace_id = :wid AND t.due_date = :today
     ORDER BY (t.status = "tamamlandi") ASC, FIELD(t.priority, "yuksek", "orta", "dusuk"), t.id DESC
     LIMIT 8'
);
$todayTasksStmt->execute([':wid' => $workspaceId, ':today' => $today]);
$todayTasks = $todayTasksStmt->fetchAll();

// 3. Süresi geçmiş görevler (tamamlanmamış ve son tarihi bugünden önce)
$overdueTasksStmt = $pdo->prepare(
    'SELECT t.*, a.name AS area_name, a.color AS area_color, p.name AS project_name
     FROM tasks t
     INNER JOIN areas a ON a.id = t.area_id
     LEFT JOIN projects p ON p.id = t.project_id
     WHERE t.workspace_id = :wid AND t.status <> "tamamlandi" AND t.due_date IS NOT NULL AND t.due_date < :today
     ORDER BY t.due_date ASC, FIELD(t.priority, "yuksek", "orta", "dusuk")
     LIMIT 6'
);
$overdueTasksStmt->execute([':wid' => $workspaceId, ':today' => $today]);
$overdueTasks = $overdueTasksStmt->fetchAll();

// 4. Yaklaşan görevler (önümüzdeki 7 gün)
$upcomingTasksStmt = $pdo->prepare(
    'SELECT t.*, a.name AS area_name, a.color AS area_color, p.name AS project_name
     FROM tasks t
     INNER JOIN areas a ON a.id = t.area_id
     LEFT JOIN projects p ON p.id = t.project_id
     WHERE t.workspace_id = :wid
       AND t.status <> "tamamlandi"
       AND t.due_date > :today
       AND t.due_date <= :next_week
     ORDER BY t.due_date ASC, FIELD(t.priority, "yuksek", "orta", "dusuk")
     LIMIT 6'
);
$upcomingTasksStmt->execute([
    ':wid'       => $workspaceId,
    ':today'     => $today,
    ':next_week' => $nextWeek,
]);
$upcomingTasks = $upcomingTasksStmt->fetchAll();

// 5. Son tamamlanan görevler
$completedTasksStmt = $pdo->prepare(
    'SELECT t.*, a.name AS area_name, a.color AS area_color
     FROM tasks t
     INNER JOIN areas a ON a.id = t.area_id
     WHERE t.workspace_id = :wid AND t.status = "tamamlandi"
     ORDER BY COALESCE(t.completed_at, t.updated_at) DESC
     LIMIT 5'
);
$completedTasksStmt->execute([':wid' => $workspaceId]);
$completedTasks = $completedTasksStmt->fetchAll();

// 6. Aktif projeler ve görev tamamlanma ilerlemeleri
$activeProjectsStmt = $pdo->prepare(
    'SELECT p.*, a.name AS area_name, a.color AS area_color,
            COUNT(t.id) AS total_tasks,
            COALESCE(SUM(CASE WHEN t.status = "tamamlandi" THEN 1 ELSE 0 END), 0) AS done_tasks
     FROM projects p
     INNER JOIN areas a ON a.id = p.area_id
     LEFT JOIN tasks t ON t.project_id = p.id AND t.workspace_id = p.workspace_id
     WHERE p.workspace_id = :wid AND p.status <> "tamamlandi"
     GROUP BY p.id, a.name, a.color
     ORDER BY FIELD(p.status, "devam_ediyor", "planlandi", "beklemede"), p.end_date IS NULL, p.end_date ASC
     LIMIT 5'
);
$activeProjectsStmt->execute([':wid' => $workspaceId]);
$activeProjects = $activeProjectsStmt->fetchAll();

// 7. Alanlara göre görev dağılımı
$areaDistStmt = $pdo->prepare(
    'SELECT a.id, a.name, a.color, a.icon,
            COUNT(t.id) AS task_count,
            COALESCE(SUM(CASE WHEN t.status <> "tamamlandi" THEN 1 ELSE 0 END), 0) AS open_count
     FROM areas a
     LEFT JOIN tasks t ON t.area_id = a.id AND t.workspace_id = a.workspace_id
     WHERE a.workspace_id = :wid
     GROUP BY a.id, a.name, a.color, a.icon
     ORDER BY task_count DESC, a.id ASC'
);
$areaDistStmt->execute([':wid' => $workspaceId]);
$areaDistribution = $areaDistStmt->fetchAll();

$totalDistTasks = 0;
foreach ($areaDistribution as $ad) {
    $totalDistTasks += (int)$ad['task_count'];
}

// 8. Aylık toplam gelir ve gider özeti
$finStmt = $pdo->prepare(
    'SELECT
        COALESCE(SUM(CASE WHEN transaction_type = "gelir" THEN amount ELSE 0 END), 0) AS total_income,
        COALESCE(SUM(CASE WHEN transaction_type = "gider" THEN amount ELSE 0 END), 0) AS total_expense
     FROM financial_transactions
     WHERE workspace_id = :wid
       AND transaction_date BETWEEN :mstart AND :mend'
);
$finStmt->execute([
    ':wid'    => $workspaceId,
    ':mstart' => $monthStart,
    ':mend'   => $monthEnd,
]);
$finSummary = $finStmt->fetch();
$monthlyIncome = (float)$finSummary['total_income'];
$monthlyExpense = (float)$finSummary['total_expense'];
$monthlyNet = $monthlyIncome - $monthlyExpense;
$finMax = max($monthlyIncome, $monthlyExpense, 1);

$statusDict = task_statuses();
$priorityDict = task_priorities();
$projectStatusDict = project_statuses();

$pageTitle = 'Ana Panel';
$activeNav = 'dashboard';
require_once __DIR__ . '/includes/header.php';
?>

<!-- Deniz Esintili Karşılama Banner'ı -->
<section class="sea-banner">
  <div class="sea-banner-text">
    <div class="sea-banner-badge">
      &#9728; <?php echo e(format_date_tr($today)); ?> &middot; Genel Durum Özeti
    </div>
    <h2>Merhaba, <?php echo e($user['full_name']); ?>!</h2>
    <p><?php echo e(sea_greeting()); ?></p>
  </div>
  <div class="sea-banner-actions">
    <a href="tasks.php?new=1" class="btn btn-white">+ Yeni Görev</a>
    <a href="projects.php?new=1" class="btn btn-ghost-light">+ Yeni Proje</a>
    <a href="finance.php?new=1" class="btn btn-ghost-light">+ Gelir/Gider Ekle</a>
  </div>
</section>

<!-- Hızlı Not Ekleme Alanı (Modal Açmadan Anında Kaydet) -->
<section id="quick-note-box" class="card quick-note-card">
  <div class="card-header" style="margin-bottom:12px;">
    <h3 class="card-title">
      <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
      Hızlı Not Ekle
    </h3>
    <span class="badge badge-teal">Modal yok &middot; Anında kaydet</span>
  </div>

  <form method="post" action="dashboard.php" class="quick-note-form">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="action" value="quick_note_add">
    <input
      type="text"
      name="content"
      class="form-control"
      maxlength="500"
      placeholder="Aklına geleni hemen yaz (örn: Yarın hocaya mail at, 250 TL kargo ödenecek)..."
      required
      aria-label="Hızlı not metni"
    >
    <button type="submit" class="btn btn-primary">Anında Kaydet</button>
  </form>

  <?php if (!empty($quickNotes)): ?>
    <div class="quick-note-list">
      <?php foreach ($quickNotes as $qn): ?>
        <?php $isPinned = (int)$qn['is_pinned'] === 1; ?>
        <div class="quick-note-item <?php echo $isPinned ? 'is-pinned' : ''; ?>">
          <div class="quick-note-body">
            <div class="quick-note-text"><?php echo e($qn['content']); ?></div>
            <div class="quick-note-meta">
              <?php if ($isPinned): ?>
                <span class="badge badge-amber">Sabitlendi</span>
              <?php endif; ?>
              <span><?php echo e(format_short_date_tr($qn['created_at'])); ?> &middot; <?php echo e(date('H:i', strtotime($qn['created_at']))); ?></span>
            </div>
          </div>

          <div class="quick-note-actions">
            <form method="post" action="dashboard.php" style="margin:0;">
              <?php echo csrf_field(); ?>
              <input type="hidden" name="action" value="quick_note_pin">
              <input type="hidden" name="note_id" value="<?php echo (int)$qn['id']; ?>">
              <button type="submit" class="btn btn-secondary btn-sm" title="<?php echo $isPinned ? 'Sabitlemeyi kaldır' : 'Üste sabitle'; ?>">
                <?php echo $isPinned ? 'Çöz' : 'Sabitle'; ?>
              </button>
            </form>

            <form method="post" action="dashboard.php" style="margin:0;">
              <?php echo csrf_field(); ?>
              <input type="hidden" name="action" value="quick_note_to_task">
              <input type="hidden" name="note_id" value="<?php echo (int)$qn['id']; ?>">
              <button type="submit" class="btn btn-secondary btn-sm" title="Bugünün görevlerine aktar">Görev Yap</button>
            </form>

            <form method="post" action="dashboard.php" class="js-confirm-delete" data-confirm="Bu hızlı notu silmek istediğinize emin misiniz?" style="margin:0;">
              <?php echo csrf_field(); ?>
              <input type="hidden" name="action" value="quick_note_delete">
              <input type="hidden" name="note_id" value="<?php echo (int)$qn['id']; ?>">
              <button type="submit" class="btn btn-danger btn-sm" aria-label="Notu Sil">&times;</button>
            </form>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<!-- Üst Özet Kartları (KPI) -->
<section class="kpi-grid">
  <div class="kpi-card">
    <div>
      <div class="kpi-label">Bugünün Bekleyen İşleri</div>
      <div class="kpi-value"><?php echo (int)$taskStats['today_pending_count']; ?></div>
      <div class="kpi-hint">Toplam <?php echo count($todayTasks); ?> günlük görev</div>
    </div>
    <div class="kpi-icon sky">
      <?php echo render_area_icon('sun', 22); ?>
    </div>
  </div>

  <div class="kpi-card">
    <div>
      <div class="kpi-label">Süresi Geçmiş Görevler</div>
      <div class="kpi-value <?php echo ((int)$taskStats['overdue_count'] > 0) ? 'text-coral' : ''; ?>">
        <?php echo (int)$taskStats['overdue_count']; ?>
      </div>
      <div class="kpi-hint">Öncelikli ilgi bekleyen işler</div>
    </div>
    <div class="kpi-icon coral">
      <?php echo render_area_icon('anchor', 22); ?>
    </div>
  </div>

  <div class="kpi-card">
    <div>
      <div class="kpi-label">Tamamlanan Görevler</div>
      <div class="kpi-value text-mint"><?php echo (int)$taskStats['completed_count']; ?></div>
      <div class="kpi-hint">Toplam <?php echo (int)$taskStats['total_count']; ?> görev içinden</div>
    </div>
    <div class="kpi-icon mint">
      <?php echo render_area_icon('star', 22); ?>
    </div>
  </div>

  <div class="kpi-card">
    <div>
      <div class="kpi-label">Bu Ay Net Bakiye</div>
      <div class="kpi-value" style="font-size:1.35rem; color: <?php echo $monthlyNet >= 0 ? '#1ea88f' : '#e76f51'; ?>;">
        <?php echo e(format_money_tr($monthlyNet)); ?>
      </div>
      <div class="kpi-hint"><?php echo e(format_month_year_tr($currentYm)); ?></div>
    </div>
    <div class="kpi-icon teal">
      <?php echo render_area_icon('compass', 22); ?>
    </div>
  </div>
</section>

<!-- Ana Panel Grid -->
<div class="dashboard-grid">
  <!-- Bugünün Görevleri -->
  <section class="card col-span-7">
    <div class="card-header">
      <h3 class="card-title">Bugünün Görevleri</h3>
      <a href="tasks.php?date_filter=today" class="btn btn-secondary btn-sm">Tümünü Gör</a>
    </div>

    <?php if (empty($todayTasks)): ?>
      <div class="empty-state">
        <div class="empty-state-icon"><?php echo render_area_icon('sun', 26); ?></div>
        <h4>Bugün için planlanmış görev yok</h4>
        <p>Bugüne bir görev ekleyerek gününü planlamaya başlayabilirsin.</p>
        <a href="tasks.php?new=1" class="btn btn-primary btn-sm">+ Bugün İçin Görev Ekle</a>
      </div>
    <?php else: ?>
      <div class="task-list">
        <?php foreach ($todayTasks as $task): ?>
          <?php
            $isDone = $task['status'] === 'tamamlandi';
            $pInfo = isset($priorityDict[$task['priority']]) ? $priorityDict[$task['priority']] : ['label' => $task['priority'], 'badge' => 'badge-soft'];
            $sInfo = isset($statusDict[$task['status']]) ? $statusDict[$task['status']] : ['label' => $task['status'], 'badge' => 'badge-soft'];
          ?>
          <div class="task-row <?php echo $isDone ? 'is-done' : ''; ?>">
            <div class="task-row-left">
              <button
                type="button"
                class="task-check-btn js-quick-toggle-task <?php echo $isDone ? 'checked' : ''; ?>"
                data-task-id="<?php echo (int)$task['id']; ?>"
                data-status="<?php echo e($task['status']); ?>"
                title="<?php echo $isDone ? 'Yapılacak olarak işaretle' : 'Tamamlandı olarak işaretle'; ?>"
              ><?php echo $isDone ? '&#10003;' : ''; ?></button>
              <div>
                <div class="task-title-text"><?php echo e($task['title']); ?></div>
                <div class="task-meta">
                  <span class="area-dot" style="background: <?php echo e($task['area_color']); ?>;"></span>
                  <span><?php echo e($task['area_name']); ?></span>
                  <?php if (!empty($task['project_name'])): ?>
                    <span>&middot; <?php echo e($task['project_name']); ?></span>
                  <?php endif; ?>
                  <span class="badge <?php echo e($pInfo['badge']); ?>"><?php echo e($pInfo['label']); ?></span>
                </div>
              </div>
            </div>
            <span class="badge <?php echo e($sInfo['badge']); ?>"><?php echo e($sInfo['label']); ?></span>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <!-- Aylık Gelir-Gider Özeti -->
  <section class="card col-span-5">
    <div class="card-header">
      <h3 class="card-title">Aylık Gelir &amp; Gider Özeti</h3>
      <a href="finance.php" class="btn btn-secondary btn-sm">Detaylar</a>
    </div>
    <p class="text-muted" style="margin:-8px 0 16px; font-size:0.86rem;">
      <?php echo e(format_month_year_tr($currentYm)); ?> dönemindeki finansal hareketlerin özeti
    </p>

    <div class="chart-row">
      <div class="chart-row-head">
        <span>Toplam Gelir</span>
        <span class="text-mint fw-bold"><?php echo e(format_money_tr($monthlyIncome)); ?></span>
      </div>
      <div class="progress-track">
        <div class="progress-fill" style="width: <?php echo $monthlyIncome > 0 ? round(($monthlyIncome / $finMax) * 100) : 0; ?>%; background: linear-gradient(90deg, #2ec4b6, #1ea88f);"></div>
      </div>
    </div>

    <div class="chart-row" style="margin-top:14px;">
      <div class="chart-row-head">
        <span>Toplam Gider</span>
        <span class="text-coral fw-bold"><?php echo e(format_money_tr($monthlyExpense)); ?></span>
      </div>
      <div class="progress-track">
        <div class="progress-fill" style="width: <?php echo $monthlyExpense > 0 ? round(($monthlyExpense / $finMax) * 100) : 0; ?>%; background: linear-gradient(90deg, #f4a261, #e76f51);"></div>
      </div>
    </div>

    <div class="finance-split-bars">
      <div class="finance-box">
        <div class="kpi-label" style="margin-bottom:2px;">Aradaki Fark (Net)</div>
        <div style="font-size:1.15rem; font-weight:800; color: <?php echo $monthlyNet >= 0 ? '#1ea88f' : '#e76f51'; ?>;">
          <?php echo e(format_money_tr($monthlyNet)); ?>
        </div>
      </div>
      <div class="finance-box">
        <div class="kpi-label" style="margin-bottom:2px;">Hızlı İşlem</div>
        <a href="finance.php?new=1" class="btn btn-primary btn-sm" style="margin-top:4px;">+ Kayıt Ekle</a>
      </div>
    </div>
  </section>

  <!-- Süresi Geçmiş Görevler -->
  <section class="card col-span-6">
    <div class="card-header">
      <h3 class="card-title">Süresi Geçmiş Görevler</h3>
      <a href="tasks.php?date_filter=overdue" class="btn btn-secondary btn-sm">Tümü</a>
    </div>

    <?php if (empty($overdueTasks)): ?>
      <div class="empty-state" style="padding:22px 12px;">
        <h4>Harika! Gecikmiş görevin yok</h4>
        <p style="margin-bottom:0;">Tüm sorumlulukların zamanında ilerliyor.</p>
      </div>
    <?php else: ?>
      <div class="task-list">
        <?php foreach ($overdueTasks as $task): ?>
          <?php $pInfo = isset($priorityDict[$task['priority']]) ? $priorityDict[$task['priority']] : ['label' => $task['priority'], 'badge' => 'badge-soft']; ?>
          <div class="task-row">
            <div class="task-row-left">
              <button
                type="button"
                class="task-check-btn js-quick-toggle-task"
                data-task-id="<?php echo (int)$task['id']; ?>"
                data-status="<?php echo e($task['status']); ?>"
                title="Tamamlandı olarak işaretle"
              ></button>
              <div>
                <div class="task-title-text"><?php echo e($task['title']); ?></div>
                <div class="task-meta">
                  <span class="area-dot" style="background: <?php echo e($task['area_color']); ?>;"></span>
                  <span><?php echo e($task['area_name']); ?></span>
                  <span class="badge badge-coral">Son: <?php echo e(format_short_date_tr($task['due_date'])); ?></span>
                  <span class="badge <?php echo e($pInfo['badge']); ?>"><?php echo e($pInfo['label']); ?></span>
                </div>
              </div>
            </div>
            <a href="tasks.php?edit=<?php echo (int)$task['id']; ?>" class="btn btn-secondary btn-sm">Düzenle</a>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <!-- Yaklaşan Görevler -->
  <section class="card col-span-6">
    <div class="card-header">
      <h3 class="card-title">Yaklaşan Görevler (7 Gün)</h3>
      <a href="tasks.php?date_filter=week" class="btn btn-secondary btn-sm">Tümü</a>
    </div>

    <?php if (empty($upcomingTasks)): ?>
      <div class="empty-state" style="padding:22px 12px;">
        <h4>Önümüzdeki 7 gün sakin görünüyor</h4>
        <p style="margin-bottom:0;">İleri tarihli görevlerini görevler sayfasından ekleyebilirsin.</p>
      </div>
    <?php else: ?>
      <div class="task-list">
        <?php foreach ($upcomingTasks as $task): ?>
          <?php $pInfo = isset($priorityDict[$task['priority']]) ? $priorityDict[$task['priority']] : ['label' => $task['priority'], 'badge' => 'badge-soft']; ?>
          <div class="task-row">
            <div class="task-row-left">
              <button
                type="button"
                class="task-check-btn js-quick-toggle-task"
                data-task-id="<?php echo (int)$task['id']; ?>"
                data-status="<?php echo e($task['status']); ?>"
                title="Tamamlandı olarak işaretle"
              ></button>
              <div>
                <div class="task-title-text"><?php echo e($task['title']); ?></div>
                <div class="task-meta">
                  <span class="area-dot" style="background: <?php echo e($task['area_color']); ?>;"></span>
                  <span><?php echo e($task['area_name']); ?></span>
                  <span class="badge badge-sky"><?php echo e(format_short_date_tr($task['due_date'])); ?></span>
                  <span class="badge <?php echo e($pInfo['badge']); ?>"><?php echo e($pInfo['label']); ?></span>
                </div>
              </div>
            </div>
            <a href="tasks.php?edit=<?php echo (int)$task['id']; ?>" class="btn btn-secondary btn-sm">Düzenle</a>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <!-- Aktif Projeler -->
  <section class="card col-span-6">
    <div class="card-header">
      <h3 class="card-title">Aktif Projeler</h3>
      <a href="projects.php" class="btn btn-secondary btn-sm">Projeler</a>
    </div>

    <?php if (empty($activeProjects)): ?>
      <div class="empty-state" style="padding:22px 12px;">
        <h4>Aktif proje bulunmuyor</h4>
        <p>Yeni bir proje başlatıp görevlerini projeye bağlayabilirsin.</p>
        <a href="projects.php?new=1" class="btn btn-primary btn-sm">+ Proje Oluştur</a>
      </div>
    <?php else: ?>
      <div class="task-list">
        <?php foreach ($activeProjects as $proj): ?>
          <?php
            $tCount = (int)$proj['total_tasks'];
            $dCount = (int)$proj['done_tasks'];
            $pct = $tCount > 0 ? round(($dCount / $tCount) * 100) : 0;
            $psInfo = isset($projectStatusDict[$proj['status']]) ? $projectStatusDict[$proj['status']] : ['label' => $proj['status'], 'badge' => 'badge-soft'];
          ?>
          <div style="padding:12px 14px; border:1px solid var(--sea-border); border-radius:14px; background:#fcfeff;">
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:6px;">
              <a href="projects.php?view=<?php echo (int)$proj['id']; ?>" class="fw-bold" style="color:var(--sea-ink);">
                <?php echo e($proj['name']); ?>
              </a>
              <span class="badge <?php echo e($psInfo['badge']); ?>"><?php echo e($psInfo['label']); ?></span>
            </div>
            <div class="task-meta" style="margin-top:0; margin-bottom:8px;">
              <span class="area-dot" style="background: <?php echo e($proj['area_color']); ?>;"></span>
              <span><?php echo e($proj['area_name']); ?></span>
              <span>&middot; <?php echo $dCount; ?> / <?php echo $tCount; ?> görev (%<?php echo $pct; ?>)</span>
              <?php if (!empty($proj['end_date'])): ?>
                <span>&middot; Bitiş: <?php echo e(format_short_date_tr($proj['end_date'])); ?></span>
              <?php endif; ?>
            </div>
            <div class="progress-track">
              <div class="progress-fill" style="width: <?php echo $pct; ?>%;"></div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <!-- Alanlara Göre Görev Dağılımı & Son Tamamlananlar -->
  <section class="card col-span-6">
    <div class="card-header">
      <h3 class="card-title">Alanlara Göre Görev Dağılımı</h3>
      <a href="areas.php" class="btn btn-secondary btn-sm">Alanlar</a>
    </div>

    <?php if (empty($areaDistribution)): ?>
      <p class="text-muted">Henüz yaşam alanı bulunmuyor.</p>
    <?php else: ?>
      <?php foreach ($areaDistribution as $area): ?>
        <?php
          $cnt = (int)$area['task_count'];
          $pct = $totalDistTasks > 0 ? round(($cnt / $totalDistTasks) * 100) : 0;
        ?>
        <div class="chart-row">
          <div class="chart-row-head">
            <span style="display:inline-flex; align-items:center; gap:8px;">
              <span class="area-dot" style="background: <?php echo e($area['color']); ?>;"></span>
              <?php echo e($area['name']); ?>
            </span>
            <span class="text-muted"><?php echo $cnt; ?> görev (<?php echo (int)$area['open_count']; ?> açık)</span>
          </div>
          <div class="progress-track">
            <div class="progress-fill" style="width: <?php echo $pct; ?>%; background: <?php echo e($area['color']); ?>;"></div>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>

    <?php if (!empty($completedTasks)): ?>
      <div style="margin-top:20px; padding-top:16px; border-top:1px solid var(--sea-border);">
        <div style="font-size:0.86rem; font-weight:700; color:var(--sea-ink-muted); margin-bottom:10px;">
          Son Tamamlanan Görevler
        </div>
        <div class="task-list" style="gap:6px;">
          <?php foreach ($completedTasks as $ct): ?>
            <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; font-size:0.86rem; padding:6px 10px; border-radius:10px; background:var(--sea-surface-tint);">
              <span style="display:flex; align-items:center; gap:8px; min-width:0;">
                <span class="text-mint fw-bold">&#10003;</span>
                <span style="white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?php echo e($ct['title']); ?></span>
              </span>
              <span class="badge badge-soft"><?php echo e($ct['area_name']); ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
  </section>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
