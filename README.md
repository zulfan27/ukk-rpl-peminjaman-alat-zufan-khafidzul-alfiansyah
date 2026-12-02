# Database Aplikasi Peminjaman Alat dan Barang

## 📌 Deskripsi Proyek

Database Aplikasi Peminjaman Alat dan Barang merupakan sistem basis data yang digunakan untuk mengelola proses peminjaman dan pengembalian alat atau barang. Database ini dibuat menggunakan MariaDB/MySQL dengan fitur Stored Procedure, Function, Trigger, View, Transaction, serta relasi antar tabel.

Proyek ini dibuat untuk memenuhi tugas ASAS Praktik mata pelajaran Basis Data Tahun Pelajaran 2026/2027.

## 👨‍💻 Identitas Pembuat

| Keterangan | Detail |
|---|---|
| Nama | Zulfan Khafidzul Alfiansyah |
| Kelas | XII RPL 1 |
| No. Absen | 32 |
| Sekolah | SMK PGRI 2 Ponorogo |
| Mata Pelajaran | Basis Data |
| Tahun Pelajaran | 2026/2027 |

## 🛠️ Teknologi yang Digunakan

- MariaDB / MySQL
- phpMyAdmin
- SQL
- Stored Procedure
- Stored Function
- Database Trigger
- Database View
- Transaction (COMMIT dan ROLLBACK)

## 🗄️ Struktur Database

Nama database:

`db_peminjaman_alat`

Database terdiri dari 6 tabel utama:

| No. | Nama Tabel | Fungsi |
|---|---|---|
| 1 | users | Menyimpan data pengguna |
| 2 | kategori | Menyimpan kategori alat |
| 3 | alat | Menyimpan data alat dan stok |
| 4 | peminjaman | Menyimpan transaksi peminjaman |
| 5 | pengembalian | Menyimpan transaksi pengembalian dan denda |
| 6 | log_aktivitas | Mencatat aktivitas sistem |

## 👥 Hak Akses Pengguna

Sistem memiliki tiga jenis pengguna:

1. **Admin** – Mengelola seluruh data dan aktivitas database.
2. **Petugas** – Mengelola persetujuan peminjaman dan pengembalian alat.
3. **Peminjam** – Mengajukan peminjaman alat dan melihat status peminjaman.

### Akun demo siap digunakan

| Role | Username | Kata sandi | Fitur utama |
|---|---|---|---|
| Admin | `admin` | `admin123` | Mengelola seluruh data, pengguna/RFID, kategori, alat, peminjaman, dan pengembalian |
| Petugas | `petugas1` | `petugas123` | Menyetujui/menolak pengajuan, membuat transaksi, pemrosesan pengembalian, dan scan struk |
| Peminjam/Siswa | `siswa1` | `siswa123` | Melihat katalog, mengajukan peminjaman, dan memantau status pengajuan |
| Peminjam/Siswa | `siswa2` | `siswa123` | Melihat katalog, mengajukan peminjaman, dan memantau status pengajuan |

## ⚙️ Fitur Database

### 1. Stored Function
- `fn_hitung_denda()` – Menghitung denda keterlambatan pengembalian.
- `fn_pinjam_aktif()` – Menghitung jumlah peminjaman aktif pengguna.

### 2. Stored Procedure
- `sp_ajukan_peminjaman()` – Mengajukan peminjaman alat.
- `sp_setujui_peminjaman()` – Menyetujui peminjaman.
- `sp_tolak_peminjaman()` – Menolak peminjaman.
- `sp_proses_pengembalian()` – Memproses pengembalian alat.

### 3. Trigger
Trigger digunakan untuk:
- Mengurangi stok ketika peminjaman disetujui.
- Menambah stok ketika alat dikembalikan.
- Memvalidasi agar stok tidak negatif.
- Mencatat aktivitas peminjaman dan perubahan status.
- Mengisi barcode alat secara otomatis.

### 4. View
- `v_laporan_peminjaman` – Menampilkan laporan peminjaman.
- `v_inventaris_alat` – Menampilkan informasi inventaris alat.

### 5. Transaction
Menggunakan:
- `COMMIT` untuk menyimpan perubahan transaksi.
- `ROLLBACK` untuk membatalkan perubahan transaksi.

## 🖥️ Fitur Aplikasi Web

Antarmuka PHP Native berada pada `admin/` dan memakai koneksi MySQLi yang sudah ada:

- Dashboard dengan ringkasan inventaris, transaksi, dan aktivitas.
- Pencarian serta filter inventaris berdasarkan kategori, kondisi, dan stok. Filter memakai `JOIN` dan `WHERE` di database.
- Foto alat JPG/JPEG, PNG, atau WEBP maksimal 2 MB; foto disimpan di `uploads/alat/`, sedangkan database menyimpan nama file. Data lama tanpa foto menggunakan placeholder.
- Detail alat dan riwayat peminjaman, katalog inventaris responsif, serta preview/cetak label Code 39 satuan maupun massal.
- Login admin/petugas dan katalog baca-saja untuk peminjam.

