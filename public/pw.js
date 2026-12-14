// Tombol "Tampilkan kata sandi" sementara (ASVS V6.2.6). Tidak mengubah atau menyimpan isian.
document.querySelectorAll('input[data-tampil]').forEach(function (cb) {
  cb.addEventListener('change', function () {
    cb.dataset.tampil.split(' ').forEach(function (id) {
      var el = document.getElementById(id);
      if (el) { el.type = cb.checked ? 'text' : 'password'; }
    });
  });
});
