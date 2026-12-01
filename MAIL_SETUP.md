# Pengaturan PHPMailer

1. Jalankan `composer install` dari folder proyek untuk memasang PHPMailer.
2. Untuk instalasi baru, impor `database/smarthome.sql` di phpMyAdmin; file ini membuat database `smarthome` beserta tabel yang dipakai aplikasi. Tabel `admins` belum berisi akun, jadi tambahkan akun admin dengan password yang di-hash memakai `password_hash()` PHP. Untuk database lama, pastikan tabel `users` memiliki kolom `email_verified`, `verification_token_hash`, dan `verification_expires_at`; jika belum, pilih database `smarthome` di phpMyAdmin dan jalankan `database/email_verification.sql` satu kali. Akun lama akan tetap dianggap terverifikasi. Jangan jalankan ulang migrasi jika kolom atau index token sudah ada.
3. Atur environment variables berikut agar tersedia untuk Apache, lalu restart Apache:

   - `APP_BASE_URL` — opsional. URL publik aplikasi, misalnya `https://eswe.example.com/lock-only`. Jika dihapus atau memakai `localhost`/`127.0.0.1`, tautan akan otomatis memakai IP atau host yang digunakan saat membuka aplikasi.
   - `SMTP_HOST` — host SMTP
   - `SMTP_PORT` — port SMTP, biasanya `587` untuk TLS atau `465` untuk SSL
   - `SMTP_ENCRYPTION` — `tls` atau `ssl`
   - `SMTP_USERNAME` — username SMTP
   - `SMTP_PASSWORD` — password atau app password SMTP
   - `SMTP_FROM_EMAIL` — alamat email pengirim yang diizinkan SMTP
   - `SMTP_FROM_NAME` — nama pengirim (opsional; default `eSWe Smart`)

Jangan simpan kredensial SMTP di source code atau commit ke repository. Pendaftaran mengirim tautan verifikasi yang berlaku 24 jam; akun lama tidak terdampak.
