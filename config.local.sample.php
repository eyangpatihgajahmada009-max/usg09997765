<?php
// Salin file ini menjadi config.local.php, lalu sesuaikan. Di XAMPP cukup isi bagian SMTP bila ingin email benar-benar terkirim.

/* ---------- Database (HOSTING; di XAMPP hapus/komentari 4 baris ini) ---------- */
const DB_HOST = 'localhost';
const DB_NAME = 'akunanda_usg';          // nama database di cPanel (biasanya berawalan nama akun)
const DB_USER = 'akunanda_usg';          // user database
const DB_PASS = 'ISI_PASSWORD_DATABASE';

const APP_URL = 'https://usg.domainanda.com';   // alamat lengkap situs (tanpa garis miring di akhir)

/* ---------- SMTP: pilih SALAH SATU ---------- */

// A) Gmail (paling mudah, juga jalan di XAMPP):
//    1. Aktifkan Verifikasi 2 Langkah di akun Google.
//    2. Buka https://myaccount.google.com/apppasswords -> buat App Password (16 huruf).
//    3. Tempel App Password di SMTP_PASS (spasi boleh dihapus). Sandi Gmail biasa TIDAK akan diterima.
const SMTP_HOST   = 'smtp.gmail.com';
const SMTP_PORT   = 587;
const SMTP_SECURE = 'tls';
const SMTP_USER   = 'akunanda@gmail.com';
const SMTP_PASS   = 'abcdefghijklmnop';
// const MAIL_FROM_NAME = 'Unusa Souvenir Gallery';

// B) Email hosting cPanel (mis. no-reply@domainanda.com, buat dulu di menu Email Accounts):
// const SMTP_HOST   = 'mail.domainanda.com';
// const SMTP_PORT   = 465;
// const SMTP_SECURE = 'ssl';
// const SMTP_USER   = 'no-reply@domainanda.com';
// const SMTP_PASS   = 'SANDI_EMAIL';

// Hanya bila muncul galat sertifikat SSL di Windows: arahkan ke berkas CA bundle, mis.
// const SMTP_CAFILE = 'C:/xampp/apache/bin/curl-ca-bundle.crt';

// const IP_HEADER = 'HTTP_CF_CONNECTING_IP';   // hanya bila situs berada di belakang Cloudflare/proxy; biarkan nonaktif pada hosting biasa
// const DEBUG = false;   // jangan diubah menjadi true di hosting
