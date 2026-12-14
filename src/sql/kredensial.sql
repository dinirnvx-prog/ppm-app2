-- Tabel kredensial login (SQLite). Dijalankan oleh install() di src/lib.php saat database dibuat.
-- Kata sandi TIDAK pernah disimpan asli: kolom pass berisi hash dari password_hash().
-- Login membaca tabel ini dengan prepared statement:  SELECT * FROM users WHERE username = ?
CREATE TABLE users(
    id INTEGER PRIMARY KEY,
    username TEXT NOT NULL UNIQUE,
    nama TEXT NOT NULL,
    nip TEXT,
    role TEXT NOT NULL,
    prodi_id INTEGER REFERENCES prodi(id),
    pass TEXT NOT NULL,
    totp_secret TEXT,
    totp_aktif INTEGER NOT NULL DEFAULT 0,
    totp_last INTEGER NOT NULL DEFAULT 0
);

-- Kode pemulihan MFA: hanya hash (ASVS V6.5.2), sekali pakai (V6.5.1).
CREATE TABLE mfa_pulih(
    id INTEGER PRIMARY KEY,
    user_id INTEGER NOT NULL REFERENCES users(id),
    kode_hash TEXT NOT NULL,
    dipakai INTEGER NOT NULL DEFAULT 0
);

-- Penghitung percobaan (anti-otomasi, ASVS V2.4.1).
CREATE TABLE throttle(
    k TEXT,
    at INTEGER
);
