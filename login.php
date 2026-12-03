<?php
/**
 * Dosya: login.php
 * Açıklama: MAVİKU kullanıcı giriş ekranı.
 * E-posta ve parola doğrulamasını sunucu tarafında PDO prepared statement ve
 * password_verify() kullanarak gerçekleştirir. Başarılı girişte session ID'yi
 * yeniler ve kullanıcıyı Ana Panel'e yönlendirir.
 */

require_once __DIR__ . '/includes/init.php';

// Oturum zaten açıksa kullanıcıyı doğrudan Ana Panel'e yönlendir
redirect_if_authenticated();

$errors = [];
$email = '';

// Giriş formu gönderildiyse kimlik bilgilerini sunucu tarafında doğrula
if (is_post()) {
    // CSRF güvenlik belirtecini kontrol et
    if (!verify_csrf()) {
        $errors[] = 'Güvenlik doğrulaması başarısız oldu. Lütfen sayfayı yenileyip tekrar deneyin.';
    } else {
        $email = isset($_POST['email']) ? trim((string)$_POST['email']) : '';
        $password = isset($_POST['password']) ? (string)$_POST['password'] : '';

        // Temel alan doğrulamaları
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Lütfen geçerli bir e-posta adresi girin.';
        }
        if ($password === '') {
            $errors[] = 'Lütfen parolanızı girin.';
        }

        // Doğrulama hatası yoksa kullanıcıyı ve çalışma alanını veritabanından çek
        if (empty($errors)) {
            $stmt = $pdo->prepare(
                'SELECT u.id, u.full_name, u.email, u.password_hash,
                        w.id AS workspace_id, w.name AS workspace_name
                 FROM users u
                 INNER JOIN workspaces w ON w.user_id = u.id
                 WHERE u.email = :email
                 LIMIT 1'
            );
            $stmt->execute([':email' => mb_strtolower($email, 'UTF-8')]);
            $row = $stmt->fetch();

            // Parola özetini (hash) doğrula; başarılıysa yeni session ID ile oturum başlat
            if ($row && password_verify($password, $row['password_hash'])) {
                login_user_session(
                    [
                        'id'        => $row['id'],
                        'full_name' => $row['full_name'],
                        'email'     => $row['email'],
                    ],
                    [
                        'id'   => $row['workspace_id'],
                        'name' => $row['workspace_name'],
                    ]
                );
                set_flash('success', 'Tekrar hoş geldin, ' . $row['full_name'] . '!');
                redirect('dashboard.php');
            } else {
                $errors[] = 'E-posta adresi veya parola hatalı.';
            }
        }
    }
}

// Önceki sayfadan gelen bildirimleri al ve güvenli çıkış parametresini işle
$flashes = get_flashes();
if (isset($_GET['logged_out']) && $_GET['logged_out'] === '1') {
    $flashes[] = [
        'type'    => 'info',
        'message' => 'Oturumunuz güvenli bir şekilde sonlandırıldı.',
    ];
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Giriş Yap - <?php echo e(APP_NAME); ?></title>
  <link rel="icon" type="image/png" href="<?php echo e(asset_url('assets/images/maviku-logo.png')); ?>">
  <!-- Sayfa açılışında koyu/açık tema tercihini erken uygular (beyaz parlamayı önler) -->
  <script>
    (function () {
      try {
        var saved = localStorage.getItem('maviku_theme');
        var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
        if (saved === 'dark' || (!saved && prefersDark)) {
          document.documentElement.setAttribute('data-theme', 'dark');
        }
      } catch (e) {}
    })();
  </script>
  <link rel="stylesheet" href="<?php echo e(asset_url('assets/css/style.css')); ?>">
</head>
<body>
<div class="public-shell">
  <!-- Sol üstte MAVİKU logo ve adı -->
  <header class="public-topbar">
    <a href="login.php" class="brand-link" aria-label="<?php echo e(APP_NAME); ?>">
      <img src="<?php echo e(asset_url('assets/images/maviku-logo.png')); ?>" alt="MAVİKU Logo" class="brand-logo-img">
    </a>
    <div class="public-nav-actions">
      <button type="button" class="btn btn-secondary btn-sm js-theme-toggle" aria-label="Tema Değiştir">
        <span class="theme-toggle-icon" aria-hidden="true">&#127769;</span>
        <span class="theme-toggle-label">Koyu Tema</span>
      </button>
      <a href="register.php" class="btn btn-secondary btn-sm">Yeni Hesap Oluştur</a>
    </div>
  </header>

  <main class="auth-wrapper">
    <div class="auth-card">
      <div class="auth-header">
        <h1>Tekrar Hoş Geldin</h1>
        <p>Kişisel çalışma alanına ulaşmak için giriş yap.</p>
      </div>

      <?php if (!empty($flashes)): ?>
        <div class="flash-stack">
          <?php foreach ($flashes as $flash): ?>
            <?php
              $alertClass = 'alert-info';
              if ($flash['type'] === 'success') { $alertClass = 'alert-success'; }
              elseif ($flash['type'] === 'error') { $alertClass = 'alert-error'; }
              elseif ($flash['type'] === 'warning') { $alertClass = 'alert-warning'; }
            ?>
            <div class="alert <?php echo e($alertClass); ?>"><?php echo e($flash['message']); ?></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if (!empty($errors)): ?>
        <div class="flash-stack">
          <?php foreach ($errors as $error): ?>
            <div class="alert alert-error"><?php echo e($error); ?></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form method="post" action="login.php" novalidate>
        <?php echo csrf_field(); ?>

        <div class="form-group">
          <label for="email" class="form-label">E-posta Adresi</label>
          <input
            type="email"
            id="email"
            name="email"
            class="form-control"
            value="<?php echo e($email); ?>"
            placeholder="ornek@alanadi.com"
            required
            autofocus
          >
        </div>

        <div class="form-group">
          <label for="password" class="form-label">Parola</label>
          <input
            type="password"
            id="password"
            name="password"
            class="form-control"
            placeholder="••••••••"
            required
          >
        </div>

        <button type="submit" class="btn btn-primary btn-block" style="margin-top:8px;">
          Giriş Yap
        </button>
      </form>

      <p class="text-muted" style="text-align:center; margin:18px 0 0; font-size:0.88rem;">
        Henüz hesabın yok mu? <a href="register.php" class="fw-bold">Hemen Kayıt Ol</a>
      </p>
    </div>
  </main>

  <footer class="app-footer">
    <strong><?php echo e(APP_NAME); ?></strong> &middot; <?php echo e(APP_TAGLINE); ?>
  </footer>
</div>
<script src="<?php echo e(asset_url('assets/js/app.js')); ?>"></script>
</body>
</html>
