<?php
/**
 * Dosya: config/config.php
 * Açıklama: MAVİKU uygulamasının temel sistem ve veritabanı yapılandırma ayarları.
 * AppServ yerel sunucu ortamı için varsayılan veritabanı bağlantı bilgileri,
 * uygulama adı, saat dilimi ve sürüm sabitleri burada tanımlanır.
 */

// Doğrudan erişimi engellemek için temel kontrol
if (!defined('MAVIKU_INIT')) {
    define('MAVIKU_INIT', true);
}

// Türkiye saat dilimi (tarih ve saat hesaplamalarının tutarlılığı için)
date_default_timezone_set('Europe/Istanbul');

// Uygulama sabitleri
define('APP_NAME', 'MAVİKU');
define('APP_TAGLINE', 'Kişisel ve Profesyonel Yaşam Yönetim Sistemi');
define('APP_VERSION', '1.0.0');

// Veritabanı bağlantı ayarları (AppServ MySQL kurulumunuza göre güncelleyebilirsiniz)
define('DB_HOST', getenv('MAVIKU_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('MAVIKU_DB_PORT') ?: '3306');
define('DB_NAME', getenv('MAVIKU_DB_NAME') ?: 'maviku_db');
define('DB_USER', getenv('MAVIKU_DB_USER') ?: 'root');
define('DB_PASS', getenv('MAVIKU_DB_PASS') !== false ? getenv('MAVIKU_DB_PASS') : 'root1234');
define('DB_CHARSET', 'utf8mb4');
