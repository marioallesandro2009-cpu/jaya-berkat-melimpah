# Karyawan keluar atau dipecat: mencabut akses

Satu orang bisa punya tiga jalur ke data leads. Cabut ketiganya.

| Jalur | Cara mencabut |
|---|---|
| Panel admin | **Akses → Akun Admin → Cabut akses** (atau `php artisan admin:revoke email@orang.com`) |
| Email leads | Hapus alamatnya dari **Pengaturan Situs → Kontak → Penerima notifikasi leads**, lalu Simpan |
| Google Sheet | Otomatis lewat dua langkah di atas (butuh Apps Script versi terbaru, ada fungsi `revoke`) |

## 1. Karyawan yang punya akun admin

**Akses → Akun Admin → Cabut akses → Ya, cabut akses.** Efeknya langsung:

- akun tidak bisa masuk panel, semua sesi login berakhir, termasuk "ingat saya";
- emailnya dihapus dari daftar penerima leads;
- aksesnya ke Google Sheet dicabut (notifikasi hijau; bila kuning, cabut manual lewat **Share** di Google Sheet).

Akunnya **tidak dihapus**, supaya ada catatan siapa yang pernah punya akses. **Pulihkan akses** membukanya lagi (alamat email tidak otomatis kembali ke daftar penerima atau Sheet).

Sistem menolak mencabut akun Anda sendiri dan admin aktif terakhir, supaya panel tidak terkunci.

**Akses sementara** (kontraktor, magang): **Batas akses**, isi tanggal dan jam (WIB). Setelah itu panel tertutup untuk akun itu. Batas akses hanya menutup panel; kalau orang itu juga ada di daftar penerima atau Sheet, cabut juga seperti di atas.

Lewat server, bila panel tidak bisa dibuka:

```
php artisan admin:revoke email@orang.com
php artisan admin:revoke email@orang.com --restore
```

## 2. Penerima email yang bukan admin

Hapus barisnya di **Pengaturan Situs → Kontak → Penerima notifikasi leads**, lalu **Simpan**. Ia tidak menerima email berikutnya dan aksesnya ke Sheet dicabut.

## 3. Checklist hari-H

1. Cabut akses akun admin (bagian 1) dan/atau hapus dari daftar penerima (bagian 2).
2. Buka Google Sheet → **Share**: pastikan orangnya sudah tidak ada, dan **Akses umum = Dibatasi** (jika "siapa saja yang punya link", mencabut nama tidak menutup akses).
3. Ganti `SECRET` di Apps Script **dan** `GOOGLE_SHEETS_SECRET` di `.env` server bila orang itu pernah memegangnya, lalu `php artisan config:clear && php artisan config:cache`.
4. Bila ia punya kotak surat cPanel (mis. `leads@`), ganti passwordnya atau hapus.
5. Bila ia pernah tahu password SMTP (`noreply@`), ganti di cPanel dan di `.env` (`MAIL_PASSWORD`).
6. Kalau perlu, ganti password akun admin lain yang dipakai bersama (sebaiknya satu akun per orang).

## Batasan yang jujur

- Email dan Excel yang sudah masuk ke Gmail pribadi tidak bisa ditarik kembali; file yang sudah diunduh atau difoto juga tidak. Karena itu, jadikan penerima utama kotak surat perusahaan (mis. `leads@`), bukan Gmail pribadi karyawan.
- Pemilik Google Sheet tidak bisa dicabut. Sheet harus dimiliki akun perusahaan.
- Pencabutan Sheet otomatis hanya jalan setelah Apps Script dipasang dengan versi terbaru dan izin Drive disetujui.

## Menghapus pesan uji

```
php artisan leads:clear --dry-run
php artisan leads:clear --before=2026-11-01
php artisan leads:clear
```

Selalu meminta konfirmasi (kecuali `--force`). Setelah semua pesan terhapus, nomor urut mulai lagi dari 1; hapus juga baris uji di Google Sheet. Penghapusan rutin (IP dan browser setelah 60 hari, seluruh pesan setelah 12 bulan) berjalan harian lewat `leads:prune`.
