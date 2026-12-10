"""Uji fungsional Modul Klaim Retur (TC-KLM-01..20), black-box lewat HTTP.
Prasyarat: php tests/Pengujian/seed_uji_klaim.php, lalu server uji di YOKE_BASE_URL.
Jalankan dari tests/Pengujian: python func_klaim.py  -> hasil/func_klaim_result.json
"""
import base64, datetime, json
from lib import *

R = {}
def rec(n, lulus, aktual):
    R['TC-KLM-%02d' % n] = {'lulus': bool(lulus), 'aktual': aktual}
    print('TC-KLM-%02d' % n, 'LULUS' if lulus else 'GAGAL', '|', aktual[:160])
def has(t, *subs): return all(s in t for s in subs)
def one(q): r = sql(q); return r[0][0] if r else None

if one('select count(*) from klaim') != '0':
    raise SystemExit('Database uji berisi klaim sisa. Jalankan `php tests/Pengujian/seed_uji_klaim.php` dulu.')

PNG = base64.b64decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=')
TTD = 'data:image/png;base64,' + base64.b64encode(PNG).decode()
def foto(field, nama='bukti.png'): return [(field, (nama, PNG, 'image/png'))]
HARI_INI = datetime.date.today()

D = U('budiono@gmail.com', 'Budiono123_'); D2 = U('dist2@yoke.test', 'Dist2123456')
S = U('sam@yoke.test', 'Sam123456'); L = U('logistik@gmail.com', 'Logistik123')
assert D.ok and D2.ok and S.ok and L.ok, 'Login akun uji gagal; jalankan seed_uji_klaim.php.'

kontainer = {k: int(one("select pb.id_penerimaan from penerimaan_barang pb join pengiriman p using(id_pengiriman) where p.nomor_kontainer='%s'" % k))
             for k in ('UJIK 0000001', 'UJIK 0000002', 'UJIK 0000003')}
P1, P2, P3 = kontainer['UJIK 0000001'], kontainer['UJIK 0000002'], kontainer['UJIK 0000003']
def baris_penerimaan(p): return [int(r[0]) for r in sql('select id_detail_penerimaan from detail_penerimaan where id_penerimaan=%d order by id_detail_penerimaan' % p)]
(B1_RUSAK, B1_KURANG), (B2,), (B3,) = baris_penerimaan(P1), baris_penerimaan(P2), baris_penerimaan(P3)
AJUKAN = '/klaim/distributor/ajukan'
def ajukan(u, p, baris, files=None):
    d = {'id_penerimaan': p}
    for i, (idb, jenis, jml) in enumerate(baris):
        d['baris[%d][id_detail_penerimaan]' % i] = idb; d['baris[%d][jenis_kerusakan]' % i] = jenis; d['baris[%d][jumlah]' % i] = jml
    return u.post(AJUKAN, d, AJUKAN, files=files)
def klaim_dari(p): return one('select id_klaim from klaim where id_penerimaan=%d' % p)
def status(k): return one('select status from klaim where id_klaim=%s' % k)
def jumlah_klaim(): return int(one('select count(*) from klaim'))

# ---------- Kebutuhan: Pengajuan klaim hasil sortir (Distributor)
t = txt(D.get(AJUKAN).text)
ok = has(t, 'UJIK 0000001', 'UJIK 0000002', 'UJIK 0000003', '(lewat batas')
rec(1, ok, 'Halaman Ajukan Klaim menampilkan 3 kedatangan milik distributor (UJIK 0000001/2/3); UJIK 0000003 ditandai "(lewat batas ...)".')

r = ajukan(D, P1, [(B1_RUSAK, 'Penyok', 40), (B1_KURANG, 'Kurang Jumlah', 20)], files=foto('baris[0][foto][]'))
K1 = klaim_dari(P1); t = txt(r.text)
pj = sql('select distinct penanggung_jawab from detail_klaim where id_klaim=%s' % K1) if K1 else []
nfoto = one('select count(*) from foto_bukti')
ok = K1 and has(t, 'Hasil sortir KLM-00001 terkirim') and status(K1) == 'Menunggu Verifikasi SAM' and pj == [['Perusahaan']] and nfoto == '1'
rec(2, ok, 'Pesan "Hasil sortir KLM-00001 terkirim dan menunggu penghitungan bersama Sales Area Manager."; status %s; penanggung jawab %s; foto bukti tersimpan %s berkas.' % (status(K1) if K1 else '-', pj, nfoto))

