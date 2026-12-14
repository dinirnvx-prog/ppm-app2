<?php

// --- Helper Form & Layout Utama ---
function csrfin(): string
{
    return '<input type="hidden" name="t" value="' . csrf() . '">';
}

function layout(string $title, string $body, ?array $u, string $flash = ''): void
{
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'
        . e($title) . ' | PPM</title><link rel="stylesheet" href="style.css"></head><body' . ($u ? '' : ' class="auth"') . '>'
        . '<a class="skip" href="#isi">Lewati ke isi halaman</a><div class="app">';

    if ($u) {
        $r = $_GET['r'] ?? 'home';
        $n = [
            ['Dashboard', 'index.php', in_array($r, ['home', 'view', 'edit', 'file', 'konfirmasi'], true)],
        ];

        if (can_create($u)) {
            $n[] = ['Isi Form Proposal', 'index.php?r=gen&j=PENELITIAN', $r === 'gen'];
            $n[] = ['Unggah File Proposal', 'index.php?r=ajukan&j=PENELITIAN', in_array($r, ['ajukan', 'review'], true)];
        }

        echo '<aside class="side"><div class="brand"><img src="logo.png" alt="Logo Politeknik Siber dan Sandi Negara" width="64" height="62">PPM<small>Poltek SSN · Pengajuan Proposal</small></div><nav aria-label="Menu utama">';
        foreach ($n as [$l, $hr, $on]) {
            echo '<a href="' . e($hr) . '"' . ($on ? ' class="on" aria-current="page"' : '') . '>' . e($l) . '</a>';
        }
        foreach ([['Ganti kata sandi', 'index.php?r=sandi', $r === 'sandi'], ['Verifikasi dua langkah', 'index.php?r=mfa_atur', $r === 'mfa_atur']] as [$l2, $h2, $on2]) {
            echo '<a href="' . e($h2) . '"' . ($on2 ? ' class="on" aria-current="page"' : '') . '>' . e($l2) . '</a>';
        }
        echo '</nav><form method="post" action="index.php" class="me">'
            . csrfin()
            . '<input type="hidden" name="a" value="logout"><b>'
            . e($u['nama']) . '</b><span>' . e(ROLE[$u['role']]) . '</span><button>Keluar</button></form></aside>';
    }

    // Pesan sukses berwarna hijau, pesan "tersimpan sebagai draf" berwarna kuning
    $kelas = str_starts_with($flash, 'Tersimpan sebagai draf') ? 'warn'
        : (preg_match('/^(Berhasil|Proposal diajukan|Draf tersimpan)/', $flash) ? 'oke' : '');

    echo '<div class="content"><main id="isi">'
        . ($flash ? '<div class="notice ' . $kelas . '" role="status">' . e($flash) . '</div>' : '')
        . $body
        . '</main></div></div></body></html>';
}

function badge(string $s): string
{
    $c = [
        'DISETUJUI'   => 'ok',
        'PPM_TERIMA'  => 'ok',
        'SETUJU_DIR'  => 'ok',
        'REVISI'      => 'no',
        'KEMBALI_DIR' => 'no',
        'DIAJUKAN'    => 'bl',
        'DI_PPM'      => 'bl',
        'DI_DIREKTUR' => 'bl',
    ][$s] ?? '';

    return '<span class="st ' . $c . '">' . e(STATUS[$s]) . '</span>';
}

// --- Halaman Login & Dashboard ---
function v_login(string $err): string
{
    return '<div class="card login"><div class="login-isi">'
        . '<div class="login-judul"><img src="logo.png" alt="Logo Politeknik Siber dan Sandi Negara" width="104" height="100"><b>PPM</b><span>Pengajuan Proposal · Politeknik Siber dan Sandi Negara</span></div>'
        . ($err ? '<div class="notice err" role="alert">' . e($err) . '</div>' : '')
        . '<form method="post" action="index.php">'
        . csrfin()
        . '<input type="hidden" name="a" value="login">'
        . '<label for="username">Username</label><input id="username" name="username" maxlength="50" autocomplete="username" required autofocus>'
        . '<label for="password">Kata sandi</label><input id="password" type="password" name="password" maxlength="128" autocomplete="current-password" required>'
        . '<label class="cek"><input type="checkbox" data-tampil="password"> Tampilkan kata sandi</label>'
        . '<button>Masuk</button></form><script src="pw.js"></script>'
        . '<p class="muted login-bantuan">Lupa kata sandi atau belum punya akun? Hubungi admin PPM.</p>'
        . '</div></div>';
}

function v_sandi(array $err, bool $wajib): string
{
    $kotak = '';
    foreach ($err as $m) {
        $kotak .= '<div class="notice err" role="alert">' . e($m) . '</div>';
    }

    return '<div class="card"><h3>Ganti kata sandi</h3>'
        . ($wajib ? '<div class="notice warn" role="alert">Kata sandi bawaan harus diganti sebelum Anda bisa memakai aplikasi.</div>' : '')
        . $kotak
        . '<form method="post" action="index.php">' . csrfin() . '<input type="hidden" name="a" value="ganti_sandi">'
        . '<label for="lama">Kata sandi saat ini</label><input id="lama" type="password" name="lama" maxlength="512" autocomplete="current-password" required>'
        . '<label for="baru">Kata sandi baru</label><input id="baru" type="password" name="baru" minlength="' . SANDI_MIN . '" maxlength="' . SANDI_MAKS . '" autocomplete="new-password" required>'
        . '<p class="muted">Minimal ' . SANDI_MIN . ' karakter; disarankan 15 karakter atau lebih. Boleh memakai spasi dan karakter apa pun, jadi kalimat pendek yang mudah diingat sangat baik. '
        . 'Tidak boleh yang umum, pernah bocor, atau memuat nama pengguna dan kata khas PPM. Menempel (paste) dan password manager diizinkan.</p>'
        . '<label for="ulang">Ulangi kata sandi baru</label><input id="ulang" type="password" name="ulang" maxlength="' . SANDI_MAKS . '" autocomplete="new-password" required>'
        . '<label class="cek"><input type="checkbox" data-tampil="lama baru ulang"> Tampilkan kata sandi</label>'
        . '<div class="row"><button>Simpan kata sandi</button></div></form></div>'
        . '<script src="pw.js"></script>';
}

