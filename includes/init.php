<?php
/**
 * Inti aplikasi: konfigurasi, keamanan (sesi, CSRF, header, throttle), database, helper, autentikasi.
 * Setiap halaman cukup memanggil: require __DIR__ . '/includes/init.php';
 */
define('ROOT', dirname(__DIR__));
require ROOT . '/config.php';
require __DIR__ . '/icons.php';
date_default_timezone_set('Asia/Jakarta');
mb_internal_encoding('UTF-8');
ob_start();

/* ---------- mode debug: hanya otomatis menyala pada akses langsung dari komputer sendiri (localhost) ---------- */
$_lokal = in_array($_SERVER['REMOTE_ADDR'] ?? 'cli', ['127.0.0.1', '::1', 'cli'], true)
    && !array_intersect(array_keys($_SERVER), ['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_FORWARDED', 'HTTP_CF_CONNECTING_IP'])
    && in_array(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? 'localhost'), ['localhost', '127.0.0.1', '[::1]'], true);
defined('DEBUG') || define('DEBUG', $_lokal);
define('HTTPS', (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['SERVER_PORT'] ?? 0) == 443 || str_starts_with(APP_URL, 'https:'));

error_reporting(E_ALL);
ini_set('display_errors', DEBUG ? '1' : '0');
ini_set('log_errors', '1');
if (is_dir(ROOT . '/storage') && is_writable(ROOT . '/storage')) ini_set('error_log', ROOT . '/storage/error.log');

set_exception_handler(function (Throwable $t) {
    error_log('[USG] ' . get_class($t) . ': ' . $t->getMessage() . ' di ' . $t->getFile() . ':' . $t->getLine());
    while (ob_get_level()) ob_end_clean();
    http_response_code(500);
    if (DEBUG) exit('<pre style="padding:20px;white-space:pre-wrap">' . htmlspecialchars((string) $t) . '</pre>');
    include ROOT . '/500.php';
    exit;
});

/* ---------- alamat dasar aplikasi (mis. "/usg/" di XAMPP, "/" di hosting) ---------- */
$_sf = str_replace('\\', '/', (string) realpath($_SERVER['SCRIPT_FILENAME'] ?? ''));
$_rt = str_replace('\\', '/', ROOT);
$_rel = stripos($_sf, $_rt . '/') === 0 ? substr($_sf, strlen($_rt) + 1) : '';
$_sn = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
define('BASE', $_rel !== '' && str_ends_with($_sn, $_rel) ? substr($_sn, 0, -strlen($_rel)) : '/');
define('HALAMAN_INI', $_rel);

/* ---------- input: parameter yang bukan daftar (mis. password[]=x) dibuang agar tidak memicu galat konversi array ---------- */
(function () {
    $daftar = ['ids', 'label', 'izin', 'v_nama', 'v_stok', 'v_id', 'v_awal'];      // satu-satunya parameter yang sah berbentuk array
    foreach ($_GET as $k => $v) if (is_array($v) && !in_array($k, $daftar, true)) unset($_GET[$k]);
    foreach ($_POST as $k => $v) if (is_array($v) && !in_array($k, $daftar, true)) unset($_POST[$k]);
})();

/* ---------- sesi aman (halaman publik tanpa data pribadi, mis. robots/sitemap, boleh mendefinisikan TANPA_SESI) ---------- */
if (!defined('TANPA_SESI')) {
$_sp = sys_get_temp_dir() . '/usg_sess_' . substr(md5(ROOT), 0, 8);
if (@is_dir($_sp) || @mkdir($_sp, 0700, true)) session_save_path($_sp);
ini_set('session.gc_maxlifetime', (string) IDLE_MAX);
ini_set('session.gc_probability', '1');
ini_set('session.gc_divisor', '100');
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_name('USGSESS');
session_set_cookie_params(['lifetime' => 0, 'path' => BASE, 'secure' => HTTPS, 'httponly' => true, 'samesite' => 'Lax']);
session_start();
} else {
    $_SESSION = [];
}

