<?php

declare(strict_types=1);

// Detail error hanya masuk log server, tidak ditampilkan ke pengguna
ini_set('display_errors', '0');
ini_set('log_errors', '1');
set_exception_handler(function (Throwable $e): void {
    error_log((string)$e);
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo 'Terjadi kesalahan pada server.';
});

// --- Konstanta Sistem & Alur Kerja ---
require __DIR__ . '/dokumen.php';
require __DIR__ . '/online.php';
require __DIR__ . '/sandi.php';
require __DIR__ . '/mfa.php';

const STORAGE = __DIR__ . '/../storage';
const SLA_HARI = 5;
const DEMO_PASS = 'Demo#2026';

// Cookie sesi (ASVS V3.3): HttpOnly + SameSite; saat HTTPS juga Secure dan berawalan __Host-
define('HTTPS', pakai_https());
ini_set('session.use_strict_mode', '1');
if (HTTPS) {
    session_name('__Host-PPM');
}
session_set_cookie_params([
    'path'     => '/',
    'secure'   => HTTPS,
    'httponly' => true,
    'samesite' => 'Lax',
]);
if (ONLINE) {
    session_set_save_handler(new SesiDb(), true); // disk Vercel tidak permanen
}
session_start();

const STATUS = [
    'DRAFT'       => 'Draf (belum diajukan)',
    'DIAJUKAN'    => 'Menunggu reviu Kaprodi',
    'REVISI'      => 'Dikembalikan Kaprodi untuk revisi',
    'DISETUJUI'   => 'Disetujui Kaprodi · lengkapi berkas',
    'DI_PPM'      => 'Diserahkan ke PPM · menunggu pemeriksaan',
    'PPM_TERIMA'  => 'Diterima PPM · menunggu diteruskan',
    'DI_DIREKTUR' => 'Diteruskan ke Direktur',
    'SETUJU_DIR'  => 'Disetujui Direktur',
    'KEMBALI_DIR' => 'Dikembalikan Direktur',
];

const ROLE = [
    'admin'       => 'Admin (semua peran)',
    'dosen'       => 'Dosen',
    'kaprodi'     => 'Kaprodi',
    'pdi'         => 'Pengolah Data dan Informasi',
    'sekretaris'  => 'Sekretaris Pusat PPM',
    'kepala_ppm'  => 'Kepala Pusat PPM',
    'pengadmin'   => 'Pengadministrasi umum',
    'pereviu'     => 'Pereviu Internal',
    'direktur'    => 'Direktur',
];

const PPM_STAGE = ['DI_PPM', 'PPM_TERIMA', 'DI_DIREKTUR', 'SETUJU_DIR', 'KEMBALI_DIR'];

// aksi => [status_asal, status_tujuan, peran]. Satu-satunya jalur perpindahan status (ASVS V2.3.1).
const FLOW = [
    'ajukan'     => [['DRAFT', 'REVISI'], 'DIAJUKAN', 'dosen'],
    'setujui'    => [['DIAJUKAN'], 'DISETUJUI', 'kaprodi'],
    'kembalikan' => [['DIAJUKAN'], 'REVISI', 'kaprodi'],
    'serahkan'   => [['DISETUJUI'], 'DI_PPM', 'dosen'],
    'terima'     => [['DI_PPM'], 'PPM_TERIMA', 'pdi'],
    'kurang'     => [['DI_PPM'], 'DISETUJUI', 'pdi'],
    'teruskan'   => [['PPM_TERIMA'], 'DI_DIREKTUR', 'kepala_ppm'],
    'acc'        => [['DI_DIREKTUR'], 'SETUJU_DIR', 'direktur'],
    'tolak'      => [['DI_DIREKTUR'], 'KEMBALI_DIR', 'direktur'],
];

const ACT = [
    'ajukan'     => ['Ajukan ke Kaprodi', ''],
    'setujui'    => ['Setujui — tema sesuai', 'green'],
    'kembalikan' => ['Kembalikan untuk revisi', 'red'],
    'serahkan'   => ['Serahkan ke PPM', ''],
    'terima'     => ['Terima — berkas lengkap', 'green'],
    'kurang'     => ['Berkas kurang — kembalikan ke dosen', 'red'],
    'teruskan'   => ['Teruskan ke Direktur', ''],
    'acc'        => ['Setujui', 'green'],
    'tolak'      => ['Kembalikan', 'red'],
];

const NEEDNOTE = ['kembalikan', 'kurang', 'tolak'];

