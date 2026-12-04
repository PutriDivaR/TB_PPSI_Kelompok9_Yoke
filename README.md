# Waypoint

Waypoint adalah aplikasi berbasis Laravel yang dirancang untuk mendukung proses penjualan dan distribusi PT Yoke. Aplikasi ini mengintegrasikan pengelolaan master data, perencanaan kebutuhan produk, pemesanan, klaim, pemantauan distribusi, serta pelaporan ke dalam satu sistem terpusat.

## 📌 Modul dan Peran Pengguna

Akses ke setiap halaman dan tindakan di dalam sistem dibatasi berdasarkan peran (role) pengguna dan status akun. Tabel berikut merangkum modul, pengguna yang terlibat, serta alur prosesnya:

| Modul | Pengguna | Fungsi dan Alur |
| --- | --- | --- |
| **Autentikasi & Profil** | Semua Pengguna | Login/logout via session, pembatasan akses berbasis role, dan pembaruan profil. |
| **Portal Admin** | Admin | Ringkasan sistem, pengelolaan pengguna, distributor, produk, tahun fiskal, dan log aktivitas. |
| **Forecast & E-PO** | Distributor, Logistik Pusat | Penyusunan dan pengajuan forecast (karton), penetapan kuota oleh Logistik, hingga pengajuan dan persetujuan E-PO. |
| **Monitoring Pengiriman** | Logistik Pusat, Distributor; baca juga Admin dan SAM sesuai cakupan | Logistik Pusat mengelola pengiriman dan milestone. Distributor hanya melihat pengiriman perusahaannya dan mencatat penerimaan per item setelah barang tiba. |
| **Klaim** | Distributor, SAM, Logistik Pusat | Pengajuan klaim dengan dokumen, penjadwalan kunjungan & verifikasi oleh SAM, hingga penyelesaian oleh Logistik. |
| **Pelaporan** | Distributor, SAM | Distributor mencatat Sell-Out dan hasil hitung stok. SAM melihat ringkasan wilayah, tren, rekonsiliasi, riwayat, dan ekspor CSV. |
| **Data Referensi** | Admin, *Role terkait* | Data pendukung (produk, distributor, role, wilayah, tahun fiskal) yang digunakan lintas modul. |

---

## 🔄 Alur Kerja Aplikasi

### 1. Perencanaan hingga Penerimaan Barang
1. **Penyusunan Forecast:** Distributor memilih satu bulan target kedatangan dan mengajukan forecast per SKU. Sistem memprediksi jumlah secara otomatis menggunakan histori sell-out.
2. **Penetapan Kuota:** Logistik Pusat memproses forecast bulanan dan menetapkan jumlah kuota yang disetujui per SKU.
3. **Pembuatan E-PO:** Distributor membuat E-PO berdasarkan kuota yang disetujui dan saldo kuota kumulatif hingga bulan target.
4. **Persetujuan E-PO:** Logistik Pusat memverifikasi dan menyetujui E-PO. Pesanan yang disetujui menjadi PO untuk diproses lebih lanjut.
5. **Pengiriman:** Logistik Pusat mengelola data pengiriman yang terkait PO, termasuk ETA dan milestone perjalanan.
6. **Penerimaan:** Distributor mencatat jumlah diterima dan jumlah baik per item setelah milestone “Barang Sudah Sampai”. Penerimaan baik menjadi masukan perhitungan stok layak jual.
7. **Sell-In:** Setelah penerimaan selesai dan Finance menerbitkan invoice, Logistik mencatat nomor invoice dan DO, tanggal invoice, serta jumlah ditagihkan per item melalui Detail Pengiriman. Pelaporan memakai tanggal invoice. Invoice yang sudah tercatat hanya dapat dilihat.

### 2. Penanganan Klaim
1. Distributor mengajukan klaim dengan melampirkan dokumen/bukti pendukung.
2. SAM menjadwalkan kunjungan, memeriksa bukti, dan memverifikasi klaim. Klaim dapat dikembalikan untuk perbaikan jika diperlukan.
3. SAM mengesahkan klaim yang lolos verifikasi.
4. Logistik Pusat menindaklanjuti proses penyelesaian atau pengembalian klaim sesuai hasil verifikasi.

### 3. Pencatatan dan Pelaporan
Distributor mencatat transaksi sell-out dan snapshot stok. Data ini kemudian diolah menjadi dashboard, ringkasan, analisis tren, rekonsiliasi stok, hingga ekspor CSV. **Catatan:** Proses forecast murni menggunakan histori sell-out. Stok fisik dan PO yang belum diterima dipertimbangkan secara terpisah saat pengadaan, bukan dikurangkan langsung dari angka prediksi forecast.

