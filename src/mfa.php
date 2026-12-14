<?php

declare(strict_types=1);

// Autentikasi multifaktor TOTP (RFC 6238) + kode pemulihan (OWASP ASVS V6.3.3, V6.5)

const TOTP_DIGIT = 6;
const TOTP_DETIK = 30;
const KODE_PULIH_JUMLAH = 8;
const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

function base32_enc(string $bin): string
{
    $bits = '';
    foreach (str_split($bin) as $c) {
        $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 5) as $b) {
        $out .= BASE32[bindec(str_pad($b, 5, '0'))];
    }

    return $out;
}

function base32_dec(string $s): string
{
    $bits = '';
    foreach (str_split(strtoupper($s)) as $c) {
        $bits .= str_pad(decbin((int)strpos(BASE32, $c)), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $b) {
        if (strlen($b) === 8) {
            $out .= chr(bindec($b));
        }
    }

    return $out;
}

/** Seed TOTP 160 bit dari CSPRNG (V6.5.3). */
function totp_rahasia_baru(): string
{
    return base32_enc(random_bytes(20));
}

function totp_kode(string $rahasia, int $langkah): string
{
    $h = hash_hmac('sha1', pack('J', $langkah), base32_dec($rahasia), true);
    $o = ord($h[19]) & 15;
    $n = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);

    return str_pad((string)($n % (10 ** TOTP_DIGIT)), TOTP_DIGIT, '0', STR_PAD_LEFT);
}

function otpauth_uri(array $u, string $rahasia): string
{
    return 'otpauth://totp/PPM:' . rawurlencode((string)$u['username'])
        . '?secret=' . $rahasia . '&issuer=PPM&digits=' . TOTP_DIGIT . '&period=' . TOTP_DETIK;
}

/**
 * Periksa kode TOTP. Berlaku 30 detik (toleransi selisih jam ±1 langkah) dan hanya SEKALI pakai (V6.5.1, V6.5.5):
 * langkah yang sudah dipakai tidak diterima lagi.
 */
function totp_periksa(string $rahasia, string $kode, int $uid, int $terakhir): bool
{
    $kode = preg_replace('/\s+/', '', $kode);
    if (!preg_match('/^\d{' . TOTP_DIGIT . '}$/D', (string)$kode)) {
        return false;
    }

    $kini = intdiv(time(), TOTP_DETIK);
    foreach ([0, -1, 1] as $geser) {
        $langkah = $kini + $geser;
        if ($langkah > $terakhir && hash_equals(totp_kode($rahasia, $langkah), $kode)) {
            // UPDATE bersyarat: dua permintaan serentak dengan kode sama, hanya satu yang lolos
            $s = db()->prepare('UPDATE users SET totp_last=? WHERE id=? AND totp_last<?');
            $s->execute([$langkah, $uid, $langkah]);

            return $s->rowCount() === 1;
        }
    }

    return false;
}

/** Buat kode pemulihan baru (menggantikan yang lama). 10 karakter base32 = 50 bit (V6.5.4); disimpan sebagai hash bcrypt ber-salt (V6.5.2). */
function pulih_buat(int $uid): array
{
    $p = db();
    $p->prepare('DELETE FROM mfa_pulih WHERE user_id=?')->execute([$uid]);
    $s = $p->prepare('INSERT INTO mfa_pulih(user_id,kode_hash,dipakai) VALUES(?,?,0)');
    $daftar = [];

    for ($i = 0; $i < KODE_PULIH_JUMLAH; $i++) {
        $k = substr(base32_enc(random_bytes(7)), 0, 10);
        $s->execute([$uid, sandi_hash($k)]);
        $daftar[] = substr($k, 0, 5) . '-' . substr($k, 5);
    }

    return $daftar;
}

/** Pakai satu kode pemulihan; hanya bisa sekali (V6.5.1). */
function pulih_pakai(int $uid, string $kode): bool
{
    $kode = strtoupper(str_replace(['-', ' '], '', $kode));
    if (!preg_match('/^[A-Z2-7]{10}$/D', $kode)) {
        return false;
    }

    $s = db()->prepare('SELECT id,kode_hash FROM mfa_pulih WHERE user_id=? AND dipakai=0');
    $s->execute([$uid]);
    foreach ($s->fetchAll() as $r) {
        if (password_verify(base64_encode(hash('sha384', $kode, true)), $r['kode_hash'])) {
            $u = db()->prepare('UPDATE mfa_pulih SET dipakai=1 WHERE id=? AND dipakai=0');
            $u->execute([$r['id']]);

            return $u->rowCount() === 1;
        }
    }

    return false;
}

function pulih_sisa(int $uid): int
{
    $s = db()->prepare('SELECT COUNT(*) FROM mfa_pulih WHERE user_id=? AND dipakai=0');
    $s->execute([$uid]);

    return (int)$s->fetchColumn();
}
