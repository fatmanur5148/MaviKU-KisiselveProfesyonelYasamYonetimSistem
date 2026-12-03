<?php
/**
 * Dosya: register.php
 * Açıklama: MAVİKU yeni kullanıcı kayıt ekranı.
 * Girilen ad soyad, e-posta ve parolayı sunucu tarafında doğrular; parolayı
 * password_hash() ile güvenli biçimde şifreler. Kayıt sırasında kullanıcıya ait
 * tek çalışma alanını ve 4 hazır yaşam alanını (Eğitim, İş Hayatı, Projeler,
 * Özel Yaşam) otomatik oluşturarak oturumu başlatır.
 */

require_once __DIR__ . '/includes/init.php';

// Zaten giriş yapmış kullanıcıyı Ana Panel'e yönlendir
redirect_if_authenticated();

$errors = [];
$fullName = '';
$email = '';

// Kayıt formu gönderildiyse verileri doğrula ve yeni hesap oluştur
if (is_post()) {
    // CSRF güvenlik belirteci kontrolü
    if (!verify_csrf()) {
        $errors[] = 'Güvenlik doğrulaması başarısız oldu. Lütfen sayfayı yenileyip tekrar deneyin.';
    } else {
        $fullName = isset($_POST['full_name']) ? trim((string)$_POST['full_name']) : '';
        $email = isset($_POST['email']) ? trim((string)$_POST['email']) : '';
        $password = isset($_POST['password']) ? (string)$_POST['password'] : '';
        $passwordConfirm = isset($_POST['password_confirm']) ? (string)$_POST['password_confirm'] : '';

        // Ad soyad, e-posta ve parola doğrulamaları
        if ($fullName === '' || mb_strlen($fullName, 'UTF-8') < 2) {
            $errors[] = 'Ad soyad alanı en az 2 karakter olmalıdır.';
        } elseif (mb_strlen($fullName, 'UTF-8') > 120) {
            $errors[] = 'Ad soyad alanı en fazla 120 karakter olabilir.';
        }

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Lütfen geçerli bir e-posta adresi girin.';
        } elseif (mb_strlen($email, 'UTF-8') > 190) {
            $errors[] = 'E-posta adresi çok uzun.';
        }

        if (mb_strlen($password, 'UTF-8') < 6) {
            $errors[] = 'Parolanız güvenliğiniz için en az 6 karakter olmalıdır.';
        }

        if ($password !== $passwordConfirm) {
            $errors[] = 'Girdiğiniz parolalar birbiriyle eşleşmiyor.';
        }

        // Doğrulama başarılıysa e-posta benzersizliğini kontrol et ve kaydı başlat
        if (empty($errors)) {
            $normalizedEmail = mb_strtolower($email, 'UTF-8');
            $checkStmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
            $checkStmt->execute([':email' => $normalizedEmail]);

            if ($checkStmt->fetch()) {
                $errors[] = 'Bu e-posta adresi ile zaten kayıtlı bir hesap bulunuyor.';
            } else {
                try {
                    // Kullanıcı + çalışma alanı + 4 hazır yaşam alanını transaction ile oluştur
                    $result = register_user_with_workspace($pdo, $fullName, $normalizedEmail, $password);
                    login_user_session($result['user'], $result['workspace']);
                    set_flash('success', 'MAVİKU dünyasına hoş geldin! Çalışma alanın ve varsayılan yaşam alanların hazırlandı.');
                    redirect('dashboard.php');
                } catch (Exception $e) {
                    error_log('MAVİKU Kayıt Hatası: ' . $e->getMessage());
                    $errors[] = 'Kayıt işlemi sırasında beklenmeyen bir hata oluştu. Lütfen tekrar deneyin.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Kayıt Ol - <?php echo e(APP_NAME); ?></title>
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
      <a href="login.php" class="btn btn-secondary btn-sm">Zaten Hesabım Var</a>
    </div>
  </header>

  <main class="auth-wrapper">
    <div class="auth-card">
      <div class="auth-header">
        <h1>MAVİKU Hesabı Oluştur</h1>
        <p>Kayıt olduğunda sana özel çalışma alanın ve 4 yaşam alanın otomatik hazırlanır.</p>
      </div>

      <?php if (!empty($errors)): ?>
        <div class="flash-stack">
          <?php foreach ($errors as $error): ?>
            <div class="alert alert-error"><?php echo e($error); ?></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form id="registerForm" method="post" action="register.php" novalidate>
        <?php echo csrf_field(); ?>

        <div class="form-group">
          <label for="full_name" class="form-label">Ad Soyad</label>
          <input
            type="text"
            id="full_name"
            name="full_name"
            class="form-control"
            value="<?php echo e($fullName); ?>"
            placeholder="Örn: Zeynep Kaya"
            required
            autofocus
          >
        </div>

        <div class="form-group">
          <label for="email" class="form-label">E-posta Adresi</label>
          <input
            type="email"
            id="email"
            name="email"
            class="form-control"
            value="<?php echo e($email); ?>"
            placeholder="zeynep@ornek.com"
            required
          >
        </div>

        <div class="form-group">
          <label for="password" class="form-label">Parola (En az 6 karakter)</label>
          <input
            type="password"
            id="password"
            name="password"
            class="form-control"
            placeholder="••••••••"
            minlength="6"
            required
          >
        </div>

        <div class="form-group">
          <label for="password_confirm" class="form-label">Parola Tekrar</label>
          <input
            type="password"
            id="password_confirm"
            name="password_confirm"
            class="form-control"
            placeholder="••••••••"
            minlength="6"
            required
          >
        </div>

        <button type="submit" class="btn btn-primary btn-block" style="margin-top:8px;">
          Hesabı Oluştur ve Başla
        </button>
      </form>

      <p class="text-muted" style="text-align:center; margin:18px 0 0; font-size:0.88rem;">
        Zaten üye misin? <a href="login.php" class="fw-bold">Giriş Yap</a>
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
