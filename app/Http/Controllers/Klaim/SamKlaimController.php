<?php

namespace App\Http\Controllers\Klaim;

use App\Http\Controllers\Controller;
use App\Models\BeritaAcaraKerusakan;
use App\Models\DetailKlaim;
use App\Models\Klaim;
use App\Models\Pengguna;
use App\Services\KlaimService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SamKlaimController extends Controller
{
    /** Klaim yang menunggu lebih dari batas ini diberi penanda di antrean. */
    private const BATAS_HARI_MENUNGGU = 3;

    /** Batas panjang data URL tanda tangan (sekitar 1,5 MB gambar PNG). */
    private const MAKS_TANDA_TANGAN = 2_000_000;

    private const RELASI_KLAIM = [
        'penerimaan.pengiriman.po.forecast.distributor.wilayah',
        'detailKlaimRecords.detailPenerimaan.detailPengiriman.detailPo.produk',
        'detailKlaimRecords.fotoBuktiRecords',
        'beritaAcaraKerusakanRecord',
    ];

    public function __construct(private KlaimService $klaimService) {}

    public function antrean(): View
    {
        $hariIni = now()->startOfDay();
        // shortcut: pengguna belum terhubung ke wilayah kerja, jadi SAM melihat klaim semua wilayah; tambahkan relasi SAM-wilayah bila ERD diperluas.
        $antrean = Klaim::query()->where('status', KlaimService::STATUS_MENUNGGU_SAM)->with(self::RELASI_KLAIM)->get()
            ->map(fn (Klaim $klaim) => $this->identitas($klaim) + [
                'jumlah_karton' => (int) $klaim->detailKlaimRecords->sum('jumlah'),
                'tanggal_pengajuan' => $klaim->tanggal_pengajuan,
                'jadwal_kunjungan' => $klaim->jadwal_kunjungan,
                'catatan_logistik' => $klaim->catatan_pengembalian,
                'lama_menunggu' => (int) $klaim->tanggal_pengajuan->copy()->startOfDay()->diffInDays($hariIni),
            ])->sortByDesc('lama_menunggu')->values();

        $pemusnahan = Klaim::query()->where('status', KlaimService::STATUS_PEMUSNAHAN)->with(self::RELASI_KLAIM)->get()
            ->map(fn (Klaim $klaim) => $this->identitas($klaim) + [
                'kode_stf' => $klaim->beritaAcaraKerusakanRecord?->nomor_bak,
                'tanggal_disahkan' => $klaim->beritaAcaraKerusakanRecord?->tanggal_pengesahan,
                'jumlah_karton' => (int) $klaim->detailKlaimRecords->where('jenis_kerusakan', '!==', KlaimService::JENIS_KURANG)->sum('jumlah_terverifikasi'),
            ])->sortBy('tanggal_disahkan')->values();

        return view('pages.klaim.sam.antrean', [
            'antrean' => $antrean,
            'pemusnahan' => $pemusnahan,
            'batasHariMenunggu' => self::BATAS_HARI_MENUNGGU,
            'stats' => [
                'menunggu_kunjungan' => $antrean->count(),
                'kunjungan_hari_ini' => $antrean->filter(fn (array $klaim) => $klaim['jadwal_kunjungan']?->isSameDay($hariIni))->count(),
                'bak_bulan_ini' => BeritaAcaraKerusakan::query()->where('status', KlaimService::BAK_DISAHKAN)
                    ->whereBetween('tanggal_pengesahan', [$hariIni->copy()->startOfMonth(), $hariIni->copy()->endOfMonth()])->count(),
            ],
        ]);
    }

    public function jadwalkan(Request $request, Klaim $klaim): RedirectResponse
    {
        $nilai = $request->validate(['jadwal_kunjungan' => ['required', 'date_format:Y-m-d', 'after_or_equal:today']],
            ['jadwal_kunjungan.after_or_equal' => 'Jadwal kunjungan tidak boleh sebelum hari ini.']);
        $this->klaimService->jadwalkanKunjungan($klaim, $nilai['jadwal_kunjungan'], $this->samAktif());

        return redirect()->route('klaim.sam.antrean')->with('success', 'Jadwal kunjungan '.KlaimService::kodeKlaim($klaim).' disimpan.');
    }

    public function verifikasi(Klaim $klaim): View|RedirectResponse
    {
        if ($klaim->status !== KlaimService::STATUS_MENUNGGU_SAM) {
            return redirect()->route('klaim.sam.antrean')->with('error', KlaimService::kodeKlaim($klaim).' tidak sedang menunggu verifikasi SAM.');
        }
        $klaim->load(self::RELASI_KLAIM);
        if (! $this->identitas($klaim)['data_lengkap']) {
            return redirect()->route('klaim.sam.antrean')->with('error', 'Data penerimaan klaim tidak lengkap. Hubungi Admin sebelum melanjutkan.');
        }

        return view('pages.klaim.sam.verifikasi', [
            'klaim' => $this->identitas($klaim) + [
                'tanggal_tiba' => $klaim->penerimaan->tanggal_terima,
                'catatan_logistik' => $klaim->catatan_pengembalian,
                'baris' => $klaim->detailKlaimRecords->map(fn (DetailKlaim $detail) => $this->barisKlaim($detail) + [
                    'hasil' => match ($detail->status_verifikasi) {
                        KlaimService::VERIFIKASI_SESUAI => 'sesuai',
                        KlaimService::VERIFIKASI_TIDAK_SESUAI => 'tidak_sesuai',
                        default => '',
                    },
                    'jumlah_terverifikasi' => $detail->jumlah_terverifikasi ?? $detail->jumlah,
                    'catatan' => $detail->catatan_verifikasi ?? '',
                    'foto_distributor' => $detail->fotoBuktiRecords->whereNotIn('sumber', ['SAM', KlaimService::SUMBER_PEMUSNAHAN])->map(fn ($foto) => route('klaim.foto', $foto))->values()->all(),
                    'jumlah_foto_sam' => $detail->fotoBuktiRecords->where('sumber', 'SAM')->count(),
                ])->values()->all(),
            ],
        ]);
    }

    public function simpanVerifikasi(Request $request, Klaim $klaim): RedirectResponse
    {
        $nilai = $request->validate([
            'hasil' => ['required', 'array', 'min:1'],
            'hasil.*.status_verifikasi' => ['required', Rule::in([KlaimService::VERIFIKASI_SESUAI, KlaimService::VERIFIKASI_TIDAK_SESUAI])],
            'hasil.*.jumlah_terverifikasi' => ['nullable', 'integer', 'min:0'],
            'hasil.*.catatan' => ['nullable', 'string', 'max:255'],
            'foto_lokasi' => ['sometimes', 'array'],
            'foto_lokasi.*' => ['array', 'max:8'],
            'foto_lokasi.*.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'hasil.*.status_verifikasi.required' => 'Tandai Sesuai atau Tidak Sesuai pada setiap baris.',
            'foto_lokasi.*.*.image' => 'Foto dokumentasi harus berupa gambar.',
            'foto_lokasi.*.*.max' => 'Ukuran foto dokumentasi maksimal 5 MB.',
        ]);
        $fotoLokasi = collect($request->file('foto_lokasi', []))->map(fn ($berkas) => (array) $berkas)->all();
        $this->klaimService->simpanVerifikasi($klaim, $nilai['hasil'], $fotoLokasi, $this->samAktif());

        return redirect()->route('klaim.sam.pengesahan', $klaim)->with('success', 'Hasil penghitungan bersama tersimpan. Periksa Stock Take Form lalu tanda tangani bersama distributor.');
    }

    public function kembalikan(Request $request, Klaim $klaim): RedirectResponse
    {
        $nilai = $request->validate(['catatan' => ['required', 'string', 'max:1000']],
            ['catatan.required' => 'Tuliskan catatan perbaikan untuk distributor.']);
        $this->klaimService->kembalikanKeDistributor($klaim, $nilai['catatan'], $this->samAktif());

        return redirect()->route('klaim.sam.antrean')->with('success', KlaimService::kodeKlaim($klaim).' dikembalikan ke distributor untuk diperbaiki.');
    }

    public function pengesahan(Klaim $klaim): View|RedirectResponse
    {
        if ($klaim->status !== KlaimService::STATUS_MENUNGGU_SAM) {
            return redirect()->route('klaim.sam.antrean')->with('error', KlaimService::kodeKlaim($klaim).' tidak sedang menunggu pengesahan.');
        }
        $klaim->load(self::RELASI_KLAIM);
        if (! $this->identitas($klaim)['data_lengkap']) {
            return redirect()->route('klaim.sam.antrean')->with('error', 'Data penerimaan klaim tidak lengkap. Hubungi Admin sebelum melanjutkan.');
        }
        if ($klaim->detailKlaimRecords->contains('status_verifikasi', KlaimService::VERIFIKASI_MENUNGGU)) {
            return redirect()->route('klaim.sam.verifikasi', $klaim)->with('error', 'Selesaikan penghitungan bersama semua baris terlebih dahulu.');
        }
        $baris = $klaim->detailKlaimRecords->map(fn (DetailKlaim $detail) => $this->barisKlaim($detail) + [
            'terverifikasi' => (int) $detail->jumlah_terverifikasi,
        ]);

        return view('pages.klaim.sam.pengesahan', [
            'klaim' => $this->identitas($klaim) + ['tanggal_tiba' => $klaim->penerimaan->tanggal_terima],
            'bak' => [
                'kode' => $klaim->beritaAcaraKerusakanRecord?->nomor_bak,
                'tanggal_verifikasi' => now(),
                'baris' => $baris,
                'hasil_sortir' => KlaimService::hasilSortir($klaim),
                'total' => $baris->sum('terverifikasi'),
            ],
            'pengesah' => ['nama' => $this->samAktif()->nama, 'jabatan' => 'Sales Area Manager'],
        ]);
    }

    public function sahkan(Request $request, Klaim $klaim): RedirectResponse
    {
        $aturanTtd = ['required', 'string', 'starts_with:data:image/png;base64,', 'max:'.self::MAKS_TANDA_TANGAN];
        $nilai = $request->validate([
            'tanda_tangan' => $aturanTtd,
            'tanda_tangan_distributor' => $aturanTtd,
            'nama_penandatangan_distributor' => ['required', 'string', 'max:150'],
        ], [
            'tanda_tangan.required' => 'Bubuhkan tanda tangan Sales Area Manager sebelum mengesahkan.',
            'tanda_tangan_distributor.required' => 'Bubuhkan tanda tangan perwakilan distributor sebelum mengesahkan.',
            'nama_penandatangan_distributor.required' => 'Tuliskan nama perwakilan distributor yang menandatangani.',
            'tanda_tangan.starts_with' => 'Format tanda tangan tidak dikenali.',
            'tanda_tangan_distributor.starts_with' => 'Format tanda tangan tidak dikenali.',
        ]);
        $bak = $this->klaimService->sahkan(
            $klaim,
            $this->pngDariDataUrl($nilai['tanda_tangan'], 'tanda_tangan'),
            $nilai['nama_penandatangan_distributor'],
            $this->pngDariDataUrl($nilai['tanda_tangan_distributor'], 'tanda_tangan_distributor'),
            $this->samAktif(),
        );

        return $klaim->refresh()->status === KlaimService::STATUS_PEMUSNAHAN
            ? redirect()->route('klaim.sam.pemusnahan', $klaim)->with('success', $bak->nomor_bak.' ditandatangani. Lanjutkan dengan dokumentasi pemusnahan barang.')
            : redirect()->route('klaim.sam.antrean')->with('success', $bak->nomor_bak.' disahkan ulang dan diteruskan ke Tim Logistik Pusat.');
    }

    public function pemusnahan(Klaim $klaim): View|RedirectResponse
    {
        if ($klaim->status !== KlaimService::STATUS_PEMUSNAHAN) {
            return redirect()->route('klaim.sam.antrean')->with('error', KlaimService::kodeKlaim($klaim).' tidak sedang menunggu pemusnahan.');
        }
        $klaim->load(self::RELASI_KLAIM);
        if (! $this->identitas($klaim)['data_lengkap']) {
            return redirect()->route('klaim.sam.antrean')->with('error', 'Data penerimaan klaim tidak lengkap. Hubungi Admin sebelum melanjutkan.');
        }

        return view('pages.klaim.sam.pemusnahan', [
            'klaim' => $this->identitas($klaim) + [
                'kode_stf' => $klaim->beritaAcaraKerusakanRecord?->nomor_bak,
                'hasil_sortir' => KlaimService::hasilSortir($klaim),
            ],
        ]);
    }

    public function simpanPemusnahan(Request $request, Klaim $klaim): RedirectResponse
    {
        $request->validate([
            'foto_pemusnahan' => ['required', 'array', 'min:1', 'max:8'],
            'foto_pemusnahan.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'foto_pemusnahan.required' => 'Unggah minimal satu foto pemusnahan.',
            'foto_pemusnahan.*.image' => 'Foto pemusnahan harus berupa gambar.',
            'foto_pemusnahan.*.max' => 'Ukuran foto pemusnahan maksimal 5 MB.',
        ]);
        $this->klaimService->catatPemusnahan($klaim, $request->file('foto_pemusnahan', []), $this->samAktif());

        return redirect()->route('klaim.sam.antrean')->with('success', 'Pemusnahan '.KlaimService::kodeKlaim($klaim).' tercatat. Klaim diteruskan ke Tim Logistik Pusat.');
    }

    private function pngDariDataUrl(string $dataUrl, string $kolom): string
    {
        $png = base64_decode(substr($dataUrl, strlen('data:image/png;base64,')), true);
        if ($png === false || (@getimagesizefromstring($png)['mime'] ?? null) !== 'image/png') {
            throw ValidationException::withMessages([$kolom => 'Gambar tanda tangan tidak valid.']);
        }

        return $png;
    }

    /** @return array<string, mixed> */
    private function identitas(Klaim $klaim): array
    {
        $penerimaan = $klaim->penerimaan;
        $pengiriman = $penerimaan?->pengiriman;
        $distributor = $pengiriman?->po?->forecast?->distributor;

        return [
            'id' => $klaim->id_klaim,
            'kode' => KlaimService::kodeKlaim($klaim),
            'distributor' => $distributor?->nama ?? 'Data penerimaan tidak lengkap',
            'kota' => $distributor?->wilayah?->nama_wilayah,
            'nomor_kontainer' => $pengiriman?->nomor_kontainer ?? '-',
            'data_lengkap' => $distributor !== null,
        ];
    }

    /** @return array<string, mixed> */
    private function barisKlaim(DetailKlaim $detail): array
    {
        return [
            'id' => $detail->id_detail_klaim,
            'produk' => $detail->detailPenerimaan->detailPengiriman->detailPo->produk->nama_produk,
            'jenis' => $detail->jenis_kerusakan,
            'karton' => $detail->jumlah,
        ];
    }

    /** SAM yang sedang login; dia yang tercatat sebagai penanda tangan dan pelaku di log aktivitas. */
    private function samAktif(): Pengguna
    {
        $sam = auth()->user();
        abort_unless($sam instanceof Pengguna, 403);

        return $sam;
    }
}
