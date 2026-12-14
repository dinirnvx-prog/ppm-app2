<?php

// --- Satu file keluaran: "dokumen default.docx" yang terisi data formulir + proposal unggahan dosen ---
// Template adalah file milik server (tepercaya). Proposal dosen disisipkan utuh sebagai "altChunk":
// XML-nya TIDAK diurai di server; Microsoft Word yang menggabungkannya saat file dibuka.

const TEMPLATE = __DIR__ . '/../dokumen default.docx';
const NS_W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
const NS_R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
const SISIPAN = 'word/proposal_dosen.docx';

/** Buang byte/karakter yang tidak sah dalam XML. Escaping <, >, & dilakukan otomatis oleh DOM. */
function xml_aman(string $s): string
{
    return trim((string)preg_replace('/[^\x{9}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', ' ', mb_scrub($s, 'UTF-8')));
}

/** Baris tidak kosong dari sebuah textarea. */
function baris(string $s): array
{
    return array_values(array_filter(array_map('trim', preg_split('/\R/', $s) ?: []), 'strlen'));
}

/** "nama, NIP/NPM, bidang". Nama boleh mengandung koma (gelar), jadi dipecah dari kanan. */
function pecah_anggota(string $b): array
{
    $p = array_map('trim', explode(',', $b));
    if (count($p) < 3) {
        return [$p[0], $p[1] ?? '', ''];
    }
    $bidang = array_pop($p);
    $nip = array_pop($p);

    return [implode(', ', $p), $nip, $bidang];
}

// Batas maksimal anggota tim yang bisa ditambahkan lewat formulir (tanpa JavaScript: jumlah
// baris yang ditampilkan diatur lewat tombol "+ Tambah anggota" / "− Kurangi anggota", lihat
// fld_anggota() di views.php, dan dibawa bolak-balik lewat input tersembunyi "an_n").
const ANGGOTA_MAKS = 5;

// Pilihan Bidang/Kelas anggota tim (dropdown, bukan isian bebas).
const BIDANG_ANGGOTA = ['RPL', 'RPK', 'RKS'];

/** Jumlah baris Anggota tim yang sedang ditampilkan/diposkan, dibatasi 1..ANGGOTA_MAKS. */
function anggota_n(array $post): int
{
    return max(1, min(ANGGOTA_MAKS, (int)($post['an_n'] ?? 1)));
}

/**
 * Gabungkan isian per-kolom (nama/NIP-NPM/bidang) dari formulir "Anggota tim" menjadi format
 * internal "nama, NIP/NPM, bidang" satu per baris — format yang sama dipakai isi_template()
 * lewat pecah_anggota(), dan dipakai lagi untuk mengisi ulang formulir ini saat proposal diubah.
 */
function anggota_dari_post(array $post): array
{
    $baris = [];
    $err = [];
    $n = anggota_n($post);

    for ($i = 1; $i <= $n; $i++) {
        $nama = trim((string)($post['an_nama_' . $i] ?? ''));
        $nip = trim((string)($post['an_nip_' . $i] ?? ''));
        $bidang = trim((string)($post['an_bidang_' . $i] ?? ''));

        if ($nama === '' && $nip === '' && $bidang === '') {
            continue;
        }
        if ($nama === '') {
            $err[] = 'Anggota tim baris ' . $i . ': nama wajib diisi bila NIP/NPM atau bidang/kelas diisi.';
            continue;
        }
        if ($bidang !== '' && !in_array($bidang, BIDANG_ANGGOTA, true)) {
            $err[] = 'Anggota tim baris ' . $i . ': bidang/kelas tidak valid.';
            continue;
        }
        if (str_contains($nama, ',') || str_contains($nip, ',')) {
            $err[] = 'Anggota tim baris ' . $i . ': nama dan NIP/NPM tidak boleh mengandung tanda koma.';
            continue;
        }
        if (mb_strlen($nama) > 150 || mb_strlen($nip) > 30) {
            $err[] = 'Anggota tim baris ' . $i . ': isian terlalu panjang.';
            continue;
        }

        $baris[] = $nama . ', ' . $nip . ', ' . $bidang;
    }

    return [implode("\n", $baris), $err];
}

/** "nama luaran, jumlah". Jumlah = bagian setelah koma terakhir bila diawali angka. */
function pecah_luaran(string $b): array
{
    return preg_match('/^(.*),\s*(\d[^,]*)$/u', $b, $m) ? [trim($m[1]), trim($m[2])] : [$b, ''];
}

