<?php

// --- Mode online (Vercel + Supabase) ---
// Aktif bila variabel lingkungan DATABASE_URL diisi. Tanpa itu aplikasi memakai SQLite dan folder storage/.
// Di Vercel disk tidak permanen, jadi sesi dan isi file ikut disimpan di database.

define('ONLINE', (bool)getenv('DATABASE_URL'));
define('DI_VERCEL', (bool)getenv('VERCEL'));

if (DI_VERCEL && !ONLINE) {
    http_response_code(503);
    exit('Database belum diatur: isi variabel DATABASE_URL di pengaturan proyek Vercel.');
}

// Vercel membatasi badan request sekitar 4,5 MB
define('MAKS_MB', DI_VERCEL ? 4 : 5);

/** Alamat IP pengunjung. Header proxy hanya dipercaya di Vercel, yang menimpanya sendiri. */
function ip_klien(): string
{
    if (DI_VERCEL && !empty($_SERVER['HTTP_X_REAL_IP'])) {
        return substr((string)$_SERVER['HTTP_X_REAL_IP'], 0, 64);
    }

    return (string)($_SERVER['REMOTE_ADDR'] ?? '');
}

function pakai_https(): bool
{
    if (DI_VERCEL) {
        return ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    }

    return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
}

/** Koneksi PostgreSQL dari alamat "postgresql://user:sandi@host:port/nama". */
function db_online(): PDO
{
    $u = parse_url((string)getenv('DATABASE_URL'));
    if (!$u || empty($u['host']) || empty($u['user'])) {
        throw new RuntimeException('DATABASE_URL tidak valid.');
    }
    parse_str($u['query'] ?? '', $opsi);
    $dsn = sprintf(
        'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s',
        $u['host'],
        $u['port'] ?? 5432,
        ltrim($u['path'] ?? '/postgres', '/') ?: 'postgres',
        preg_replace('/[^a-z-]/', '', (string)($opsi['sslmode'] ?? 'require'))
    );

    $p = new PDO($dsn, rawurldecode($u['user']), rawurldecode($u['pass'] ?? ''), [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    // Parameter tetap dikirim terpisah dari SQL, tanpa prepared statement bernama
    // (diperlukan oleh "transaction pooler" Supabase)
    $p->setAttribute(Pdo\Pgsql::ATTR_DISABLE_PREPARES, true);

    return $p;
}

/** Path lokal suatu file. $kunci = "uploads/<nama>" atau "tmp/<nama>" dengan nama buatan server. */
function path_file(string $kunci): string
{
    $path = STORAGE . '/' . $kunci;

    if (ONLINE && !is_file($path)) {
        $s = db()->prepare('SELECT data FROM isi_berkas WHERE kunci=?');
        $s->execute([$kunci]);
        $data = $s->fetchColumn();
        if ($data !== false) {
            file_put_contents($path, is_resource($data) ? stream_get_contents($data) : $data);
        }
    }

    return $path;
}

/** Salin isi file ke database agar tetap ada pada request berikutnya. */
function simpan_online(string $kunci): void
{
    if (!ONLINE) {
        return;
    }

    $f = fopen(STORAGE . '/' . $kunci, 'rb');
    $s = db()->prepare('INSERT INTO isi_berkas(kunci,data,waktu) VALUES(?,?,?)');
    $s->bindValue(1, $kunci);
    $s->bindValue(2, $f, PDO::PARAM_LOB);
    $s->bindValue(3, time(), PDO::PARAM_INT);
    $s->execute();
    fclose($f);
}

/** Penyimpanan sesi di database. validateId membuat session.use_strict_mode tetap berlaku. */
final class SesiDb implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $s = db()->prepare('SELECT data FROM sesi WHERE id=? AND waktu>?');
        $s->execute([hash('sha256', $id), time() - 28800]);

        return (string)base64_decode((string)$s->fetchColumn());
    }

    public function write(string $id, string $data): bool
    {
        db()->prepare(
            'INSERT INTO sesi(id,data,waktu) VALUES(?,?,?) ON CONFLICT(id) DO UPDATE SET data=excluded.data, waktu=excluded.waktu'
        )->execute([hash('sha256', $id), base64_encode($data), time()]);

        return true;
    }

    public function destroy(string $id): bool
    {
        db()->prepare('DELETE FROM sesi WHERE id=?')->execute([hash('sha256', $id)]);

        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        db()->prepare('DELETE FROM sesi WHERE waktu<?')->execute([time() - 28800]);

        return 0;
    }

    public function validateId(string $id): bool
    {
        $s = db()->prepare('SELECT COUNT(*) FROM sesi WHERE id=? AND waktu>?');
        $s->execute([hash('sha256', $id), time() - 28800]);

        return (int)$s->fetchColumn() > 0;
    }

    public function updateTimestamp(string $id, string $data): bool
    {
        return $this->write($id, $data);
    }
}
