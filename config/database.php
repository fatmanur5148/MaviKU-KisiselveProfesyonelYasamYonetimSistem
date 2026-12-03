<?php
/**
 * Dosya: config/database.php
 * Açıklama: PDO tabanlı güvenli MySQL veritabanı bağlantı yöneticisi.
 * Prepared statement kullanımını zorunlu kılar, hata modunu istisna (Exception)
 * olarak ayarlar ve uygulama boyunca tek bir bağlantı örneği (Singleton) sunar.
 */

require_once __DIR__ . '/config.php';

class Database
{
    /** @var PDO|null Tekil PDO bağlantı nesnesi */
    private static $instance = null;

    /**
     * Veritabanı bağlantısını döndürür; yoksa güvenli seçeneklerle oluşturur.
     *
     * @return PDO
     */
    public static function getConnection()
    {
        if (self::$instance !== null) {
            return self::$instance;
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            DB_HOST,
            DB_PORT,
            DB_NAME,
            DB_CHARSET
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // Gerçek prepared statement kullanımı ile SQL injection koruması güçlendirilir
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            self::$instance = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            // Üretim ve son kullanıcı ekranlarında hassas bağlantı ayrıntıları gizlenir
            error_log('MAVİKU Veritabanı Bağlantı Hatası: ' . $e->getMessage());
            http_response_code(500);
            die(
                '<!DOCTYPE html><html lang="tr"><head><meta charset="UTF-8"><title>MAVİKU - Bağlantı Hatası</title>'
                . '<style>body{font-family:Segoe UI,sans-serif;background:#f0f8ff;color:#153e5c;display:flex;align-items:center;justify-content:center;min-height:100vh;margin:0;padding:20px;}'
                . '.box{background:#fff;border:1px solid #cce6f4;border-radius:16px;padding:28px;max-width:520px;box-shadow:0 10px 30px rgba(21,62,92,.08);}'
                . 'h2{margin-top:0;color:#0e6ba8;}code{background:#eef7fc;padding:2px 6px;border-radius:6px;}</style></head>'
                . '<body><div class="box"><h2>Veritabanına Bağlanılamadı</h2>'
                . '<p>MAVİKU şu anda MySQL veritabanı ile iletişim kuramıyor.</p>'
                . '<p>Lütfen AppServ MySQL servisinin çalıştığından, <code>database/schema.sql</code> dosyasının içe aktarıldığından ve <code>config/config.php</code> dosyasındaki bağlantı bilgilerinin doğru olduğundan emin olun.</p>'
                . '</div></body></html>'
            );
        }

        return self::$instance;
    }
}