function teks_p(DOMXPath $q, DOMElement $p): string
{
    $s = '';
    foreach ($q->query('.//w:r/w:t', $p) as $t) {
        $s .= $t->textContent;
    }

    return (string)preg_replace('/\s+/u', '', $s);
}

/** Cari paragraf berdasarkan teksnya (spasi diabaikan). Gagal keras bila template berubah. */
function cari_p(DOMXPath $q, string $kunci): DOMElement
{
    foreach ($q->query('/w:document/w:body/w:p') as $p) {
        if (teks_p($q, $p) === (string)preg_replace('/\s+/u', '', $kunci)) {
            return $p;
        }
    }
    throw new Exception("Template tidak sesuai: bagian \"$kunci\" tidak ditemukan.");
}

function buat_run(DOMDocument $d, ?DOMNode $rPr, string $teks): DOMElement
{
    $r = $d->createElementNS(NS_W, 'w:r');
    $format = $rPr ? $rPr->cloneNode(true) : $d->createElementNS(NS_W, 'w:rPr');
    // sebagian sel tabel tidak menyebut jenis huruf: samakan dengan huruf template
    if ($format->getElementsByTagNameNS(NS_W, 'rFonts')->length === 0) {
        $f = $d->createElementNS(NS_W, 'w:rFonts');
        $f->setAttributeNS(NS_W, 'w:ascii', 'Book Antiqua');
        $f->setAttributeNS(NS_W, 'w:hAnsi', 'Book Antiqua');
        $format->insertBefore($f, $format->firstChild);
    }
    $r->appendChild($format);
    $t = $d->createElementNS(NS_W, 'w:t');
    $t->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
    $t->appendChild($d->createTextNode($teks));
    $r->appendChild($t);

    return $r;
}

/** Ganti seluruh teks paragraf; tiap elemen $isi menjadi satu baris. Format huruf dipertahankan. */
function set_teks(DOMXPath $q, DOMElement $p, array $isi): void
{
    $d = $p->ownerDocument;
    $rPr = $q->query('.//w:r[w:t]/w:rPr', $p)->item(0) ?? $q->query('w:pPr/w:rPr', $p)->item(0);
    foreach (iterator_to_array($q->query('w:r[w:t or w:tab or w:br]', $p)) as $r) {
        $p->removeChild($r);
    }
    foreach (array_values($isi) as $i => $baris) {
        if ($i > 0) {
            $br = $d->createElementNS(NS_W, 'w:r');
            $br->appendChild($d->createElementNS(NS_W, 'w:br'));
            $p->appendChild($br);
        }
        $p->appendChild(buat_run($d, $rPr, xml_aman($baris)));
    }
}

/** Samakan inden kiri-kanan seperti paragraf judul lain agar kedua baris berada di tengah. */
function rata_tengah(DOMXPath $q, DOMElement $p): void
{
    $d = $p->ownerDocument;
    $pPr = $q->query('w:pPr', $p)->item(0);
    foreach (iterator_to_array($q->query('w:ind|w:jc', $pPr)) as $el) {
        $pPr->removeChild($el);
    }
    $ind = $d->createElementNS(NS_W, 'w:ind');
    $ind->setAttributeNS(NS_W, 'w:left', '309');
    $ind->setAttributeNS(NS_W, 'w:right', '1151');
    $jc = $d->createElementNS(NS_W, 'w:jc');
    $jc->setAttributeNS(NS_W, 'w:val', 'center');
    // urutan elemen di dalam pPr diatur skema: ind, jc, lalu rPr
    $rPr = $q->query('w:rPr', $pPr)->item(0);
    $pPr->insertBefore($ind, $rPr);
    $pPr->insertBefore($jc, $rPr);
}

/** Tulis nilai setelah tanda ":" pada baris isian. */
function tambah_nilai(DOMXPath $q, DOMElement $p, string $nilai): void
{
    $rPr = $q->query('.//w:r[w:t]/w:rPr', $p)->item(0);
    $p->appendChild(buat_run($p->ownerDocument, $rPr, ' ' . xml_aman($nilai)));
}

/** Ganti label sebelum tab (dipakai untuk menyesuaikan template PkM menjadi Penelitian). */
function set_label(DOMXPath $q, DOMElement $p, string $label): void
{
    $pertama = true;
    foreach ($q->query('w:r', $p) as $r) {
        if ($q->query('w:tab', $r)->length) {
            break;
        }
        foreach ($q->query('w:t', $r) as $t) {
            $t->textContent = $pertama ? $label : '';
            $pertama = false;
        }
    }
}