function v_mfa(string $err): string
{
    return '<div class="card login"><div class="login-isi">'
        . '<div class="login-judul"><b>Verifikasi dua langkah</b><span>Masukkan kode 6 digit dari aplikasi authenticator, atau satu kode pemulihan.</span></div>'
        . ($err ? '<div class="notice err" role="alert">' . e($err) . '</div>' : '')
        . '<form method="post" action="index.php?r=mfa">' . csrfin() . '<input type="hidden" name="a" value="mfa">'
        . '<label for="kode">Kode verifikasi</label><input id="kode" name="kode" maxlength="32" inputmode="text" autocomplete="one-time-code" required autofocus>'
        . '<button>Verifikasi</button></form>'
        . '<p class="muted login-bantuan">Kehilangan perangkat dan kode pemulihan? Hubungi admin PPM; identitas Anda akan diverifikasi seperti saat pendaftaran akun.</p>'
        . '</div></div>';
}

function v_mfa_atur(array $u, string $rahasia, array $err, array $kodePulih): string
{
    $kotak = '';
    foreach ($err as $m) {
        $kotak .= '<div class="notice err" role="alert">' . e($m) . '</div>';
    }
    $aktif = (int)$u['totp_aktif'] === 1;
    $isiForm = '<label for="lama">Kata sandi saat ini</label><input id="lama" type="password" name="lama" maxlength="512" autocomplete="current-password" required>'
        . '<label for="kode">Kode 6 digit dari aplikasi authenticator</label><input id="kode" name="kode" inputmode="numeric" maxlength="12" autocomplete="one-time-code" required>';

    if ($kodePulih) {
        $li = '';
        foreach ($kodePulih as $k) {
            $li .= '<li><code>' . e($k) . '</code></li>';
        }

        return '<div class="card"><h3>Verifikasi dua langkah aktif</h3>' . $kotak
            . '<div class="notice warn" role="status">Simpan kode pemulihan ini sekarang di tempat aman. Kode hanya ditampilkan <b>sekali</b>, dan masing-masing hanya bisa dipakai satu kali.</div>'
            . '<ul class="kode-pulih">' . $li . '</ul><div class="row"><a class="btn" href="index.php">Lanjut ke dashboard</a></div></div>';
    }

    if ($aktif) {
        return '<div class="card"><h3>Verifikasi dua langkah</h3>' . $kotak
            . '<p>Status: <b>aktif</b>. Kode pemulihan tersisa: <b>' . pulih_sisa((int)$u['id']) . '</b> dari ' . KODE_PULIH_JUMLAH . '.</p>'
            . '<h4>Buat ulang kode pemulihan</h4><p class="muted">Kode lama langsung tidak berlaku.</p>'
            . '<form method="post" action="index.php?r=mfa_atur">' . csrfin() . '<input type="hidden" name="a" value="mfa_pulih_baru">' . $isiForm
            . '<div class="row"><button>Buat kode baru</button></div></form></div>';
    }

    return '<div class="card"><h3>Pasang verifikasi dua langkah</h3>' . $kotak
        . '<p>Verifikasi dua langkah (MFA) wajib untuk semua akun. Di aplikasi authenticator (Google Authenticator, Microsoft Authenticator, Aegis, dll.), pilih <b>masukkan kunci setup</b> dan isi:</p>'
        . '<p>Nama akun: <code>' . e((string)$u['username']) . '</code><br>Kunci: <code class="kunci">' . e(trim(chunk_split($rahasia, 4, ' '))) . '</code><br>Jenis: berbasis waktu (TOTP), 6 digit, 30 detik</p>'
        . '<p class="muted">Atau salin tautan setup: <code class="kunci">' . e(otpauth_uri($u, $rahasia)) . '</code></p>'
        . '<form method="post" action="index.php?r=mfa_atur">' . csrfin() . '<input type="hidden" name="a" value="mfa_aktif">' . $isiForm
        . '<div class="row"><button>Aktifkan</button></div></form></div>';
}

