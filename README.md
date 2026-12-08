# PPM — Pengajuan Proposal (SOP aktivitas 1–3 + diteruskan ke Direktur)
Butuh PHP 8.1+ dengan ekstensi: pdo_sqlite, sqlite3, fileinfo, mbstring, **zip**. (opsional: `pdftotext` untuk memindai PDF)
Jalankan: `php -d display_errors=0 -d upload_max_filesize=6M -d post_max_size=12M -S localhost:8000 -t public` lalu buka http://localhost:8000
**Hapus `storage/ppm.sqlite` lama** (skema berubah). Database dan akun demo dibuat otomatis. Kata sandi semua akun demo: `Demo#2026`.
Alur: Dosen → Kaprodi → (Dosen lengkapi berkas TTE) → PPM/Pengolah Data (periksa, nomor) → Kepala PPM (teruskan) → Direktur.
Admin dapat melakukan semua aksi pada semua proposal. Aturan alur ada di tabel FLOW pada `src/lib.php`.

## Versi online (Vercel + Supabase)

Aplikasi memakai mode online bila variabel lingkungan `DATABASE_URL` diisi; tanpa itu tetap memakai SQLite dan folder `storage/`.

- `src/sql/postgres.sql` — tabel database, dijalankan satu kali di Supabase.
- `src/online.php` — sesi dan isi file disimpan di database karena disk Vercel tidak permanen.
- `Dockerfile.vercel` dan folder `deploy/` — paket yang dijalankan Vercel. Tidak diperlukan untuk menjalankan di laptop.
- `DATABASE_URL` diisi di pengaturan proyek Vercel (Environment Variables). Jangan disimpan di repo.
- Ukuran unggahan maksimal 4 MB (batas Vercel), sedangkan di lokal 5 MB.
