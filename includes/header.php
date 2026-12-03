<?php
/**
 * Dosya: includes/header.php
 * Açıklama: MAVİKU'nun oturum açılmış tüm sayfaları için ortak üst ve yan navigasyon şablonu.
 * Sol üst köşede her sayfada MAVİKU logosu ve marka adını gösterir; masaüstünde sabit
 * yan menü, mobil ve tablette ise açılır çekmece menü ile tüm modüllere erişim sağlar.
 * Ayrıca flash bildirim mesajlarını ve CSRF meta etiketini çıktıya ekler.
 */

$pageTitle = isset($pageTitle) ? $pageTitle : 'Panel';
$activeNav = isset($activeNav) ? $activeNav : 'dashboard';
$user = current_user();
$flashes = get_flashes();

// Kullanıcı avatarı için baş harfleri hesapla
$nameParts = preg_split('/\s+/', trim($user['full_name']));
$initials = '';
if (!empty($nameParts[0])) {
    $initials .= mb_strtoupper(mb_substr($nameParts[0], 0, 1, 'UTF-8'), 'UTF-8');
}
if (!empty($nameParts[1])) {
    $initials .= mb_strtoupper(mb_substr($nameParts[1], 0, 1, 'UTF-8'), 'UTF-8');
}
if ($initials === '') {
    $initials = 'MK';
}

// Ortak navigasyon menüsü öğeleri
$navItems = [
    [
        'key'   => 'dashboard',
        'href'  => 'dashboard.php',
        'label' => 'Ana Panel',
        'icon'  => '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9" rx="2"/><rect x="14" y="3" width="7" height="5" rx="2"/><rect x="14" y="12" width="7" height="9" rx="2"/><rect x="3" y="16" width="7" height="5" rx="2"/></svg>',
    ],
    [
        'key'   => 'tasks',
        'href'  => 'tasks.php',
        'label' => 'Görevler',
        'icon'  => '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>',
    ],
    [
        'key'   => 'projects',
        'href'  => 'projects.php',
        'label' => 'Projeler',
        'icon'  => '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/></svg>',
    ],
    [
        'key'   => 'areas',
        'href'  => 'areas.php',
        'label' => 'Yaşam Alanları',
        'icon'  => '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/></svg>',
    ],
    [
        'key'   => 'contacts',
        'href'  => 'contacts.php',
        'label' => 'Kişiler',
        'icon'  => '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>',
    ],
    [
        'key'   => 'finance',
        'href'  => 'finance.php',
        'label' => 'Gelir - Gider',
        'icon'  => '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>',
    ],
];
?>
<!DOCTYPE html>
<html lang="tr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?php echo e(csrf_token()); ?>">
  <title><?php echo e($pageTitle . ' - ' . APP_NAME); ?></title>
  <link rel="icon" type="image/png" href="<?php echo e(asset_url('assets/images/maviku-logo.png')); ?>">
  <!-- Sayfa açılışında kayıtlı tema tercihini CSS yüklenmeden önce uygular -->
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
<div class="app-shell">
  <!-- Mobil arka plan karartması -->
  <div id="sidebarBackdrop" class="sidebar-backdrop"></div>

  <!-- Sol Yan Navigasyon (Sol üstte logo + MAVİKU adı) -->
  <aside id="mavikuSidebar" class="sidebar" aria-label="Ana Menü">
    <div class="sidebar-brand">
      <a href="dashboard.php" class="brand-link" aria-label="<?php echo e(APP_NAME); ?> Ana Panel">
        <img src="<?php echo e(asset_url('assets/images/maviku-logo.png')); ?>" alt="MAVİKU Logo" class="brand-logo-img">
      </a>
      <button type="button" id="closeSidebarBtn" class="sidebar-close-btn" aria-label="Menüyü Kapat">&times;</button>
    </div>

    <!-- Çalışma alanı bilgi kartı -->
    <div class="workspace-pill" title="<?php echo e($user['workspace_name']); ?>">
      <span class="workspace-pill-dot"></span>
      <div class="workspace-pill-info">
        <div class="workspace-pill-label">Çalışma Alanı</div>
        <div class="workspace-pill-name"><?php echo e($user['workspace_name']); ?></div>
      </div>
    </div>

    <!-- Modül navigasyon bağlantıları -->
    <nav class="sidebar-nav">
      <?php foreach ($navItems as $item): ?>
        <a href="<?php echo e($item['href']); ?>" class="nav-item <?php echo $activeNav === $item['key'] ? 'active' : ''; ?>">
          <?php echo $item['icon']; ?>
          <span><?php echo e($item['label']); ?></span>
        </a>
      <?php endforeach; ?>
    </nav>

    <!-- Kullanıcı kartı, tema değiştirici ve güvenli çıkış -->
    <div class="sidebar-footer">
      <div class="user-mini-card">
        <div class="user-avatar"><?php echo e($initials); ?></div>
        <div class="user-meta">
          <div class="user-name"><?php echo e($user['full_name']); ?></div>
          <div class="user-email"><?php echo e($user['email']); ?></div>
        </div>
      </div>

      <button type="button" class="btn btn-secondary btn-sm btn-block js-theme-toggle" style="margin-bottom:8px;">
        <span class="theme-toggle-icon" aria-hidden="true">&#127769;</span>
        <span class="theme-toggle-label">Koyu Tema</span>
      </button>

      <form action="logout.php" method="post">
        <?php echo csrf_field(); ?>
        <button type="submit" class="btn btn-secondary btn-sm btn-block">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
          Güvenli Çıkış
        </button>
      </form>
    </div>
  </aside>

  <!-- Sağ Ana İçerik Alanı -->
  <div class="main-area">
    <!-- Mobil ve Tablet için Sol Üst Logo + Menü Açma Çubuğu -->
    <header class="mobile-topbar">
      <a href="dashboard.php" class="brand-link" aria-label="<?php echo e(APP_NAME); ?> Ana Panel">
        <img src="<?php echo e(asset_url('assets/images/maviku-logo.png')); ?>" alt="MAVİKU Logo" class="brand-logo-img">
      </a>
      <div style="display:flex; align-items:center; gap:8px;">
        <button type="button" class="menu-toggle-btn js-theme-toggle" aria-label="Tema Değiştir" title="Açık / Koyu Tema">
          <span class="theme-toggle-icon" aria-hidden="true">&#127769;</span>
        </button>
        <button type="button" id="openSidebarBtn" class="menu-toggle-btn" aria-label="Menüyü Aç">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
          Menü
        </button>
      </div>
    </header>

    <main class="page-content">
      <!-- Diğer sayfalardan gelen bildirim (flash) mesajları -->
      <?php if (!empty($flashes)): ?>
        <div class="flash-stack">
          <?php foreach ($flashes as $flash): ?>
            <?php
              $alertClass = 'alert-info';
              if ($flash['type'] === 'success') { $alertClass = 'alert-success'; }
              elseif ($flash['type'] === 'error') { $alertClass = 'alert-error'; }
              elseif ($flash['type'] === 'warning') { $alertClass = 'alert-warning'; }
            ?>
            <div class="alert <?php echo e($alertClass); ?>" role="alert">
              <span><?php echo e($flash['message']); ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
