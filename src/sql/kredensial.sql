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
    pass TEXT NOT NULL
);

-- Penghitung percobaan (anti-otomasi, ASVS V2.4.1).
CREATE TABLE throttle(
    k TEXT,
    at INTEGER
);
