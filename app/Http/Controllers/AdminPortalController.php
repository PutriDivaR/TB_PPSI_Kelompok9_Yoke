<?php

namespace App\Http\Controllers;

use App\Models\Distributor;
use App\Models\LogAktivitas;
use App\Models\Pengguna;
use App\Models\Peran;
use App\Models\Produk;
use App\Models\TahunFiskal;
use App\Models\Wilayah;
use App\Services\TahunFiskalService;
use App\Support\PasswordPolicy;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AdminPortalController extends Controller
{
    /**
     * Matriks hak akses per peran (statis, sesuai desain sistem).
     */
    private static function getPermissionsMatrix(): array
    {
        return [
            ['modul' => 'Kelola Pengguna', 'admin' => true, 'distributor' => false, 'logistik' => false, 'sam' => false],
            ['modul' => 'Master Distributor', 'admin' => true, 'distributor' => false, 'logistik' => false, 'sam' => true],
            ['modul' => 'Master Produk (SKU)', 'admin' => true, 'distributor' => false, 'logistik' => true, 'sam' => false],
            ['modul' => 'Tahun Fiskal', 'admin' => true, 'distributor' => false, 'logistik' => false, 'sam' => false],
            ['modul' => 'Kuota & Pengiriman', 'admin' => true, 'distributor' => true, 'logistik' => true, 'sam' => true],
            ['modul' => 'Laporan', 'admin' => true, 'distributor' => true, 'logistik' => true, 'sam' => true],
            ['modul' => 'Log Aktivitas', 'admin' => true, 'distributor' => false, 'logistik' => false, 'sam' => false],
        ];
    }

    private function logAction(string $modul, string $aksi): void
    {
        $userId = Auth::id();
        abort_unless($userId, 403, 'Sesi administrator tidak ditemukan.');

        LogAktivitas::create([
            'id_pengguna' => $userId,
            'modul' => $modul,
            'aksi' => $aksi,
            'waktu' => now(),
        ]);
    }

    public function ringkasan()
    {
        $users = Pengguna::with('peran')->get();
        $distributors = Distributor::with('wilayah')->get();
        $products = Produk::all();
        $fiscalPeriods = TahunFiskal::orderBy('tanggal_mulai', 'desc')->get();
        $logs = LogAktivitas::with('pengguna.peran')
            ->orderBy('waktu', 'desc')
            ->limit(10)
            ->get();

        return view('pages.admin.ringkasan', compact(
            'users',
            'distributors',
            'products',
            'fiscalPeriods',
            'logs'
        ));
    }

    // ==================== 1. PENGGUNA & HAK AKSES ====================

    public function pengguna()
    {
        $users = Pengguna::with(['peran', 'distributor'])->get();
        $roles = Peran::all();
        $distributors = Distributor::with('penggunaRecord')->get();
        $permissions = self::getPermissionsMatrix();

        return view('pages.admin.pengguna', compact('users', 'roles', 'distributors', 'permissions'));
    }

    public function storePengguna(Request $request)
    {
        $nilai = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:254', 'unique:pengguna,email'],
            'peran' => ['required', Rule::in(['Admin', 'Distributor', 'Logistik Pusat', 'SAM'])],
            'kata_sandi' => ['nullable', 'string', PasswordPolicy::rule()],
            'id_distributor' => [
                'exclude_unless:peran,Distributor',
                'required',
                'integer',
                'exists:distributor,id_distributor',
                Rule::unique('pengguna', 'id_distributor'),
            ],
        ], [
            'nama.required' => 'Nama lengkap wajib diisi.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.unique' => 'Alamat email sudah terdaftar.',
            'peran.required' => 'Peran pengguna wajib dipilih.',
            'peran.in' => 'Pilih peran yang tersedia.',
            'id_distributor.required' => 'Pilih perusahaan distributor untuk akun dengan peran Distributor.',
            'id_distributor.exists' => 'Perusahaan distributor yang dipilih tidak ditemukan.',
            'id_distributor.unique' => 'Perusahaan distributor ini sudah memiliki akun. Setiap perusahaan hanya dapat memiliki satu akun distributor.',
            ...PasswordPolicy::messages('kata_sandi', 'Kata sandi'),
        ]);

        $pengguna = DB::transaction(function () use ($nilai) {
            $peran = Peran::firstOrCreate(
                ['nama_peran' => $nilai['peran']],
                ['deskripsi' => 'Peran '.$nilai['peran']]
            );

            $pengguna = Pengguna::create([
                'nama' => $nilai['nama'],
                'email' => $nilai['email'],
                'kata_sandi' => Hash::make(! empty($nilai['kata_sandi']) ? $nilai['kata_sandi'] : PasswordPolicy::DEFAULT_USER_PASSWORD),
                'id_peran' => $peran->id_peran,
                'status_aktif' => true,
                'id_distributor' => $nilai['id_distributor'] ?? null,
            ]);

            $this->logAction('Kelola Pengguna', 'Tambah');

            return $pengguna->load('peran');
        });

        return redirect()->route('admin.pengguna')
            ->with('success', "Pengguna baru '{$pengguna->nama}' ({$pengguna->peran->nama_peran}) berhasil ditambahkan.");
    }

    public function editPengguna(Pengguna $pengguna)
    {
        if ($this->isDetachedDistributorAccount($pengguna)) {
            return redirect()->route('admin.pengguna')
                ->with('error', 'Akun distributor lama yang sudah dilepas dari perusahaan merupakan arsip dan tidak dapat diedit.');
        }

        $pengguna->loadMissing(['peran', 'distributor']);
        $isDistributor = $this->isDistributorAccount($pengguna);

        return view('pages.admin.edit-pengguna', compact('pengguna', 'isDistributor'));
    }

    public function updatePengguna(Request $request, Pengguna $pengguna)
    {
        $mode = $request->input('mode', 'edit');
        if (
            $this->isDetachedDistributorAccount($pengguna)
            || ($mode === 'ganti_pemegang' && ! $this->isDistributorAccount($pengguna))
        ) {
            return redirect()->route('admin.pengguna')
                ->with('error', 'Akun ini tidak dapat diperbarui dengan pilihan tersebut.');
        }

        $emailRule = Rule::unique('pengguna', 'email');
        if ($mode === 'edit') {
            $emailRule->ignore($pengguna->id_pengguna, 'id_pengguna');
        }

        $nilai = $request->validate([
            'mode' => ['required', Rule::in(['edit', 'ganti_pemegang'])],
            'nama' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:254', $emailRule],
            'kata_sandi' => [
                'exclude_unless:mode,ganti_pemegang',
                'required',
                'string',
                'confirmed',
                PasswordPolicy::rule(),
            ],
        ], [
            'nama.required' => 'Nama lengkap wajib diisi.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.unique' => 'Alamat email sudah digunakan akun lain.',
            ...PasswordPolicy::messages('kata_sandi', 'Kata sandi pemegang baru'),
        ]);

        $hasil = DB::transaction(function () use ($nilai, $pengguna) {
            $akunLama = Pengguna::query()
                ->with(['peran', 'distributor'])
                ->lockForUpdate()
                ->findOrFail($pengguna->id_pengguna);

            if (
                $this->isDetachedDistributorAccount($akunLama)
                || ($nilai['mode'] === 'ganti_pemegang' && ! $this->isDistributorAccount($akunLama))
            ) {
                return null;
            }

            if ($nilai['mode'] === 'ganti_pemegang') {
                $distributorId = $akunLama->id_distributor;
                $namaLama = $akunLama->nama;
                $namaDistributor = $akunLama->distributor->nama;

                $akunLama->update([
                    'status_aktif' => false,
                    'id_distributor' => null,
                ]);

                $akunBaru = Pengguna::create([
                    'nama' => $nilai['nama'],
                    'email' => $nilai['email'],
                    'kata_sandi' => Hash::make($nilai['kata_sandi']),
                    'id_peran' => $akunLama->id_peran,
                    'status_aktif' => true,
                    'id_distributor' => $distributorId,
                ]);

                $this->logAction('Kelola Pengguna', 'Ganti Akun');

                return [
                    'mode' => 'ganti_pemegang',
                    'namaLama' => $namaLama,
                    'namaBaru' => $akunBaru->nama,
                    'namaDistributor' => $namaDistributor,
                ];
            }

            $akunLama->update([
                'nama' => $nilai['nama'],
                'email' => $nilai['email'],
            ]);
            $this->logAction('Kelola Pengguna', 'Ubah');

            return ['mode' => 'edit', 'nama' => $akunLama->nama];
        });

        if ($hasil === null) {
            return redirect()->route('admin.pengguna')
                ->with('error', 'Akun sudah berubah. Muat ulang halaman sebelum mencoba lagi.');
        }

        if ($hasil['mode'] === 'ganti_pemegang') {
            return redirect()->route('admin.pengguna')->with(
                'success',
                "Akun '{$hasil['namaLama']}' diarsipkan. Akun '{$hasil['namaBaru']}' kini terhubung ke {$hasil['namaDistributor']}; riwayat lama tetap atas nama pemegang sebelumnya."
            );
        }

        return redirect()->route('admin.pengguna')
            ->with('success', "Profil akun '{$hasil['nama']}' berhasil diperbarui.");
    }

    public function togglePengguna(Pengguna $pengguna)
    {
        $pengguna->loadMissing('peran');
        $newStatus = ! $pengguna->status_aktif;
        if ($newStatus && $this->isDetachedDistributorAccount($pengguna)) {
            return redirect()->back()
                ->with('error', 'Akun distributor yang sudah diarsipkan tidak dapat diaktifkan kembali. Buat akun baru untuk pemegang berikutnya.');
        }

        if (! $newStatus && (int) Auth::id() === (int) $pengguna->id_pengguna) {
            return redirect()->back()->with('error', 'Anda tidak dapat menonaktifkan akun administrator yang sedang digunakan.');
        }

        DB::transaction(function () use ($pengguna, $newStatus) {
            $pengguna->update(['status_aktif' => $newStatus]);
            $this->logAction('Kelola Pengguna', 'Ubah');
        });

        $statusLabel = $newStatus ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->back()
            ->with('success', "Status akun '{$pengguna->nama}' berhasil {$statusLabel}.");
    }

    public function deletePengguna(Pengguna $pengguna)
    {
        if ((int) Auth::id() === (int) $pengguna->id_pengguna) {
            return redirect()->back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        if ($this->isDetachedDistributorAccount($pengguna)) {
            return redirect()->back()
                ->with('error', 'Akun distributor arsip dipertahankan agar riwayat pemegang sebelumnya tetap utuh.');
        }

        if (
            $pengguna->logAktivitasRecords()->exists()
            || $pengguna->forecastRecordsAsPenyetuju()->exists()
            || $pengguna->purchaseOrderRecordsAsPenyetuju()->exists()
            || $pengguna->beritaAcaraKerusakanRecordsAsPengesah()->exists()
        ) {
            return redirect()->back()->with('error', "Akun '{$pengguna->nama}' sudah tercatat dalam riwayat aktivitas atau transaksi. Nonaktifkan akun agar riwayat tetap utuh.");
        }

        $nama = $pengguna->nama;
        DB::transaction(function () use ($pengguna) {
            $pengguna->delete();
            $this->logAction('Kelola Pengguna', 'Hapus');
        });

        return redirect()->back()->with('success', "Akun '{$nama}' berhasil dihapus.");
    }

    private function isDistributorAccount(Pengguna $pengguna): bool
    {
        $pengguna->loadMissing('peran');

        return $pengguna->id_distributor !== null
            && $pengguna->peran?->nama_peran === 'Distributor';
    }

    private function isDetachedDistributorAccount(Pengguna $pengguna): bool
    {
        $pengguna->loadMissing('peran');

        return $pengguna->id_distributor === null
            && $pengguna->peran?->nama_peran === 'Distributor';
    }

    // ==================== 2. MASTER DISTRIBUTOR ====================

    public function distributor()
    {
        $distributors = Distributor::with('wilayah')->get();
        $wilayahList = Wilayah::all();

        return view('pages.admin.distributor', compact('distributors', 'wilayahList'));
    }

    public function storeDistributor(Request $request)
    {
        $nilai = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'kontak' => ['required', 'string', 'max:60'],
            'telepon' => ['nullable', 'string', 'max:60'],
            'wilayah' => ['required', 'string', Rule::in(['Sumbar', 'Riau'])],
            // Wajib: verifikasi E-PO menolak distributor tanpa nomor MoU.
            'nomor_mou' => ['required', 'string', 'max:60'],
        ], [
            'nama.required' => 'Nama perusahaan distributor wajib diisi.',
            'kontak.required' => 'Nama kontak resmi wajib diisi.',
            'nomor_mou.required' => 'Nomor MoU wajib diisi.',
            'wilayah.required' => 'Cakupan wilayah wajib dipilih.',
            'wilayah.in' => 'Pilih cakupan wilayah yang tersedia.',
        ]);

        $namaWilayah = match (strtolower(trim($nilai['wilayah']))) {
            'sumbar', 'sumatera barat' => 'Sumatera Barat',
            'riau' => 'Riau',
            default => $nilai['wilayah'],
        };

        $distributor = DB::transaction(function () use ($nilai, $namaWilayah) {
            $wilayah = Wilayah::firstOrCreate(['nama_wilayah' => $namaWilayah]);

            $distributor = Distributor::create([
                'nama' => $nilai['nama'],
                'id_wilayah' => $wilayah->id_wilayah,
                'kontak' => $nilai['kontak'].(! empty($nilai['telepon'] ?? null) ? ' ('.$nilai['telepon'].')' : ''),
                'nomor_mou' => trim($nilai['nomor_mou']),
                'status_aktif' => true,
            ]);

            $this->logAction('Master Distributor', 'Tambah');

            return $distributor;
        });

        return redirect()->route('admin.distributor')
            ->with('success', "Distributor baru '{$distributor->nama}' berhasil didaftarkan.");
    }

    public function updateDistributor(Request $request, Distributor $distributor)
    {
        $nilai = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'kontak' => ['required', 'string', 'max:60'],
            'telepon' => ['nullable', 'string', 'max:60'],
            'wilayah' => ['required', 'string', Rule::in(['Sumbar', 'Riau', 'Sumatera Barat'])],
            'alamat_gudang' => ['nullable', 'string'],
            'nomor_mou' => ['nullable', 'string', 'max:60'],
            'status_aktif' => ['nullable', 'in:0,1,true,false'],
        ], [
            'nama.required' => 'Nama perusahaan distributor wajib diisi.',
            'kontak.required' => 'Nama kontak resmi wajib diisi.',
            'wilayah.required' => 'Cakupan wilayah wajib dipilih.',
            'wilayah.in' => 'Pilih cakupan wilayah yang tersedia.',
        ]);

        $namaWilayah = match (strtolower(trim($nilai['wilayah']))) {
            'sumbar', 'sumatera barat' => 'Sumatera Barat',
            'riau' => 'Riau',
            default => $nilai['wilayah'],
        };

        $telepon = trim((string) ($nilai['telepon'] ?? ''));
        $kontakUtama = trim((string) $nilai['kontak']);
        $kontakLengkap = ! empty($telepon) ? "{$kontakUtama} ({$telepon})" : $kontakUtama;
        $kontakLengkap = mb_substr($kontakLengkap, 0, 60);

        $statusAktif = $request->has('status_aktif')
            ? filter_var($request->input('status_aktif'), FILTER_VALIDATE_BOOLEAN)
            : $distributor->status_aktif;

        DB::transaction(function () use ($distributor, $nilai, $namaWilayah, $kontakLengkap, $statusAktif) {
            $wilayah = Wilayah::firstOrCreate(['nama_wilayah' => $namaWilayah]);

            $distributor->update([
                'nama' => $nilai['nama'],
                'id_wilayah' => $wilayah->id_wilayah,
                'kontak' => $kontakLengkap,
                'alamat_gudang' => $nilai['alamat_gudang'] ?? $distributor->alamat_gudang,
                'nomor_mou' => $nilai['nomor_mou'] ?? $distributor->nomor_mou,
                'status_aktif' => $statusAktif,
            ]);

            $this->logAction('Master Distributor', 'Ubah');
        });

        return redirect()->route('admin.distributor')
            ->with('success', "Data distributor '{$distributor->nama}' berhasil diperbarui.");
    }

    public function deleteDistributor(Distributor $distributor)
    {
        if (
            $distributor->penggunaRecord()->exists()
            || $distributor->forecastRecords()->exists()
            || $distributor->sellOutRecords()->exists()
            || $distributor->stokGudangRecords()->exists()
        ) {
            return redirect()->back()->with('error', "Distributor '{$distributor->nama}' masih digunakan oleh akun atau data operasional. Nonaktifkan, bukan hapus, agar riwayat tetap utuh.");
        }

        $nama = $distributor->nama;
        DB::transaction(function () use ($distributor) {
            $distributor->delete();
            $this->logAction('Master Distributor', 'Hapus');
        });

        return redirect()->back()->with('success', "Data distributor '{$nama}' berhasil dihapus.");
    }

    // ==================== 3. MASTER PRODUK (SKU) ====================

    public function produk()
    {
        $products = Produk::all();

        return view('pages.admin.produk', compact('products'));
    }

    public function storeProduk(Request $request)
    {
        $nilai = $request->validate([
            'kode_sku' => ['required', 'string', 'max:60', 'unique:produk,kode_sku'],
            'nama_produk' => ['required', 'string', 'max:150'],
            'harga' => ['required', 'numeric', 'min:0'],
            'kategori' => ['nullable', 'string', 'max:40'],
            'gambar_produk' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ], [
            'kode_sku.required' => 'Kode SKU wajib diisi.',
            'kode_sku.unique' => 'Kode SKU sudah terdaftar.',
            'nama_produk.required' => 'Nama produk wajib diisi.',
            'harga.required' => 'Harga per karton wajib diisi.',
            'gambar_produk.image' => 'File gambar produk harus berupa gambar valid.',
            'gambar_produk.mimes' => 'Format gambar yang didukung adalah JPEG, PNG, JPG, atau WEBP.',
            'gambar_produk.max' => 'Ukuran file gambar maksimal 2 MB.',
        ]);

        $pathGambar = null;
        if ($request->hasFile('gambar_produk') && $request->file('gambar_produk')->isValid()) {
            $file = $request->file('gambar_produk');
            $fileName = 'sku_'.strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', $nilai['kode_sku'])).'_'.time().'.'.$file->getClientOriginalExtension();
            $targetDir = public_path('uploads/produk');
            if (! is_dir($targetDir)) {
                mkdir($targetDir, 0755, true);
            }
            $file->move($targetDir, $fileName);
            $pathGambar = 'uploads/produk/'.$fileName;
        }

        $produk = DB::transaction(function () use ($nilai, $pathGambar) {
            $produk = Produk::create([
                'kode_sku' => strtoupper(trim($nilai['kode_sku'])),
                'nama_produk' => $nilai['nama_produk'],
                'harga' => $nilai['harga'],
                'karton_per_kontainer' => 2000,
                'kategori' => $nilai['kategori'] ?? 'Minuman',
                'gambar_produk' => $pathGambar,
            ]);

            $this->logAction('Master Produk (SKU)', 'Tambah');

            return $produk;
        });

        return redirect()->route('admin.produk')
            ->with('success', "Produk SKU '{$produk->kode_sku}' berhasil ditambahkan.");
    }

    public function deleteProduk(Produk $produk)
    {
        if (
            $produk->detailForecastRecords()->exists()
            || $produk->detailPoRecords()->exists()
            || $produk->sellOutRecords()->exists()
            || $produk->stokGudangRecords()->exists()
        ) {
            return redirect()->back()->with('error', "SKU '{$produk->kode_sku}' sudah digunakan dalam data operasional. Data historis dipertahankan, jadi SKU tidak dapat dihapus.");
        }

        if (Produk::count() <= 1) {
            return redirect()->back()->with('error', 'Minimal harus ada 1 master produk SKU di sistem.');
        }

        $kode = $produk->kode_sku;
        $gambarLama = $produk->gambar_produk;
        DB::transaction(function () use ($produk) {
            $produk->delete();
            $this->logAction('Master Produk (SKU)', 'Hapus');
        });

        if ($gambarLama && file_exists(public_path($gambarLama))) {
            @unlink(public_path($gambarLama));
        }

        return redirect()->back()->with('success', "Produk SKU '{$kode}' berhasil dihapus.");
    }

    // ==================== 4. TAHUN FISKAL ====================

    public function tahunFiskal(Request $request, TahunFiskalService $tahunFiskalService)
    {
        $fiscalPeriods = TahunFiskal::orderBy('tanggal_mulai', 'desc')->get();
        $basisRealisasi = $request->query('basis') === TahunFiskalService::BASIS_SELL_IN
            ? TahunFiskalService::BASIS_SELL_IN
            : TahunFiskalService::BASIS_SELL_OUT;

        $acuanInput = $request->query('acuan');
        $acuanTanggal = is_string($acuanInput) && preg_match('/^\d{4}-\d{2}$/', $acuanInput)
            ? CarbonImmutable::createFromFormat('!Y-m', $acuanInput)->startOfMonth()
            : CarbonImmutable::now()->startOfMonth();

        $ringkasanPerFiskal = $fiscalPeriods->mapWithKeys(
            fn (TahunFiskal $p) => [
                $p->id_tahun_fiskal => $tahunFiskalService->ringkasanSemester($p, null, $acuanTanggal, $basisRealisasi),
            ]
        );
        $faseBerjalan = TahunFiskal::faseUntukTanggal(now());

        return view('pages.admin.tahun-fiskal', compact(
            'fiscalPeriods',
            'ringkasanPerFiskal',
            'faseBerjalan',
            'basisRealisasi',
            'acuanTanggal'
        ));
    }

    public function storeTahunFiskal(Request $request)
    {
        $nilai = $request->validate([
            'tahun_mulai' => ['required', 'integer', 'min:2020', 'max:2050'],
            'target_tahunan' => ['nullable', 'integer', 'min:1', 'max:99999999'],
            'persen_seasonal' => ['nullable', 'integer', 'min:1', 'max:99'],
        ], [
            'tahun_mulai.required' => 'Tahun mulai wajib diisi (contoh: 2028).',
            'target_tahunan.min' => 'Target penjualan tahunan minimal 1 karton.',
            'persen_seasonal.min' => 'Acuan porsi Seasonal Time minimal 1%.',
            'persen_seasonal.max' => 'Acuan porsi Seasonal Time maksimal 99%.',
        ]);

        $tahunMulai = (int) $nilai['tahun_mulai'];
        $tglMulai = Carbon::create($tahunMulai, 10, 1)->toDateString();
        $tglSelesai = Carbon::create($tahunMulai + 1, 9, 30)->toDateString();

        $overlap = TahunFiskal::query()
            ->whereDate('tanggal_mulai', '<=', $tglSelesai)
            ->whereDate('tanggal_selesai', '>=', $tglMulai)
            ->exists();
        if ($overlap) {
            return redirect()->back()->withInput()->with('error', "Periode tahun fiskal {$tahunMulai}/".($tahunMulai + 1).' sudah terdaftar atau bertumpang tindih dengan periode yang ada.');
        }

        $targetTahunan = isset($nilai['target_tahunan']) ? (int) $nilai['target_tahunan'] : null;
        $persenSeasonal = isset($nilai['persen_seasonal'])
            ? (int) $nilai['persen_seasonal']
            : ($targetTahunan !== null ? TahunFiskal::TARGET_PORSI_SEASONAL_DEFAULT : null);

        DB::transaction(function () use ($tglMulai, $tglSelesai, $targetTahunan, $persenSeasonal) {
            TahunFiskal::create([
                'tanggal_mulai' => $tglMulai,
                'tanggal_selesai' => $tglSelesai,
                'status' => TahunFiskal::STATUS_DRAF,
                'target_tahunan' => $targetTahunan,
                'persen_seasonal' => $persenSeasonal,
            ]);

            $this->logAction('Tahun Fiskal', 'Tambah');
        });

        return redirect()->route('admin.tahun-fiskal')
            ->with('success', "Draf periode tahun fiskal {$tahunMulai}/".($tahunMulai + 1).' (siklus 1 Oktober – 30 September) berhasil dibuat.');
    }

    public function updateTargetTahunFiskal(Request $request, TahunFiskal $tahunFiskal)
    {
        if ($tahunFiskal->status === TahunFiskal::STATUS_SELESAI) {
            return redirect()->back()->with('error', "Tahun fiskal {$tahunFiskal->label} sudah berstatus Selesai (tutup buku) sehingga target perencanaannya tidak dapat diubah.");
        }

        $nilai = $request->validate([
            'target_tahunan' => ['required', 'integer', 'min:1', 'max:99999999'],
            'persen_seasonal' => ['nullable', 'integer', 'min:1', 'max:99'],
        ], [
            'target_tahunan.required' => 'Target penjualan tahunan (karton) wajib diisi.',
            'target_tahunan.integer' => 'Target penjualan tahunan harus berupa bilangan bulat karton.',
            'target_tahunan.min' => 'Target penjualan tahunan minimal 1 karton.',
            'persen_seasonal.min' => 'Acuan porsi Seasonal Time minimal 1%.',
            'persen_seasonal.max' => 'Acuan porsi Seasonal Time maksimal 99%.',
        ]);

        DB::transaction(function () use ($tahunFiskal, $nilai) {
            $locked = TahunFiskal::query()->lockForUpdate()->findOrFail($tahunFiskal->id_tahun_fiskal);
            $locked->update([
                'target_tahunan' => (int) $nilai['target_tahunan'],
                'persen_seasonal' => isset($nilai['persen_seasonal'])
                    ? (int) $nilai['persen_seasonal']
                    : ($locked->persen_seasonal ?? TahunFiskal::TARGET_PORSI_SEASONAL_DEFAULT),
            ]);

            $this->logAction('Tahun Fiskal', 'Perbarui Target');
        });

        return redirect()->back()->with(
            'success',
            "Target penjualan tahunan periode {$tahunFiskal->label} diperbarui menjadi ".number_format((int) $nilai['target_tahunan'], 0, ',', '.').' karton. Estimasi Latest Estimate telah dihitung ulang berdasarkan realisasi aktual.'
        );
    }

    public function activateTahunFiskal(TahunFiskal $tahunFiskal)
    {
        $label = $tahunFiskal->label;

        if ($tahunFiskal->status === TahunFiskal::STATUS_AKTIF) {
            return redirect()->back()->with('error', "Periode tahun fiskal {$label} sudah berstatus Aktif.");
        }

        if ($tahunFiskal->status === TahunFiskal::STATUS_SELESAI) {
            return redirect()->back()->with('error', "Periode tahun fiskal {$label} sudah ditutup buku (Selesai) dan tidak dapat diaktifkan kembali.");
        }

        if ($tahunFiskal->tanggal_mulai->startOfDay()->greaterThan(now()->startOfDay())) {
            return redirect()->back()->with(
                'error',
                "Periode {$label} belum dapat diaktifkan sebelum tanggal mulainya (".$tahunFiskal->tanggal_mulai->translatedFormat('d F Y').').'
            );
        }

        DB::transaction(function () use ($tahunFiskal) {
            TahunFiskal::query()->where('status', TahunFiskal::STATUS_AKTIF)->lockForUpdate()->update(['status' => TahunFiskal::STATUS_SELESAI]);
            $locked = TahunFiskal::query()->lockForUpdate()->findOrFail($tahunFiskal->id_tahun_fiskal);
            $locked->update(['status' => TahunFiskal::STATUS_AKTIF]);
            $this->logAction('Tahun Fiskal', 'Aktifkan');
        });

        return redirect()->back()
            ->with('success', "Periode tahun fiskal {$label} sekarang resmi Aktif. Transaksi lama tetap terikat pada tahun fiskal saat dibuat.");
    }

    public function deleteTahunFiskal(TahunFiskal $tahunFiskal)
    {
        $label = $tahunFiskal->label;

        if ($tahunFiskal->status !== TahunFiskal::STATUS_DRAF && $tahunFiskal->status !== null) {
            return redirect()->back()->with('error', "Tahun fiskal {$label} berstatus {$tahunFiskal->status} sehingga tidak dapat dihapus.");
        }

        if ($tahunFiskal->forecastRecords()->exists()) {
            return redirect()->back()->with('error', "Tahun fiskal {$label} sudah digunakan pada data Forecast sehingga tidak dapat dihapus.");
        }

        DB::transaction(function () use ($tahunFiskal) {
            $tahunFiskal->delete();
            $this->logAction('Tahun Fiskal', 'Hapus');
        });

        return redirect()->back()
            ->with('success', "Draf tahun fiskal {$label} berhasil dihapus.");
    }

    // ==================== 5. LOG AKTIVITAS ====================

    public function logAktivitas()
    {
        $logs = LogAktivitas::with('pengguna.peran')
            ->orderBy('waktu', 'desc')
            ->limit(200)
            ->get();

        return view('pages.admin.log-aktivitas', compact('logs'));
    }
}
