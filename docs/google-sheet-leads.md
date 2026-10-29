# Riwayat leads di Google Sheet

Setiap pesan dari formulir Kontak otomatis ditulis ke satu Google Sheet sebagai **riwayat**: nomor urut mulai dari **1**,
sesuai urutan masuk (1, 2, 3, ...). Isinya sama, dengan urutan kolom yang sama, dengan lampiran Excel di email:

| A | B | C | D | E | F | G | H | I | J | K | L | M | N |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| No | ID | Diterima (WIB) | Nama | Email | Telepon | Perusahaan | Negara | Produk | Ikan lain | Volume | Pesan | Bahasa | Catatan custom |

IP dan browser pengunjung **tidak pernah** dikirim ke Sheet.

Cara kerjanya: situs memanggil sebuah **Apps Script** (web app milik akun Google Anda) setelah email dikirim. Hasilnya dianggap
berhasil **hanya** bila script menjawab `{"ok":true}`. Bila Google lambat atau mati, pengunjung tidak merasakan apa pun;
lead yang belum masuk dikirim ulang otomatis tiap 15 menit (`php artisan leads:sync-sheet`). Script melewati ID yang sudah
ada, jadi pengiriman ulang tidak membuat baris ganda.

## 1. Pasang (sekali, sekitar 10 menit)

1. Buat Google Sheet baru, misalnya **"Riwayat Leads JBM"**. Gunakan akun Google milik perusahaan (pemilik sheet tidak bisa dicabut aksesnya).
2. Menu **Extensions → Apps Script**. Hapus isi `Code.gs`, tempel kode di bagian 2 di bawah.
3. Ganti `SECRET` dengan kata sandi acak yang panjang (misalnya 40 karakter). Jangan memakai kata sandi akun Anda.
4. Opsional: isi `NOTIFY_TO` bila Sheet juga harus mengirim email tabel (lihat catatan di kode). Kosongkan bila email sudah dikirim oleh situs.
5. **Deploy → New deployment → Select type: Web app.**
   - *Execute as*: **Me**
   - *Who has access*: **Anyone** (yang bisa memakainya hanya yang tahu `SECRET`)
   - Klik **Deploy**, setujui izinnya (Spreadsheet, Drive, dan Mail bila `NOTIFY_TO` diisi), lalu salin **Web app URL** yang berakhiran `/exec`.
6. Di server, di file `.env` (bukan di admin):

   ```
   GOOGLE_SHEETS_WEBHOOK_URL=https://script.google.com/macros/s/XXXX/exec
   GOOGLE_SHEETS_SECRET=<SECRET yang sama dengan di script>
   GOOGLE_SHEETS_VIEW_URL=https://docs.google.com/spreadsheets/d/XXXX/edit
   ```

   Lalu `php artisan config:clear && php artisan config:cache`. `GOOGLE_SHEETS_VIEW_URL` memunculkan tombol **Buka Google Sheet**
   di email; hanya alamat `https://docs.google.com/spreadsheets/...` yang diterima.
7. Pastikan cron `schedule:run` berjalan tiap menit (lihat `DEPLOY.md`), supaya pengiriman ulang tiap 15 menit jalan.
8. Bagikan sheet ke karyawan lewat tombol **Share** (Editor, Commenter, atau Viewer).

Tes: kirim satu pesan lewat formulir. Barisnya muncul di sheet dalam beberapa detik (header dibuat otomatis di baris 1).
Lead yang sudah ada sebelum Sheet dipasang dikirim oleh `php artisan leads:sync-sheet --limit=500` (urut dari yang terlama).

**Setelah mengubah kode script**, buka **Deploy → Manage deployments → ikon pensil → Version: New version → Deploy**.
Alamat `/exec` tetap sama, tidak perlu mengubah `.env`.

## 2. Kode Apps Script