const TIPE = [
    'PROPOSAL'     => 'Proposal',
    'PROPOSAL_TTE' => 'Proposal bertanda TTE (pemohon + Kaprodi)',
    'LAINNYA'      => 'Berkas pendukung',
    'PENGESAHAN'   => 'Dokumen pengajuan (versi terpisah lama)',
];

// [kunci, label, baris_textarea(0=input/pilihan), pilihan, wajib?, petunjuk] — mengikuti Lampiran Perdir No. 1/2025
const FIELDS = [
    'PENELITIAN' => [
        ['jabatan', 'Jabatan ketua tim', 0, null, true, 'Jabatan fungsional Anda saat ini.'],
        ['kelompok', 'Kelompok keilmuan', 0, null, true, 'Isi sesuai kelompok keilmuan Anda.'],
        ['telp', 'Telp/HP', 0, null, true, 'Contoh: 081234567890 atau +6281234567890 (tanpa spasi atau tanda hubung).'],
        ['email', 'E-mail', 0, null, true, 'Contoh: nama@instansi.ac.id'],
        ['jenis_pen', 'Jenis penelitian', 0, ['Dasar', 'Terapan'], true, 'Dasar: menambah pengetahuan. Terapan: menyelesaikan masalah praktis.'],
        ['cpl', 'CPL program studi terkait', 2, null, true, 'Tulis CPL yang didukung penelitian ini. Boleh lebih dari satu.'],
        ['mitra', 'Mitra penelitian', 1, null, false, 'Kosongkan bila tidak ada mitra.'],
        ['adopsi', 'Potensi adopsi luaran', 2, null, true, 'Siapa yang akan memakai hasilnya, dan untuk apa.'],
        ['luaran', 'Target luaran', 2, null, true, 'Satu luaran per baris, format: nama/jenis, jumlah. Contoh: Artikel jurnal nasional, 1'],
        ['anggota', 'Anggota tim', 3, null, false],
    ],
    'PKM' => [
        ['jabatan', 'Jabatan ketua tim', 0, null, true, 'Jabatan fungsional Anda saat ini.'],
        ['kelompok', 'Kelompok keilmuan', 0, null, true, 'Isi sesuai kelompok keilmuan Anda.'],
        ['telp', 'Telp/HP', 0, null, true, 'Contoh: 081234567890 atau +6281234567890 (tanpa spasi atau tanda hubung).'],
        ['email', 'E-mail', 0, null, true, 'Contoh: nama@instansi.ac.id'],
        ['cpl', 'CPL program studi terkait', 2, null, true, 'Tulis CPL yang didukung kegiatan ini. Boleh lebih dari satu.'],
        ['mitra', 'Mitra pengabdian', 1, null, false, 'Kosongkan bila tidak ada mitra.'],
        ['adopsi', 'Target adopsi masyarakat', 2, null, true, 'Siapa yang akan memakai hasilnya, dan untuk apa.'],
        ['luaran', 'Target luaran', 2, null, true, 'Satu luaran per baris, format: nama/jenis, jumlah. Contoh: Modul pelatihan, 1'],
        ['anggota', 'Anggota tim', 3, null, false],
    ],
];

// Kolom identitas yang dipakai ulang dari proposal terakhir pemohon (bukan isi proposalnya).
const FIELD_IDENTITAS = ['jabatan', 'kelompok', 'telp', 'email'];

// Penjelasan bahasa sehari-hari untuk tiap status: [siapa yang memegang, apa yang ditunggu]
const LANGKAH = [
    'DRAFT'       => ['Anda (pemohon)', 'Lengkapi isian lalu ajukan ke Kaprodi.'],
    'DIAJUKAN'    => ['Kaprodi', 'Kaprodi memeriksa kesesuaian tema dan isi proposal.'],
    'REVISI'      => ['Anda (pemohon)', 'Perbaiki sesuai catatan Kaprodi, lalu ajukan ulang.'],
    'DISETUJUI'   => ['Anda (pemohon)', 'Unggah proposal bertanda TTE, lalu serahkan ke PPM.'],
    'DI_PPM'      => ['Pengolah Data PPM', 'PPM memeriksa kelengkapan berkas dan memberi nomor.'],
    'PPM_TERIMA'  => ['Kepala PPM', 'Menunggu diteruskan ke Direktur.'],
    'DI_DIREKTUR' => ['Direktur', 'Menunggu keputusan Direktur.'],
    'KEMBALI_DIR' => ['Direktur / PPM', 'Dikembalikan Direktur. Hubungi PPM untuk tindak lanjut; perbaikan lewat aplikasi belum tersedia.'],
    'SETUJU_DIR'  => ['Selesai', 'Proposal sudah disetujui Direktur.'],
];