/** Sisipkan baris isian baru (huruf urutannya mengikuti penomoran Word) setelah paragraf acuan. */
function sisip_baris(DOMXPath $q, DOMElement $acuan, string $label, string $nilai): DOMElement
{
    $baru = $acuan->cloneNode(true);
    $acuan->parentNode->insertBefore($baru, $acuan->nextSibling);
    $runs = iterator_to_array($q->query('w:r', $baru));
    set_label($q, $baru, $label);
    // buang nilai lama yang ikut tersalin: semua run setelah run berisi ":"
    $lewatTitikDua = false;
    foreach ($runs as $r) {
        if ($lewatTitikDua) {
            $baru->removeChild($r);
        } elseif (trim($r->textContent) === ':') {
            $lewatTitikDua = true;
        }
    }
    tambah_nilai($q, $baru, $nilai);

    return $baru;
}

/** Isi tabel: baris pertama adalah judul kolom, sisanya "1.", "2.", ... ditambah bila perlu. */
function isi_tabel(DOMXPath $q, DOMElement $tabel, array $data): void
{
    $rows = iterator_to_array($q->query('w:tr', $tabel));
    $contoh = $rows[1]->cloneNode(true);
    while (count($rows) - 1 < count($data)) {
        $rows[] = $tabel->appendChild($contoh->cloneNode(true));
    }
    foreach ($data as $i => $kolom) {
        $sel = $q->query('w:tc', $rows[$i + 1]);
        foreach (array_merge([($i + 1) . '.'], $kolom) as $c => $nilai) {
            $p = $q->query('w:p', $sel->item($c))->item(0);
            // dua nomor pertama sudah tercetak di template
            if ($c > 0 || $i >= 2) {
                set_teks($q, $p, [$nilai]);
            }
        }
    }
}

/**
 * Isi file proposal dosen. Bila yang diberikan sudah berupa file gabungan, ambil proposal di dalamnya
 * supaya halaman sampul tidak menumpuk saat data diubah.
 */
function isi_proposal(string $path): string
{
    $z = new ZipArchive;
    if ($z->open($path) !== true) {
        throw new Exception('File proposal tidak dapat dibuka. Unggah ulang file DOCX.');
    }
    $s = $z->statName(SISIPAN);
    $dalam = $s && $s['size'] <= 6 * 1048576 ? $z->getFromName(SISIPAN) : false;
    $z->close();

    return $dalam !== false ? $dalam : (string)file_get_contents($path);
}

/** Ukuran kertas dan margin proposal dosen. Hanya angka yang diambil (pola teks, tanpa parser XML). */
function tata_letak(string $docx): array
{
    $hasil = [
        'pgSz'  => ['w' => '11906', 'h' => '16838'],
        'pgMar' => ['top' => '1701', 'right' => '1134', 'bottom' => '1701', 'left' => '1701'],
    ];

    $tmp = tempnam(STORAGE . '/tmp', 'tl');
    file_put_contents($tmp, $docx);
    $z = new ZipArchive;
    $xml = '';
    if ($z->open($tmp) === true) {
        $s = $z->statName('word/document.xml');
        if ($s && $s['size'] <= 20 * 1048576) {
            $xml = (string)$z->getFromName('word/document.xml');
        }
        $z->close();
    }
    @unlink($tmp);

    foreach ($hasil as $tag => $atribut) {
        if (preg_match_all('/<w:' . $tag . '\b[^>]*>/', $xml, $m)) {
            $terakhir = end($m[0]);
            foreach (array_keys($atribut) as $a) {
                if (preg_match('/\bw:' . $a . '="(\d{1,5})"/', $terakhir, $v)) {
                    $hasil[$tag][$a] = $v[1];
                }
            }
        }
    }

    return $hasil;
}