```javascript
// ===== Pengaturan =====
const SECRET = 'GANTI-DENGAN-KATA-SANDI-ACAK-YANG-PANJANG'; // harus sama dengan GOOGLE_SHEETS_SECRET di .env server
const SHEET_NAME = 'Leads';
const NOTIFY_TO = '';   // opsional: 'a@x.com,b@y.com'. Kosong = Sheet tidak mengirim email (situs sudah mengirimnya).

const ID_COLUMN = 2;    // kolom B = ID lead (dipakai untuk mencegah baris ganda)
const SORT_COLUMN = 1;  // kolom A = No (baris selalu urut menurut nomor)

function doPost(e) {
  let body;
  try {
    body = JSON.parse(e.postData.contents);
  } catch (err) {
    return reply_({ ok: false, error: 'bad request' });
  }

  if (!body || body.secret !== SECRET) {
    return reply_({ ok: false, error: 'forbidden' });
  }

  // satu permintaan pada satu waktu, supaya dua lead yang masuk bersamaan tidak saling menimpa
  const lock = LockService.getScriptLock();
  if (!lock.tryLock(25000)) {
    return reply_({ ok: false, error: 'busy' });
  }

  try {
    if (body.action === 'append') return reply_(append_(body));
    if (body.action === 'revoke') return reply_(revoke_(body.email));
    return reply_({ ok: false, error: 'unknown action' });
  } catch (err) {
    return reply_({ ok: false, error: String(err) });
  } finally {
    lock.releaseLock();
  }
}

function reply_(obj) {
  return ContentService.createTextOutput(JSON.stringify(obj)).setMimeType(ContentService.MimeType.JSON);
}

// ===== Menambah satu lead =====
function append_(body) {
  const ss = SpreadsheetApp.getActiveSpreadsheet();
  const sheet = ss.getSheetByName(SHEET_NAME) || ss.insertSheet(SHEET_NAME);

  // baris judul (dibuat sekali; urutan kolom mengikuti kiriman situs, yaitu sama dengan file Excel).
  // Bila situs menambah kolom baru, baris judul diperpanjang; baris lama dibiarkan.
  if (sheet.getLastRow() === 0 || sheet.getLastColumn() < body.headers.length) {
    sheet.getRange(1, 1, 1, body.headers.length).setValues([body.headers]).setFontWeight('bold')
      .setBackground('#0d4863').setFontColor('#ffffff');
    sheet.setFrozenRows(1);
  }

  // lewati ID yang sudah ada (anti baris ganda bila situs mengirim ulang)
  const last = sheet.getLastRow();
  if (last > 1) {
    const ids = sheet.getRange(2, ID_COLUMN, last - 1, 1).getValues().map(function (r) { return String(r[0]); });
    if (ids.indexOf(String(body.id)) !== -1) {
      return { ok: true, duplicate: true };
    }
  }

  const row = body.values.map(textCell_);
  sheet.getRange(last + 1, 1, 1, row.length).setValues([row]);
  sheet.getRange(last + 1, 12).setWrap(true);   // kolom L = Pesan

  // urutkan menurut kolom A (No), terlama di atas
  if (sheet.getLastRow() > 2) {
    sheet.getRange(2, 1, sheet.getLastRow() - 1, sheet.getLastColumn()).sort({ column: SORT_COLUMN, ascending: true });
  }

  if (NOTIFY_TO) notify_(body);

  return { ok: true };
}

// Teks yang diawali = + - @ dijadikan teks biasa (diawali tanda '), supaya tidak pernah dibaca sebagai rumus.
// Angka (No, ID) dibiarkan angka.
function textCell_(value) {
  if (typeof value !== 'string') return value;
  return /^[=+\-@\t\r]/.test(value) ? "'" + value : value;
}

// ===== Email tabel (opsional) =====
function notify_(body) {
  const rows = body.headers.map(function (h, i) {
    return '<tr><th align="left" style="padding:4px 12px 4px 0">' + esc_(h) + '</th><td style="padding:4px 0">' + esc_(body.values[i]) + '</td></tr>';
  }).join('');
  MailApp.sendEmail({
    to: NOTIFY_TO,
    subject: 'Lead baru #' + body.no + ' dari website',
    htmlBody: '<table style="font-family:Arial,sans-serif;font-size:14px">' + rows + '</table>',
  });
}

function esc_(value) {
  return String(value === null || value === undefined ? '' : value)
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;')
    .replace(/\n/g, '<br>');
}

// ===== Mencabut akses satu orang dari daftar Share =====
// Dipanggil situs saat sebuah alamat dihapus dari "Penerima notifikasi leads" di admin (karyawan keluar/dipecat).
function revoke_(email) {
  email = String(email || '').trim().toLowerCase();
  if (!email || email.indexOf('@') === -1) {
    return { ok: false, error: 'bad email' };
  }

  const file = DriveApp.getFileById(SpreadsheetApp.getActiveSpreadsheet().getId());

  const owner = file.getOwner();
  if (owner && owner.getEmail().toLowerCase() === email) {
    return { ok: true, revoked: false, reason: 'owner cannot be removed' };   // situs akan menampilkan peringatan
  }

  const removed = [];
  const roles = [
    { list: file.getEditors(), remove: function (a) { file.removeEditor(a); }, role: 'editor' },
    { list: file.getCommenters(), remove: function (a) { file.removeCommenter(a); }, role: 'commenter' },
    { list: file.getViewers(), remove: function (a) { file.removeViewer(a); }, role: 'viewer' },
  ];
  roles.forEach(function (r) {
    r.list.forEach(function (user) {
      if (user.getEmail().toLowerCase() === email) {
        r.remove(email);
        removed.push(r.role);
      }
    });
  });

  // tidak ada dalam daftar = aksesnya memang sudah tidak ada
  return { ok: true, revoked: true, removed: removed };
}
```