---

## 📦 Modul Forecast dan E-PO

Modul ini digunakan oleh **Distributor** dan **Logistik Pusat**. Forecast selalu dibuat untuk satu SKU dan satu bulan target kedatangan, dengan seluruh jumlah dinyatakan dalam **karton**. Data disimpan menggunakan tabel `forecast` dan `detail_forecast`.

### Alur Prediksi hingga Barang Diterima
1. **Pemilihan Target:** Distributor memilih bulan kedatangan. Pengajuan forecast dibuka untuk target 2–7 bulan ke depan guna memberi waktu persiapan.
2. **Prediksi Sistem:** Sistem menghitung prediksi sell-out per SKU dari data historis. Distributor dapat menggunakan hasil otomatis atau menyesuaikan jumlahnya sebelum diajukan.
3. **Penetapan Kuota:** Logistik memeriksa usulan dan menetapkan kuota. Nilai kuota tidak boleh melebihi usulan; jika ada pengurangan, Logistik wajib menambahkan catatan.
4. **Jendela E-PO:** Setelah kuota disetujui, Distributor dapat membuat E-PO untuk target 2–3 bulan ke depan. Jumlah per SKU dibatasi oleh saldo kuota. Total satu E-PO **minimal 2.000 karton** dan harus kelipatan 2.000 (SKU boleh dicampur).
5. **Penguncian Saldo:** E-PO yang diajukan akan menahan (mengunci) saldo kuota agar tidak terjadi pemesanan ganda. Draft belum mengurangi saldo. Jika E-PO yang masih bisa dibatalkan dihapus, saldo akan tersedia kembali.
6. **Pengiriman:** Logistik menyetujui E-PO, mencatat pengiriman, dan menetapkan ETA awal pada bulan target. ETA dapat diperbarui jika jadwal berubah.
7. **Penyelesaian:** Penerimaan dicatat pada modul Monitoring. E-PO berstatus selesai setelah seluruh karton dikirim dan diterima, bukan sekadar disetujuinya dokumen PO.

> **Revisi Forecast:** Forecast yang sudah diajukan hanya dapat direvisi pada target tiga bulan ke depan, dan hanya jika belum memiliki E-PO. Revisi akan dikirim kembali ke Logistik untuk ditinjau. Forecast yang sudah mendesak atau sudah memiliki E-PO tidak dapat diedit.

### Kalkulasi Prediksi Sell-Out

Untuk menentukan prediksi pada bulan target, sistem mencari data sell-out SKU yang sama pada bulan tersebut di hingga tiga Tahun Fiskal (FY) sebelumnya yang telah selesai. Bobot diberikan berdasarkan kebaruan data: FY terbaru (bobot 3), FY sebelumnya (bobot 2), dan FY terlama (bobot 1).

Rumus perhitungannya adalah sebagai berikut:

$$
\text{Prediksi} = \left\lceil \frac{(S_{\text{FY Terbaru}} \times 3) + (S_{\text{FY Sebelumnya}} \times 2) + (S_{\text{FY Terlama}} \times 1)}{\text{Total Bobot yang Tersedia}} \right\rceil
$$

*Catatan: \(S\) adalah jumlah sell-out pada bulan target di tahun terkait.*

**Contoh Perhitungan:**
Jika penjualan pada bulan target di tiga tahun sebelumnya masing-masing adalah 1.200, 200, dan 400 karton, maka:

$$
\text{Prediksi} = \left\lceil \frac{(1.200 \times 3) + (200 \times 2) + (400 \times 1)}{3 + 2 + 1} \right\rceil = \left\lceil \frac{4.400}{6} \right\rceil = \left\lceil 733,34 \right\rceil = \mathbf{734 \text{ karton}}
$$

**Aturan Tambahan:**
- FY yang tidak memiliki catatan penjualan untuk SKU tersebut akan diabaikan (tidak masuk pembilang maupun penyebut).
- Jika tidak ada histori pada bulan yang sama, sistem menggunakan hingga tiga bulan sell-out terakhir dengan bobot berurutan (bulan terlama bobot 1, bulan terbaru bobot lebih besar).
- Jika SKU belum memiliki histori sama sekali, Distributor dapat mengisi usulan secara manual.

Angka **Prediksi Target** adalah perkiraan murni sell-out. Stok gudang dan PO yang belum diterima tidak dikurangkan dari nilai ini agar prediksi tetap mudah dibaca sebagai proyeksi permintaan. Keputusan jumlah PO murni didasarkan pada kuota dan saldo.