/* ---------- header keamanan ---------- */
header_remove('X-Powered-By');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self'; font-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
if (HTTPS) header('Strict-Transport-Security: max-age=31536000');
header('Cache-Control: no-store');

/* ---------- konstanta domain ---------- */
const STATUS = [
    'belum_bayar' => 'Menunggu Pembayaran', 'menunggu_validasi' => 'Menunggu Validasi', 'diproses' => 'Diproses',
    'dikirim' => 'Dikirim', 'siap_diambil' => 'Siap Diambil', 'selesai' => 'Selesai', 'dibatalkan' => 'Dibatalkan',
];
const STATUS_PENDAPATAN = ['diproses', 'dikirim', 'siap_diambil', 'selesai'];   // pesanan yang dihitung sebagai penjualan
const BAYAR = ['cod' => 'COD / Bayar di Tempat', 'transfer' => 'Transfer Bank', 'ewallet' => 'E-Wallet / QRIS'];
const AMBIL = ['dikirim' => 'Dikirim ke Alamat', 'ambil' => 'Ambil di Galeri USG'];
const BULAN = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const JENIS_PELANGGAN = ['Sivitas Akademika UNUSA', 'Umum'];
const MENU = [   // kode => [nama, ikon, aksi yang tersedia, hanya superadmin?]
    'dashboard' => ['Dashboard', 'home', ['lihat'], false],
    'produk' => ['Data Produk', 'box', ['lihat', 'tambah', 'ubah', 'hapus'], false],
    'kategori' => ['Kategori Produk', 'tag', ['lihat', 'tambah', 'ubah', 'hapus'], false],
    'pesanan' => ['Kelola Pesanan', 'clipboard', ['lihat', 'ubah'], false],
    'validasi' => ['Validasi Transaksi', 'circle-check', ['lihat', 'ubah'], false],
    'laporan' => ['Laporan Operasional', 'chart', ['lihat', 'tambah', 'ubah', 'hapus'], false],
    'akun' => ['Kelola Pengguna', 'users', ['lihat', 'tambah', 'ubah', 'hapus'], true],
    'hak_akses' => ['Hak Akses', 'shield', ['lihat', 'ubah'], true],
    'pengaturan' => ['Pengaturan Toko', 'settings', ['lihat', 'ubah'], false],
    'log' => ['Log Aktivitas', 'list', ['lihat'], false],
];

