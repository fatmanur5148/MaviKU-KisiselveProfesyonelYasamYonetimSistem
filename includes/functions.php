<?php
/**
 * Dosya: includes/functions.php
 * Açıklama: MAVİKU uygulaması genelinde kullanılan yardımcı fonksiyonlar.
 * XSS çıktı kaçışı, CSRF token üretimi ve doğrulaması, flash mesaj yönetimi,
 * tarih/para birimi biçimlendirme, doğrulama yardımcıları ve ortak etiket
 * sözlükleri (görev durumu, öncelik, proje durumu, kişi türü, alan ikonları)
 * tek bir merkezden yönetilir.
 */

/**
 * Kullanıcıdan gelen veya veritabanından okunan veriyi HTML çıktısı için güvenli hale getirir (XSS koruması).
 *
 * @param mixed $value
 * @return string
 */
function e($value)
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/**
 * Statik varlık (CSS, JS, logo) yoluna dosya değişiklik zamanını ekler (tarayıcı önbelleği sorununu önler).
 *
 * @param string $relativePath
 * @return string
 */
function asset_url($relativePath)
{
    $cleanPath = ltrim((string)$relativePath, '/');
    $fullPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cleanPath);
    if (is_file($fullPath)) {
        return $cleanPath . '?v=' . filemtime($fullPath);
    }
    return $cleanPath;
}

/**
 * İstek yönteminin POST olup olmadığını kontrol eder.
 *
 * @return bool
 */
function is_post()
{
    return isset($_SERVER['REQUEST_METHOD']) && strtoupper($_SERVER['REQUEST_METHOD']) === 'POST';
}

/**
 * Güvenli yönlendirme yapar ve script yürütmesini sonlandırır.
 *
 * @param string $url
 * @return void
 */
function redirect($url)
{
    header('Location: ' . $url);
    exit;
}

/**
 * Oturum için CSRF token üretir veya mevcut olanı döndürür.
 *
 * @return string
 */
function csrf_token()
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * HTML formları içine eklenecek gizli CSRF input alanını döndürür.
 *
 * @return string
 */
function csrf_field()
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Gönderilen CSRF token değerini zamanlamaya dayanıklı biçimde doğrular.
 *
 * @param string|null $token
 * @return bool
 */
function verify_csrf($token = null)
{
    $submitted = $token !== null ? $token : (isset($_POST['csrf_token']) ? $_POST['csrf_token'] : '');
    if (empty($_SESSION['csrf_token']) || !is_string($submitted) || $submitted === '') {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $submitted);
}

/**
 * Başarısız CSRF doğrulamalarında güvenli hata mesajı ile geri yönlendirme yapar.
 *
 * @param string $redirectUrl
 * @return void
 */
function require_valid_csrf($redirectUrl = 'dashboard.php')
{
    if (!verify_csrf()) {
        set_flash('error', 'Güvenlik doğrulaması (CSRF) başarısız oldu. Lütfen sayfayı yenileyip tekrar deneyin.');
        redirect($redirectUrl);
    }
}

/**
 * Sonraki sayfada gösterilmek üzere geçici bildirim (flash) mesajı kaydeder.
 *
 * @param string $type 'success' | 'error' | 'warning' | 'info'
 * @param string $message
 * @return void
 */
