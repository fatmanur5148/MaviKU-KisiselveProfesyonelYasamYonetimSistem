/**
 * Dosya: assets/js/app.js
 * Açıklama: MAVİKU arayüzü için istemci tarafı etkileşim ve kullanıcı deneyimi betikleri.
 * Mobil menü çekmecesi, modal pencere yönetimi, silme onayları, görev durumu
 * hızlı güncelleme (AJAX + CSRF) ve istemci tarafı temel form kontrollerini yönetir.
 * Not: Güvenlik ve yetkilendirme kararları tamamen PHP sunucu tarafında verilir.
 */

(function () {
  'use strict';

  // --- Mobil / Tablet Yan Menü Çekmecesi ---
  var sidebar = document.getElementById('mavikuSidebar');
  var backdrop = document.getElementById('sidebarBackdrop');
  var openBtn = document.getElementById('openSidebarBtn');
  var closeBtn = document.getElementById('closeSidebarBtn');

  function setSidebarOpen(isOpen) {
    if (!sidebar || !backdrop) {
      return;
    }
    if (isOpen) {
      sidebar.classList.add('open');
      backdrop.classList.add('open');
    } else {
      sidebar.classList.remove('open');
      backdrop.classList.remove('open');
    }
  }

  if (openBtn) {
    openBtn.addEventListener('click', function () {
      setSidebarOpen(true);
    });
  }
  if (closeBtn) {
    closeBtn.addEventListener('click', function () {
      setSidebarOpen(false);
    });
  }
  if (backdrop) {
    backdrop.addEventListener('click', function () {
      setSidebarOpen(false);
    });
  }

  // --- Modal Pencere Yönetimi ---
  function openModal(modalId) {
    var modal = document.getElementById(modalId);
    if (modal) {
      modal.classList.add('open');
      document.body.style.overflow = 'hidden';
    }
  }

  function closeModal(modal) {
    if (modal) {
      modal.classList.remove('open');
      document.body.style.overflow = '';
    }
  }

  document.addEventListener('click', function (e) {
    var openTrigger = e.target.closest('[data-modal-open]');
    if (openTrigger) {
      e.preventDefault();
      openModal(openTrigger.getAttribute('data-modal-open'));
      return;
    }

    var closeTrigger = e.target.closest('[data-modal-close]');
    if (closeTrigger) {
      e.preventDefault();
      closeModal(closeTrigger.closest('.modal-backdrop'));
      return;
    }

    if (e.target.classList && e.target.classList.contains('modal-backdrop')) {
      closeModal(e.target);
    }
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      setSidebarOpen(false);
      var openModals = document.querySelectorAll('.modal-backdrop.open');
      openModals.forEach(function (m) {
        closeModal(m);
      });
    }
  });

  // --- Silme Onayı ---
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (form.classList && form.classList.contains('js-confirm-delete')) {
      var msg = form.getAttribute('data-confirm') || 'Bu kaydı silmek istediğinize emin misiniz?';
      if (!window.confirm(msg)) {
        e.preventDefault();
      }
    }
  });

  // --- Hızlı Görev Tamamlama / Durum Değiştirme (AJAX) ---
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('.js-quick-toggle-task');
    if (!btn) {
      return;
    }
    e.preventDefault();

    var taskId = btn.getAttribute('data-task-id');
    var currentStatus = btn.getAttribute('data-status');
    var csrfMeta = document.querySelector('meta[name="csrf-token"]');
    var csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
    var nextStatus = currentStatus === 'tamamlandi' ? 'yapilacak' : 'tamamlandi';

    btn.disabled = true;

    var bodyData = new URLSearchParams();
    bodyData.append('task_id', taskId);
    bodyData.append('status', nextStatus);
    bodyData.append('csrf_token', csrfToken);

    fetch('api/task_status.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
      },
      body: bodyData.toString()
    })
      .then(function (res) {
        return res.json();
      })
      .then(function (data) {
        if (data && data.success) {
          window.location.reload();
        } else {
          window.alert((data && data.message) ? data.message : 'Görev durumu güncellenemedi.');
          btn.disabled = false;
        }
      })
      .catch(function () {
        window.alert('Bağlantı sırasında bir hata oluştu.');
        btn.disabled = false;
      });
  });

  // --- Kayıt Ekranı Parola Eşleşme Ön Kontrolü (UX) ---
  var registerForm = document.getElementById('registerForm');
  if (registerForm) {
    registerForm.addEventListener('submit', function (e) {
      var pass = document.getElementById('password');
      var passConfirm = document.getElementById('password_confirm');
      if (pass && passConfirm && pass.value !== passConfirm.value) {
        e.preventDefault();
        window.alert('Girdiğiniz parolalar birbiriyle eşleşmiyor.');
        passConfirm.focus();
      }
    });
  }
  // --- Telefon Alanında Harf Girişini Anlık Temizleme (UX) ---
  document.addEventListener('input', function (e) {
    if (e.target && (e.target.id === 'new_c_phone' || e.target.id === 'edit_c_phone')) {
      e.target.value = e.target.value.replace(/[^0-9+\-\s()]/g, '');
    }
  });

  // --- Açık / Koyu Tema Değiştirme ---
  function getSavedTheme() {
    try {
      return localStorage.getItem('maviku_theme');
    } catch (err) {
      return null;
    }
  }

  function saveTheme(theme) {
    try {
      localStorage.setItem('maviku_theme', theme);
    } catch (err) {}
  }

  function syncThemeButtons() {
    var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
    var buttons = document.querySelectorAll('.js-theme-toggle');
    for (var i = 0; i < buttons.length; i++) {
      var btn = buttons[i];
      var icon = btn.querySelector('.theme-toggle-icon');
      var label = btn.querySelector('.theme-toggle-label');
      if (icon) {
        icon.innerHTML = isDark ? '&#9728;' : '&#127769;';
      }
      if (label) {
        label.textContent = isDark ? 'Açık Tema' : 'Koyu Tema';
      }
      btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
      btn.setAttribute('title', isDark ? 'Açık Temaya Geç' : 'Koyu Temaya Geç');
    }
  }

  // Sayfa yüklenir yüklenmez (ve gerekirse DOMContentLoaded sonrası) butonları eşitle
  if (!document.documentElement.getAttribute('data-theme') && getSavedTheme() === 'dark') {
    document.documentElement.setAttribute('data-theme', 'dark');
  }
  syncThemeButtons();
  document.addEventListener('DOMContentLoaded', syncThemeButtons);

  document.addEventListener('click', function (e) {
    var toggleBtn = e.target && e.target.closest ? e.target.closest('.js-theme-toggle') : null;
    if (!toggleBtn) {
      return;
    }
    e.preventDefault();
    var current = document.documentElement.getAttribute('data-theme');
    var next = current === 'dark' ? 'light' : 'dark';
    if (next === 'dark') {
      document.documentElement.setAttribute('data-theme', 'dark');
    } else {
      document.documentElement.removeAttribute('data-theme');
    }
    saveTheme(next);
    syncThemeButtons();
  });
})();