/* ---------- database ---------- */
function db(): PDO
{
    static $pdo;
    if ($pdo) return $pdo;
    $mysql = str_starts_with(DB_DSN, 'mysql:');
    $opt = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
    if ($mysql) $opt[PDO::MYSQL_ATTR_FOUND_ROWS] = true;
    $pdo = new PDO(DB_DSN, DB_USER, DB_PASS, $opt);
    $pdo->exec($mysql ? "SET time_zone = '+07:00'" : 'PRAGMA foreign_keys = ON');
    return $pdo;
}
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function rows(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function row(string $sql, array $p = []): ?array { return q($sql, $p)->fetch() ?: null; }
function val(string $sql, array $p = []) { return q($sql, $p)->fetchColumn(); }
function transaksi(callable $f)      // jalankan dalam satu transaksi; deadlock/lock-wait diulang otomatis (maks. 3x)
{
    $pdo = db();
    for ($coba = 1; ; $coba++) {
        $pdo->beginTransaction();
        try { $r = $f(); $pdo->commit(); return $r; }
        catch (Throwable $t) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $macet = $t instanceof PDOException && ((string) $t->getCode() === '40001' || in_array((int) ($t->errorInfo[1] ?? 0), [1213, 1205, 5, 6], true));   // MySQL deadlock/lock-wait; SQLite busy/locked
            if (!$macet || $coba >= 3) throw $t;
            usleep(random_int(20, 120) * 1000);
        }
    }
}
function marks(array $a): string { return implode(',', array_fill(0, count($a), '?')); }
function like(string $s): string { return '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $s) . '%'; }

/* ---------- pengaturan toko (tabel pengaturan) ---------- */
function cfg(string $k, string $d = ''): string
{
    static $c;
    $c ??= array_column(rows('SELECT kunci, nilai FROM pengaturan'), 'nilai', 'kunci');
    return (string) ($c[$k] ?? $d);
}
function cfg_simpan(string $k, string $v): void
{
    if (!q('UPDATE pengaturan SET nilai = ? WHERE kunci = ?', [$v, $k])->rowCount() && val('SELECT COUNT(*) FROM pengaturan WHERE kunci = ?', [$k]) == 0)
        q('INSERT INTO pengaturan (kunci, nilai) VALUES (?, ?)', [$k, $v]);
}

/* ---------- tema tampilan (Pengaturan Toko > Tampilan) ---------- */
const TEMA = [
    'hijau'  => ['Hijau UNUSA', '#0b6b38'],
    'ocean'  => ['Ocean (biru)', '#0e4a8f'],
    'sunset' => ['Sunset (oranye)', '#b03a0f'],
    'mint'   => ['Mint (tosca)', '#0e6b64'],
];
/** Atribut <body> untuk tema + animasi latar (anim: 1 = ikuti pengaturan gerak perangkat, 2 = selalu hidup, 0 = mati); nilai di luar daftar jatuh ke bawaan (hijau, anim 1). */
function tema_aktif(): array
{
    $t = cfg('tema', 'hijau');
    if (!isset(TEMA[$t])) $t = 'hijau';
    return ['tema' => $t, 'anim' => in_array(cfg('animasi_latar', '1'), ['0', '1', '2'], true) ? cfg('animasi_latar', '1') : '1', 'warna' => TEMA[$t][1]];
}

/* ---------- utilitas tampilan ---------- */
function e($s): string { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function rp($n): string { return 'Rp' . number_format((float) $n, 0, ',', '.'); }
function url(string $p = ''): string { return BASE . ltrim($p, '/'); }
function asset(string $p): string { return BASE . 'assets/' . $p . '?v=' . (@filemtime(ROOT . '/assets/' . $p) ?: 1); }
function url_abs(string $p = ''): string
{
    $path = rtrim(BASE, '/');
    if (APP_URL !== '') { $b = rtrim(APP_URL, '/'); if ($path !== '' && !str_ends_with($b, $path)) $b .= $path; }
    else { $h = (string) ($_SERVER['HTTP_HOST'] ?? ''); $b = (HTTPS ? 'https://' : 'http://') . (preg_match('/^([a-z0-9.-]{1,253}|\[[0-9a-f:]+\])(:\d{1,5})?$/i', $h) ? $h : 'localhost') . $path; }   // Host dari klien disaring; isi APP_URL di hosting
    return $b . '/' . ltrim($p, '/');
}
function img(?string $f): string { return $f ? url('uploads/' . $f) : url('assets/img/no-image.svg'); }
function avatar(?string $f): string { return $f ? url('uploads/' . $f) : url('assets/img/avatar.svg'); }
function now(): string { return date('Y-m-d H:i:s'); }
function tgl(?string $d, bool $jam = false): string
{
    if (!$d || !($t = strtotime($d))) return '-';
    return date('j', $t) . ' ' . BULAN[(int) date('n', $t)] . ' ' . date('Y', $t) . ($jam ? ', ' . date('H.i', $t) : '');
}
function waktu_lalu(string $d): string
{
    $s = max(0, time() - strtotime($d));
    return $s < 60 ? 'baru saja' : ($s < 3600 ? floor($s / 60) . ' mnt lalu' : ($s < 86400 ? floor($s / 3600) . ' jam lalu' : ($s < 604800 ? floor($s / 86400) . ' hari lalu' : tgl($d))));
}
function badge(string $s): string { return '<span class="badge s-' . e($s) . '">' . e(STATUS[$s] ?? $s) . '</span>'; }
function stars(float $r, int $size = 14): string
{
    $o = '';
    for ($i = 1; $i <= 5; $i++) $o .= icon('star', $size, $i <= round($r) ? 'star on' : 'star');
    return '<span class="stars" title="' . number_format($r, 1) . ' dari 5">' . $o . '</span>';
}
function short_num(int $n): string { return $n >= 1000 ? rtrim(rtrim(number_format($n / 1000, 1, ',', ''), '0'), ',') . 'rb' : (string) $n; }
function halaman(): int { return max(1, min(100000, (int) ($_GET['page'] ?? 1))); }
function pager(int $total, int $page, int $per = PER_PAGE, string $anchor = ''): string
{
    $n = (int) ceil($total / $per);
    if ($n < 2) return '';
    $href = fn($i) => '?' . http_build_query(['page' => $i] + $_GET) . $anchor;
    $set = array_unique(array_filter([1, $n, $page - 2, $page - 1, $page, $page + 1, $page + 2], fn($i) => $i >= 1 && $i <= $n));
    sort($set);
    $h = '<nav class="pager" aria-label="Halaman">' . ($page > 1 ? '<a href="' . e($href($page - 1)) . '" aria-label="Sebelumnya">' . icon('chevron', 16, 'flip') . '</a>' : '');
    $prev = 0;
    foreach ($set as $i) {
        if ($i - $prev > 1) $h .= '<span class="gap">…</span>';
        $h .= '<a class="' . ($i === $page ? 'on' : '') . '" href="' . e($href($i)) . '"' . ($i === $page ? ' aria-current="page"' : '') . '>' . $i . '</a>';
        $prev = $i;
    }
    return $h . ($page < $n ? '<a href="' . e($href($page + 1)) . '" aria-label="Berikutnya">' . icon('chevron', 16) . '</a>' : '') . '</nav>';
}
function post(string $k, string $d = ''): string { return trim((string) (is_array($_POST[$k] ?? null) ? $d : ($_POST[$k] ?? $d))); }
function get(string $k, string $d = ''): string { return trim((string) (is_array($_GET[$k] ?? null) ? $d : ($_GET[$k] ?? $d))); }
function salah(string $pesan): never { throw new RuntimeException($pesan); }

/* ---------- pengalihan & pesan ---------- */
function aman_path(string $p): string      // hanya jalur internal aplikasi; mencegah open-redirect
{
    $p = str_replace("\\", '/', $p);
    return preg_match('#^/(?!/)[^\x00-\x1f]*$#', $p) && str_starts_with($p, BASE) ? $p : '';
}
function go(string $p): never
{
    $t = preg_match('#^(https?:)?//#i', $p) ? BASE : ($p !== '' && $p[0] === '/' ? (aman_path($p) ?: BASE) : url($p));
    while (ob_get_level()) ob_end_clean();
    header('Location: ' . $t);
    exit;
}
function back(): never
{
    $r = $_SERVER['HTTP_REFERER'] ?? '';
    $u = parse_url($r);
    go(($u['host'] ?? '') === preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '') && aman_path($u['path'] ?? '') ? ($u['path'] . (isset($u['query']) ? '?' . $u['query'] : '')) : BASE);
}
function flash(?string $msg = null, string $type = 'ok')
{
    if ($msg !== null) { $_SESSION['flash'][] = [$type, $msg]; return null; }
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}
function json_out(array $d, int $code = 200): never
{
    while (ob_get_level()) ob_end_clean();
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    exit(json_encode($d, JSON_UNESCAPED_UNICODE));
}
function ajax(): bool { return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch'; }

/* ---------- CSRF ---------- */
function token(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(16)); }
function csrf(): string { return '<input type="hidden" name="csrf" value="' . token() . '">'; }
function posted(): bool
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') return false;
    if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        if (ajax()) json_out(['ok' => false, 'pesan' => 'Data yang dikirim terlalu besar.'], 413);
        flash('Data yang dikirim terlalu besar. Perkecil ukuran foto lalu coba lagi.', 'err'); back();
    }
    if (!hash_equals(token(), (string) ($_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? ''))) {
        if (ajax()) json_out(['ok' => false, 'pesan' => 'Sesi kedaluwarsa, muat ulang halaman.'], 419);
        flash('Sesi formulir sudah kedaluwarsa. Silakan coba lagi.', 'err'); back();
    }
    return true;
}

