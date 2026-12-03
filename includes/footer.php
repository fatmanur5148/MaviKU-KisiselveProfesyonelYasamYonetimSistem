<?php
/**
 * Dosya: includes/footer.php
 * Açıklama: MAVİKU'nun oturum açılmış tüm sayfaları için ortak alt bilgi (footer) ve
 * istemci tarafı JavaScript (assets/js/app.js) yükleme şablonu.
 */
?>
    </main>

    <footer class="app-footer">
      <strong><?php echo e(APP_NAME); ?></strong> &middot; <?php echo e(APP_TAGLINE); ?> &middot; v<?php echo e(APP_VERSION); ?>
    </footer>
  </div>
</div>

<script src="<?php echo e(asset_url('assets/js/app.js')); ?>"></script>
</body>
</html>