function v_home(array $u): string
{
    $all = db()->query(
        'SELECT p.*,u.nama pemohon,(SELECT MAX(r.created_at) FROM riwayat r WHERE r.proposal_id=p.id) terakhir
         FROM proposal p JOIN users u ON u.id=p.pemohon_id ORDER BY p.id DESC'
    )->fetchAll();
    $rows = array_values(array_filter($all, fn($x) => can_view($u, $x)));
    $perlu = array_values(array_filter($rows, fn($x) => (bool)avail($u, $x)));
    $todo = count($perlu);
    $done = count(array_filter($rows, fn($x) => $x['status'] === 'SETUJU_DIR'));

    $q = mb_strtolower((string)($_GET['q'] ?? ''));
    $s = $_GET['s'] ?? '';
    $hanyaPerlu = ($_GET['t'] ?? '') === '1';
    $list = array_filter(
        $rows,
        fn($x) => ($q === '' || str_contains(mb_strtolower($x['judul']), $q))
            && (!isset(STATUS[$s]) || $x['status'] === $s)
            && (!$hanyaPerlu || avail($u, $x))
    );

    $h = '<h2>Dashboard ' . e(ROLE[$u['role']]) . '</h2>';

    // Apa yang harus dikerjakan sekarang: paling atas, supaya tidak perlu mencari di tabel
    if ($perlu) {
        $h .= '<div class="notice aksi-bar" role="status"><b>' . $todo . ' proposal menunggu tindakan Anda</b><ul>';
        foreach (array_slice($perlu, 0, 5) as $x) {
            $h .= '<li><a href="index.php?r=view&amp;id=' . (int)$x['id'] . '">' . e($x['judul']) . '</a> <span class="muted">— ' . e(LANGKAH[$x['status']][1]) . '</span></li>';
        }
        $h .= '</ul>' . ($todo > 5 ? '<a href="index.php?t=1">Lihat semua ' . $todo . ' proposal yang perlu tindakan</a>' : '') . '</div>';
    }

    $h .= '<div class="stats">'
        . '<div class="stat">Total<b>' . count($rows) . '</b></div>'
        . '<a class="stat stat-link" href="index.php?t=1">Perlu tindakan Anda<b>' . $todo . '</b></a>'
        . '<div class="stat">Sedang diproses<b>' . (count($rows) - $todo - $done) . '</b></div>'
        . '<div class="stat">Disetujui Direktur<b>' . $done . '</b></div>'
        . '</div>';

    if (can_create($u)) {
        $h .= '<div class="tiles">'
            . '<a class="tile" href="index.php?r=gen&amp;j=PENELITIAN"><b>＋ Isi Form Proposal</b><span class="muted">Isi data di formulir (identitas Anda terisi otomatis dari proposal terakhir), unggah DOCX, lalu ajukan. Untuk Penelitian atau PkM.</span></a>'
            . '<a class="tile" href="index.php?r=ajukan&amp;j=PENELITIAN"><b>＋ Unggah File Proposal</b><span class="muted">Sudah punya file proposal lengkap? Unggah PDF/DOCX, sistem membaca isinya, Anda memeriksa lalu mengajukan.</span></a>'
            . '</div>';
    } elseif (!in_array($u['role'], ['kaprodi', 'pdi', 'kepala_ppm', 'direktur'], true)) {
        $h .= '<div class="notice">Akun ini belum punya aktivitas SOP di aplikasi; hanya dapat melihat proposal pada tahap PPM.</div>';
    }

    $h .= '<div class="card"><form method="get" class="row cari-form" role="search">'
        . '<label class="sr" for="fs">Filter status</label><select id="fs" name="s" class="pilih-status"><option value="">Semua status</option>';
    foreach (STATUS as $k => $l) {
        $h .= '<option value="' . $k . '"' . ($s === $k ? ' selected' : '') . '>' . e($l) . '</option>';
    }
    $h .= '</select><label class="sr" for="fq">Cari judul</label><input id="fq" name="q" value="' . e($_GET['q'] ?? '') . '" placeholder="Cari judul" maxlength="200" class="cari">'
        . ($hanyaPerlu ? '<input type="hidden" name="t" value="1">' : '')
        . '<button class="light">Cari</button>'
        . ($hanyaPerlu ? '<a class="btn gray" href="index.php">Tampilkan semua</a>' : '')
        . '</form>';

    if (!$list) {
        $kosong = !$rows && can_create($u)
            ? '<p>Belum ada proposal. Mulai dengan <a href="index.php?r=gen&amp;j=PENELITIAN">mengisi form proposal</a>; setelah diajukan, posisi dan langkah berikutnya akan tampil di sini.</p>'
            : '<p class="muted">Tidak ada proposal yang cocok.</p>';
        return $h . $kosong . '</div>';
    }

    $h .= '<table class="daftar"><thead><tr><th scope="col">Proposal</th><th scope="col">Posisi saat ini</th><th scope="col">Terakhir diperbarui</th></tr></thead><tbody>';
    foreach ($list as $r) {
        $od = $r['status'] === 'DIAJUKAN' && due($r['diajukan_at'], SLA_HARI) < date('Y-m-d');
        $h .= '<tr>'
            . '<td data-label="Proposal"><a href="index.php?r=view&amp;id=' . (int)$r['id'] . '"><b>' . e($r['judul']) . '</b></a>'
            . '<br><span class="muted">' . e($r['jenis']) . ' · ' . e($r['pemohon']) . '</span></td>'
            . '<td data-label="Posisi saat ini">' . badge($r['status'])
            . ($od ? ' <span class="st tel">lewat batas reviu</span>' : '')
            . (avail($u, $r) ? ' <span class="st aksi">perlu tindakan Anda</span>' : '')
            . '<br><span class="muted">Sekarang di: ' . e(LANGKAH[$r['status']][0]) . '</span></td>'
            . '<td data-label="Terakhir diperbarui" class="muted">' . e(tgl_wib($r['terakhir'] ?: $r['created_at'])) . '</td>'
            . '</tr>';
    }

    return $h . '</tbody></table></div>';
}

// --- Komponen Formulir ---
/**
 * Satu isian formulir. $a: req (wajib), half (separuh lebar), min/pattern/inputmode (validasi di browser,
 * supaya pesan salah muncul tepat di samping isian). Server tetap memvalidasi ulang.
 */
function fld(string $n, string $l, $v, int $rw = 0, ?array $op = null, string $type = 'text', string $hint = '', array $a = []): string
{
    $req = !empty($a['req']);
    $id = 'i_' . $n;
    $hid = $hint !== '' ? ' aria-describedby="' . $id . '_h"' : '';
    $h = '<div class="field ' . (!empty($a['half']) ? 'half' : 'full') . '"><label for="' . $id . '">' . e($l)
        . ($req ? ' <span class="wajib" title="wajib diisi">*</span>' : ' <span class="opsional">(opsional)</span>') . '</label>';

    if ($op) {
        $h .= '<select id="' . $id . '" name="' . $n . '"' . ($req ? ' required' : '') . $hid . '><option value="">— pilih —</option>';
        foreach ($op as $o) {
            $h .= '<option' . ((string)$v === $o ? ' selected' : '') . '>' . e($o) . '</option>';
        }
        $h .= '</select>';
    } elseif ($rw) {
        $h .= '<textarea id="' . $id . '" name="' . $n . '" rows="' . $rw . '" maxlength="5000"' . ($req ? ' required' : '') . $hid . '>' . e($v) . '</textarea>';
    } else {
        $h .= '<input id="' . $id . '" type="' . $type . '" name="' . $n . '" maxlength="' . (int)($a['max'] ?? 200) . '" value="' . e($v) . '"'
            . ($req ? ' required' : '')
            . (isset($a['min']) ? ' min="' . (int)$a['min'] . '"' : '')
            . (isset($a['minlength']) ? ' minlength="' . (int)$a['minlength'] . '"' : '')
            . (isset($a['pattern']) ? ' pattern="' . e($a['pattern']) . '"' : '')
            . (isset($a['inputmode']) ? ' inputmode="' . e($a['inputmode']) . '"' : '')
            . (isset($a['title']) ? ' title="' . e($a['title']) . '"' : '')
            . $hid . '>';
    }

    return $h . ($hint !== '' ? '<small class="hint" id="' . $id . '_h">' . e($hint) . '</small>' : '') . '</div>';
}