### Migrasi foto alat

Kolom foto belum tersedia pada skema awal. Pilih database `db_peminjaman_alat` di phpMyAdmin, buka tab **SQL**, lalu jalankan isi `database/foto_alat_migration.sql`. Migrasi hanya menambahkan `alat.foto_alat VARCHAR(255) NULL` jika kolom belum ada; data lama, relasi, trigger, function, procedure, dan view tidak dihapus atau dibuat ulang.

Folder `uploads/alat/` harus dapat ditulisi oleh Apache. Folder tersebut membatasi daftar file dan menolak eksekusi skrip. Alat lama yang belum memiliki foto akan menampilkan `uploads/alat/placeholder.svg` sampai fotonya diunggah lewat **Data Alat → Edit**.

### Label barcode

Menu **Inventaris Lab** pada sidebar admin menyediakan daftar alat dan panel **Cetak Label Inventaris & Barcode Aset** tanpa meninggalkan halaman. Pilih alat satuan/massal, jumlah unit, format ID unik, warna logo, ukuran label, dan jarak. Preview langsung memakai kisi A4 dua kolom; barcode unit menggunakan Code-128-B.

Nomor unit dan nilai barcode disimpan permanen pada tabel tambahan `inventaris_unit`. Setiap label diterbitkan ketika tombol **Print Label Aset** ditekan; mencetak ulang jumlah yang sama menggunakan ID unit/barcode yang sama. Perubahan format ID berlaku bagi unit baru, dan tidak mengubah identitas yang telah diterbitkan. Jumlah unit dibatasi oleh jumlah aset total (stok tersedia ditambah unit yang sedang dipinjam). Penghapusan alat dengan riwayat transaksi atau identitas unit tetap ditolak.

Jalankan `database/inventaris_unit_migration.sql` setelah memilih database `db_peminjaman_alat` di phpMyAdmin. Skrip menggunakan `CREATE TABLE IF NOT EXISTS`, tabel memiliki unique key untuk nomor unit, ID unik, dan barcode serta foreign key ke `alat`. Kolom `barcode` lama pada alat tidak ditulis ulang oleh fitur ini.

## 📋 Aturan Sistem

1. Maksimal 3 peminjaman aktif untuk setiap peminjam.
2. Stok alat tidak boleh kurang dari 0.
3. Stok berkurang ketika peminjaman disetujui.
4. Stok bertambah ketika alat dikembalikan.
5. Denda keterlambatan sebesar Rp2.000 per hari per unit.
6. Setiap aktivitas penting dicatat dalam tabel `log_aktivitas`.
7. Batas peminjaman maksimal 3 barang untuk setiap peminjam.
8. Admin dapat mengubah kondisi setiap unit alat pada menu **Unit per Barang**.
9. Struk bukti peminjaman dapat dicetak oleh admin maupun peminjam.

## 🚀 Cara Menjalankan Database

1. Jalankan XAMPP.
2. Aktifkan Apache dan MySQL.
3. Buka phpMyAdmin melalui browser.
4. Pilih menu SQL.
5. Jalankan query pembuatan database `db_peminjaman_alat`.
6. Buat tabel, relasi, function, procedure, trigger, dan view.
7. Masukkan data pengujian.
8. Jalankan query pengujian untuk memastikan seluruh fitur berjalan.

## 🧪 Pengujian Database

Pengujian dilakukan terhadap beberapa fitur berikut:

| No. | Pengujian | Hasil yang Diharapkan |
|---|---|---|
| 1 | Pembuatan database | Berhasil |
| 2 | Pembuatan 6 tabel | Berhasil |
| 3 | Function perhitungan denda | Menghasilkan denda yang benar |
| 4 | Batas peminjaman aktif | Maksimal 3 peminjaman |
| 5 | Persetujuan peminjaman | Stok berkurang |
| 6 | Pengembalian alat | Stok bertambah |
| 7 | Validasi stok negatif | Ditolak |
| 8 | COMMIT | Perubahan tersimpan |
| 9 | ROLLBACK | Perubahan dibatalkan |
| 10 | Barcode alat | Terisi otomatis |
| 11 | Log aktivitas | Aktivitas tercatat |

## 🎯 Tujuan Pembuatan

Proyek ini bertujuan untuk menerapkan konsep basis data relasional, mengelola transaksi peminjaman dan pengembalian, menggunakan Stored Procedure, Function, Trigger, dan View, serta memahami pengelolaan transaksi menggunakan COMMIT dan ROLLBACK.

## 📄 Penutup

Dengan dibuatnya database Aplikasi Peminjaman Alat dan Barang ini, diharapkan proses pengelolaan data alat, peminjaman, pengembalian, stok, dan denda dapat dilakukan secara terstruktur dan efisien.

---

**SMK PGRI 2 Ponorogo**  
**XII RPL 1 – Tahun Pelajaran 2026/2027**