/** Tutup bagian template, lalu tempatkan proposal dosen di halaman baru dengan tata letaknya sendiri. */
function sisipkan_proposal(ZipArchive $z, DOMXPath $q, string $proposal): void
{
    $dom = $q->document;
    $body = $q->query('/w:document/w:body')->item(0);
    $akhir = $q->query('w:sectPr', $body)->item(0);
    if (!$akhir) {
        throw new Exception('Template tidak sesuai: pengaturan halaman terakhir tidak ditemukan.');
    }

    // halaman tanda tangan tetap memakai pengaturan template
    $p = $dom->createElementNS(NS_W, 'w:p');
    $pPr = $dom->createElementNS(NS_W, 'w:pPr');
    $pPr->appendChild($akhir->cloneNode(true));
    $p->appendChild($pPr);
    $body->insertBefore($p, $akhir);

    $chunk = $dom->createElementNS(NS_W, 'w:altChunk');
    $chunk->setAttributeNS(NS_R, 'r:id', 'rIdProposal');
    // matchSrc: huruf dan gaya proposal dosen dipertahankan, tidak ditimpa gaya template
    $opsi = $dom->createElementNS(NS_W, 'w:altChunkPr');
    $opsi->appendChild($dom->createElementNS(NS_W, 'w:matchSrc'));
    $chunk->appendChild($opsi);
    $body->insertBefore($chunk, $akhir);

    foreach (tata_letak($proposal) as $tag => $atribut) {
        $el = $q->query('w:' . $tag, $akhir)->item(0);
        foreach ($atribut as $nama => $nilai) {
            $el?->setAttributeNS(NS_W, 'w:' . $nama, $nilai);
        }
    }

    $z->addFromString(SISIPAN, $proposal);
    $z->addFromString('word/_rels/document.xml.rels', str_replace(
        '</Relationships>',
        '<Relationship Id="rIdProposal" Type="' . NS_R . '/aFChunk" Target="proposal_dosen.docx"/></Relationships>',
        (string)$z->getFromName('word/_rels/document.xml.rels')
    ));
    $z->addFromString('[Content_Types].xml', str_replace(
        '</Types>',
        '<Override PartName="/' . SISIPAN . '" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>',
        (string)$z->getFromName('[Content_Types].xml')
    ));
}

function tanggal_id(): string
{
    $bulan = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    return date('j') . ' ' . $bulan[(int)date('n') - 1] . ' ' . date('Y');
}