/** Judul bagian pada formulir panjang, supaya pengguna tahu sedang di bagian mana. */
function bagian(string $no, string $judul, string $ket = ''): string
{
    return '<div class="full bagian"><h4><span class="no">' . e($no) . '</span> ' . e($judul) . '</h4>'
        . ($ket !== '' ? '<p class="muted">' . $ket . '</p>' : '') . '</div>';
}

/**
 * Blok masukan "Anggota tim": satu tabel (tanpa JavaScript), kolom Nama/NIP-NPM/Bidang terpisah —
 * sesuai kolom tabel "Nama dan Gelar Akademik · NIP/NPM · Bidang Ilmu/Kelas" pada dokumen default.docx.
 * Jumlah baris 1–ANGGOTA_MAKS, diatur lewat tombol "+ Tambah anggota" / "− Kurangi anggota" yang
 * mem-posting ulang formulir (input tersembunyi "an_n" membawa jumlah baris saat ini).
 *
 * $v adalah nilai lama berformat "nama, NIP/NPM, bidang" satu per baris (dipecah lagi oleh pecah_anggota()).
 * $post, bila diberikan (redisplay setelah submit gagal atau klik tombol tambah/kurangi), dipakai apa
 * adanya per kolom supaya isian yang salah/ditolak validasi tidak hilang dan tidak perlu diketik ulang.
 */
function fld_anggota(string $v, ?array $post = null): string
{
    if ($post !== null) {
        $n = anggota_n($post) + (isset($post['an_tambah']) ? 1 : (isset($post['an_kurang']) ? -1 : 0));
        $n = max(1, min(ANGGOTA_MAKS, $n));
        $rows = null;
    } else {
        $rows = array_map('pecah_anggota', baris($v));
        $n = max(1, min(ANGGOTA_MAKS, count($rows) ?: 1));
    }

    $h = '<div class="field full anggota"><p class="muted">Opsional, maksimal ' . ANGGOTA_MAKS . ' orang. Tombol di bawah tabel menambah atau mengurangi baris; isian lain tidak hilang.</p>'
        . '<div class="anggota-scroll"><table class="anggota-tbl"><thead><tr>'
        . '<th scope="col">No</th><th scope="col">Nama (dan gelar)</th><th scope="col">NIP/NPM</th><th scope="col">Bidang/Kelas</th></tr></thead><tbody>';

    for ($i = 1; $i <= $n; $i++) {
        if ($post !== null) {
            $nama = (string)($post['an_nama_' . $i] ?? '');
            $nip = (string)($post['an_nip_' . $i] ?? '');
            $bidang = (string)($post['an_bidang_' . $i] ?? '');
        } else {
            [$nama, $nip, $bidang] = $rows[$i - 1] ?? ['', '', ''];
        }

        $h .= '<tr><td>' . $i . '.</td>'
            . '<td><input name="an_nama_' . $i . '" aria-label="Nama anggota ' . $i . '" maxlength="150" placeholder="Nama anggota ' . $i . '" value="' . e($nama) . '"></td>'
            . '<td><input name="an_nip_' . $i . '" aria-label="NIP/NPM anggota ' . $i . '" maxlength="30" placeholder="NIP/NPM" value="' . e($nip) . '"></td>'
            . '<td><select name="an_bidang_' . $i . '" aria-label="Bidang/Kelas anggota ' . $i . '"><option value="">— pilih —</option>';
        foreach (BIDANG_ANGGOTA as $o) {
            $h .= '<option' . ($bidang === $o ? ' selected' : '') . '>' . e($o) . '</option>';
        }
        $h .= '</select></td></tr>';
    }

    $h .= '</tbody></table></div>'
        . '<input type="hidden" name="an_n" value="' . $n . '">'
        . '<div class="row">'
        . ($n < ANGGOTA_MAKS
            ? '<button type="submit" name="an_tambah" value="1" class="gray" formnovalidate>+ Tambah anggota</button>'
            : '<span class="muted">Sudah mencapai batas maksimal ' . ANGGOTA_MAKS . ' anggota.</span>')
        . ($n > 1 ? '<button type="submit" name="an_kurang" value="1" class="gray" formnovalidate>− Kurangi anggota</button>' : '')
        . '</div></div>';

    return $h;
}

