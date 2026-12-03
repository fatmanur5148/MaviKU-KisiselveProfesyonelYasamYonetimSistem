<?php
/**
 * Dosya: index.php
 * Açıklama: MAVİKU giriş ve yönlendirme noktası.
 * Uygulama açıldığında oturum açmış kullanıcıları Ana Panel'e (dashboard.php),
 * oturum açmamış ziyaretçileri ise doğrudan Giriş Ekranı'na (login.php) yönlendirir.
 */

require_once __DIR__ . '/includes/init.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

redirect('login.php');
