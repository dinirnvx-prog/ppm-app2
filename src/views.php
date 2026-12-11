<?php

// --- Helper Form & Layout Utama ---
function csrfin(): string
{
    return '<input type="hidden" name="t" value="' . csrf() . '">';
}

function layout(string $title, string $body, ?array $u, string $flash = ''): void
{
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'
        . e($title) . ' | PPM</title><link rel="stylesheet" href="style.css"></head><body' . ($u ? '' : ' class="auth"') . '><div class="app">';

    if ($u) {
        $r = $_GET['r'] ?? 'home';
        $j = $_GET['j'] ?? '';
        $n = [
            ['Dashboard', 'index.php', in_array($r, ['home', 'view', 'edit', 'file'], true)],
        ];

        if (can_create($u)) {
            $n[] = ['Buat Proposal', 'index.php?r=gen&j=PENELITIAN', $r === 'gen'];
            $n[] = ['Ajukan Penelitian', 'index.php?r=ajukan&j=PENELITIAN', in_array($r, ['ajukan', 'review'], true) && $j !== 'PKM'];
            $n[] = ['Ajukan PkM', 'index.php?r=ajukan&j=PKM', $r === 'ajukan' && $j === 'PKM'];
        }

        echo '<aside class="side"><div class="brand"><img src="logo.png" alt="Logo Politeknik Siber dan Sandi Negara" width="64" height="62">PPM<small>Poltek SSN · Pengajuan Proposal</small></div><nav>';
        foreach ($n as [$l, $hr, $on]) {
            echo '<a href="' . e($hr) . '"' . ($on ? ' class="on"' : '') . '>' . e($l) . '</a>';
        }
        echo '</nav><form method="post" action="index.php" class="me">'
            . csrfin()
            . '<input type="hidden" name="a" value="logout"><b>'
            . e($u['nama']) . '</b><span>' . e(ROLE[$u['role']]) . '</span><button>Keluar</button></form></aside>';
    }

    echo '<div class="content"><main>'
        . ($flash ? '<div class="notice">' . e($flash) . '</div>' : '')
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
        . '<button>Masuk</button></form>'
        . '</div></div>';
}

function v_home(array $u): string
{
    $all = db()->query('SELECT p.*,u.nama pemohon FROM proposal p JOIN users u ON u.id=p.pemohon_id ORDER BY p.id DESC')->fetchAll();
    $rows = array_values(array_filter($all, fn($x) => can_view($u, $x)));
    $todo = count(array_filter($rows, fn($x) => (bool)avail($u, $x)));
    $done = count(array_filter($rows, fn($x) => $x['status'] === 'SETUJU_DIR'));

    $q = mb_strtolower((string)($_GET['q'] ?? ''));
    $s = $_GET['s'] ?? '';
    $list = array_filter(
        $rows,
        fn($x) => ($q === '' || str_contains(mb_strtolower($x['judul']), $q))
            && (!isset(STATUS[$s]) || $x['status'] === $s)
    );

    $h = '<h2>Dashboard ' . e(ROLE[$u['role']]) . '</h2>'
        . '<div class="stats">'
        . '<div class="stat">Total<b>' . count($rows) . '</b></div>'
        . '<div class="stat">Perlu tindakan Anda<b>' . $todo . '</b></div>'
        . '<div class="stat">Sedang diproses<b>' . (count($rows) - $todo - $done) . '</b></div>'
        . '<div class="stat">Disetujui Direktur<b>' . $done . '</b></div>'
        . '</div>';

    if (can_create($u)) {
        $h .= '<div class="tiles tiga">'
            . '<a class="tile" href="index.php?r=gen&amp;j=PENELITIAN"><b>＋ Buat Proposal</b><span class="muted">Isi data, unggah proposal DOCX, lalu ajukan.</span></a>'
            . '<a class="tile" href="index.php?r=ajukan&amp;j=PENELITIAN"><b>＋ Ajukan Penelitian</b><span class="muted">Unggah file, dipindai, diperiksa, lalu diajukan.</span></a>'
            . '<a class="tile" href="index.php?r=ajukan&amp;j=PKM"><b>＋ Ajukan PkM</b><span class="muted">Wajib berdasar penelitian yang sudah disetujui.</span></a>'
            . '</div>';
    } elseif (!in_array($u['role'], ['kaprodi', 'pdi', 'kepala_ppm', 'direktur'], true)) {
        $h .= '<div class="notice">Akun ini belum punya aktivitas SOP di aplikasi; hanya dapat melihat proposal pada tahap PPM.</div>';
    }

    $h .= '<div class="card"><form method="get" class="row"><select name="s" class="pilih-status"><option value="">Semua status</option>';
    foreach (STATUS as $k => $l) {
        $h .= '<option value="' . $k . '"' . ($s === $k ? ' selected' : '') . '>' . e($l) . '</option>';
    }
    $h .= '</select><input name="q" value="' . e($_GET['q'] ?? '') . '" placeholder="Cari judul" maxlength="200" class="cari"><button class="light">Cari</button></form>';

    if (!$list) {
        return $h . '<p class="muted">Belum ada proposal.</p></div>';
    }

    $h .= '<table><tr><th>Judul</th><th>Jenis</th><th>Pemohon</th><th>Status</th><th></th></tr>';
    foreach ($list as $r) {
        $od = $r['status'] === 'DIAJUKAN' && due($r['diajukan_at'], SLA_HARI) < date('Y-m-d');
        $h .= '<tr>'
            . '<td><b>' . e($r['judul']) . '</b></td>'
            . '<td>' . e($r['jenis']) . '</td>'
            . '<td>' . e($r['pemohon']) . '</td>'
            . '<td>' . badge($r['status'])
            . ($od ? ' <span class="st no">lewat batas reviu</span>' : '')
            . (avail($u, $r) ? ' <span class="st">perlu tindakan</span>' : '')
            . '</td>'
            . '<td><a href="index.php?r=view&amp;id=' . $r['id'] . '">Detail</a></td>'
            . '</tr>';
    }

    return $h . '</table></div>';
}