function set_flash($type, $message)
{
    if (!isset($_SESSION['flash_messages']) || !is_array($_SESSION['flash_messages'])) {
        $_SESSION['flash_messages'] = [];
    }
    $_SESSION['flash_messages'][] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/**
 * Bekleyen flash mesajlarını alır ve oturumdan temizler.
 *
 * @return array
 */
function get_flashes()
{
    if (empty($_SESSION['flash_messages']) || !is_array($_SESSION['flash_messages'])) {
        return [];
    }
    $messages = $_SESSION['flash_messages'];
    unset($_SESSION['flash_messages']);
    return $messages;
}

/**
 * YYYY-AA-GG biçiminde geçerli bir tarih olup olmadığını kontrol eder.
 *
 * @param string $date
 * @return bool
 */
function is_valid_date($date)
{
    if (!is_string($date) || $date === '') {
        return false;
    }
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    return $dt !== false && $dt->format('Y-m-d') === $date;
}

/**
 * YYYY-AA-GG tarihini okunabilir Türkçe formata (GG.AA.YYYY) çevirir.
 *
 * @param string|null $date
 * @param string $fallback
 * @return string
 */
function format_date_tr($date, $fallback = 'Belirtilmedi')
{
    if (empty($date)) {
        return $fallback;
    }
    $timestamp = strtotime($date);
    if ($timestamp === false) {
        return $fallback;
    }
    return date('d.m.Y', $timestamp);
}

/**
 * Tarihi kısa Türkçe ay adıyla gösterir (ör. 14 Ara).
 *
 * @param string|null $date
 * @return string
 */
function format_short_date_tr($date)
{
    if (empty($date)) {
        return '-';
    }
    $months = [
        1 => 'Oca', 2 => 'Şub', 3 => 'Mar', 4 => 'Nis',
        5 => 'May', 6 => 'Haz', 7 => 'Tem', 8 => 'Ağu',
        9 => 'Eyl', 10 => 'Eki', 11 => 'Kas', 12 => 'Ara',
    ];
    $ts = strtotime($date);
    if ($ts === false) {
        return '-';
    }
    $day = date('d', $ts);
    $month = (int)date('n', $ts);
    return $day . ' ' . (isset($months[$month]) ? $months[$month] : '');
}

/**
 * Türkçe tam ay ve yıl başlığı döndürür (ör. Aralık 2026).
 *
 * @param string $ym 'YYYY-MM' biçiminde
 * @return string
 */
function format_month_year_tr($ym)
{
    $months = [
        1 => 'Ocak', 2 => 'Şubat', 3 => 'Mart', 4 => 'Nisan',
        5 => 'Mayıs', 6 => 'Haziran', 7 => 'Temmuz', 8 => 'Ağustos',
        9 => 'Eylül', 10 => 'Ekim', 11 => 'Kasım', 12 => 'Aralık',
    ];
    $parts = explode('-', $ym);
    if (count($parts) !== 2) {
        return $ym;
    }
    $year = (int)$parts[0];
    $month = (int)$parts[1];
    return (isset($months[$month]) ? $months[$month] : $parts[1]) . ' ' . $year;
}

/**
 * Tutarı Türk Lirası biçiminde formatlar.
 *
 * @param float|string $amount
 * @return string
 */
function format_money_tr($amount)
{
    return number_format((float)$amount, 2, ',', '.') . ' ₺';
}

/**
 * Saat dilimine göre deniz/okyanus esintili sıcak bir selamlama metni döndürür.
 *
 * @return string
 */
function sea_greeting()
{
    $hour = (int)date('G');
    if ($hour >= 5 && $hour < 12) {
        return 'Günaydın! Sabah meltemi gibi taze ve düzenli bir gün seni bekliyor.';
    }
    if ($hour >= 12 && $hour < 18) {
        return 'İyi günler! İşlerin sakin bir deniz gibi akışında ilerlesin.';
    }
    if ($hour >= 18 && $hour < 23) {
        return 'İyi akşamlar! Günün değerlendirmesini yapıp yarını planlamak için harika bir an.';
    }
    return 'İyi geceler! Yarının rotası için notlarını güvenle bırakabilirsin.';
}

/**
 * Görev durumları sözlüğü.
 *
 * @return array
 */
function task_statuses()
{
    return [
        'yapilacak'    => ['label' => 'Yapılacak', 'badge' => 'badge-sky'],
        'devam_ediyor' => ['label' => 'Devam Ediyor', 'badge' => 'badge-teal'],
        'tamamlandi'   => ['label' => 'Tamamlandı', 'badge' => 'badge-mint'],
    ];
}

/**
 * Görev öncelik seviyeleri sözlüğü.
 *
 * @return array
 */
function task_priorities()
{
    return [
        'dusuk'  => ['label' => 'Düşük', 'badge' => 'badge-soft'],
        'orta'   => ['label' => 'Orta', 'badge' => 'badge-amber'],
        'yuksek' => ['label' => 'Yüksek', 'badge' => 'badge-coral'],
    ];
}

/**
 * Proje durumları sözlüğü.
 *
 * @return array
 */
function project_statuses()
{
    return [
        'planlandi'    => ['label' => 'Planlandı', 'badge' => 'badge-sky'],
        'devam_ediyor' => ['label' => 'Devam Ediyor', 'badge' => 'badge-teal'],
        'beklemede'    => ['label' => 'Beklemede', 'badge' => 'badge-amber'],
        'tamamlandi'   => ['label' => 'Tamamlandı', 'badge' => 'badge-mint'],
    ];
}

/**
 * Kişi türleri sözlüğü.
 *
 * @return array
 */
function contact_types()
{
    return [
        'musteri'       => ['label' => 'Müşteri', 'badge' => 'badge-teal'],
        'tedarikci'     => ['label' => 'Tedarikçi', 'badge' => 'badge-sky'],
        'is_baglantisi' => ['label' => 'İş Bağlantısı', 'badge' => 'badge-indigo'],
        'diger'         => ['label' => 'Diğer', 'badge' => 'badge-soft'],
    ];
}

/**
 * Yaşam alanları için seçilebilir pastel deniz tonları paleti.
 *
 * @return array
 */
function area_color_palette()
{
    return [
        '#3B9AE1' => 'Okyanus Mavisi',
        '#2EC4B6' => 'Turkuaz',
        '#56CFE1' => 'Pastel Lagün',
        '#5E60CE' => 'Derin Çivit',
        '#48BFE3' => 'Gökyüzü',
        '#38B000' => 'Deniz Yosunu',
        '#F4A261' => 'Gün Batımı Mercanı',
        '#E76F51' => 'Kıyı Mercanı',
    ];
}

/**
 * Yaşam alanları için seçilebilir ikon listesi.
 *
 * @return array
 */
function area_icon_options()
{
    return [
        'book'      => 'Eğitim / Kitap',
        'briefcase' => 'İş / Çanta',
        'layers'    => 'Proje / Katman',
        'heart'     => 'Özel Yaşam / Kalp',
        'compass'   => 'Keşif / Pusula',
        'anchor'    => 'Hedef / Çapa',
        'star'      => 'Öncelik / Yıldız',
        'sun'       => 'Günlük / Güneş',
    ];
}

/**
 * Belirtilen alan ikon anahtarına karşılık gelen satır içi SVG ikonunu döndürür.
 *
 * @param string $iconKey
 * @param int $size
 * @return string
 */
function render_area_icon($iconKey, $size = 18)
{
    $s = (int)$size;
    $attrs = 'width="' . $s . '" height="' . $s . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"';

    switch ($iconKey) {
        case 'book':
            return '<svg ' . $attrs . '><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"></path></svg>';
        case 'briefcase':
            return '<svg ' . $attrs . '><rect x="2" y="7" width="20" height="14" rx="2" ry="2"></rect><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"></path></svg>';
        case 'layers':
            return '<svg ' . $attrs . '><polygon points="12 2 2 7 12 12 22 7 12 2"></polygon><polyline points="2 17 12 22 22 17"></polyline><polyline points="2 12 12 17 22 12"></polyline></svg>';
        case 'heart':
            return '<svg ' . $attrs . '><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>';
        case 'anchor':
            return '<svg ' . $attrs . '><circle cx="12" cy="5" r="3"></circle><line x1="12" y1="22" x2="12" y2="8"></line><path d="M5 12H2a10 10 0 0 0 20 0h-3"></path></svg>';
        case 'star':
            return '<svg ' . $attrs . '><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>';
        case 'sun':
            return '<svg ' . $attrs . '><circle cx="12" cy="12" r="5"></circle><line x1="12" y1="1" x2="12" y2="3"></line><line x1="12" y1="21" x2="12" y2="23"></line><line x1="4.22" y1="4.22" x2="5.64" y2="5.64"></line><line x1="18.36" y1="18.36" x2="19.78" y2="19.78"></line><line x1="1" y1="12" x2="3" y2="12"></line><line x1="21" y1="12" x2="23" y2="12"></line><line x1="4.22" y1="19.78" x2="5.64" y2="18.36"></line><line x1="18.36" y1="5.64" x2="19.78" y2="4.22"></line></svg>';
        case 'compass':
        default:
            return '<svg ' . $attrs . '><circle cx="12" cy="12" r="10"></circle><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"></polygon></svg>';
    }
}

/**
 * Verilen alan ID'sinin aktif çalışma alanına ait olup olmadığını doğrular.
 *
 * @param PDO $pdo
 * @param int $areaId
 * @param int $workspaceId
 * @return array|false
 */
function find_workspace_area($pdo, $areaId, $workspaceId)
{
    $stmt = $pdo->prepare('SELECT * FROM areas WHERE id = :id AND workspace_id = :wid LIMIT 1');
    $stmt->execute([
        ':id'  => (int)$areaId,
        ':wid' => (int)$workspaceId,
    ]);
    return $stmt->fetch();
}

/**
 * Verilen proje ID'sinin aktif çalışma alanına ait olup olmadığını doğrular.
 *
 * @param PDO $pdo
 * @param int $projectId
 * @param int $workspaceId
 * @return array|false
 */
function find_workspace_project($pdo, $projectId, $workspaceId)
{
    $stmt = $pdo->prepare('SELECT * FROM projects WHERE id = :id AND workspace_id = :wid LIMIT 1');
    $stmt->execute([
        ':id'  => (int)$projectId,
        ':wid' => (int)$workspaceId,
    ]);
    return $stmt->fetch();
}

/**
 * Hızlı notlar tablosunun veritabanında var olmasını sağlar (mevcut kurulumlar için).
 *
 * @param PDO $pdo
 * @return void
 */
function ensure_quick_notes_table($pdo)
{
    static $checked = false;
    if ($checked) {
        return;
    }
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS `quick_notes` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `workspace_id` INT UNSIGNED NOT NULL,
            `content` VARCHAR(500) NOT NULL,
            `is_pinned` TINYINT(1) NOT NULL DEFAULT 0,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_quick_notes_workspace` (`workspace_id`, `is_pinned`, `created_at`),
            CONSTRAINT `fk_quick_notes_workspace`
                FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $checked = true;
}
