<?php
/**
 * Dosya: logout.php
 * Açıklama: MAVİKU güvenli çıkış işlemcisi.
 * Yalnızca geçerli CSRF token içeren POST isteklerinde oturumu sonlandırır,
 * oturum çerezini temizler ve kullanıcıyı giriş sayfasına yönlendirir.
 */

require_once __DIR__ . '/includes/init.php';

if (!is_post() || !verify_csrf()) {
    if (is_logged_in()) {
        set_flash('warning', 'Güvenli çıkış için lütfen menüdeki çıkış butonunu kullanın.');
        redirect('dashboard.php');
    }
    redirect('login.php');
}

logout_user();
redirect('login.php?logged_out=1');
