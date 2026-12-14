<?php

declare(strict_types=1);

// Kebijakan & penyimpanan kata sandi (OWASP ASVS V6.2)

const SANDI_MIN = 8;    // V6.2.1 (batas minimum); panjang 15+ dianjurkan di layar
const SANDI_MAKS = 128; // V6.2.9: minimal 64 karakter harus didukung

/**
 * Hash kata sandi (V6.2.8). bcrypt hanya membaca 72 byte pertama, sehingga sandi panjang
 * akan terpotong diam-diam. Sandi diringkas dulu dengan SHA-384 (base64, 64 karakter)
 * supaya SELURUH isinya ikut berpengaruh, dan tidak ada byte NUL yang memotong.
 */
function sandi_hash(string $sandi): string
{
    return password_hash(base64_encode(hash('sha384', $sandi, true)), PASSWORD_BCRYPT, ['cost' => 12]);
}

/** Cocokkan sandi dengan hash tersimpan. Hash lama (bcrypt langsung) tetap diterima. */
function sandi_cocok(string $sandi, string $hash): bool
{
    return password_verify(base64_encode(hash('sha384', $sandi, true)), $hash)
        || password_verify($sandi, $hash);
}

/** Apakah hash masih memakai skema lama dan perlu ditulis ulang setelah login berhasil. */
function sandi_perlu_hash_ulang(string $sandi, string $hash): bool
{
    return !password_verify(base64_encode(hash('sha384', $sandi, true)), $hash);
}

/** Kata khas lingkungan aplikasi yang tidak boleh dijadikan kata sandi (V6.2.11, daftar di docs/AUTENTIKASI.md). */
const KATA_DILARANG = [
    'politeknik', 'poltek', 'siber', 'sandi', 'negara', 'ssn', 'ppm', 'proposal', 'penelitian', 'pkm',
    'pengabdian', 'dosen', 'kaprodi', 'direktur', 'sekretaris', 'pereviu', 'pengadmin', 'admin',
    'kepala', 'prodi', 'demo', 'contoh', 'password', 'katasandi', 'kata sandi',
];

/** Apakah sandi ada di daftar kata sandi paling umum (V6.2.4). */
function sandi_umum(string $sandi): bool
{
    static $daftar = null;
    $daftar ??= array_flip(array_filter(array_map('trim', (array)file(__DIR__ . '/sandi_umum.txt'))));

    return isset($daftar[mb_strtolower($sandi)]);
}

/**
 * Apakah sandi pernah muncul di kebocoran data (V6.2.12), lewat Pwned Passwords (k-anonymity):
 * hanya 5 karakter awal hash SHA-1 yang dikirim, sandi tidak pernah meninggalkan server.
 * Bila layanan tidak terjangkau, pemeriksaan dilewati (fail-open) dan dicatat di log.
 */
function sandi_bocor(string $sandi): bool
{
    $sha = strtoupper(sha1($sandi));
    $ctx = stream_context_create(['http' => [
        'timeout'       => 3,
        'ignore_errors' => true,
        'header'        => "Add-Padding: true\r\nUser-Agent: ppm-app-cek-sandi\r\n",
    ]]);
    $res = @file_get_contents('https://api.pwnedpasswords.com/range/' . substr($sha, 0, 5), false, $ctx);

    if ($res === false || !str_contains((string)($http_response_header[0] ?? ''), '200')) {
        error_log('Pemeriksaan kata sandi bocor dilewati: layanan tidak terjangkau.');
        return false;
    }

    $akhir = substr($sha, 5);
    foreach (explode("\n", $res) as $baris) {
        [$sufiks, $jumlah] = array_pad(explode(':', trim($baris), 2), 2, '0');
        if (hash_equals($akhir, strtoupper($sufiks)) && (int)$jumlah > 0) {
            return true;
        }
    }

    return false;
}

/**
 * Periksa sandi baru. Mengembalikan daftar pesan galat (kosong = lolos).
 * Tanpa aturan komposisi (huruf besar/angka/simbol): spasi dan karakter apa pun diizinkan (V6.2.5).
 */
function sandi_validasi(string $baru, array $u): array
{
    $len = mb_strlen($baru);

    if ($len < SANDI_MIN) {
        return ['Kata sandi baru minimal ' . SANDI_MIN . ' karakter (disarankan 15 atau lebih, misalnya kalimat pendek).'];
    }
    if ($len > SANDI_MAKS) {
        return ['Kata sandi baru maksimal ' . SANDI_MAKS . ' karakter.'];
    }

    $kecil = mb_strtolower($baru);
    $kunci = array_merge(KATA_DILARANG, array_filter([mb_strtolower((string)$u['username']), mb_strtolower((string)$u['nip'])]));

    if ($baru === DEMO_PASS || sandi_umum($baru)) {
        return ['Kata sandi ini terlalu umum dan mudah ditebak. Pilih yang lain.'];
    }
    foreach ($kunci as $kata) {
        if ($kata !== '' && mb_strlen($kata) >= 3 && str_contains($kecil, $kata) && mb_strlen($baru) < 15) {
            return ['Kata sandi tidak boleh memuat nama pengguna, NIP, atau kata khas lingkungan PPM (mis. "' . $kata . '") kecuali sangat panjang (15+ karakter).'];
        }
    }
    if (sandi_bocor($baru)) {
        return ['Kata sandi ini pernah muncul di kebocoran data publik. Pilih yang lain.'];
    }

    return [];
}