r = ajukan(D, P2, [(B2, 'Penyok', 31)]); t = txt(r.text)
ok = has(t, 'melebihi barang kurang atau rusak pada penerimaan (30 karton)') and klaim_dari(P2) is None
rec(3, ok, 'Klaim 31 karton untuk SKU-A yang rusak 30 karton ditolak: "Klaim ... (31 karton) melebihi barang kurang atau rusak pada penerimaan (30 karton)."; klaim tidak tersimpan.')

r = ajukan(D, P2, [(B2, 'Kedaluwarsa', 5)]); t = txt(r.text)
ok = klaim_dari(P2) is None and r.url.endswith(AJUKAN) and 'terkirim' not in t
rec(4, ok, 'Jenis "Kedaluwarsa" (retur expired toko) ditolak validasi jenis kerusakan; klaim tidak tersimpan; kembali ke form Ajukan Klaim.')

r = ajukan(D, P2, [(B1_RUSAK, 'Penyok', 5)]); t = txt(r.text)
ok = has(t, 'Produk harus berasal dari kedatangan yang dipilih.') and klaim_dari(P2) is None
rec(5, ok, 'Baris produk dari kontainer lain (UJIK 0000001) pada klaim UJIK 0000002 ditolak: "Produk harus berasal dari kedatangan yang dipilih."')

r = ajukan(D, P3, [(B3, 'Penyok', 5)]); t = txt(r.text)
ok = has(t, 'Batas sortir dan pengajuan klaim (7 hari kerja sejak barang diterima) sudah lewat.') and klaim_dari(P3) is None
rec(6, ok, 'Kedatangan UJIK 0000003 (tiba 12 hari kerja lalu) ditolak: "Batas sortir dan pengajuan klaim (7 hari kerja sejak barang diterima) sudah lewat."')

ajukan(D, P2, [(B2, 'Bocor', 10)]); K2 = klaim_dari(P2)
r = ajukan(D, P2, [(B2, 'Bocor', 5)]); t = txt(r.text)
ok = K2 and has(t, 'Kedatangan ini sudah memiliki klaim yang sedang diproses.') and one('select count(*) from klaim where id_penerimaan=%d' % P2) == '1'
rec(7, ok, 'KLM-00002 (Bocor 10 karton) tersimpan; pengajuan kedua untuk UJIK 0000002 ditolak: "Kedatangan ini sudah memiliki klaim yang sedang diproses."; jumlah klaim kontainer tetap 1.')

# ---------- Kebutuhan: Penghitungan bersama dan verifikasi SAM
ANTREAN = '/klaim/sam/antrean'
t = txt(S.get(ANTREAN).text)
ok = has(t, 'KLM-00001', 'KLM-00002')
kemarin = (HARI_INI - datetime.timedelta(days=1)).isoformat()
r1 = txt(S.post('/klaim/sam/jadwal/%s' % K1, {'jadwal_kunjungan': kemarin}, ANTREAN).text)
tolak = has(r1, 'Jadwal kunjungan tidak boleh sebelum hari ini.') and one('select jadwal_kunjungan from klaim where id_klaim=%s' % K1) == 'NULL'
r2 = txt(S.post('/klaim/sam/jadwal/%s' % K1, {'jadwal_kunjungan': HARI_INI.isoformat()}, ANTREAN).text)
simpan = has(r2, 'Jadwal kunjungan KLM-00001 disimpan.') and one('select jadwal_kunjungan from klaim where id_klaim=%s' % K1) == HARI_INI.isoformat()
rec(8, ok and tolak and simpan, 'Antrean SAM memuat KLM-00001 dan KLM-00002. Jadwal %s ditolak "Jadwal kunjungan tidak boleh sebelum hari ini."; jadwal %s tersimpan "Jadwal kunjungan KLM-00001 disimpan."' % (kemarin, HARI_INI.isoformat()))