Sistem akan menghitung ulang prediksi setiap kali halaman dibuka berdasarkan histori terbaru. Untuk periode lampau, usulan dan status pengajuan asli akan tetap ditampilkan jika sudah ada, atau hanya menampilkan pratinjau jika belum pernah diajukan.

### Perbedaan Prediksi, Kuota, Stok, dan Saldo

- **Prediksi Sell-out:** Hasil kalkulasi matematis dari histori penjualan.
- **Usulan Forecast:** Jumlah yang diajukan Distributor (nilai awal mengikuti prediksi, bisa disesuaikan).
- **Kuota Disetujui:** Batas maksimal per SKU yang ditetapkan Logistik (disimpan di `detail_forecast.jumlah_disetujui`).
- **Stok Layak Jual:** Snapshot stok fisik yang siap dijual. Berbeda dengan kuota dan tidak menambah prediksi.
- **Saldo Kuota:** Jatah pemesanan yang disetujui dikurangi pesanan berjalan. Saldo ini bukan stok fisik, melainkan limitasi sistem. Sisa saldo dari bulan sebelumnya akan otomatis terakumulasi ke bulan berikutnya dalam FY yang sama.

**Ilustrasi Saldo Kuota:**
Misal kuota SKU A bulan ini 2.500 karton. Jika sudah dipakai 2.300 karton, sisa saldo 200 karton. Bulan depan mendapat kuota baru 2.800 karton, maka saldo bulan depan menjadi **3.000 karton** (200 + 2.800). Jika Distributor memesan 2.000 karton, sisa 1.000 karton akan mengalir ke bulan berikutnya. Sisa 200 karton tidak hangus, melainkan bergabung dengan kuota baru hingga batas minimum E-PO (2.000 karton) terpenuhi.

> **Stok vs Kuota:** API rekomendasi Forecast memiliki kalkulasi khusus untuk memproyeksikan stok layak jual (mempertimbangkan stok terkini, penerimaan, sell-out, dan PO berjalan). Hasil proyeksi ini bersifat informatif dan tidak mengubah angka prediksi pada formulir atau menambah kuota secara otomatis.

### Skema Data

| Tabel | Kolom Utama | Kegunaan |
| --- | --- | --- |
| `tahun_fiskal` | `tanggal_mulai`, `tanggal_selesai` | Menentukan batas FY dan pencarian bulan historis. |
| `produk` | `id_produk`, `kode_sku`, `nama_produk`, `harga`, `karton_per_kontainer` | Data master SKU. Atribut isi kontainer adalah informasi produk; validasi jumlah E-PO memakai aturan 2.000 karton per kontainer. |
| `sell_out` | `id_distributor`, `id_produk`, `tanggal`, `jumlah` | Data historis penjualan (dalam karton). |
| `forecast` | `id_distributor`, `id_tahun_fiskal`, `periode`, `status`, dll. | Header pengajuan forecast distributor per bulan. |
| `detail_forecast` | `id_forecast`, `id_produk`, `jumlah_karton`, `jumlah_disetujui` | Rincian usulan SKU dan kuota yang disetujui Logistik. |
| `stok_gudang` | `id_distributor`, `id_produk`, `periode`, `stok_fisik`, `stok_layak_jual` | Snapshot stok untuk informasi dan API. |
| `purchase_order` | `id_forecast`, `nomor_po`, `tanggal_pengajuan`, `status`, dll. | Dokumen E-PO/PO yang terikat pada forecast. |
| `detail_po` | `id_po`, `id_produk`, `jumlah_karton` | Rincian pesanan per SKU (pemakaian saldo kuota). |
| `pengiriman`, `milestone` | PO, ETA, status, SKU/jumlah, tahap perjalanan | Data pelacakan logistik di modul Monitoring. |
| `penerimaan_barang` | Pengiriman, waktu, jumlah diterima/baik, kondisi | Bukti serah terima barang (dasar penyelesaian PO). |

---

## 🛠️ Teknologi

- **Backend:** PHP 8.3+ & Laravel 13
- **Database:** MySQL 8.4 atau versi kompatibel
- **Frontend:** Node.js, npm, Vite, dan Tailwind CSS

## 🚀 Instalasi Lokal

Pastikan PHP, Composer, Node.js, npm, dan MySQL sudah terpasang. Jalankan perintah berikut dari root direktori proyek:

```powershell
# 1. Instal dependensi
composer install
Copy-Item .env.example .env
php artisan key:generate
npm install
npm run build

# 2. Buat database kosong (misal: yoke_ppsi), sesuaikan .env (DB_DATABASE, DB_USERNAME, DB_PASSWORD)
# 3. Pasang skema dan jalankan aplikasi
php artisan yoke:database-install
php artisan serve --host=127.0.0.1 --port=8001
```

