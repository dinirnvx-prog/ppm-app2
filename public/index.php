<?php

require __DIR__ . '/../src/lib.php';
require __DIR__ . '/../src/views.php';

// Header keamanan browser (ASVS V3.4)
header_remove('X-Powered-By');
header("Content-Security-Policy: default-src 'self'; script-src 'none'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cross-Origin-Opener-Policy: same-origin');
header('Cross-Origin-Resource-Policy: same-origin');
if (HTTPS) {
    header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
}

/** Hentikan request dengan kode HTTP yang sesuai dan pesan singkat. */
function tolak(int $kode, string $pesan)
{
    http_response_code($kode);
    header('Content-Type: text/plain; charset=UTF-8');
    exit($pesan);
}

// Hanya metode yang dipakai aplikasi (ASVS V4.1.4)
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD', 'POST'], true)) {
    header('Allow: GET, HEAD, POST');
    tolak(405, 'Metode tidak diizinkan');
}

// Semua parameter harus teks tunggal; bentuk array ditolak (ASVS V2.2.1)
foreach ([$_GET, $_POST] as $sumberInput) {
    foreach ($sumberInput as $nilai) {
        if (!is_string($nilai)) {
            tolak(400, 'Parameter tidak valid');
        }
    }
}

$u = me();
$r = $_GET['r'] ?? 'home';
$id = (int)($_GET['id'] ?? 0);
$j = in_array($_GET['j'] ?? '', ['PENELITIAN', 'PKM'], true) ? $_GET['j'] : 'PENELITIAN';

$flash = $_SESSION['f'] ?? '';
unset($_SESSION['f']);

$err = [];
$old = [];
$vErr = '';
$lerr = '';

function back(string $to, string $m = '')
{
    $_SESSION['f'] = $m;
    header("Location: $to");
    exit;
}

function finish(int $id, bool $aj)
{
    $m = $aj ? go($id, 'ajukan', me()) : null;
    $msg = $aj
        ? ($m ? 'Tersimpan sebagai draf, belum diajukan: ' . $m : 'Proposal diajukan ke Kaprodi.')
        : 'Draf tersimpan.';

    back("index.php?r=view&id=$id", $msg);
}