function meta_block(string $j, array $d, int $pid): string
{
    $p = db();
    $t = $p->prepare('SELECT * FROM tema WHERE jenis=?');
    $t->execute([$j]);

    $h = fld('judul', 'Judul', $d['judul'] ?? '', 0, null, 'text', 'Antara 10 dan 200 karakter. Judul yang sama untuk jenis yang sama tidak bisa diajukan dua kali.', ['req' => true, 'minlength' => 10])
        . '<div class="field half"><label for="i_tema">Tema ' . ($j === 'PKM' ? 'RIPkM' : 'RIP') . ' <span class="wajib" title="wajib diisi">*</span></label>'
        . '<select id="i_tema" name="tema_id" required aria-describedby="i_tema_h"><option value="">— pilih —</option>';

    foreach ($t->fetchAll() as $r) {
        $h .= '<option value="' . $r['id'] . '"' . ((int)($d['tema_id'] ?? 0) === (int)$r['id'] ? ' selected' : '') . '>' . e($r['nama']) . '</option>';
    }

    $h .= '</select><small class="hint" id="i_tema_h">Kaprodi memeriksa kesesuaian tema ini.</small></div>'
        . fld('lama', 'Lama kegiatan (minggu)', $d['lama'] ?? '', 0, null, 'number', 'Bilangan bulat 1–52.', ['req' => true, 'half' => true, 'min' => 1, 'inputmode' => 'numeric'])
        . fld('biaya', 'Biaya (Rp)', $d['biaya'] ?? '', 0, null, 'number', 'Angka saja tanpa titik atau koma. Contoh: 15000000 berarti Rp 15.000.000.', ['req' => true, 'half' => true, 'min' => 1, 'inputmode' => 'numeric']);

    if ($j === 'PKM') {
        $o = $p->prepare("SELECT id,judul FROM proposal WHERE jenis='PENELITIAN' AND pemohon_id=? AND status NOT IN('DRAFT','DIAJUKAN','REVISI')");
        $o->execute([$pid]);
        $o = $o->fetchAll();

        $h .= '<div class="field half"><label for="i_dasar">Dasar penelitian <span class="wajib" title="wajib diisi">*</span></label><select id="i_dasar" name="dasar_id" required aria-describedby="i_dasar_h"><option value="">— pilih —</option>';
        foreach ($o as $r) {
            $h .= '<option value="' . $r['id'] . '"' . ((int)($d['dasar_id'] ?? 0) === (int)$r['id'] ? ' selected' : '') . '>' . e($r['judul']) . '</option>';
        }
        $h .= '</select><small class="hint' . ($o ? '' : ' hint-warn') . '" id="i_dasar_h">'
            . ($o ? 'Pilih penelitian Anda yang sudah disetujui Kaprodi.' : 'Belum ada penelitian Anda yang disetujui Kaprodi, jadi PkM belum bisa diajukan. Ajukan penelitiannya lebih dulu.')
            . '</small></div>';
    }

    return $h;
}

function errbox(array $err): string
{
    return $err
        ? '<div class="notice err" role="alert"><b>' . (count($err) > 1 ? 'Ada ' . count($err) . ' hal yang perlu diperbaiki:' : 'Ada yang perlu diperbaiki:') . '</b><ul>'
            . implode('', array_map(fn($m) => '<li>' . e($m) . '</li>', $err)) . '</ul></div>'
        : '';
}

/** Teks bantu di dekat tombol: bedanya "Simpan draf" dan "Ajukan", supaya tidak salah mengira sudah terkirim. */
function bantuan_tombol(): string
{
    return '<p class="muted full"><b>Simpan sebagai draf</b>: tersimpan di akun Anda, belum dilihat Kaprodi, bisa diubah kapan saja. '
        . '<b>Ajukan ke Kaprodi</b>: langsung dikirim dan batas reviu Kaprodi mulai dihitung (' . SLA_HARI . ' hari kerja).</p>';
}

// --- Halaman Pengajuan, Pembuatan & Reviu ---
function toggle_jenis(string $r, string $j): string
{
    return '<div class="row" role="group" aria-label="Jenis proposal">'
        . '<a class="btn ' . ($j === 'PENELITIAN' ? '' : 'gray') . '" href="index.php?r=' . $r . '&amp;j=PENELITIAN"' . ($j === 'PENELITIAN' ? ' aria-current="true"' : '') . '>Penelitian</a>'
        . '<a class="btn ' . ($j === 'PKM' ? '' : 'gray') . '" href="index.php?r=' . $r . '&amp;j=PKM"' . ($j === 'PKM' ? ' aria-current="true"' : '') . '>PkM</a></div>';
}

function v_ajukan(string $j, array $err): string
{
    return '<div class="card"><a href="index.php">← Kembali ke dashboard</a><h3>Unggah file proposal ' . e($j === 'PKM' ? 'PkM' : 'Penelitian') . '</h3>'
        . toggle_jenis('ajukan', $j)
        . errbox($err)
        . '<div class="two">'
        . '<form method="post" action="index.php" enctype="multipart/form-data" class="field">'
        . csrfin()
        . '<input type="hidden" name="a" value="upload"><input type="hidden" name="jenis" value="' . e($j) . '">'
        . '<b>Sudah punya file proposal</b><span class="muted">Sistem membaca isi file dan mengisikannya ke formulir. Hasil bacaan bisa salah, jadi Anda memeriksa dan memperbaikinya sebelum mengajukan.</span>'
        . '<label for="f_prop_u">File proposal</label><small class="hint" id="f_prop_u_h">PDF atau DOCX · maksimal ' . MAKS_MB . ' MB</small>'
        . '<input id="f_prop_u" type="file" name="f_prop" accept=".pdf,.docx" required aria-describedby="f_prop_u_h"><button>Unggah dan baca isinya</button></form>'
        . '<div class="field"><b>Belum punya proposal</b><span class="muted">Isi data pengajuan di formulir, unggah proposal DOCX, lalu ajukan ke Kaprodi. Identitas Anda terisi otomatis dari proposal terakhir.</span>'
        . '<a class="btn light" href="index.php?r=gen&amp;j=' . e($j) . '">Isi form proposal</a></div>'
        . '</div></div>';
}

