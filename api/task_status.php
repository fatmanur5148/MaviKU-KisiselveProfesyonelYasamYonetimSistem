<?php
/**
 * Dosya: api/task_status.php
 * Açıklama: Görev durumunu AJAX üzerinden hızlı güncellemek için JSON API uç noktası.
 * Yalnızca oturum açmış kullanıcıların, geçerli CSRF token ile kendi çalışma
 * alanlarına ait görevlerin durumunu ('yapilacak', 'devam_ediyor', 'tamamlandi')
 * değiştirmesine izin verir.
 */

require_once __DIR__ . '/../includes/init.php';

header('Content-Type: application/json; charset=UTF-8');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Oturum açmanız gerekiyor.']);
    exit;
}

if (!is_post()) {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Geçersiz istek yöntemi.']);
    exit;
}

if (!verify_csrf()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'CSRF güvenlik doğrulaması başarısız oldu.']);
    exit;
}

$workspaceId = current_workspace_id();
$taskId = isset($_POST['task_id']) ? (int)$_POST['task_id'] : 0;
$newStatus = isset($_POST['status']) ? trim((string)$_POST['status']) : '';
$allowedStatuses = array_keys(task_statuses());

if ($taskId <= 0 || !in_array($newStatus, $allowedStatuses, true)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Geçersiz görev veya durum bilgisi.']);
    exit;
}

$completedAt = $newStatus === 'tamamlandi' ? date('Y-m-d H:i:s') : null;

$stmt = $pdo->prepare(
    'UPDATE tasks
     SET status = :status, completed_at = :completed_at
     WHERE id = :id AND workspace_id = :wid'
);
$stmt->execute([
    ':status'       => $newStatus,
    ':completed_at' => $completedAt,
    ':id'           => $taskId,
    ':wid'          => $workspaceId,
]);

if ($stmt->rowCount() === 0) {
    // Görevin gerçekten bu çalışma alanına ait olup olmadığını kontrol et
    $check = $pdo->prepare('SELECT id FROM tasks WHERE id = :id AND workspace_id = :wid LIMIT 1');
    $check->execute([':id' => $taskId, ':wid' => $workspaceId]);
    if (!$check->fetch()) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Görev bulunamadı veya erişim yetkiniz yok.']);
        exit;
    }
}

echo json_encode(['success' => true, 'status' => $newStatus]);