V2 = '/klaim/sam/verifikasi/%s' % K2
r1 = txt(S.post('/klaim/sam/verifikasi/%s/kembalikan' % K2, {'catatan': ''}, V2).text)
r2 = txt(S.post('/klaim/sam/verifikasi/%s/kembalikan' % K2, {'catatan': 'Jumlah bocor tidak sesuai foto.'}, V2).text)
ok = has(r1, 'Tuliskan catatan perbaikan untuk distributor.') and has(r2, 'KLM-00002 dikembalikan ke distributor untuk diperbaiki.') and status(K2) == 'Dikembalikan'
rec(9, ok, 'Pengembalian tanpa catatan ditolak "Tuliskan catatan perbaikan untuk distributor."; dengan catatan: "KLM-00002 dikembalikan ke distributor untuk diperbaiki.", status %s.' % status(K2))

h = D.get(AJUKAN).text  # catatan SAM dirender Alpine dari data JSON halaman
tampil = '(perlu diperbaiki)' in txt(h) and 'Jumlah bocor tidak sesuai foto.' in h
r = ajukan(D, P2, [(B2, 'Bocor', 8)]); t = txt(r.text)
ok = tampil and has(t, 'Hasil sortir KLM-00002 terkirim') and status(K2) == 'Menunggu Verifikasi SAM' and one('select count(*) from klaim where id_penerimaan=%d' % P2) == '1' \
    and sql('select jenis_kerusakan, jumlah from detail_klaim where id_klaim=%s' % K2) == [['Bocor', '8']]
rec(10, ok, 'Distributor melihat UJIK 0000002 "(perlu diperbaiki)" beserta catatan SAM; pengajuan ulang Bocor 8 karton memakai klaim yang sama (KLM-00002), status kembali Menunggu Verifikasi SAM.')

V1 = '/klaim/sam/verifikasi/%s' % K1
DK_RUSAK, DK_KURANG = [r[0] for r in sql('select id_detail_klaim from detail_klaim where id_klaim=%s order by id_detail_klaim' % K1)]
def verifikasi(jml_kurang):
    d = {'hasil[%s][status_verifikasi]' % DK_RUSAK: 'Disetujui',
         'hasil[%s][status_verifikasi]' % DK_KURANG: 'Ditolak', 'hasil[%s][jumlah_terverifikasi]' % DK_KURANG: jml_kurang,
         'hasil[%s][catatan]' % DK_KURANG: '5 karton ditemukan di palet lain.'}
    return S.post(V1, d, V1, files=foto('foto_lokasi[%s][]' % DK_RUSAK, 'lokasi.png'))
r1 = txt(verifikasi(25).text)
tolak = has(r1, 'Jumlah terverifikasi harus antara 0 dan 20 karton.')
r2 = verifikasi(15); t = txt(r2.text)
jml = sql('select jumlah_terverifikasi from detail_klaim where id_klaim=%s order by id_detail_klaim' % K1)
ok = tolak and '/klaim/sam/pengesahan/' in r2.url and has(t, 'Hasil penghitungan bersama tersimpan') and jml == [['40'], ['15']] \
    and one("select count(*) from foto_bukti where sumber='SAM'") == '1'
rec(11, ok, 'Jumlah terverifikasi 25 (> klaim 20) ditolak "Jumlah terverifikasi harus antara 0 dan 20 karton."; hasil Penyok 40 disetujui + foto lokasi, Kurang 20 -> 15; diarahkan ke halaman Stock Take Form.')

PG1 = '/klaim/sam/pengesahan/%s' % K1
def sahkan(d): return txt(S.post(PG1, d, PG1).text)
r1 = sahkan({'tanda_tangan': TTD})
r2 = sahkan({'tanda_tangan': TTD, 'tanda_tangan_distributor': 'data:image/png;base64,' + base64.b64encode(b'bukan gambar').decode(), 'nama_penandatangan_distributor': 'Rina Gudang'})
tolak = has(r1, 'Bubuhkan tanda tangan perwakilan distributor sebelum mengesahkan.', 'Tuliskan nama perwakilan distributor yang menandatangani.') \
    and has(r2, 'Gambar tanda tangan tidak valid.') and one('select count(*) from berita_acara_kerusakan') == '0'