function v_gen(array $u, string $j, array $d, array $err, ?array $x): string
{
    $id = (int)($x['id'] ?? 0);
    $pid = $x ? (int)$x['pemohon_id'] : (int)$u['id'];
    $kirim = $_SERVER['REQUEST_METHOD'] === 'POST';

    // Identitas ketua dipakai ulang dari proposal terakhir (hanya untuk proposal baru dan formulir yang belum diposkan)
    $info = '';
    if (!$id && !$kirim) {
        [$idn, $tgl] = identitas_terakhir((int)$u['id']);
        if ($idn) {
            $d = $idn + $d;
            $info = '<div class="notice full">Jabatan, kelompok keilmuan, telp, dan e-mail diisi otomatis dari proposal Anda tanggal <b>' . e(substr((string)$tgl, 0, 10)) . '</b>. Periksa dulu apakah masih terbaru, ubah bila perlu.</div>';
        }
    }

    $h = '<div class="card"><a href="index.php">← Kembali ke dashboard</a><h3>' . ($id ? 'Ubah' : 'Buat') . ' Proposal ' . e($j === 'PKM' ? 'PkM' : 'Penelitian') . '</h3>'
        . (!$id ? toggle_jenis('gen', $j) : '')
        . errbox($err)
        . ($err ? '<div class="notice warn">Isian Anda masih ada di formulir di bawah. Hanya <b>file proposal</b> yang perlu dipilih ulang, karena browser tidak menyimpan file.</div>' : '');

    $h .= '<form method="post" action="index.php" enctype="multipart/form-data" class="form">'
        . csrfin()
        . '<input type="hidden" name="a" value="gen"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="jenis" value="' . e($j) . '">'
        . '<p class="muted full">Tanda <span class="wajib">*</span> berarti wajib diisi. Ada 5 bagian: data utama, identitas ketua, isi proposal, anggota tim, dan file.</p>'
        . bagian('1', 'Data utama')
        . meta_block($j, $d, $pid)
        . bagian('2', 'Identitas ketua tim')
        . $info;

    $sudah3 = false;
    foreach (FIELDS[$j] as $f) {
        if (!$sudah3 && in_array($f[0], ['jenis_pen', 'cpl'], true)) {
            $h .= bagian('3', 'Isi proposal');
            $sudah3 = true;
        }
        if ($f[0] === 'anggota') {
            $h .= bagian('4', 'Anggota tim') . fld_anggota($d['anggota'] ?? '', $kirim ? $_POST : null);
            continue;
        }

        $kolom = [
            'req'       => $f[4] ?? true,
            'half'      => in_array($f[0], FIELD_IDENTITAS, true),
            'max'       => in_array($f[0], ['jabatan', 'kelompok', 'email'], true) ? 100 : 200,
        ];
        $type = 'text';
        if ($f[0] === 'email') {
            $type = 'email';
        } elseif ($f[0] === 'telp') {
            $type = 'tel';
            $kolom += ['pattern' => '(\+62|08)[0-9]{8,12}', 'title' => 'Diawali 08 atau +62, tanpa spasi. Contoh: 081234567890', 'inputmode' => 'tel'];
        }
        $h .= fld('f_' . $f[0], $f[1], $d[$f[0]] ?? '', $f[2], $f[3] ?? null, $type, $f[5] ?? '', $kolom);
    }

    $h .= bagian('5', 'File proposal')
        . '<div class="field full"><label for="f_prop">File proposal' . ($id ? ' <span class="opsional">(kosongkan bila tidak diganti)</span>' : ' <span class="wajib" title="wajib diisi">*</span>') . '</label>'
        . '<small class="hint" id="f_prop_h">Hanya DOCX · maksimal ' . MAKS_MB . ' MB</small>'
        . '<input id="f_prop" type="file" name="f_prop" accept=".docx"' . ($id ? '' : ' required') . ' aria-describedby="f_prop_h"></div>';

    return $h . bantuan_tombol()
        . '<div class="full row"><button name="go" value="draf" class="gray">Simpan sebagai draf</button><button name="go" value="ajukan">Ajukan ke Kaprodi</button></div></form></div>';
}

function v_review(string $j, array $d, array $err, ?array $sc, string $nama, ?array $x): string
{
    $id = (int)($x['id'] ?? 0);
    $pid = $x ? (int)$x['pemohon_id'] : (int)$_SESSION['uid'];

    $h = '<div class="card"><a href="index.php">← Kembali ke dashboard</a><h3>' . ($id ? 'Ubah' : 'Periksa hasil bacaan') . ' · ' . e($j === 'PKM' ? 'PkM' : 'Penelitian') . '</h3>' . errbox($err);

    if ($sc) {
        $h .= '<div class="notice ' . ($sc['ok'] ? '' : 'warn') . '">File: <b>' . e($nama) . '</b>. '
            . ($sc['ok']
                ? 'Kolom di bawah terisi dari hasil pembacaan otomatis dan bisa salah. Periksa satu per satu dan perbaiki bila perlu.'
                : 'Teks file tidak terbaca otomatis (PDF hasil pindai/gambar, atau pdftotext tidak terpasang). Isi kolom secara manual.')
            . '</div>'
            . ($sc['teks'] ? '<details><summary class="muted">Cuplikan teks terbaca</summary><pre class="ex">' . e($sc['teks']) . '</pre></details>' : '');
    }

    $h .= '<form method="post" action="index.php" enctype="multipart/form-data" class="form">'
        . csrfin()
        . '<input type="hidden" name="a" value="review"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="jenis" value="' . e($j) . '">'
        . '<p class="muted full">Tanda <span class="wajib">*</span> berarti wajib diisi.</p>'
        . meta_block($j, $d, $pid);

    if ($id) {
        $h .= '<div class="field full"><label for="f_prop">Ganti file proposal <span class="opsional">(opsional)</span></label><small class="hint" id="f_prop_h">PDF atau DOCX · maksimal ' . MAKS_MB . ' MB</small><input id="f_prop" type="file" name="f_prop" accept=".pdf,.docx" aria-describedby="f_prop_h"></div>';
    }

    return $h . bantuan_tombol()
        . '<div class="full row"><button name="go" value="draf" class="gray">Simpan sebagai draf</button><button name="go" value="ajukan">Data benar, ajukan ke Kaprodi</button></div></form></div>';
}

// --- Halaman Detail & Riwayat Proposal ---
const KONSEKUENSI = [
    'ajukan'     => 'Proposal dikirim ke Kaprodi. Selama dalam reviu, proposal tidak bisa diubah.',
    'setujui'    => 'Tema dinyatakan sesuai. Pemohon diminta melengkapi berkas bertanda TTE.',
    'kembalikan' => 'Proposal dikembalikan ke pemohon beserta catatan Anda untuk direvisi.',
    'terima'     => 'Berkas dinyatakan lengkap dan nomor proposal dibuat.',
    'kurang'     => 'Berkas dikembalikan ke pemohon beserta catatan Anda. Pemohon harus mengunggah ulang berkas TTE.',
    'teruskan'   => 'Proposal diteruskan ke Direktur untuk diputuskan.',
    'acc'        => 'Proposal dinyatakan disetujui Direktur. Aplikasi tidak menyediakan pembatalan setelah ini.',
    'tolak'      => 'Proposal ditandai dikembalikan Direktur. Aplikasi belum menyediakan alur perbaikan setelah ini.',
];