// --- Penanganan Request POST ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $a = $_POST['a'] ?? '';

    if ($a === 'login') {
        $n = strtolower(trim((string)($_POST['username'] ?? '')));

        // Hanya percobaan GAGAL yang dihitung: per akun+alamat IP, dan per alamat IP
        $ip = ip_klien();
        $sandi = (string)($_POST['password'] ?? '');
        $kunciAkun = 'login:' . substr($n, 0, 50) . '|' . $ip;
        $kunciIp = 'login-ip:' . $ip;

        if (penuh($kunciAkun, 10, 900) || penuh($kunciIp, 30, 900)) {
            http_response_code(429);
            $lerr = 'Terlalu banyak percobaan. Coba lagi 15 menit lagi.';
        } else {
            $q = false;
            // allowlist format username dan batas panjang kata sandi (ASVS V2.2.1)
            if (preg_match('/^[a-z0-9_]{3,50}$/D', $n) && strlen($sandi) <= 128) {
                $s = db()->prepare('SELECT * FROM users WHERE username=?');
                $s->execute([$n]);
                $q = $s->fetch();
            }

            if ($q && password_verify($sandi, $q['pass'])) {
                session_regenerate_id(true);
                $_SESSION['uid'] = (int)$q['id'];
                unset($_SESSION['t']); // token CSRF baru setelah login
                back('index.php');
            }

            catat($kunciAkun);
            catat($kunciIp);
            $lerr = 'Username atau kata sandi salah.';
        }
    } elseif ($a === 'logout') {
        $_SESSION = [];
        session_destroy();
        header('Location: index.php');
        exit;
    } elseif ($u) {
        // Batas unggahan per pengguna (ASVS V2.4.1) dan pembersihan file sementara
        if (array_filter($_FILES, fn(array $f): bool => $f['error'] !== UPLOAD_ERR_NO_FILE)) {
            if (!throttle('unggah:' . $u['id'], 30, 3600)) {
                tolak(429, 'Terlalu banyak unggahan. Coba lagi nanti.');
            }
            bersihkan_tmp();
        }

        if ($a === 'upload' && can_create($u)) {
            $j = in_array($_POST['jenis'] ?? '', ['PENELITIAN', 'PKM'], true) ? $_POST['jenis'] : 'PENELITIAN';
            [$er, $ext] = check_upload('f_prop');

            if ($er) {
                $err[] = $er;
                $r = 'ajukan';
            } else {
                $n = bin2hex(random_bytes(12)) . '.' . $ext;
                move_uploaded_file($_FILES['f_prop']['tmp_name'], STORAGE . "/tmp/$n");
                simpan_online("tmp/$n");
                $_SESSION['pend'] = [
                    'f'    => $n,
                    'ext'  => $ext,
                    'nama' => mb_substr(basename($_FILES['f_prop']['name']), 0, 120),
                    'j'    => $j,
                    'sc'   => scan(STORAGE . "/tmp/$n", $ext, $j),
                ];
                back('index.php?r=review&j=' . $j);
            }
        }

        if ($a === 'review' && can_create($u)) {
            $id = (int)($_POST['id'] ?? 0);
            $j = $_POST['jenis'] ?? '';
            $x = $id ? getp($id) : null;
            $pend = $_SESSION['pend'] ?? null;

            if (!in_array($j, ['PENELITIAN', 'PKM'], true) || ($id && (!$x || !owner_ok($u, $x) || !in_array($x['status'], ['DRAFT', 'REVISI'], true) || $j !== $x['jenis']))) {
                tolak(403, 'Tidak diizinkan');
            }

            [$c, $err] = validate_meta($_POST, $j, $x ? (int)$x['pemohon_id'] : (int)$u['id']);

            if (!$id && (!$pend || !is_file(path_file('tmp/' . $pend['f'])))) {
                $err[] = 'Sesi unggahan habis, unggah ulang file.';
            }

            if (!$err) {
                try {
                    if ($id) {
                        update_p($id, $j, $c, null);
                        $m = store($id, 'PROPOSAL', 'f_prop');
                        if ($m) {
                            $err[] = $m;
                        }
                    } else {
                        $id = create_p($u, $j, $c, null);
                        reg($id, 'PROPOSAL', path_file('tmp/' . $pend['f']), $pend['nama'], $pend['ext']);
                        unset($_SESSION['pend']);
                    }
                } catch (Exception $ex) {
                    $err[] = $ex->getMessage();
                }
            }

            if (!$err) {
                finish($id, ($_POST['go'] ?? '') === 'ajukan');
            }

            http_response_code(422);
            $old = $c;
            $r = 'review';
        }

        if ($a === 'gen' && can_create($u)) {
            $id = (int)($_POST['id'] ?? 0);
            $j = $_POST['jenis'] ?? '';
            $x = $id ? getp($id) : null;

            if (!in_array($j, ['PENELITIAN', 'PKM'], true) || ($id && (!$x || !owner_ok($u, $x) || !in_array($x['status'], ['DRAFT', 'REVISI'], true) || $j !== $x['jenis']))) {
                tolak(403, 'Tidak diizinkan');
            }

            // Tombol "+ Tambah anggota" / "− Kurangi anggota": hanya mengubah jumlah baris yang
            // ditampilkan (lihat fld_anggota()). Isian lain TIDAK divalidasi maupun disimpan, supaya
            // kolom yang belum lengkap tidak memunculkan galat saat pengguna masih menyusun formulir.
            if (isset($_POST['an_tambah']) || isset($_POST['an_kurang'])) {
                $isi = [];
                foreach (FIELDS[$j] as $f) {
                    $isi[$f[0]] = $f[0] === 'anggota' ? '' : trim((string)($_POST['f_' . $f[0]] ?? ''));
                }
                $c = [
                    'judul'    => $_POST['judul'] ?? '',
                    'tema_id'  => $_POST['tema_id'] ?? '',
                    'lama'     => $_POST['lama'] ?? '',
                    'biaya'    => $_POST['biaya'] ?? '',
                    'dasar_id' => $_POST['dasar_id'] ?? '',
                ];
                $err = [];
                $old = array_merge($isi, $c);
                $r = 'gen';
            } else {
                [$c, $err] = validate_meta($_POST, $j, $x ? (int)$x['pemohon_id'] : (int)$u['id']);
                $isi = [];

                foreach (FIELDS[$j] as $f) {
                    if ($f[0] === 'anggota') {
                        [$v, $errAnggota] = anggota_dari_post($_POST);
                        $err = array_merge($err, $errAnggota);
                    } else {
                        $v = trim((string)($_POST['f_' . $f[0]] ?? ''));
                    }
                    $isi[$f[0]] = $v;

                    if ($v === '' && ($f[4] ?? true)) {
                        $err[] = $f[1] . ' wajib diisi.';
                    }
                    if (mb_strlen($v) > 5000) {
                        $err[] = $f[1] . ' maksimal 5000 karakter.';
                    }
                    if (($f[3] ?? null) && $v !== '' && !in_array($v, $f[3], true)) {
                        $err[] = $f[1] . ' tidak valid.';
                    }
                    if (in_array($f[0], ['jabatan', 'kelompok', 'email'], true) && mb_strlen($v) > 100) {
                        $err[] = $f[1] . ' maksimal 100 karakter.';
                    }
                    if ($f[0] === 'email' && $v !== '' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
                        $err[] = 'Format e-mail tidak valid.';
                    }
                    if ($f[0] === 'telp' && $v !== '' && !preg_match('/^(\+62|08)\d{8,12}$/D', $v)) {
                        $err[] = 'Telp/HP harus diawali 08 atau +62, tanpa spasi.';
                    }
                    if (in_array($f[0], ['anggota', 'luaran'], true) && count(baris($v)) > 20) {
                        $err[] = $f[1] . ' maksimal 20 baris.';
                    }
                }

                // File diperiksa sebelum data disimpan. Wajib untuk proposal baru, opsional saat mengubah.
                $adaFile = ($_FILES['f_prop']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
                if (!$id || $adaFile) {
                    [$er] = check_upload('f_prop', ['docx']);
                    if ($er) {
                        $err[] = 'File proposal: ' . $er;
                    }
                }

                if (!$err) {
                    try {
                        if ($id) {
                            update_p($id, $j, $c, $isi);
                        } else {
                            $id = create_p($u, $j, $c, $isi);
                        }
                        // Satu file keluaran: template terisi + proposal dosen. Tanpa file baru, pakai proposal sebelumnya.
                        $sumber = $adaFile ? $_FILES['f_prop']['tmp_name'] : berkas_proposal($id);
                        reg($id, 'PROPOSAL', isi_template(getp($id), $isi, $sumber), 'Proposal_Pengajuan_' . $id . '.docx', 'docx');
                    } catch (Exception $ex) {
                        $err[] = $ex->getMessage();
                    }
                }

                if (!$err) {
                    finish($id, ($_POST['go'] ?? '') === 'ajukan');
                }

                http_response_code(422);
                $old = array_merge($isi, $c);
                $r = 'gen';
            }
        }

        if ($a === 'act') {
            $id = (int)($_POST['id'] ?? 0);
            $ak = $_POST['aksi'] ?? '';
            $m = null;
            $x = getp($id);
            $boleh = $x && in_array($ak, avail($u, $x), true);

            if ($ak === 'serahkan') {
                if ($boleh) {
                    foreach (['f_tte' => 'PROPOSAL_TTE', 'f_lain' => 'LAINNYA'] as $f => $tp) {
                        $m = store($id, $tp, $f);
                        if ($m) {
                            break;
                        }
                    }
                }
            }

            $m = $m ?: go($id, $ak, $u, (string)($_POST['catatan'] ?? ''));

            if (!$m) {
                back("index.php?r=view&id=$id", 'Berhasil: ' . (ACT[$ak][0] ?? $ak) . '.');
            }

            http_response_code($boleh ? 422 : 403);
            $vErr = $m;
            $r = 'view';
        }
    }
}