r3 = sahkan({'tanda_tangan': TTD, 'tanda_tangan_distributor': TTD, 'nama_penandatangan_distributor': 'Rina Gudang'})
ok = tolak and has(r3, 'STF-00001 ditandatangani.') and status(K1) == 'Menunggu Pemusnahan'
rec(12, ok, 'Tanpa tanda tangan distributor ditolak; tanda tangan bukan gambar ditolak "Gambar tanda tangan tidak valid."; dengan dua tanda tangan: "STF-00001 ditandatangani. Lanjutkan dengan dokumentasi pemusnahan barang.", status %s.' % status(K1))

PROSES = '/klaim/logistik/proses'
L.post('/klaim/logistik/proses/%s/selesai' % K1, {'bentuk_penyelesaian': 'Potongan Piutang'}, PROSES)
ok = status(K1) == 'Menunggu Pemusnahan' and one('select bentuk_penyelesaian from klaim where id_klaim=%s' % K1) == 'NULL'
rec(13, ok, 'Logistik mencoba menyelesaikan KLM-00001 sebelum pemusnahan: ditolak, status tetap Menunggu Pemusnahan dan bentuk penyelesaian kosong.')

PM1 = '/klaim/sam/pemusnahan/%s' % K1
r1 = txt(S.post(PM1, {}, PM1).text)
r2 = txt(S.post(PM1, {}, PM1, files=foto('foto_pemusnahan[]', 'hancur.png')).text)
ok = has(r1, 'Unggah minimal satu foto pemusnahan.') and has(r2, 'Pemusnahan KLM-00001 tercatat.') and status(K1) == 'Diteruskan ke Logistik' \
    and one("select count(*) from foto_bukti where sumber='Pemusnahan'") == '1'
rec(14, ok, 'Pemusnahan tanpa foto ditolak "Unggah minimal satu foto pemusnahan."; dengan foto: "Pemusnahan KLM-00001 tercatat. Klaim diteruskan ke Tim Logistik Pusat.", status %s.' % status(K1))

# ---------- Kebutuhan: Penyelesaian klaim (Logistik Pusat)
t = txt(L.get(PROSES).text)
lihat = has(t, 'KLM-00001', 'Rp 4.750.000')
r1 = txt(L.post('/klaim/logistik/proses/%s/kembalikan' % K1, {'catatan': ''}, PROSES).text)
r2 = txt(L.post('/klaim/logistik/proses/%s/kembalikan' % K1, {'catatan': 'Foto lokasi kurang jelas.'}, PROSES).text)
ok = lihat and has(r1, 'Tuliskan alasan pengembalian ke SAM pada kolom catatan.') and has(r2, 'KLM-00001 dikembalikan ke SAM untuk diverifikasi ulang.') \
    and status(K1) == 'Menunggu Verifikasi SAM' and one('select status from berita_acara_kerusakan') == 'Dibatalkan'
rec(15, ok, 'Halaman Proses Klaim Logistik memuat KLM-00001 senilai Rp 4.750.000 (40 x Rp85.000 + 15 x Rp90.000). Pengembalian tanpa catatan ditolak; dengan catatan: status Menunggu Verifikasi SAM, STF-00001 Dibatalkan.')

verifikasi(15); r = sahkan({'tanda_tangan': TTD, 'tanda_tangan_distributor': TTD, 'nama_penandatangan_distributor': 'Rina Gudang'})
ok = has(r, 'STF-00001 disahkan ulang dan diteruskan ke Tim Logistik Pusat.') and status(K1) == 'Diteruskan ke Logistik' \
    and one('select count(*) from berita_acara_kerusakan') == '1' and one('select status from berita_acara_kerusakan') == 'Disahkan'
rec(16, ok, 'SAM menghitung ulang dan mengesahkan: "STF-00001 disahkan ulang dan diteruskan ke Tim Logistik Pusat."; tanpa pemusnahan ulang; tetap 1 Stock Take Form berstatus Disahkan.')