// --- Utilitas Umum & Database ---
function e($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/** Waktu UTC dari database -> "9 Des 2026, 14.05 WIB". */
function tgl_wib(?string $utc): string
{
    if (!$utc) {
        return '-';
    }
    $bln = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $t = new DateTime($utc, new DateTimeZone('UTC'));
    $t->setTimezone(new DateTimeZone('Asia/Jakarta'));

    return $t->format('j') . ' ' . $bln[(int)$t->format('n') - 1] . ' ' . $t->format('Y, H.i') . ' WIB';
}

/** Tanggal (Y-m-d) -> "Senin, 14 Des 2026". */
function tgl_hari(string $ymd): string
{
    $hari = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
    $bln = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $t = new DateTime($ymd);

    return $hari[(int)$t->format('N') - 1] . ', ' . $t->format('j') . ' ' . $bln[(int)$t->format('n') - 1] . ' ' . $t->format('Y');
}

/** Identitas ketua dari proposal terakhir pemohon (untuk diisikan otomatis). [data, tanggal] atau [[], null]. */
function identitas_terakhir(int $uid): array
{
    $s = db()->prepare('SELECT isi,created_at FROM proposal WHERE pemohon_id=? AND isi IS NOT NULL ORDER BY id DESC LIMIT 1');
    $s->execute([$uid]);
    $r = $s->fetch();
    $d = $r ? (json_decode((string)$r['isi'], true) ?: []) : [];
    $out = [];
    foreach (FIELD_IDENTITAS as $k) {
        if (!empty($d[$k])) {
            $out[$k] = (string)$d[$k];
        }
    }

    return $out ? [$out, $r['created_at']] : [[], null];
}

/** Catatan terakhir dari reviewer/PPM/Direktur bila proposal sedang dikembalikan. [nama, aksi, catatan, waktu] atau null. */
function catatan_kembali(int $pid): ?array
{
    $s = db()->prepare("SELECT r.aksi,r.catatan,r.created_at,u.nama FROM riwayat r JOIN users u ON u.id=r.aktor_id WHERE r.proposal_id=? AND r.aksi IN('kembalikan','kurang','tolak') ORDER BY r.id DESC LIMIT 1");
    $s->execute([$pid]);
    $r = $s->fetch();

    return $r ?: null;
}

function db(): PDO
{
    static $p;
    if ($p) {
        return $p;
    }

    @mkdir(STORAGE . '/uploads', 0775, true);
    @mkdir(STORAGE . '/tmp', 0775, true);

    // Online: tabel sudah dibuat lewat src/sql/postgres.sql
    if (ONLINE) {
        return $p = db_online();
    }

    $new = !is_file(STORAGE . '/ppm.sqlite');
    $p = new PDO('sqlite:' . STORAGE . '/ppm.sqlite', null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $p->exec('PRAGMA foreign_keys=ON');

    if ($new) {
        install($p);
    } elseif (!in_array('totp_aktif', array_column($p->query('PRAGMA table_info(users)')->fetchAll(), 'name'), true)) {
        // Database lama: tambahkan kolom & tabel MFA
        $p->exec('ALTER TABLE users ADD COLUMN totp_secret TEXT');
        $p->exec('ALTER TABLE users ADD COLUMN totp_aktif INTEGER NOT NULL DEFAULT 0');
        $p->exec('ALTER TABLE users ADD COLUMN totp_last INTEGER NOT NULL DEFAULT 0');
        $p->exec('CREATE TABLE IF NOT EXISTS mfa_pulih(id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL REFERENCES users(id), kode_hash TEXT NOT NULL, dipakai INTEGER NOT NULL DEFAULT 0)');
    }

    return $p;
}

function install(PDO $p): void
{
    $p->exec(<<<'SQL'
CREATE TABLE prodi(
    id INTEGER PRIMARY KEY,
    nama TEXT NOT NULL UNIQUE
);

CREATE TABLE tema(
    id INTEGER PRIMARY KEY,
    jenis TEXT NOT NULL CHECK(jenis IN('PENELITIAN','PKM')),
    nama TEXT NOT NULL
);

CREATE TABLE proposal(
    id INTEGER PRIMARY KEY,
    jenis TEXT NOT NULL CHECK(jenis IN('PENELITIAN','PKM')),
    judul TEXT NOT NULL,
    pemohon_id INTEGER NOT NULL REFERENCES users(id),
    prodi_id INTEGER NOT NULL REFERENCES prodi(id),
    tema_id INTEGER NOT NULL REFERENCES tema(id),
    lama_minggu INTEGER NOT NULL CHECK(lama_minggu BETWEEN 1 AND 52),
    biaya INTEGER NOT NULL CHECK(biaya>0),
    dasar_id INTEGER REFERENCES proposal(id),
    isi TEXT,
    nomor TEXT,
    status TEXT NOT NULL DEFAULT 'DRAFT',
    diajukan_at TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE(pemohon_id,jenis,judul)
);

CREATE TABLE berkas(
    id INTEGER PRIMARY KEY,
    proposal_id INTEGER NOT NULL REFERENCES proposal(id),
    tipe TEXT NOT NULL CHECK(tipe IN('PROPOSAL','PROPOSAL_TTE','LAINNYA','PENGESAHAN')),
    versi INTEGER NOT NULL,
    nama_asli TEXT NOT NULL,
    nama_simpan TEXT NOT NULL UNIQUE,
    ukuran INTEGER NOT NULL,
    sha256 TEXT NOT NULL,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE riwayat(
    id INTEGER PRIMARY KEY,
    proposal_id INTEGER NOT NULL REFERENCES proposal(id),
    aktor_id INTEGER NOT NULL REFERENCES users(id),
    aksi TEXT NOT NULL,
    dari TEXT,
    ke TEXT,
    catatan TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO prodi VALUES(1,'Prodi Contoh A'),(2,'Prodi Contoh B');
INSERT INTO tema(jenis,nama) VALUES
    ('PENELITIAN','Tema RIP 1 (contoh)'),
    ('PENELITIAN','Tema RIP 2 (contoh)'),
    ('PKM','Tema RIPkM 1 (contoh)'),
    ('PKM','Tema RIPkM 2 (contoh)');
SQL);
    $p->exec((string)file_get_contents(__DIR__ . '/sql/kredensial.sql'));

    $U = [
        ['admin', 'admin', 1],
        ['dosen1', 'dosen', 1],
        ['dosen2', 'dosen', 2],
        ['kaprodi', 'kaprodi', 1],
        ['pdi', 'pdi', null],
        ['sekretaris', 'sekretaris', null],
        ['kepala_ppm', 'kepala_ppm', null],
        ['pengadmin', 'pengadmin', null],
        ['pereviu', 'pereviu', null],
        ['direktur', 'direktur', null],
    ];

    foreach (['kaprodi', 'pdi', 'sekretaris', 'kepala_ppm', 'pengadmin', 'pereviu', 'direktur'] as $r) {
        $U[] = [$r . '_dosen', 'dosen', 1];
    }

    $h = sandi_hash(DEMO_PASS);
    $s = $p->prepare('INSERT INTO users(username,nama,nip,role,prodi_id,pass) VALUES(?,?,?,?,?,?)');

    foreach ($U as $i => [$n, $r, $pr]) {
        $base = str_replace('_dosen', '', $n);
        $nama = $n === 'dosen1'
            ? 'Dosen Contoh 1'
            : ($n === 'dosen2' ? 'Dosen Contoh 2' : ($r === 'dosen' ? ROLE[$base] . ' (akun dosen)' : ROLE[$r]));
        $s->execute([$n, $nama, sprintf('1980010120050110%02d', $i), $r, $pr, $h]);
    }
}

// --- Sesi, CSRF & Otorisasi ---
function me(): ?array
{
    if (empty($_SESSION['uid'])) {
        return null;
    }

    $s = db()->prepare('SELECT * FROM users WHERE id=?');
    $s->execute([$_SESSION['uid']]);
    return $s->fetch() ?: null;
}

function csrf(): string
{
    return $_SESSION['t'] ??= bin2hex(random_bytes(16));
}

function csrf_check(): void
{
    if (!hash_equals(csrf(), (string)($_POST['t'] ?? ''))) {
        http_response_code(400);
        $u = me();
        layout('Halaman kedaluwarsa', v_sesi_habis($u === null), $u);
        exit;
    }
}

function can_create(array $u): bool
{
    return in_array($u['role'], ['dosen', 'admin'], true);
}

function owner_ok(array $u, array $x): bool
{
    return $u['role'] === 'admin' || (int)$x['pemohon_id'] === (int)$u['id'];
}

function can_view(array $u, array $x): bool
{
    return match ($u['role']) {
        'admin'    => true,
        'dosen'    => (int)$x['pemohon_id'] === (int)$u['id'],
        'kaprodi'  => (int)$x['prodi_id'] === (int)$u['prodi_id'] && $x['status'] !== 'DRAFT',
        'direktur' => in_array($x['status'], ['DI_DIREKTUR', 'SETUJU_DIR', 'KEMBALI_DIR'], true),
        default    => in_array($x['status'], PPM_STAGE, true),
    };
}

/** Aksi yang boleh dilakukan pengguna pada proposal ini. Admin boleh semua aksi yang valid untuk status saat ini. */
function avail(array $u, array $x): array
{
    $o = [];
    foreach (FLOW as $a => [$f, $t, $r]) {
        if (!in_array($x['status'], $f, true)) {
            continue;
        }
        if ($u['role'] === 'admin') {
            $o[] = $a;
            continue;
        }
        if ($u['role'] !== $r) {
            continue;
        }
        if ($r === 'dosen' && (int)$x['pemohon_id'] !== (int)$u['id']) {
            continue;
        }
        if ($r === 'kaprodi' && ((int)$x['prodi_id'] !== (int)$u['prodi_id'] || (int)$x['pemohon_id'] === (int)$u['id'])) {
            continue;
        }
        $o[] = $a;
    }
    return $o;
}

// --- Kueri Proposal & Helper ---
function getp(int $id): ?array
{
    $s = db()->prepare(
        'SELECT p.*,u.nama pemohon,u.nip,pr.nama prodi,t.nama tema,d.judul dasar
         FROM proposal p
         JOIN users u ON u.id=p.pemohon_id
         JOIN prodi pr ON pr.id=p.prodi_id
         JOIN tema t ON t.id=p.tema_id
         LEFT JOIN proposal d ON d.id=p.dasar_id
         WHERE p.id=?'
    );
    $s->execute([$id]);
    return $s->fetch() ?: null;
}

function xdata(array $x): array
{
    return array_merge(json_decode((string)$x['isi'], true) ?: [], [
        'judul'    => $x['judul'],
        'tema_id'  => $x['tema_id'],
        'lama'     => $x['lama_minggu'],
        'biaya'    => $x['biaya'],
        'dasar_id' => $x['dasar_id'],
    ]);
}

/** Path file DOCX proposal versi terbaru yang sudah tersimpan. */
function berkas_proposal(int $pid): string
{
    $s = db()->prepare("SELECT nama_simpan FROM berkas WHERE proposal_id=? AND tipe='PROPOSAL' ORDER BY versi DESC LIMIT 1");
    $s->execute([$pid]);
    $n = (string)$s->fetchColumn();
    if (!str_ends_with($n, '.docx')) {
        throw new Exception('Unggah file proposal DOCX.');
    }

    return path_file("uploads/$n");
}

function has(int $pid, string $tipe): bool
{
    $s = db()->prepare('SELECT COUNT(*) FROM berkas WHERE proposal_id=? AND tipe=?');
    $s->execute([$pid, $tipe]);
    return (int)$s->fetchColumn() > 0;
}

/** Benar bila belum pernah dikembalikan PPM, atau ada TTE yang diunggah setelah pengembalian terakhir. */
function tte_baru(int $pid): bool
{
    $s = db()->prepare(
        "SELECT COALESCE((SELECT MAX(created_at) FROM berkas WHERE proposal_id=? AND tipe='PROPOSAL_TTE'),'')
              > COALESCE((SELECT MAX(created_at) FROM riwayat WHERE proposal_id=? AND aksi='kurang'),'')"
    );
    $s->execute([$pid, $pid]);

    return (bool)$s->fetchColumn();
}

function dasar_ok(int $did, int $uid): bool
{
    // Penelitian sudah disetujui Kaprodi
    $s = db()->prepare("SELECT COUNT(*) FROM proposal WHERE id=? AND jenis='PENELITIAN' AND pemohon_id=? AND status NOT IN('DRAFT','DIAJUKAN','REVISI')");
    $s->execute([$did, $uid]);
    return (int)$s->fetchColumn() > 0;
}

function due(string $from, int $d): string
{
    $t = new DateTime($from);
    while ($d > 0) {
        $t->modify('+1 day');
        if ((int)$t->format('N') < 6) {
            $d--;
        }
    }
    return $t->format('Y-m-d');
}

/** Apakah batas percobaan sudah tercapai (tanpa menambah hitungan). */
function penuh(string $k, int $max, int $win): bool
{
    $s = db()->prepare('SELECT COUNT(*) FROM throttle WHERE k=? AND at>?');
    $s->execute([$k, time() - $win]);

    return (int)$s->fetchColumn() >= $max;
}

function catat(string $k): void
{
    db()->prepare('INSERT INTO throttle VALUES(?,?)')->execute([$k, time()]);
}

/** Hapus unggahan sementara yang lebih tua dari satu hari. */
function bersihkan_tmp(): void
{
    foreach (glob(STORAGE . '/tmp/*') ?: [] as $f) {
        if (is_file($f) && filemtime($f) < time() - 86400) {
            @unlink($f);
        }
    }
    if (ONLINE) {
        db()->prepare("DELETE FROM isi_berkas WHERE kunci LIKE 'tmp/%' AND waktu<?")->execute([time() - 86400]);
    }
}

function throttle(string $k, int $max, int $win): bool
{
    $p = db();
    $p->prepare('DELETE FROM throttle WHERE at<?')->execute([time() - 86400]);

    $s = $p->prepare('SELECT COUNT(*) FROM throttle WHERE k=? AND at>?');
    $s->execute([$k, time() - $win]);
    if ((int)$s->fetchColumn() >= $max) {
        return false;
    }

    $p->prepare('INSERT INTO throttle VALUES(?,?)')->execute([$k, time()]);
    return true;
}

// --- Unggah & Pemindaian ---
function check_upload(string $f, array $allow = ['pdf', 'docx']): array
{
    $x = $_FILES[$f] ?? null;
    if (!$x || $x['error'] === UPLOAD_ERR_NO_FILE) {
        return ['Pilih file terlebih dahulu.', ''];
    }
    if ($x['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($x['tmp_name'])) {
        return ['Unggahan gagal (cek batas ukuran upload PHP).', ''];
    }
    if ($x['size'] > MAKS_MB * 1048576) {
        return ['Ukuran file maksimal ' . MAKS_MB . ' MB.', ''];
    }

    $ext = strtolower(pathinfo($x['name'], PATHINFO_EXTENSION));
    $m = (new finfo(FILEINFO_MIME_TYPE))->file($x['tmp_name']);
    $ok = in_array($ext, $allow, true) && (
        ($ext === 'pdf' && $m === 'application/pdf')
        || ($ext === 'docx' && in_array($m, [
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/zip',
        ], true) && is_docx($x['tmp_name']))
    );

    return $ok ? [null, $ext] : ['Format harus ' . strtoupper(implode(' atau ', $allow)) . ' (isi file ikut diperiksa).', ''];
}

/** ZIP biasa yang diganti nama bukan DOCX: wajib memiliki bagian inti dokumen Word. */
function is_docx(string $path): bool
{
    $z = new ZipArchive;
    if ($z->open($path) !== true) {
        return false;
    }
    $ok = $z->locateName('[Content_Types].xml') !== false && $z->locateName('word/document.xml') !== false;
    $z->close();

    return $ok;
}

function reg(int $pid, string $tipe, string $src, string $asli, string $ext, bool $up = false): void
{
    $n = bin2hex(random_bytes(16)) . '.' . $ext;
    $dst = STORAGE . "/uploads/$n";

    if (!($up ? move_uploaded_file($src, $dst) : rename($src, $dst))) {
        throw new Exception('Gagal menyimpan file.');
    }
    simpan_online("uploads/$n");

    $v = db()->prepare('SELECT COALESCE(MAX(versi),0)+1 FROM berkas WHERE proposal_id=? AND tipe=?');
    $v->execute([$pid, $tipe]);

    db()->prepare(
        'INSERT INTO berkas(proposal_id,tipe,versi,nama_asli,nama_simpan,ukuran,sha256) VALUES(?,?,?,?,?,?,?)'
    )->execute([
        $pid,
        $tipe,
        (int)$v->fetchColumn(),
        mb_substr($asli, 0, 120),
        $n,
        filesize($dst),
        hash_file('sha256', $dst),
    ]);
}

/** null = tidak ada file, '' = berhasil, selain itu pesan error */
function store(int $pid, string $tipe, string $f): ?string
{
    [$er, $ext] = check_upload($f, $tipe === 'PROPOSAL_TTE' ? ['pdf'] : ['pdf', 'docx']);
    if ($er) {
        return ($_FILES[$f]['error'] ?? 4) === UPLOAD_ERR_NO_FILE ? null : $er;
    }

    try {
        reg($pid, $tipe, $_FILES[$f]['tmp_name'], basename($_FILES[$f]['name']), $ext, true);
    } catch (Exception $ex) {
        return $ex->getMessage();
    }

    return '';
}

/** Membaca teks file (DOCX langsung; PDF butuh pdftotext di server) lalu menebak kolom. Hasil WAJIB diperiksa pengguna. */
function scan(string $p, string $ext, string $j): array
{
    $t = '';
    if ($ext === 'docx' && class_exists('ZipArchive')) {
        $z = new ZipArchive;
        if ($z->open($p) === true) {
            $x = (string)$z->getFromName('word/document.xml');
            $z->close();
            $t = html_entity_decode(
                strip_tags((string)preg_replace(['~</w:p>~', '~</w:tc>~'], ["\n", "\t"], $x)),
                ENT_QUOTES | ENT_XML1,
                'UTF-8'
            );
        }
    } elseif ($ext === 'pdf' && function_exists('exec')) {
        $o = [];
        @exec('pdftotext -layout ' . escapeshellarg($p) . ' -', $o);
        $t = implode("\n", $o);
    }

    $g = fn(string $re): string => preg_match($re, $t, $m) ? trim($m[1]) : '';
    $b = (string)preg_replace('/,\d{1,2}$/', '', $g('/Biaya[^\n:]*\(dalam rupiah\)\s*:?\s*(?:Rp\.?\s*)?([\d.,]+)/iu'));

    $tema = 0;
    $q = db()->prepare('SELECT id,nama FROM tema WHERE jenis=?');
    $q->execute([$j]);
    foreach ($q->fetchAll() as $r) {
        if ($t !== '' && mb_stripos($t, $r['nama']) !== false) {
            $tema = (int)$r['id'];
        }
    }

    return [
        'ok'      => trim($t) !== '',
        'judul'   => $g('/Judul[^\n:]*:?[ \t]*\n?[ \t]*([^\n\t]{10,200})/iu'),
        'lama'    => ((int)$g('/Lama[^\n:]*\(dalam minggu\)\s*:?\s*(\d+)/iu')) ?: '',
        'biaya'   => ((int)preg_replace('/\D/', '', $b)) ?: '',
        'tema_id' => $tema,
        'teks'    => mb_substr(trim($t), 0, 700),
    ];
}

// --- Validasi, Penyimpanan & Transisi Status ---
/** Validasi kolom utama (ASVS V2.1.1/V2.2.1). Mengembalikan [data bersih, daftar error]. */
function validate_meta(array $in, string $j, int $pemohonId): array
{
    $err = [];
    $c = [
        'judul'    => trim((string)($in['judul'] ?? '')),
        'tema_id'  => (int)($in['tema_id'] ?? 0),
        'lama'     => $in['lama'] ?? '',
        'biaya'    => $in['biaya'] ?? '',
        'dasar_id' => (int)($in['dasar_id'] ?? 0),
    ];

    $l = mb_strlen($c['judul']);
    if ($l < 10 || $l > 200) {
        $err[] = 'Judul harus 10–200 karakter.';
    }

    $t = db()->prepare('SELECT COUNT(*) FROM tema WHERE id=? AND jenis=?');
    $t->execute([$c['tema_id'], $j]);
    if (!$t->fetchColumn()) {
        $err[] = 'Tema RIP/RIPkM wajib dipilih dari daftar.';
    }

    if (filter_var($c['lama'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 52]]) === false) {
        $err[] = 'Lama kegiatan: bilangan bulat 1–52 minggu.';
    }

    if (filter_var($c['biaya'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10000000000]]) === false) {
        $err[] = 'Biaya: bilangan bulat Rp 1 – 10.000.000.000.';
    }

    if ($j === 'PKM' && !dasar_ok($c['dasar_id'], $pemohonId)) {
        $err[] = 'PkM wajib berdasar penelitian pemohon yang sudah disetujui Kaprodi.';
    }

    return [$c, $err];
}

function create_p(array $u, string $j, array $c, ?array $isi): int
{
    if (!throttle('buat:' . $u['id'], 10, 86400)) {
        throw new Exception('Terlalu banyak proposal baru hari ini (maks. 10).');
    }

    try {
        $s = db()->prepare(
            'INSERT INTO proposal(jenis,judul,pemohon_id,prodi_id,tema_id,lama_minggu,biaya,dasar_id,isi) VALUES(?,?,?,?,?,?,?,?,?) RETURNING id'
        );
        $s->execute([
            $j,
            $c['judul'],
            $u['id'],
            $u['prodi_id'],
            $c['tema_id'],
            (int)$c['lama'],
            (int)$c['biaya'],
            $j === 'PKM' ? $c['dasar_id'] : null,
            $isi !== null ? json_encode($isi, JSON_UNESCAPED_UNICODE) : null,
        ]);
    } catch (PDOException $ex) {
        throw new Exception('Judul yang sama sudah pernah diajukan untuk jenis ini.');
    }

    $id = (int)$s->fetchColumn();
    $s->closeCursor();

    return $id;
}

function update_p(int $id, string $j, array $c, ?array $isi): void
{
    try {
        db()->prepare(
            'UPDATE proposal SET judul=?,tema_id=?,lama_minggu=?,biaya=?,dasar_id=?,isi=COALESCE(?,isi) WHERE id=?'
        )->execute([
            $c['judul'],
            $c['tema_id'],
            (int)$c['lama'],
            (int)$c['biaya'],
            $j === 'PKM' ? $c['dasar_id'] : null,
            $isi !== null ? json_encode($isi, JSON_UNESCAPED_UNICODE) : null,
            $id,
        ]);
    } catch (PDOException $ex) {
        throw new Exception('Judul yang sama sudah pernah diajukan untuk jenis ini.');
    }
}

/** Satu-satunya pintu perpindahan status. Mengembalikan null jika sukses, atau pesan error. */
function go(int $id, string $a, array $u, string $note = ''): ?string
{
    $p = db();
    $p->beginTransaction();

    try {
        $x = getp($id);
        $note = trim($note);

        if (!$x) {
            throw new Exception('Proposal tidak ditemukan.');
        }
        if (!isset(FLOW[$a])) {
            throw new Exception('Aksi tidak dikenal.');
        }
        if (!in_array($a, avail($u, $x), true)) {
            throw new Exception('Aksi ini tidak diizinkan untuk peran/status saat ini.');
        }
        if ($a === 'ajukan') {
            if (!has($id, 'PROPOSAL')) {
                throw new Exception('Berkas proposal belum ada.');
            }
            if ($x['jenis'] === 'PKM' && !dasar_ok((int)$x['dasar_id'], (int)$x['pemohon_id'])) {
                throw new Exception('PkM wajib berdasar penelitian yang sudah disetujui Kaprodi.');
            }
        }
        if ($a === 'serahkan' && !has($id, 'PROPOSAL_TTE')) {
            throw new Exception('Unggah proposal bertanda TTE terlebih dahulu.');
        }
        if ($a === 'serahkan' && !tte_baru($id)) {
            throw new Exception('Berkas dikembalikan PPM: unggah ulang proposal bertanda TTE.');
        }
        if (in_array($a, NEEDNOTE, true) && mb_strlen($note) < 5) {
            throw new Exception('Catatan/alasan wajib diisi (min. 5 karakter).');
        }
        if (mb_strlen($note) > 1000) {
            throw new Exception('Catatan maksimal 1000 karakter.');
        }

        $to = FLOW[$a][1];
        $nomor = $a === 'terima' ? sprintf('PL/%d/%03d/%s', $x['prodi_id'], $id, date('m/Y')) : null;

        $s = $p->prepare(
            "UPDATE proposal
             SET status=?,
                 diajukan_at=CASE WHEN ?='DIAJUKAN' THEN ? ELSE diajukan_at END,
                 nomor=COALESCE(?,nomor)
             WHERE id=? AND status=?"
        );
        $s->execute([$to, $to, gmdate('Y-m-d H:i:s'), $nomor, $id, $x['status']]);

        if ($s->rowCount() !== 1) {
            throw new Exception('Status sudah berubah, muat ulang halaman.');
        }

        $p->prepare(
            'INSERT INTO riwayat(proposal_id,aktor_id,aksi,dari,ke,catatan) VALUES(?,?,?,?,?,?)'
        )->execute([$id, $u['id'], $a, $x['status'], $to, $note]);

        $p->commit();
        return null;
    } catch (Exception $ex) {
        $p->rollBack();
        return $ex->getMessage();
    }
}