// --- Komponen Formulir ---
function fld(string $n, string $l, $v, int $rw = 0, ?array $op = null, string $type = 'text'): string
{
    $h = '<div class="field full"><label>' . e($l) . '</label>';

    if ($op) {
        $h .= '<select name="' . $n . '" required><option value="">— pilih —</option>';
        foreach ($op as $o) {
            $h .= '<option' . ((string)$v === $o ? ' selected' : '') . '>' . e($o) . '</option>';
        }
        $h .= '</select>';
    } elseif ($rw) {
        $h .= '<textarea name="' . $n . '" rows="' . $rw . '" maxlength="5000">' . e($v) . '</textarea>';
    } else {
        $h .= '<input type="' . $type . '" name="' . $n . '" maxlength="200" value="' . e($v) . '">';
    }

    return $h . '</div>';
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

    $h = '<div class="field full anggota"><label>Anggota tim (opsional, maks. ' . ANGGOTA_MAKS . ' orang)</label>'
        . '<div class="anggota-scroll"><table class="anggota-tbl"><thead><tr>'
        . '<th>No</th><th>Nama (dan gelar)</th><th>NIP/NPM</th><th>Bidang/Kelas</th></tr></thead><tbody>';

    for ($i = 1; $i <= $n; $i++) {
        if ($post !== null) {
            $nama = (string)($post['an_nama_' . $i] ?? '');
            $nip = (string)($post['an_nip_' . $i] ?? '');
            $bidang = (string)($post['an_bidang_' . $i] ?? '');
        } else {
            [$nama, $nip, $bidang] = $rows[$i - 1] ?? ['', '', ''];
        }

        $h .= '<tr><td>' . $i . '.</td>'
            . '<td><input name="an_nama_' . $i . '" maxlength="150" placeholder="Nama anggota ' . $i . '" value="' . e($nama) . '"></td>'
            . '<td><input name="an_nip_' . $i . '" maxlength="30" placeholder="NIP/NPM" value="' . e($nip) . '"></td>'
            . '<td><select name="an_bidang_' . $i . '"><option value="">— pilih —</option>';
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

    $h = fld('judul', 'Judul * (10–200 karakter)', $d['judul'] ?? '')
        . '<div class="field"><label>Tema ' . ($j === 'PKM' ? 'RIPkM' : 'RIP') . ' * (diperiksa Kaprodi)</label><select name="tema_id" required><option value="">— pilih —</option>';

    foreach ($t->fetchAll() as $r) {
        $h .= '<option value="' . $r['id'] . '"' . ((int)($d['tema_id'] ?? 0) === (int)$r['id'] ? ' selected' : '') . '>' . e($r['nama']) . '</option>';
    }

    $h .= '</select></div>'
        . '<div class="field"><label>Lama kegiatan (minggu) * 1–52</label><input type="number" name="lama" min="1" max="52" value="' . e($d['lama'] ?? '') . '"></div>'
        . '<div class="field"><label>Biaya (Rp) * bilangan bulat &gt; 0</label><input type="number" name="biaya" min="1" value="' . e($d['biaya'] ?? '') . '"></div>';

    if ($j === 'PKM') {
        $o = $p->prepare("SELECT id,judul FROM proposal WHERE jenis='PENELITIAN' AND pemohon_id=? AND status NOT IN('DRAFT','DIAJUKAN','REVISI')");
        $o->execute([$pid]);
        $o = $o->fetchAll();

        $h .= '<div class="field"><label>Dasar penelitian * (yang sudah disetujui Kaprodi)</label><select name="dasar_id"><option value="">— pilih —</option>';
        foreach ($o as $r) {
            $h .= '<option value="' . $r['id'] . '"' . ((int)($d['dasar_id'] ?? 0) === (int)$r['id'] ? ' selected' : '') . '>' . e($r['judul']) . '</option>';
        }
        $h .= '</select>' . ($o ? '' : '<small class="muted">Belum ada penelitian yang disetujui Kaprodi, PkM belum bisa diajukan.</small>') . '</div>';
    }

    return $h;
}

function errbox(array $err): string
{
    return $err
        ? '<div class="notice err"><b>Periksa kembali:</b><br>' . implode('<br>', array_map('e', $err)) . '</div>'
        : '';
}

// --- Halaman Pengajuan, Pembuatan & Reviu ---
function v_ajukan(string $j, array $err): string
{
    return '<div class="card"><a href="index.php">← Kembali</a><h3>Ajukan ' . e($j) . '</h3>'
        . errbox($err)
        . '<div class="two">'
        . '<form method="post" action="index.php" enctype="multipart/form-data" class="field">'
        . csrfin()
        . '<input type="hidden" name="a" value="upload"><input type="hidden" name="jenis" value="' . e($j) . '">'
        . '<b>Sudah punya file proposal</b><span class="muted">Unggah PDF/DOCX. Sistem memindai isinya, lalu Anda memeriksa dan memperbaikinya sebelum diajukan.</span>'
        . '<input type="file" name="f_prop" accept=".pdf,.docx"><button>Unggah dan pindai</button></form>'
        . '<div class="field"><b>Belum punya proposal</b><span class="muted">Isi data pengajuan, unggah file proposal (DOCX), lalu ajukan ke Kaprodi.</span>'
        . '<a class="btn light" href="index.php?r=gen&amp;j=' . e($j) . '">Buat proposal</a></div>'
        . '</div></div>';
}

function v_gen(array $u, string $j, array $d, array $err, ?array $x): string
{
    $id = (int)($x['id'] ?? 0);
    $pid = $x ? (int)$x['pemohon_id'] : (int)$u['id'];

    $h = '<div class="card"><a href="index.php">← Kembali</a><h3>' . ($id ? 'Ubah' : 'Buat') . ' Proposal ' . e($j) . '</h3>'
        . (!$id
            ? '<div class="row"><a class="btn ' . ($j === 'PENELITIAN' ? '' : 'gray') . '" href="index.php?r=gen&amp;j=PENELITIAN">Penelitian</a><a class="btn ' . ($j === 'PKM' ? '' : 'gray') . '" href="index.php?r=gen&amp;j=PKM">PkM</a></div>'
            : '')
        . errbox($err);

    $h .= '<form method="post" action="index.php" enctype="multipart/form-data" class="form">'
        . csrfin()
        . '<input type="hidden" name="a" value="gen"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="jenis" value="' . e($j) . '">'
        . meta_block($j, $d, $pid);

    foreach (FIELDS[$j] as $f) {
        if ($f[0] === 'anggota') {
            $h .= fld_anggota($d['anggota'] ?? '', $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : null);
            continue;
        }
        $h .= fld('f_' . $f[0], $f[1] . (($f[4] ?? true) ? ' *' : ''), $d[$f[0]] ?? '', $f[2], $f[3] ?? null);
    }

    $h .= '<div class="field full"><label>File proposal (DOCX, maks. ' . MAKS_MB . ' MB)' . ($id ? ' · kosongkan bila tidak diganti' : ' *') . '</label>'
        . '<input type="file" name="f_prop" accept=".docx"' . ($id ? '' : ' required') . '></div>';

    return $h . '<div class="full row"><button name="go" value="draf" class="gray">Simpan draf</button><button name="go" value="ajukan">Ajukan ke Kaprodi</button></div></form></div>';
}

function v_review(string $j, array $d, array $err, ?array $sc, string $nama, ?array $x): string
{
    $id = (int)($x['id'] ?? 0);
    $pid = $x ? (int)$x['pemohon_id'] : (int)$_SESSION['uid'];

    $h = '<div class="card"><a href="index.php">← Kembali</a><h3>' . ($id ? 'Ubah' : 'Periksa hasil pindai') . ' · ' . e($j) . '</h3>' . errbox($err);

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
        . meta_block($j, $d, $pid);

    if ($id) {
        $h .= '<div class="field full"><label>Ganti file proposal (opsional, PDF/DOCX)</label><input type="file" name="f_prop" accept=".pdf,.docx"></div>';
    }

    return $h . '<div class="full row"><button name="go" value="draf" class="gray">Simpan draf</button><button name="go" value="ajukan">Data benar, ajukan ke Kaprodi</button></div></form></div>';
}

// --- Halaman Detail & Riwayat Proposal ---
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

    $h = '<div class="card"><a href="index.php">← Kembali</a><h3>' . e($x['judul']) . '</h3>'
        . '<div class="muted">'
        . e($x['jenis'])
        . ($x['nomor'] ? ' · No. ' . e($x['nomor']) : '')
        . ' · ' . e($x['pemohon'])
        . ' · ' . e($x['prodi'])
        . ' · ' . e($x['tema'])
        . ' · ' . (int)$x['lama_minggu'] . ' minggu'
        . ' · Rp ' . number_format((int)$x['biaya'], 0, ',', '.')
        . ($x['dasar'] ? ' · Dasar: ' . e($x['dasar']) : '')
        . '</div>'
        . '<p>' . badge($x['status']) . '</p>'
        . ($err ? '<div class="notice err">' . e($err) . '</div>' : '');

    $h .= '<div class="progress">';
    foreach (['Draf', 'Reviu Kaprodi', 'Lengkapi berkas', 'Pemeriksaan PPM', 'Ke Direktur', 'Keputusan Direktur'] as $i => $l) {
        $h .= '<div class="step ' . ($i < $idx ? 'done' : ($i === $idx ? 'cur' : '')) . '">' . e($l) . '</div>';
    }
    $h .= '</div>';

    if ($x['status'] === 'DIAJUKAN') {
        $h .= '<div class="muted">Batas reviu Kaprodi: ' . due($x['diajukan_at'], SLA_HARI) . '</div>';
    }

    $b = $p->prepare('SELECT * FROM berkas WHERE proposal_id=? ORDER BY tipe,versi DESC');
    $b->execute([$id]);
    $h .= '<h4>Berkas</h4><table>';
    foreach ($b->fetchAll() as $r) {
        $h .= '<tr>'
            . '<td>' . e(TIPE[$r['tipe']]) . ' v' . $r['versi'] . '</td>'
            . '<td><a href="index.php?r=file&amp;id=' . $r['id'] . '">' . e($r['nama_asli']) . '</a></td>'
            . '<td class="muted">' . e($r['created_at']) . '</td>'
            . '</tr>';
    }
    $h .= '</table>';

    if (owner_ok($u, $x) && in_array($x['status'], ['DRAFT', 'REVISI'], true)) {
        $h .= '<div class="row"><a class="btn light" href="index.php?r=edit&amp;id=' . $id . '">Ubah data / ganti file</a></div>';
    }

    $av = avail($u, $x);
    if ($av) {
        $h .= '<form method="post" action="index.php" enctype="multipart/form-data" class="field">'
            . csrfin()
            . '<input type="hidden" name="a" value="act"><input type="hidden" name="id" value="' . $id . '">';

        if (in_array('serahkan', $av, true)) {
            $h .= '<div class="notice warn">Lengkapi berkas lalu serahkan ke PPM.</div>'
                . '<label>Proposal bertanda TTE pemohon + Kaprodi (PDF) *</label><input type="file" name="f_tte" accept=".pdf">'
                . '<label>Berkas pendukung lain (opsional)</label><input type="file" name="f_lain" accept=".pdf,.docx">';
        }

        if (array_diff($av, ['ajukan', 'serahkan'])) {
            $h .= '<label>Catatan / arahan / alasan (wajib untuk mengembalikan)</label><textarea name="catatan" rows="3" maxlength="1000"></textarea>';
        }

        $h .= '<div class="row">';
        foreach ($av as $a) {
            $h .= '<button name="aksi" value="' . $a . '" class="' . ACT[$a][1] . '">' . e(ACT[$a][0]) . '</button>';
        }
        $h .= '</div></form>';
    }

    $r = $p->prepare('SELECT r.*,u.nama FROM riwayat r JOIN users u ON u.id=r.aktor_id WHERE proposal_id=? ORDER BY r.id');
    $r->execute([$id]);
    $h .= '<h4>Riwayat</h4><div class="hist">';
    foreach ($r->fetchAll() as $q) {
        $h .= '<div><b>' . e($q['nama']) . ' · ' . e($q['aksi']) . '</b><small>'
            . e($q['created_at']) . ' UTC · ' . e($q['dari']) . ' → ' . e($q['ke'])
            . ($q['catatan'] ? ' · ' . e($q['catatan']) : '')
            . '</small></div>';
    }

    return $h . '</div></div>';
}