> ⚠️ **Penting:** Installer `yoke:database-install` aman dijalankan dan tidak menghapus data pada tabel yang sudah ada. **Jangan gunakan `migrate:fresh`** pada database yang sudah berisi data produksi/development Anda.

## 🖥️ Akses Halaman Aplikasi

Setelah server berjalan, buka `http://127.0.0.1:8001/login` dan masuk menggunakan akun yang terdaftar di database.

| Halaman | URL Lokal |
| --- | --- |
| **Login** | `http://127.0.0.1:8001/login` |
| **Portal Admin** | `http://127.0.0.1:8001/admin/ringkasan` |
| **Forecast Distributor** | `http://127.0.0.1:8001/e-po/distributor/hitung-forecast` |
| **Antrean E-PO Logistik** | `http://127.0.0.1:8001/e-po/logistik/antrean` |
| **Klaim Distributor** | `http://127.0.0.1:8001/klaim/distributor/beranda` |
| **Antrean Klaim SAM** | `http://127.0.0.1:8001/klaim/sam/antrean` |
| **Proses Klaim Logistik** | `http://127.0.0.1:8001/klaim/logistik/proses` |
| **Monitoring Pengiriman** | `http://127.0.0.1:8001/monitoring` |
| **Pelaporan** | `http://127.0.0.1:8001/pelaporan` |
| **Status Database** | `http://127.0.0.1:8001/integrasi-database/status` |

*(Catatan: Halaman dan tindakan tertentu memerlukan role spesifik).*

## 🔌 API

API versi 1 tersedia di bawah prefix `/api/v1` dan menggunakan session serta CSRF pada origin aplikasi yang sama. Endpoint terproteksi memerlukan autentikasi dan otorisasi role.

| Kelompok Endpoint | Cakupan |
| --- | --- |
| `/api/v1/auth` | CSRF, login, informasi sesi, dan logout |
| `/api/v1/reference` & `/admin` | Data referensi dan administrasi |
| `/api/v1/forecasts` & `/purchase-orders` | Forecast dan E-PO |
| `/api/v1/shipments` | Pengiriman, milestone, dan penerimaan |
| `/api/v1/claims` | Pengajuan dan pemrosesan klaim |
| `/api/v1/reports` | Dashboard, ringkasan, riwayat, dan ekspor laporan |

## 📁 Struktur Proyek

```text
app/
  Http/Controllers/       # Controller web dan API
  Http/Middleware/        # Autentikasi dan pemeriksaan role/status
  Models/                 # Model Eloquent
  Services/               # Layanan domain dan pelaporan
resources/views/          # Layout dan halaman modul (Blade)
routes/
  web.php                 # Route halaman web
  api.php                 # Route API versi 1
database/
  schema/                 # Skema ERD dan metadata
  factories/              # Factory pengujian
tests/
  Feature/                # Pengujian fitur aplikasi
```

## 🧪 Pengujian & Build

```powershell
# Menjalankan testing (menggunakan database terisolasi)
php artisan test --compact

# Build aset frontend untuk production
npm run build

# Memeriksa kesesuaian skema database lokal
php artisan yoke:database-check
```

## 📝 Catatan Domain

- Semua kuantitas (Forecast, Kuota, PO, Stok, Pengiriman, Penerimaan) menggunakan satuan **karton**. API menerima jumlah Forecast dan E-PO melalui field `jumlah_karton`.
- `produk.karton_per_kontainer` tetap menjadi atribut master produk dan tersedia pada API produk. Nilai ini tidak mengatur hitungan Forecast, saldo kuota, atau validasi E-PO; aturan E-PO memakai batas aplikasi tetap 2.000 karton per kontainer.
- Forecast bersifat *monthly* (per distributor dan bulan target). Data FY sebelumnya murni digunakan untuk kalkulasi prediksi, bukan sebagai tabel rencana tahunan terpisah.
- Sisa kuota (saldo) terbawa ke bulan berikutnya dalam FY yang sama. Draft E-PO tidak memotong kuota, namun E-PO yang diajukan akan mengunci saldo hingga dibatalkan.
- Aturan kuantitas E-PO: Kelipatan 2.000 karton (SKU boleh dicampur). Tidak ada batas kapasitas pabrik bulanan tetap saat ini.
- Setiap perubahan yang melibatkan multi-tabel wajib menjaga konsistensi transaksi database (DB Transaction).
- Sebelum digunakan secara operasional, pastikan konfigurasi deployment, kredensial akun, dan kebijakan akses produksi telah ditinjau dengan matang.
