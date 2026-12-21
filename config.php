<?php
/**
 * Konfigurasi SIM Unusa Souvenir Gallery (USG).
 *
 * XAMPP  : biasanya tidak perlu diubah (user root, tanpa password).
 * HOSTING: salin config.local.sample.php menjadi config.local.php lalu isi data database, APP_URL, dan SMTP di sana.
 *          File config.local.php dibaca lebih dulu sehingga tidak tertimpa saat Anda memperbarui file lain.
 *
 * Pengaturan toko (tarif ongkir, wilayah kirim, rekening, jam buka, dll.) diubah lewat menu Admin > Pengaturan, bukan di file ini.
 */
if (is_file(__DIR__ . '/config.local.php')) require __DIR__ . '/config.local.php';

defined('DB_HOST')  || define('DB_HOST', 'localhost');
defined('DB_NAME')  || define('DB_NAME', 'usg_db');
defined('DB_USER')  || define('DB_USER', 'root');
defined('DB_PASS')  || define('DB_PASS', '');
defined('DB_DSN')   || define('DB_DSN', 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4');

defined('APP_URL')   || define('APP_URL', '');                       // HOSTING: disarankan, mis. 'https://usg.contoh.ac.id' (tanpa garis miring di akhir)
defined('PER_PAGE')  || define('PER_PAGE', 18);                      // produk per halaman
defined('IDLE_MAX')  || define('IDLE_MAX', 7200);                    // sesi berakhir setelah 2 jam tidak aktif
defined('IP_HEADER') || define('IP_HEADER', '');                     // HOSTING di belakang proxy/CDN: mis. 'HTTP_CF_CONNECTING_IP' (Cloudflare). Kosong = pakai REMOTE_ADDR

/* ---------- Email (kode OTP pendaftaran & lupa kata sandi) ----------
 * Fungsi mail() bawaan PHP TIDAK bekerja di XAMPP (tidak ada server email) dan sering ditolak/masuk spam di hosting.
 * Karena itu email dikirim lewat SMTP. Isi di config.local.php, contoh Gmail:
 *   SMTP_HOST = 'smtp.gmail.com', SMTP_PORT = 587, SMTP_SECURE = 'tls',
 *   SMTP_USER = 'akunanda@gmail.com', SMTP_PASS = '16 huruf App Password' (bukan sandi Gmail biasa).
 * Bila SMTP_HOST kosong, sistem kembali memakai mail() bawaan (hanya untuk hosting yang mendukungnya). */
defined('SMTP_HOST')   || define('SMTP_HOST', '');
defined('SMTP_PORT')   || define('SMTP_PORT', 587);                  // 587 = STARTTLS ('tls'), 465 = SSL langsung ('ssl')
defined('SMTP_SECURE') || define('SMTP_SECURE', 'tls');              // 'tls' | 'ssl' | '' (tanpa enkripsi, hanya untuk server lokal)
defined('SMTP_USER')   || define('SMTP_USER', '');
defined('SMTP_PASS')   || define('SMTP_PASS', '');
defined('SMTP_CAFILE') || define('SMTP_CAFILE', '');                 // Windows/XAMPP: kosongkan saja (otomatis mencari curl-ca-bundle.crt milik XAMPP)
defined('MAIL_FROM')   || define('MAIL_FROM', SMTP_USER !== '' ? SMTP_USER : 'no-reply@localhost');   // Gmail mewajibkan pengirim = akun SMTP
defined('MAIL_FROM_NAME') || define('MAIL_FROM_NAME', '');           // kosong = nama toko dari Pengaturan

/* ---------- Kebijakan keamanan akun ---------- */
defined('LOGIN_MAKS_GAGAL')   || define('LOGIN_MAKS_GAGAL', 5);      // gagal masuk berturut-turut per akun sebelum diblokir
defined('LOGIN_MAKS_IP')      || define('LOGIN_MAKS_IP', 20);        // gagal masuk dari satu alamat IP sebelum IP diblokir
defined('LOGIN_BLOKIR_MENIT') || define('LOGIN_BLOKIR_MENIT', 15);   // lama blokir sementara (menit)
defined('OTP_BERLAKU_MENIT')  || define('OTP_BERLAKU_MENIT', 10);    // masa berlaku kode OTP
defined('OTP_MAKS_SALAH')     || define('OTP_MAKS_SALAH', 5);        // salah memasukkan kode sebanyak ini -> kode hangus, minta kode baru
defined('OTP_JEDA_DETIK')     || define('OTP_JEDA_DETIK', 60);       // jeda minimal sebelum boleh kirim ulang kode