/** Halaman "Yakin?" sebelum tindakan yang tidak bisa dibatalkan di aplikasi. */
function v_konfirmasi(array $x, string $ak, string $catatan): string
{
    $id = (int)$x['id'];

    return '<div class="card"><h3>Yakin ingin melanjutkan?</h3>'
        . '<p><b>' . e(ACT[$ak][0]) . '</b><br>untuk proposal <b>' . e($x['judul']) . '</b></p>'
        . '<div class="notice warn">' . e(KONSEKUENSI[$ak] ?? '') . '</div>'
        . (trim($catatan) !== '' ? '<p class="muted">Catatan yang akan dikirim:</p><blockquote class="cat">' . nl2br(e(trim($catatan))) . '</blockquote>' : '')
        . '<form method="post" action="index.php" class="row">'
        . csrfin()
        . '<input type="hidden" name="a" value="act"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="aksi" value="' . e($ak) . '">'
        . '<input type="hidden" name="catatan" value="' . e($catatan) . '"><input type="hidden" name="ya" value="1">'
        . '<button class="' . e(ACT[$ak][1]) . '">Ya, ' . e(ACT[$ak][0]) . '</button>'
        . '<a class="btn gray" href="index.php?r=view&amp;id=' . $id . '">Batal, kembali</a></form></div>';
}