/* ---------- pembatas percobaan (anti brute-force) ---------- */
function ip(): string      // alamat klien untuk pembatas percobaan & log. Header proxy hanya dipercaya bila IP_HEADER diisi di config.local.php
{
    $h = IP_HEADER !== '' ? trim(explode(',', (string) ($_SERVER[IP_HEADER] ?? ''))[0]) : '';
    return substr(filter_var($h, FILTER_VALIDATE_IP) ? $h : (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}
function kena_batas(string $kunci, int $maks, int $menit): bool
{
    return (int) val('SELECT COUNT(*) FROM percobaan WHERE kunci = ? AND waktu > ?', [$kunci, date('Y-m-d H:i:s', time() - $menit * 60)]) >= $maks;
}
function catat_percobaan(string $kunci): void { q('INSERT INTO percobaan (kunci, waktu) VALUES (?, ?)', [$kunci, now()]); }
function catat(string $aksi, string $detail = '', ?int $uid = null): void
{
    q('INSERT INTO log_aktivitas (id_pengguna, aksi, detail, ip, waktu) VALUES (?,?,?,?,?)', [$uid ?? user()['id'] ?? null, $aksi, mb_substr($detail, 0, 250), ip(), now()]);
}

/* ---------- autentikasi & hak akses ---------- */
function user(): ?array
{
    static $u = false;
    if ($u !== false) return $u;
    $u = null;
    if (empty($_SESSION['uid'])) return null;
    $r = row('SELECT p.id_pengguna AS id, p.nama, p.username, p.email, p.foto, p.no_telp, p.alamat, p.jenis_pelanggan, p.status_akun, p.wajib_ganti_sandi, p.password, h.kode AS role, h.daftar_izin
              FROM pengguna p JOIN hak_akses h ON h.id_hak_akses = p.id_hak_akses WHERE p.id_pengguna = ?', [$_SESSION['uid']]);
    $stamp = $r ? substr(hash('sha256', $r['password']), 0, 20) : '';
    $idle = time() - ($_SESSION['aktif'] ?? 0) > IDLE_MAX;
    if (!$r || $r['status_akun'] !== 'aktif' || !hash_equals((string) ($_SESSION['stamp'] ?? ''), $stamp) || $idle) {
        $_SESSION = [];
        session_regenerate_id(true);
        if ($idle || $r) flash($idle ? 'Sesi Anda berakhir karena tidak aktif. Silakan masuk kembali.' : 'Akun Anda tidak aktif atau kata sandi telah diganti. Silakan masuk kembali.', 'info');
        return null;
    }
    $_SESSION['aktif'] = time();
    unset($r['password']);
    return $u = $r;
}
function masuk(array $p): void     // dipanggil setelah kredensial terverifikasi
{
    $_SESSION = ['flash' => $_SESSION['flash'] ?? []];
    session_regenerate_id(true);
    $_SESSION['uid'] = (int) $p['id_pengguna'];
    $_SESSION['stamp'] = substr(hash('sha256', $p['password']), 0, 20);
    $_SESSION['aktif'] = time();
    q('UPDATE pengguna SET login_terakhir = ? WHERE id_pengguna = ?', [now(), $p['id_pengguna']]);
}
function keluar(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => BASE, 'secure' => HTTPS, 'httponly' => true, 'samesite' => 'Lax']);
    session_destroy();
}
function role(): ?string { return user()['role'] ?? null; }
function is_admin(): bool { return in_array(role(), ['admin', 'superadmin'], true); }
function need_login(string ...$roles): void
{
    if (!user()) {
        if (ajax()) json_out(['ok' => false, 'login' => true, 'pesan' => 'Silakan masuk terlebih dahulu.'], 401);
        flash('Silakan masuk terlebih dahulu untuk melanjutkan.', 'info');
        go('login.php?next=' . urlencode($_SERVER['REQUEST_METHOD'] === 'GET' ? $_SERVER['REQUEST_URI'] : ($_SERVER['HTTP_REFERER'] ?? BASE)));
    }
    if ($roles && !in_array(role(), $roles, true)) {
        if (ajax()) json_out(['ok' => false, 'pesan' => 'Tidak diizinkan.'], 403);
        flash('Halaman tersebut tidak tersedia untuk peran akun Anda.', 'err');
        go(is_admin() ? 'admin/' : '');
    }
}
function izin(): array { return json_decode(user()['daftar_izin'] ?? '{}', true) ?: []; }
function can(string $menu, string $aksi = 'lihat'): bool
{
    if (role() === 'superadmin' || ($menu === 'dashboard' && is_admin())) return true;
    if (role() !== 'admin' || (MENU[$menu][3] ?? true)) return false;
    return in_array($aksi, izin()[$menu] ?? [], true);
}
function need_izin(string $menu, string $aksi = 'lihat'): void
{
    need_login('admin', 'superadmin');
    if (!can($menu, $aksi)) {
        if (ajax()) json_out(['ok' => false, 'pesan' => 'Anda tidak memiliki hak akses.'], 403);
        flash('Anda tidak memiliki hak akses untuk tindakan tersebut.', 'err');
        can($menu) ? back() : go('admin/index.php');
    }
}
function cek_sandi(string $s): ?string      // kebijakan kata sandi; null = lolos
{
    if (mb_strlen($s) < 8) return 'Kata sandi minimal 8 karakter.';
    if (!preg_match('/[A-Za-z]/', $s) || !preg_match('/\d/', $s)) return 'Kata sandi harus mengandung huruf dan angka.';
    return mb_strlen($s) > 72 ? 'Kata sandi maksimal 72 karakter.' : null;
}
function username_unik(string $email): string      // username otomatis dari bagian lokal email, dijamin unik
{
    $dasar = substr(preg_replace('/[^a-z0-9._]/', '', strstr(mb_strtolower($email), '@', true)) ?: 'user', 0, 30);
    $u = $dasar;
    while (val('SELECT COUNT(*) FROM pengguna WHERE LOWER(username) = ?', [$u])) $u = $dasar . random_int(10, 9999);
    return $u;
}
function aman_next(string $n): string { return aman_path($n) ?: ''; }

/* ---------- email sederhana (mail() bawaan PHP) ---------- */
function kirim_email(string $ke, string $subjek, string $isi): bool
{
    if (!filter_var($ke, FILTER_VALIDATE_EMAIL)) return false;
    $dari = preg_replace('/[^\w .\-]/u', '', cfg('nama_toko', 'USG'));
    if (DEBUG) @file_put_contents(ROOT . '/storage/mail.log', date('c') . " KE: $ke\n$subjek\n$isi\n\n", FILE_APPEND);
    return @mail($ke, '=?UTF-8?B?' . base64_encode($subjek) . '?=', $isi, "From: $dari <" . MAIL_FROM . ">\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8");
}

require __DIR__ . '/media.php';
require __DIR__ . '/order.php';
require_once __DIR__ . '/ui.php';

/* ---------- penyelesaian otomatis & pembersihan berkala (tanpa cron) ---------- */
bersih();

/* ---------- wajib ganti kata sandi ---------- */
if (($u = user()) && $u['wajib_ganti_sandi'] && !in_array(HALAMAN_INI, ['ganti_sandi.php', 'logout.php'], true)) {
    flash('Demi keamanan, silakan ganti kata sandi bawaan terlebih dahulu.', 'info');
    go('ganti_sandi.php');
}
