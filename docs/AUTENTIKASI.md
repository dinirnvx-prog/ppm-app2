# Dokumentasi Autentikasi (OWASP ASVS V6, L1–L2)

## Jalur autentikasi (6.1.2, 6.3.4)
Hanya **satu** jalur: formulir `index.php` (`a=login`), username + kata sandi. Tidak ada registrasi mandiri,
login sosial/IdP, API token, atau jalur "lupa sandi" otomatis. Akun dibuat dan dipulihkan oleh admin PPM.
Semua halaman lain memeriksa sesi lewat `me()`.

## Perlindungan serangan otomatis (6.1.1, 6.3.1)
- Login: maks. 10 percobaan **gagal** per akun+IP dan 30 per IP dalam 15 menit, lalu HTTP 429 (`penuh()`/`catat()`).
- Penguncian akun yang disengaja dicegah: hitungan per akun **dan** IP, sehingga penyerang tidak bisa mengunci akun korban dari IP lain.
- Ganti sandi: maks. 5 kali salah sandi lama per pengguna dalam 15 menit.
- Respons login seragam ("Username atau kata sandi salah"); sesi diganti (`session_regenerate_id`) setelah login.

## Kebijakan kata sandi
| Kontrol | Penerapan |
|---|---|
| 6.2.1 | Minimal 8 karakter; 15+ disarankan di layar |
| 6.2.2 / 6.2.3 | Halaman **Ganti kata sandi** (`r=sandi`) meminta sandi saat ini + baru |
| 6.2.4 | Ditolak bila ada di daftar sandi umum (`src/sandi_umum.txt`, bagian ≥ 8 karakter dari 3.000 teratas SecLists) |
| 6.2.5 | Tanpa aturan huruf besar/angka/simbol; spasi dan karakter apa pun diizinkan |
| 6.2.6 / 6.2.7 | `type="password"`, kotak "Tampilkan kata sandi" (`public/pw.js`), paste dan password manager diizinkan |
| 6.2.8 | Sandi diperiksa utuh tanpa trim/ubah huruf. Hash: SHA-384 → bcrypt agar batas 72 byte bcrypt tidak memotong sandi |
| 6.2.9 | Sampai 128 karakter didukung (syarat: 64) |
| 6.2.10 | **Tidak ada** kedaluwarsa sandi berkala |
| 6.2.11 | Daftar kata terlarang spesifik organisasi: konstanta `KATA_DILARANG` di `src/sandi.php` (+ username dan NIP pengguna) |
| 6.2.12 | Pemeriksaan Pwned Passwords (k-anonymity: hanya 5 karakter awal SHA-1 yang keluar). Bila layanan tak terjangkau, dilewati dan dicatat di log |

## Akun bawaan dan kredensial awal (6.3.2, 6.4.1)
Akun demo memakai sandi bawaan `Demo#2026`. Setiap login dengan sandi itu langsung **memaksa ganti sandi**;
seluruh halaman lain ditutup sampai diganti, dan sandi itu tidak bisa dipilih kembali.
**Untuk produksi:** hapus/nonaktifkan akun demo yang tidak dipakai (`DELETE FROM users WHERE username IN (...)`).

## Tanpa petunjuk/pertanyaan rahasia (6.4.2)
Tidak ada password hint atau security question.

## MFA (6.3.3, 6.3.4, 6.4.3, 6.4.4, 6.5.x)
- **Wajib untuk semua akun** (6.3.3): setelah login, akun tanpa MFA hanya bisa membuka halaman pemasangan. Tidak ada pelonggaran.
- TOTP RFC 6238 (6 digit, 30 detik, toleransi jam ±1 langkah). Seed 160 bit dari CSPRNG (6.5.3). Seed disimpan di `users.totp_secret` (belum dienkripsi; lindungi akses database).
- Setiap kode TOTP hanya sekali pakai: langkah waktu terakhir dicatat (`totp_last`), pembaruan bersifat atomik (6.5.1).
- 8 kode pemulihan per akun, 50 bit entropi (>= 20 bit, 6.5.4), CSPRNG, disimpan sebagai hash bcrypt ber-salt (6.5.2), sekali pakai (6.5.1).
- Langkah kedua login kedaluwarsa 10 menit; maks. 5 kegagalan per 15 menit per akun.
- Pasang MFA dan buat ulang kode pemulihan wajib sandi saat ini + kode TOTP; MFA tidak bisa dimatikan sendiri.
- Reset sandi (6.4.3): tidak ada fitur reset otomatis, sehingga tidak ada jalur yang melewati MFA. Ganti sandi butuh sandi lama dan sesi yang sudah lolos MFA.
- Pemulihan MFA hilang (6.4.4): memakai kode pemulihan; bila habis, admin PPM mengosongkan `totp_secret`/`totp_aktif` hanya setelah verifikasi identitas setara pendaftaran akun.

## Tidak berlaku
OTP telepon/SMS atau out-of-band (6.6.x) tidak ditawarkan. Tidak ada IdP/SSO/JWT/SAML (6.8.x).