## 3. Mencabut akses karyawan yang keluar

1. Di admin: **Pengaturan Situs → tab Kontak → Penerima notifikasi leads**, hapus alamatnya dari daftar, lalu **Simpan**.
2. Situs otomatis meminta script mencabut alamat itu dari daftar **Share** (Editor, Commenter, atau Viewer).
   - Notifikasi **hijau** "Akses Google Sheet dicabut": selesai.
   - Notifikasi **kuning** "Akses Google Sheet belum dicabut" (tetap tampil sampai ditutup): pengaturan tetap tersimpan, tetapi
     pencabutan otomatis gagal. Buka Google Sheet, klik **Share**, dan hapus orangnya secara manual.
3. Orang itu juga tidak lagi menerima email lead berikutnya.

Batasan yang perlu diketahui:
- **Pemilik** sheet tidak bisa dicabut. Karena itu sheet sebaiknya dimiliki akun perusahaan, bukan akun pribadi karyawan.
- Jika sheet juga dibagikan sebagai **"Anyone with the link"**, link itu tetap bisa dipakai siapa pun yang punya alamatnya.
  Matikan akses link di Share, dan bagikan hanya ke orang tertentu.
- Orang yang sudah **mengunduh** Excel atau menyalin sheet sebelum dicabut tetap memegang salinannya. Pencabutan hanya
  menghentikan akses ke data berikutnya.
- Daftar penerima di admin memuat maksimal 10 alamat.

## 4. Catatan

- **Nomor urut**: kolom No dihitung situs (1, 2, 3, ... sesuai urutan masuk). Jika semua lead di admin dihapus (misalnya
  pesan uji lewat `php artisan leads:clear`), nomor berikutnya mulai lagi dari 1; hapus juga baris uji di Sheet, supaya
  nomornya tidak ganda.
- **Rumus**: teks yang diawali `=`, `+`, `-`, atau `@` ditulis sebagai teks biasa, baik di Excel maupun di Sheet.
- **Keamanan**: yang memanggil script harus mengirim `SECRET` yang benar; selain itu dijawab `forbidden`. Jangan menempel
  `SECRET` ke chat, email, atau repositori; simpan hanya di `.env` server dan di script.
- **Memeriksa**: `php artisan leads:sync-sheet` menampilkan berapa lead terkirim dan berapa gagal. Log kegagalan
  (`storage/logs/security-*.log`, kejadian `sheet.failed` atau `sheet.rejected`) hanya berisi nomor lead dan jenis galat.