/** Mengisi template, menyisipkan proposal, mengembalikan path DOCX sementara. $x = hasil getp(), $isi = kolom formulir. */
function isi_template(array $x, array $isi, string $fileProposal): string
{
    if (!is_file(TEMPLATE)) {
        throw new Exception('File "dokumen default.docx" tidak ditemukan.');
    }

    $proposal = isi_proposal($fileProposal);
    $out = STORAGE . '/tmp/' . bin2hex(random_bytes(8)) . '.docx';
    copy(TEMPLATE, $out);

    $z = new ZipArchive;
    if ($z->open($out) !== true) {
        throw new Exception('Template tidak dapat dibuka.');
    }

    $dom = new DOMDocument;
    $dom->loadXML((string)$z->getFromName('word/document.xml'), LIBXML_NONET);
    $q = new DOMXPath($dom);
    $q->registerNamespace('w', NS_W);

    $pkm = $x['jenis'] === 'PKM';
    $kata = $pkm ? 'Pengabdian' : 'Penelitian';
    $anggota = array_map('pecah_anggota', baris((string)($isi['anggota'] ?? '')));
    $luaran = array_map('pecah_luaran', baris((string)($isi['luaran'] ?? '')));

    // Semua paragraf dicari dulu, sebelum teksnya diubah
    $p = [];
    foreach ([
        'sampul'    => 'PROPOSAL PENGABDIAN KEPADA MASYARAKAT',
        'tema_s'    => 'Judul/Tema Pengabdian Kepada Masyarakat',
        'tim_s'     => 'Ketua Anggota',
        'tahun_s'   => '2026',
        'sah'       => 'HALAMAN PENGESAHAN PROPOSAL PROGRAM PENGABDIAN KEPADA',
        'sah2'      => 'MASYARAKAT TAHUN 2026',
        'l_judul'   => 'Judul Pengabdian',
        'judul'     => 'Tuliskan judul pengabdian kepada masyarakat.',
        'nama'      => 'Nama Lengkap :',
        'jabatan'   => 'Jabatan :',
        'nip'       => 'NIP :',
        'prodi'     => 'Prodi/Bidang Minat :',
        'kelompok'  => 'Kelompok Keilmuan :',
        'telp'      => 'Telp/HP :',
        'email'     => 'E-mail :',
        'lama'      => 'Lama Pengabdian (dalam minggu) :',
        'biaya'     => 'Biaya Pengabdian (dalam rupiah) :',
        'cpl'       => 'CPL Program Studi Terkait :',
        'tema'      => 'Tema RIPkM Terkait :',
        'mitra'     => 'Mitra Pengabdian :',
        'adopsi'    => 'Target Adopsi Masyarakat :',
        'luaran'    => 'Target output (luaran) Pengabdian :',
        'tanggal'   => 'Bogor, 20….',
    ] as $k => $kunci) {
        $p[$k] = cari_p($q, $kunci);
    }

    // Sampul
    set_teks($q, $p['tema_s'], [$x['judul']]);
    set_teks($q, $p['tim_s'], array_merge(
        [$x['pemohon'] . ' (Ketua)'],
        array_map(fn(array $a): string => $a[0] . ' (Anggota)', $anggota)
    ));
    $ind = $q->query('w:pPr/w:ind', $p['tim_s'])->item(0);
    if ($ind) {
        $ind->setAttributeNS(NS_W, 'w:left', '720');
        $ind->setAttributeNS(NS_W, 'w:right', '720');
    }
    set_teks($q, $p['tahun_s'], [date('Y')]);

    if ($pkm) {
        set_teks($q, $p['sah2'], ['MASYARAKAT TAHUN ' . date('Y')]);
    } else {
        set_teks($q, $p['sampul'], ['PROPOSAL', 'PENELITIAN']);
        rata_tengah($q, $p['sampul']);
        set_teks($q, $p['sah'], ['HALAMAN PENGESAHAN', 'PROPOSAL PROGRAM PENELITIAN']);
        set_teks($q, $p['sah2'], ['TAHUN ' . date('Y')]);
        set_teks($q, $p['l_judul'], ['Judul Penelitian']);
        set_label($q, $p['tema'], 'Tema RIP Terkait');
        set_label($q, $p['adopsi'], 'Potensi Adopsi Luaran');
        foreach (['lama' => 'Lama %s (dalam minggu)', 'biaya' => 'Biaya %s (dalam rupiah)', 'mitra' => 'Mitra %s', 'luaran' => 'Target output (luaran) %s'] as $k => $f) {
            set_label($q, $p[$k], sprintf($f, $kata));
        }
    }

    // Halaman pengesahan
    set_teks($q, $p['judul'], [$x['judul']]);
    foreach ([
        'nama'     => $x['pemohon'],
        'jabatan'  => $isi['jabatan'] ?? '',
        'nip'      => $x['nip'],
        'prodi'    => $x['prodi'],
        'kelompok' => $isi['kelompok'] ?? '',
        'telp'     => $isi['telp'] ?? '',
        'email'    => $isi['email'] ?? '',
        'lama'     => $x['lama_minggu'] . ' minggu',
        'biaya'    => 'Rp ' . number_format((int)$x['biaya'], 0, ',', '.'),
        'cpl'      => implode('; ', baris((string)($isi['cpl'] ?? ''))),
        'tema'     => $x['tema'],
        'mitra'    => implode('; ', baris((string)($isi['mitra'] ?? ''))) ?: '-',
        'adopsi'   => implode('; ', baris((string)($isi['adopsi'] ?? ''))),
    ] as $k => $nilai) {
        tambah_nilai($q, $p[$k], (string)$nilai);
    }

    // Isian formulir yang belum punya tempat di template
    if (!$pkm) {
        sisip_baris($q, $p['tema'], 'Jenis Penelitian', (string)($isi['jenis_pen'] ?? ''));
    } elseif ($x['dasar']) {
        sisip_baris($q, $p['tema'], 'Dasar Penelitian', $x['dasar']);
    }

    $tabel = $q->query('/w:document/w:body/w:tbl');
    if ($tabel->length < 2) {
        throw new Exception('Template tidak sesuai: tabel anggota/luaran tidak ditemukan.');
    }
    isi_tabel($q, $tabel->item(0), $anggota);
    isi_tabel($q, $tabel->item(1), $luaran);

    // Tanggal dan nama ketua tim pada kolom tanda tangan
    set_teks($q, $p['tanggal'], ['Bogor, ' . tanggal_id()]);
    foreach ($q->query('/w:document/w:body/w:p') as $par) {
        $titik = $q->query('w:r/w:t[starts-with(., "…")]', $par);
        if ($titik->length === 2) {
            $titik->item(1)->textContent = xml_aman($x['pemohon']);
            break;
        }
    }

    sisipkan_proposal($z, $q, $proposal);
    $z->addFromString('word/document.xml', (string)$dom->saveXML());
    $z->close();

    return $out;
}