r1 = L.post('/klaim/logistik/proses/%s/selesai' % K1, {'bentuk_penyelesaian': 'Ganti Rugi'}, PROSES)
tolak = status(K1) == 'Diteruskan ke Logistik'
r2 = txt(L.post('/klaim/logistik/proses/%s/selesai' % K1, {'bentuk_penyelesaian': 'Potongan Piutang', 'catatan': 'Dipotong pada tagihan bulan depan.'}, PROSES).text)
row = sql('select status, bentuk_penyelesaian, tanggal_penyelesaian is not null from klaim where id_klaim=%s' % K1)[0]
ok = tolak and has(r2, 'KLM-00001 ditandai selesai.') and row == ['Selesai', 'Potongan Piutang', '1']
rec(17, ok, 'Bentuk "Ganti Rugi" ditolak (status tetap). "Potongan Piutang": "KLM-00001 ditandai selesai.", status %s, tanggal penyelesaian tercatat.' % row[0])

# ---------- Kebutuhan: Dokumen klaim dan hak akses
t = txt(D.get('/klaim/distributor/detail/%s' % K1).text)
dok = {p: D.get('/klaim/%s/%s' % (p, K1)) for p in ('bak', 'good-return', 'write-off')}
ok = has(t, 'STF-00001', 'Potongan Piutang', 'Rp 4.750.000') and all(r.status_code == 200 for r in dok.values()) \
    and has(txt(dok['bak'].text), 'Stock Take Form', 'Rina Gudang', 'UJIK 0000001') and 'Good Return Advance' in dok['good-return'].text \
    and has(txt(dok['write-off'].text), 'Stock Disposal Write-off', 'Rp 4.750.000')
rec(18, ok, 'Detail KLM-00001 di distributor memuat STF-00001, Potongan Piutang, Rp 4.750.000; Stock Take Form, Good Return Advance, dan Stock Disposal Write-off terbuka (HTTP %s).' % '/'.join(str(r.status_code) for r in dok.values()))

id_foto = one('select min(id_foto) from foto_bukti')
kode = [D2.get(p).status_code for p in ('/klaim/distributor/detail/%s' % K1, '/klaim/bak/%s' % K1, '/klaim/good-return/%s' % K1,
                                        '/klaim/write-off/%s' % K1, '/klaim/bak/%s/tanda-tangan' % K1, '/klaim/foto/%s' % id_foto)]
asing = ajukan(D2, P1, [(B1_RUSAK, 'Penyok', 1)]).status_code
pemilik = D.get('/klaim/foto/%s' % id_foto).status_code
ok = kode == [404] * 6 and asing == 403 and pemilik == 200 and jumlah_klaim() == 2
rec(19, ok, 'Distributor lain: detail, 3 dokumen, tanda tangan, dan foto KLM-00001 -> HTTP %s; klaim atas kontainer milik distributor lain -> HTTP %d. Pemilik membuka foto -> HTTP %d.' % (kode, asing, pemilik))

silang = {'Distributor -> antrean SAM': D.get(ANTREAN).status_code, 'Distributor -> proses Logistik': D.get(PROSES).status_code,
          'SAM -> ajukan klaim': S.get(AJUKAN).status_code, 'Logistik -> antrean SAM': L.get(ANTREAN).status_code}
tamu = requests.get(BASE + AJUKAN, allow_redirects=False)
log = int(one("select count(*) from log_aktivitas where modul='Klaim'"))
ok = set(silang.values()) == {403} and tamu.status_code == 302 and '/login' in tamu.headers.get('Location', '') and log > 0
rec(20, ok, 'Akses lintas peran %s; pengunjung tanpa login dialihkan ke /login; %d aktivitas Klaim tercatat di log_aktivitas.' % (silang, log))

json.dump(R, open(OUT + '/func_klaim_result.json', 'w', encoding='utf-8'), indent=1, ensure_ascii=False)
print('%d/%d lulus' % (sum(v['lulus'] for v in R.values()), len(R)))