// --- Cek Autentikasi ---
if (!$u) {
    layout('Masuk', v_login($lerr), null);
    exit;
}

// --- Unduhan Berkas ---
if ($r === 'file') {
    $s = db()->prepare('SELECT b.*,p.pemohon_id,p.prodi_id,p.status FROM berkas b JOIN proposal p ON p.id=b.proposal_id WHERE b.id=?');
    $s->execute([$id]);
    $f = $s->fetch();

    if (!$f || !can_view($u, $f)) {
        tolak(403, 'Tidak diizinkan');
    }

    // nama ASCII sebagai cadangan + filename* terenkode (RFC 6266, ASVS V5.4.2)
    $safeName = (string)preg_replace('/[^A-Za-z0-9._ -]/', '_', $f['nama_asli']);
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $safeName . '"; filename*=UTF-8\'\'' . rawurlencode($f['nama_asli']));
    readfile(path_file('uploads/' . $f['nama_simpan']));
    exit;
}

// --- Perenderan Halaman ---
$x = $id ? getp($id) : null;
$editable = $x && owner_ok($u, $x) && in_array($x['status'], ['DRAFT', 'REVISI'], true);

if ($r === 'ajukan' && can_create($u)) {
    layout('Ajukan', v_ajukan($j, $err), $u, $flash);
} elseif ($r === 'gen' && can_create($u) && (!$id || $editable)) {
    layout('Buat proposal', v_gen($u, $x['jenis'] ?? $j, $old ?: ($x ? xdata($x) : []), $err, $x), $u, $flash);
} elseif ($r === 'review' && can_create($u) && !$id) {
    $pd = $_SESSION['pend'] ?? null;
    if (!$pd) {
        back('index.php?r=ajukan&j=' . $j, 'Unggah file terlebih dahulu.');
    }
    $j = $pd['j'];
    layout('Periksa hasil pindai', v_review($j, $old ?: $pd['sc'], $err, $pd['sc'], $pd['nama'], null), $u, $flash);
} elseif ($r === 'edit' && $editable) {
    $view = $x['isi'] !== null
        ? v_gen($u, $x['jenis'], xdata($x), [], $x)
        : v_review($x['jenis'], xdata($x), [], null, '', $x);
    layout('Ubah', $view, $u, $flash);
} elseif ($r === 'review' && $editable) {
    layout('Ubah', v_review($x['jenis'], $old ?: xdata($x), $err, null, '', $x), $u, $flash);
} elseif ($r === 'view' && $x && can_view($u, $x)) {
    layout($x['judul'], v_view($u, $x, $vErr), $u, $flash);
} else {
    // meminta halaman/objek yang bukan haknya: tetap tampilkan dashboard, dengan status 403
    if ($r !== 'home') {
        http_response_code(403);
    }
    layout('Dashboard', v_home($u), $u, $flash);
}