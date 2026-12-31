// assets/js/app.js
document.addEventListener('DOMContentLoaded', function () {
  // Dialog konfirmasi otomatis untuk tombol atau form dengan atribut data-confirm
  document.querySelectorAll('[data-confirm]').forEach(function (el) {
    el.addEventListener('click', function (ev) {
      var pesan = el.getAttribute('data-confirm') || 'Lanjutkan tindakan ini?';
      if (!window.confirm(pesan)) {
        ev.preventDefault();
      }
    });
  });
});