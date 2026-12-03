<?php
/**
 * Dosya: includes/auth.php
 * Açıklama: MAVİKU kimlik doğrulama ve yetkilendirme yardımcı fonksiyonları.
 * Kullanıcı oturum durumunu kontrol eder, korumalı sayfalara yetkisiz erişimi
 * engeller, giriş sırasında oturum kimliğini yeniler (session fixation koruması)
 * ve yeni kayıt olan kullanıcı için varsayılan çalışma alanı ile 4 temel yaşam
 * alanını (Eğitim, İş Hayatı, Projeler, Özel Yaşam) otomatik oluşturur.
 */

/**
 * Kullanıcının oturum açmış olup olmadığını döndürür.
 *
 * @return bool
 */
function is_logged_in()
{
    return !empty($_SESSION['user_id']) && !empty($_SESSION['workspace_id']);
}

/**
 * Aktif oturumdaki kullanıcı ID değerini döndürür.
 *
 * @return int
 */
function current_user_id()
{
    return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
}

/**
 * Aktif oturumdaki çalışma alanı ID değerini döndürür.
 *
 * @return int
 */
function current_workspace_id()
{
    return isset($_SESSION['workspace_id']) ? (int)$_SESSION['workspace_id'] : 0;
}

/**
 * Aktif kullanıcının önbellekteki özet bilgilerini döndürür.
 *
 * @return array
 */
function current_user()
{
    return [
        'id'             => current_user_id(),
        'full_name'      => isset($_SESSION['user_name']) ? $_SESSION['user_name'] : 'Kullanıcı',
        'email'          => isset($_SESSION['user_email']) ? $_SESSION['user_email'] : '',
        'workspace_id'   => current_workspace_id(),
        'workspace_name' => isset($_SESSION['workspace_name']) ? $_SESSION['workspace_name'] : 'Çalışma Alanım',
    ];
}

/**
 * Korumalı sayfalarda oturum kontrolü yapar; giriş yapılmamışsa login.php'ye yönlendirir.
 * Ayrıca veritabanında kullanıcı ve çalışma alanı kaydının geçerliliğini doğrular.
 *
 * @param PDO $pdo
 * @return void
 */
function require_auth($pdo)
{
    if (!is_logged_in()) {
        set_flash('warning', 'Bu sayfayı görüntülemek için lütfen giriş yapın.');
        redirect('login.php');
    }

    // Oturumdaki kullanıcı ve çalışma alanının hâlâ geçerli olduğunu sunucu tarafında doğrula
    $stmt = $pdo->prepare(
        'SELECT u.id, u.full_name, u.email, w.id AS workspace_id, w.name AS workspace_name
         FROM users u
         INNER JOIN workspaces w ON w.user_id = u.id
         WHERE u.id = :uid AND w.id = :wid
         LIMIT 1'
    );
    $stmt->execute([
        ':uid' => current_user_id(),
        ':wid' => current_workspace_id(),
    ]);
    $row = $stmt->fetch();

    if (!$row) {
        logout_user();
        set_flash('error', 'Oturum bilgileriniz doğrulanamadı. Lütfen tekrar giriş yapın.');
        redirect('login.php');
    }

    $_SESSION['user_name'] = $row['full_name'];
    $_SESSION['user_email'] = $row['email'];
    $_SESSION['workspace_name'] = $row['workspace_name'];
}

/**
 * Giriş yapmış kullanıcıyı kimlik doğrulama sayfalarından ana panele yönlendirir.
 *
 * @return void
 */
function redirect_if_authenticated()
{
    if (is_logged_in()) {
        redirect('dashboard.php');
    }
}

/**
 * Başarılı giriş veya kayıt sonrası kullanıcı oturumunu güvenli biçimde başlatır.
 * Oturum sabitleme (Session Fixation) saldırılarını önlemek için session ID yenilenir.
 *
 * @param array $user
 * @param array $workspace
 * @return void
 */
function login_user_session($user, $workspace)
{
    session_regenerate_id(true);

    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['user_name'] = $user['full_name'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['workspace_id'] = (int)$workspace['id'];
    $_SESSION['workspace_name'] = $workspace['name'];

    // Giriş sonrası yeni CSRF token üret
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Kullanıcı oturumunu tamamen ve güvenli şekilde sonlandırır.
 *
 * @return void
 */
function logout_user()
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

/**
 * Yeni kullanıcı kaydı sırasında kullanıcıyı, çalışma alanını ve
 * 4 hazır yaşam alanını tek bir veritabanı işlemi (transaction) içinde oluşturur.
 *
 * @param PDO $pdo
 * @param string $fullName
 * @param string $email
 * @param string $password
 * @return array ['user' => array, 'workspace' => array]
 * @throws Exception
 */
function register_user_with_workspace($pdo, $fullName, $email, $password)
{
    $pdo->beginTransaction();

    try {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        $userStmt = $pdo->prepare(
            'INSERT INTO users (full_name, email, password_hash) VALUES (:full_name, :email, :password_hash)'
        );
        $userStmt->execute([
            ':full_name'     => $fullName,
            ':email'         => $email,
            ':password_hash' => $passwordHash,
        ]);
        $userId = (int)$pdo->lastInsertId();

        // Kullanıcı adına özel çalışma alanı oluştur (v1: kullanıcı başına 1 alan)
        $workspaceName = $fullName . ' - Yaşam Alanı';
        if (mb_strlen($workspaceName, 'UTF-8') > 115) {
            $workspaceName = 'Kişisel Çalışma Alanım';
        }

        $wsStmt = $pdo->prepare(
            'INSERT INTO workspaces (user_id, name) VALUES (:user_id, :name)'
        );
        $wsStmt->execute([
            ':user_id' => $userId,
            ':name'    => $workspaceName,
        ]);
        $workspaceId = (int)$pdo->lastInsertId();

        // İlk kurulumda hazır sunulan 4 temel yaşam alanı
        $defaultAreas = [
            [
                'name'        => 'Eğitim',
                'description' => 'Dersler, sınavlar, ödevler ve kişisel gelişim çalışmaları.',
                'color'       => '#3B9AE1',
                'icon'        => 'book',
            ],
            [
                'name'        => 'İş Hayatı',
                'description' => 'Mesleki görevler, toplantılar ve iş sorumlulukları.',
                'color'       => '#2EC4B6',
                'icon'        => 'briefcase',
            ],
            [
                'name'        => 'Projeler',
                'description' => 'Kişisel, akademik veya profesyonel proje süreçleri.',
                'color'       => '#5E60CE',
                'icon'        => 'layers',
            ],
            [
                'name'        => 'Özel Yaşam',
                'description' => 'Günlük işler, sağlık, sosyal yaşam ve kişisel hedefler.',
                'color'       => '#48BFE3',
                'icon'        => 'heart',
            ],
        ];

        $areaStmt = $pdo->prepare(
            'INSERT INTO areas (workspace_id, name, description, color, icon, is_default)
             VALUES (:workspace_id, :name, :description, :color, :icon, 1)'
        );

        foreach ($defaultAreas as $area) {
            $areaStmt->execute([
                ':workspace_id' => $workspaceId,
                ':name'         => $area['name'],
                ':description'  => $area['description'],
                ':color'        => $area['color'],
                ':icon'         => $area['icon'],
            ]);
        }

        $pdo->commit();

        return [
            'user' => [
                'id'        => $userId,
                'full_name' => $fullName,
                'email'     => $email,
            ],
            'workspace' => [
                'id'   => $workspaceId,
                'name' => $workspaceName,
            ],
        ];
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
