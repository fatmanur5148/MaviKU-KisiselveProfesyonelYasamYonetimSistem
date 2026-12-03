<?php
/**
 * Dosya: includes/init.php
 * Açıklama: MAVİKU uygulamasının başlangıç (bootstrap) dosyası.
 * Tüm sayfaların başında çağrılır; HTTP güvenlik başlıklarını gönderir,
 * PHP oturumunu güvenli çerez parametreleriyle başlatır, veritabanı bağlantısını
 * kurar ve yardımcı fonksiyonlar ile kimlik doğrulama katmanını yükler.
 */

define('MAVIKU_INIT', true);

// Temel HTTP güvenlik başlıkları
header('Content-Type: text/html; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

// PHP 7.3 uyumlu güvenli oturum başlatma ayarları
if (session_status() === PHP_SESSION_NONE) {
    $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('MAVIKUSESSID');
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';

// Tüm sayfaların kullanabileceği PDO veritabanı bağlantısı
$pdo = Database::getConnection();
