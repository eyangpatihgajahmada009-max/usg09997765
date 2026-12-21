<?php
require __DIR__ . '/includes/init.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') go(is_admin() ? 'admin/' : '');      // logout hanya lewat POST + CSRF
posted();
$admin = is_admin();
if (user()) catat('logout', 'Keluar dari sistem');
keluar();
session_start();
flash('Anda telah keluar. Sampai jumpa lagi!', 'info');
go($admin ? 'login.php' : '');            // pelanggan -> beranda, admin/super admin -> halaman login