function v_view(array $u, array $x, string $err = ''): string
{
    $id = (int)$x['id'];
    $p = db();
    $idx = [
        'DRAFT'       => 0,
        'DIAJUKAN'    => 1,
        'REVISI'      => 1,
        'DISETUJUI'   => 2,
        'DI_PPM'      => 3,
        'PPM_TERIMA'  => 3,
        'DI_DIREKTUR' => 4,
        'KEMBALI_DIR' => 5,
        'SETUJU_DIR'  => 6,
    ][$x['status']];

    $rw = $p->prepare('SELECT r.*,u.nama FROM riwayat r JOIN users u ON u.id=r.aktor_id WHERE proposal_id=? ORDER BY r.id');
    $rw->execute([$id]);
    $riwayat = $rw->fetchAll();
    $terakhir = $riwayat ? end($riwayat) : null;

    $h = '<div class="card"><a href="index.php">← Kembali ke dashboard</a><h3>' . e($x['judul']) . '</h3>'
        . '<dl class="meta">'
        . '<div><dt>Jenis</dt><dd>' . e($x['jenis']) . '</dd></div>'
        . ($x['nomor'] ? '<div><dt>Nomor</dt><dd>' . e($x['nomor']) . '</dd></div>' : '')
        . '<div><dt>Pemohon</dt><dd>' . e($x['pemohon']) . '</dd></div>'
        . '<div><dt>Prodi</dt><dd>' . e($x['prodi']) . '</dd></div>'
        . '<div><dt>Tema</dt><dd>' . e($x['tema']) . '</dd></div>'
        . '<div><dt>Lama</dt><dd>' . (int)$x['lama_minggu'] . ' minggu</dd></div>'
        . '<div><dt>Biaya</dt><dd>Rp ' . number_format((int)$x['biaya'], 0, ',', '.') . '</dd></div>'
        . ($x['dasar'] ? '<div><dt>Dasar</dt><dd>' . e($x['dasar']) . '</dd></div>' : '')
        . '</dl>'
        . ($err ? '<div class="notice err" role="alert">' . e($err) . '</div>' : '');

    // Posisi dan langkah berikutnya, dengan bahasa biasa
    [$pegang, $tunggu] = LANGKAH[$x['status']];
    $h .= '<div class="posisi"><div class="posisi-badge">' . badge($x['status']) . '</div>'
        . '<p><b>Sekarang di: ' . e($pegang) . '</b><br>' . e($tunggu) . '</p>'
        . '<p class="muted">'
        . ($x['status'] === 'DIAJUKAN' ? 'Batas reviu Kaprodi: <b>' . e(tgl_hari(due($x['diajukan_at'], SLA_HARI))) . '</b> (' . SLA_HARI . ' hari kerja sejak diajukan). ' : '')
        . 'Terakhir diperbarui: ' . e(tgl_wib($terakhir['created_at'] ?? $x['created_at'])) . '. Halaman ini selalu menampilkan status terbaru.</p></div>';

    // Catatan pengembalian ditampilkan menonjol, bukan terkubur di riwayat
    $kembali = ['REVISI' => 'kembalikan', 'DISETUJUI' => 'kurang', 'KEMBALI_DIR' => 'tolak'][$x['status']] ?? null;
    if ($kembali && $terakhir && $terakhir['aksi'] === $kembali) {
        $h .= '<div class="notice err catatan-box"><b>Catatan dari ' . e($terakhir['nama']) . ' (' . e(tgl_wib($terakhir['created_at'])) . '):</b>'
            . '<blockquote class="cat">' . nl2br(e((string)$terakhir['catatan'])) . '</blockquote></div>';
    }

    $h .= '<ol class="progress" aria-label="Tahap proposal">';
    foreach (['Draf', 'Reviu Kaprodi', 'Lengkapi berkas', 'Pemeriksaan PPM', 'Ke Direktur', 'Keputusan Direktur'] as $i => $l) {
        $h .= '<li class="step ' . ($i < $idx ? 'done' : ($i === $idx ? 'cur' : '')) . '"' . ($i === $idx ? ' aria-current="step"' : '') . '>'
            . e($l) . ($i < $idx ? '<span class="sr"> (selesai)</span>' : ($i === $idx ? '<span class="sr"> (tahap sekarang)</span>' : '')) . '</li>';
    }
    $h .= '</ol>';

    // Ringkasan isi proposal: dipakai Kaprodi/pereviu untuk menelaah tanpa membuka berkas dulu
    $isi = $x['isi'] !== null ? (json_decode((string)$x['isi'], true) ?: []) : null;
    if ($isi) {
        $h .= '<h4>Ringkasan isi proposal</h4><dl class="isi">';
        foreach (FIELDS[$x['jenis']] as $f) {
            $v = trim((string)($isi[$f[0]] ?? ''));
            if ($v === '') {
                continue;
            }
            $h .= '<dt>' . e($f[1]) . '</dt><dd>';
            if ($f[0] === 'anggota') {
                $h .= '<table class="anggota-tbl"><thead><tr><th scope="col">Nama</th><th scope="col">NIP/NPM</th><th scope="col">Bidang/Kelas</th></tr></thead><tbody>';
                foreach (baris($v) as $b) {
                    [$na, $ni, $bi] = pecah_anggota($b);
                    $h .= '<tr><td>' . e($na) . '</td><td>' . e($ni) . '</td><td>' . e($bi) . '</td></tr>';
                }
                $h .= '</tbody></table>';
            } elseif ($f[0] === 'luaran') {
                $h .= '<ul>';
                foreach (baris($v) as $b) {
                    $h .= '<li>' . e($b) . '</li>';
                }
                $h .= '</ul>';
            } else {
                $h .= nl2br(e($v));
            }
            $h .= '</dd>';
        }
        $h .= '</dl>';
    } elseif ($isi === null) {
        $h .= '<p class="muted">Proposal ini diajukan lewat unggah file. Isinya ada di berkas di bawah.</p>';
    }

    $b = $p->prepare('SELECT * FROM berkas WHERE proposal_id=? ORDER BY tipe,versi DESC');
    $b->execute([$id]);
    $h .= '<h4>Berkas</h4><table class="berkas"><tbody>';
    foreach ($b->fetchAll() as $r) {
        $h .= '<tr>'
            . '<td data-label="Jenis">' . e(TIPE[$r['tipe']]) . ' v' . $r['versi'] . '</td>'
            . '<td data-label="Berkas"><a href="index.php?r=file&amp;id=' . $r['id'] . '">' . e($r['nama_asli']) . '</a></td>'
            . '<td data-label="Diunggah" class="muted">' . e(tgl_wib($r['created_at'])) . '</td>'
            . '</tr>';
    }
    $h .= '</tbody></table>';

    if (owner_ok($u, $x) && in_array($x['status'], ['DRAFT', 'REVISI'], true)) {
        $h .= '<div class="row"><a class="btn light" href="index.php?r=edit&amp;id=' . $id . '">Ubah data / ganti file</a></div>';
    }

    $av = avail($u, $x);
    if ($av) {
        $h .= '<h4>Tindakan Anda</h4><form method="post" action="index.php" enctype="multipart/form-data" class="field">'
            . csrfin()
            . '<input type="hidden" name="a" value="act"><input type="hidden" name="id" value="' . $id . '">';

        if (in_array('serahkan', $av, true)) {
            $h .= '<div class="notice warn">Lengkapi berkas lalu serahkan ke PPM.</div>'
                . '<label for="f_tte">Proposal bertanda TTE pemohon + Kaprodi <span class="wajib">*</span></label><small class="hint" id="f_tte_h">Hanya PDF · maksimal ' . MAKS_MB . ' MB</small><input id="f_tte" type="file" name="f_tte" accept=".pdf" aria-describedby="f_tte_h">'
                . '<label for="f_lain">Berkas pendukung lain <span class="opsional">(opsional)</span></label><small class="hint" id="f_lain_h">PDF atau DOCX · maksimal ' . MAKS_MB . ' MB</small><input id="f_lain" type="file" name="f_lain" accept=".pdf,.docx" aria-describedby="f_lain_h">';
        }

        if (array_diff($av, ['ajukan', 'serahkan'])) {
            $h .= '<label for="catatan">Catatan / arahan / alasan <span class="opsional">(wajib bila mengembalikan; akan dibaca pemohon)</span></label><textarea id="catatan" name="catatan" rows="3" maxlength="1000"></textarea>';
        }

        $h .= '<div class="row">';
        foreach ($av as $a) {
            $h .= '<button name="aksi" value="' . $a . '" class="' . ACT[$a][1] . '">' . e(ACT[$a][0]) . '</button>';
        }
        $h .= '</div>'
            . '<p class="muted">' . (array_diff($av, ['serahkan']) ? 'Sebelum tindakan dijalankan, Anda akan diminta memastikan dulu.' : '') . '</p></form>';
    }

    $h .= '<h4>Riwayat</h4><div class="hist">';
    foreach ($riwayat as $q) {
        $h .= '<div><b>' . e($q['nama']) . ' · ' . e(ACT[$q['aksi']][0] ?? $q['aksi']) . '</b><small>'
            . e(tgl_wib($q['created_at'])) . ' · status menjadi: ' . e(STATUS[$q['ke']] ?? $q['ke']) . '</small>'
            . ($q['catatan'] ? '<blockquote class="cat">' . nl2br(e($q['catatan'])) . '</blockquote>' : '')
            . '</div>';
    }

    return $h . '</div></div>';
}

/** Halaman ramah saat token formulir tidak cocok (sesi habis atau halaman terlalu lama dibuka). */
function v_sesi_habis(bool $login): string
{
    return '<div class="card"><h3>Halaman sudah kedaluwarsa</h3>'
        . '<p>Formulir ini dibuka terlalu lama, atau sesi Anda sudah berakhir, jadi permintaan tidak diproses demi keamanan. '
        . ($login ? 'Muat ulang halaman masuk lalu coba lagi.' : 'Isian di formulir sebelumnya <b>belum tersimpan</b>. Buka kembali halaman tadi dan isi ulang; lain kali gunakan <b>Simpan sebagai draf</b> bila akan meninggalkan formulir cukup lama.')
        . '</p><div class="row"><a class="btn" href="index.php">' . ($login ? 'Muat ulang' : 'Kembali ke dashboard') . '</a></div></div>';
}
