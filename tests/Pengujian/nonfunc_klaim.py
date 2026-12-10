"""Uji non-fungsional Modul Klaim Retur: Performance (P-K01..03) dan Security (S-K01..09).
Prasyarat (dari root proyek, DB_DATABASE=yoke_ppsi_uji):
  php tests/Pengujian/seed_uji_klaim.php
  php -d upload_max_filesize=6M -d post_max_size=40M -S 127.0.0.1:8001 -t public vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
  cd tests/Pengujian && python func_klaim.py && python nonfunc_klaim.py   -> hasil/nonfunc_klaim_result.json
Batas unggah PHP disamakan dengan produksi (wasmer/php.ini) agar batas 5 MB aplikasi yang teruji.
"""
import io, json, os, random, re, subprocess, time, statistics as st
from PIL import Image
from lib import *

if sql("select count(*) from klaim where status='Selesai'")[0][0] != '1':
    raise SystemExit('Jalankan seed_uji_klaim.php lalu func_klaim.py sebelum skrip ini.')

R = {}
def rec(kode, lulus, aktual):
    R[kode] = {'lulus': bool(lulus), 'aktual': aktual}
    print(kode, 'LULUS' if lulus else 'GAGAL', '|', aktual)
def one(q): r = sql(q); return r[0][0] if r else None
def p95(v): v = sorted(v); return v[max(0, int(round(0.95 * len(v))) - 1)]
def ringkas(w): return round(st.mean(w)), round(st.median(w)), round(p95(w)), round(max(w))

def gambar(sisi, fmt='PNG'):
    """Gambar derau acak: ukuran berkas kira-kira sisi x sisi x 3 bita."""
    random.seed(sisi); b = io.BytesIO()
    Image.frombytes('RGB', (sisi, sisi), random.randbytes(sisi * sisi * 3)).save(b, fmt); return b.getvalue()
PNG_KECIL = gambar(4)

D = U('budiono@gmail.com', 'Budiono123_'); D2 = U('dist2@yoke.test', 'Dist2123456')
S = U('sam@yoke.test', 'Sam123456'); L = U('logistik@gmail.com', 'Logistik123'); A = U('admin@yoke.test', 'Admin12345')
assert all(u.ok for u in (D, D2, S, L, A))
K1, K2 = '1', '2'  # KLM-00001 (Selesai, punya STF & foto) dan KLM-00002 (Menunggu Verifikasi SAM) dari func_klaim.py
FOTO1 = one('select min(id_foto) from foto_bukti')
AJUKAN = '/klaim/distributor/ajukan'

def kedatangan(n):
    """Kontainer baru milik distributor 1 (tiba hari ini, SKU-A rusak 50 karton)."""
    nomor = 'UJNF %07d' % n
    sql("insert into pengiriman (id_po, nomor_kontainer, nama_vessel, eta_awal, eta_terkini, status) "
        "select id_po, '%s', 'KM Uji NF', curdate(), curdate(), 'Diterima' from purchase_order where nomor_po='PO-UJI-KLM-001'" % nomor)
    k = one("select id_pengiriman from pengiriman where nomor_kontainer='%s'" % nomor)
    sql("insert into penerimaan_barang (id_pengiriman, tanggal_terima) values (%s, now())" % k)
    p = one('select id_penerimaan from penerimaan_barang where id_pengiriman=%s' % k)
    sql("insert into detail_pengiriman (id_pengiriman, id_detail_po, jumlah_dikirim) select %s, d.id_detail_po, 500 "
        "from detail_po d join produk pr using(id_produk) join purchase_order po using(id_po) where po.nomor_po='PO-UJI-KLM-001' and pr.kode_sku='SKU-A'" % k)
    dk = one('select id_detail_pengiriman from detail_pengiriman where id_pengiriman=%s' % k)
    sql("insert into detail_penerimaan (id_penerimaan, id_detail_pengiriman, jumlah_diterima, jumlah_baik, kondisi) values (%s, %s, 500, 450, 'Sebagian Rusak')" % (p, dk))
    return int(p), int(one('select id_detail_penerimaan from detail_penerimaan where id_penerimaan=%s' % p))

def kirim_klaim(u, p, b, berkas=None, ekstra=None, token=True):
    d = {'id_penerimaan': p, 'baris[0][id_detail_penerimaan]': b, 'baris[0][jenis_kerusakan]': 'Penyok', 'baris[0][jumlah]': 10}
    d.update(ekstra or {})
    if token: d['_token'] = u.tok(AJUKAN)
    files = [('baris[0][foto][]', berkas)] if berkas else None
    return u.s.post(BASE + AJUKAN, data=d, files=files)

# ================= PERFORMANCE
HAL = [('Distributor', D, '/klaim/distributor/beranda'), ('Distributor', D, AJUKAN), ('Distributor', D, '/klaim/distributor/detail/' + K1),
       ('SAM', S, '/klaim/sam/antrean'), ('SAM', S, '/klaim/sam/verifikasi/' + K2), ('Logistik', L, '/klaim/logistik/proses'),
       ('Dokumen', D, '/klaim/bak/' + K1), ('Dokumen', L, '/klaim/write-off/' + K1)]
tabel_p01 = []
for peran, u, path in HAL:
    w = []
    for _ in range(30):
        t = time.perf_counter(); r = u.s.get(BASE + path); w.append((time.perf_counter() - t) * 1000)
        assert r.status_code == 200, (path, r.status_code)
    tabel_p01.append([peran, path, 30, *ringkas(w), round(len(r.content) / 1024, 1)])
    print('   ', peran, path, ringkas(w))
rata_max = max(r[3] for r in tabel_p01); p95_max = max(r[5] for r in tabel_p01)
rec('P-K01', rata_max <= 2000 and p95_max <= 3000, 'Rata-rata tertinggi %d ms, p95 tertinggi %d ms dari 8 halaman Klaim x 30 pengulangan.' % (rata_max, p95_max))

FOTO_1MB = gambar(590); w = []
for i in range(10):
    p, b = kedatangan(i + 1); tok = D.tok(AJUKAN)
    d = {'_token': tok, 'id_penerimaan': p, 'baris[0][id_detail_penerimaan]': b, 'baris[0][jenis_kerusakan]': 'Penyok', 'baris[0][jumlah]': 10}
    t = time.perf_counter()
    r = D.s.post(BASE + AJUKAN, data=d, files=[('baris[0][foto][]', ('bukti.png', FOTO_1MB, 'image/png'))], allow_redirects=False)
    w.append((time.perf_counter() - t) * 1000)
    assert r.status_code == 302 and '/klaim/distributor/detail/' in r.headers['Location'], r.status_code
p02 = ringkas(w)
rec('P-K02', p02[0] <= 3000, 'Pengajuan klaim + 1 foto %.2f MB (10 kali): rata-rata %d ms, median %d ms, p95 %d ms, maks %d ms.' % (len(FOTO_1MB) / 1048576, *p02))

w = []
for i in range(30):
    p, b = 2, int(one('select min(id_detail_penerimaan) from detail_penerimaan where id_penerimaan=2'))
    tok = D.tok(AJUKAN); t = time.perf_counter()
    r = D.s.post(BASE + AJUKAN, data={'_token': tok, 'id_penerimaan': 1, 'baris[0][id_detail_penerimaan]': b, 'baris[0][jenis_kerusakan]': 'Penyok', 'baris[0][jumlah]': 99})
    w.append((time.perf_counter() - t) * 1000)
p03 = ringkas(w); ditolak = 'sudah memiliki klaim yang sedang diproses' in txt(r.text)
rec('P-K03', p03[0] <= 1000 and ditolak, 'Penolakan pengajuan ganda (30 kali): rata-rata %d ms, median %d ms, p95 %d ms, maks %d ms; pesan penolakan tampil=%s.' % (*p03, ditolak))

# ================= SECURITY
GET_KLAIM = ['/klaim/distributor/beranda', AJUKAN, '/klaim/distributor/detail/' + K1, '/klaim/sam/antrean', '/klaim/sam/verifikasi/' + K2,
             '/klaim/sam/pengesahan/' + K2, '/klaim/sam/pemusnahan/' + K2, '/klaim/logistik/proses', '/klaim/bak/' + K1, '/klaim/foto/' + FOTO1]
kode = [requests.get(BASE + p, allow_redirects=False) for p in GET_KLAIM]
ok = all(r.status_code == 302 and r.headers.get('Location', '').endswith('/login') for r in kode)
rec('S-K01', ok, '%d dari %d URL Klaim tanpa login dialihkan (302) ke /login.' % (sum(r.status_code == 302 for r in kode), len(kode)))

MILIK = {'Distributor': AJUKAN, 'SAM': '/klaim/sam/antrean', 'Logistik': '/klaim/logistik/proses'}
matriks, menyimpang = {}, 0
for nama, u in (('Distributor', D), ('SAM', S), ('Logistik', L), ('Admin', A)):
    for pemilik, path in MILIK.items():
        c = u.get(path, allow_redirects=False).status_code; matriks['%s->%s' % (nama, pemilik)] = c
        menyimpang += c != (200 if nama == pemilik else 403)
post_silang = [D.post('/klaim/sam/jadwal/' + K2, {'jadwal_kunjungan': '2099-01-01'}, AJUKAN).status_code,
               D.post('/klaim/logistik/proses/%s/selesai' % K2, {'bentuk_penyelesaian': 'Potongan Piutang'}, AJUKAN).status_code,
               S.post('/klaim/logistik/proses/%s/selesai' % K2, {'bentuk_penyelesaian': 'Potongan Piutang'}, '/klaim/sam/antrean').status_code,
               L.post('/klaim/sam/verifikasi/%s/kembalikan' % K2, {'catatan': 'x'}, '/klaim/logistik/proses').status_code]
ok = menyimpang == 0 and post_silang == [403] * 4 and one('select status from klaim where id_klaim=2') == 'Menunggu Verifikasi SAM'
rec('S-K02', ok, '12 pengecekan halaman (4 peran x 3 area): %d menyimpang; peran sendiri 200, lainnya 403 (Admin 403 di ketiga area). 4 aksi POST lintas peran ditolak %s; status klaim tidak berubah.' % (menyimpang, post_silang))

idor = [D2.get(p).status_code for k in (K1, K2) for p in ('/klaim/distributor/detail/' + k, '/klaim/bak/' + k, '/klaim/good-return/' + k, '/klaim/write-off/' + k, '/klaim/bak/%s/tanda-tangan' % k)]
idor += [D2.get('/klaim/foto/%s' % f[0]).status_code for f in sql('select id_foto from foto_bukti order by id_foto limit 5')]
asing = kirim_klaim(D2, 1, int(one('select min(id_detail_penerimaan) from detail_penerimaan where id_penerimaan=1'))).status_code
ok = set(idor) == {404} and asing == 403
rec('S-K03', ok, 'Distributor-2 mengganti ID di URL: %d URL detail/dokumen/tanda tangan/foto milik Distributor-1 semuanya 404; klaim atas kontainer Distributor-1 ditolak %d.' % (len(idor), asing))

hash_ = subprocess.run(['php', '-r', 'echo password_hash("Yatim12345", PASSWORD_BCRYPT);'], capture_output=True, text=True).stdout
sql("delete from pengguna where email='yatim@yoke.test'")
sql("insert into pengguna (nama, email, kata_sandi, id_peran, status_aktif, id_distributor) values ('Distributor Tanpa Perusahaan', 'yatim@yoke.test', '%s', 2, 1, NULL)" % hash_)
Y = U('yatim@yoke.test', 'Yatim12345')
yatim = [Y.get(p).status_code for p in ('/klaim/bak/' + K1, '/klaim/write-off/' + K1, '/klaim/foto/' + FOTO1)] if Y.ok else ['login gagal']
rec('S-K04', all(c in (403, 404) for c in yatim), 'Akun peran Distributor tanpa perusahaan (id_distributor kosong, dibuat langsung di database) membuka Stock Take Form, Write-off, dan foto KLM-00001: HTTP %s.' % yatim)

uji_unggah = []
for label, berkas, harap in [('skrip PHP berekstensi .jpg', ('bukti.jpg', b'<?php echo shell_exec("whoami"); ?>', 'image/jpeg'), 'Foto bukti harus berupa gambar.'),
                             ('SVG berisi <script>', ('bukti.svg', b'<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'image/svg+xml'), None),
                             ('gambar PNG 5,1 MB', ('besar.png', gambar(1336), 'image/png'), 'Ukuran foto bukti maksimal 5 MB.')]:
    p, b = kedatangan(100 + len(uji_unggah)); r = kirim_klaim(D, p, b, berkas)
    tersimpan = one('select count(*) from klaim where id_penerimaan=%d' % p) != '0'
    uji_unggah.append((label, round(len(berkas[1]) / 1048576, 2), not tersimpan and (harap is None or harap in txt(r.text))))
p, b = kedatangan(200); r = kirim_klaim(D, p, b, ('pas.png', gambar(1290), 'image/png'))
diterima = one('select count(*) from klaim where id_penerimaan=%d' % p) == '1'
path = one('select path_berkas from foto_bukti order by id_foto desc limit 1')
publik = requests.get(BASE + '/storage/' + path).status_code
ok = all(x[2] for x in uji_unggah) and diterima and publik in (403, 404) and not path.startswith('public')
rec('S-K05', ok, 'Ditolak & klaim tidak tersimpan: %s. PNG 4,76 MB diterima=%s; berkas disimpan di disk privat (%s), akses langsung /storage/... -> %d.'
    % ('; '.join('%s (%.2f MB)' % (l, s) for l, s, _ in uji_unggah), diterima, path.split('/')[0] + '/' + path.split('/')[1] + '/...', publik))

XSS1, XSS2 = '<script>alert("xss")</script>', '<img src=x onerror=alert(1)>'
S.post('/klaim/sam/verifikasi/%s/kembalikan' % K2, {'catatan': XSS1}, '/klaim/sam/verifikasi/' + K2)
h_ajukan = D.get(AJUKAN).text
b2 = int(one('select min(id_detail_penerimaan) from detail_penerimaan where id_penerimaan=2'))
kirim_klaim(D, 2, b2)
dk = one('select id_detail_klaim from detail_klaim where id_klaim=2')
VF = '/klaim/sam/verifikasi/' + K2
S.post(VF, {'hasil[%s][status_verifikasi]' % dk: 'Disetujui'}, VF)
TTD = 'data:image/png;base64,' + __import__('base64').b64encode(PNG_KECIL).decode()
PG = '/klaim/sam/pengesahan/' + K2
S.post(PG, {'tanda_tangan': TTD, 'tanda_tangan_distributor': TTD, 'nama_penandatangan_distributor': XSS2}, PG)
h_bak = D.get('/klaim/bak/' + K2).text; h_proses = L.get('/klaim/logistik/proses').text
mentah = sum(h.count(XSS1) + h.count(XSS2) for h in (h_ajukan, h_bak, h_proses))
aman = h_bak.count('&lt;img src=x onerror=alert(1)&gt;') + ('\\u003Cscript\\u003E' in h_ajukan or '&lt;script&gt;' in h_ajukan)
rec('S-K06', mentah == 0 and aman >= 2, 'Catatan pengembalian %s dan nama penandatangan STF %s: skrip mentah muncul %d kali di halaman Ajukan Klaim, Stock Take Form, dan Proses Logistik; tampil sebagai teks ter-escape %d kali.' % (XSS1, XSS2, mentah, aman))

p, b = kedatangan(300)
r = kirim_klaim(D, p, b, token=False)
rec('S-K07', r.status_code == 419 and one('select count(*) from klaim where id_penerimaan=%d' % p) == '0', 'Formulir Ajukan Klaim tanpa _token ditolak HTTP %d (Page Expired); klaim tidak tersimpan.' % r.status_code)

r = kirim_klaim(D, p, b, ekstra={'baris[0][penanggung_jawab]': 'Distributor', 'status': 'Selesai', 'bentuk_penyelesaian': 'Potongan Piutang', 'id_distributor': 2})
k = one('select id_klaim from klaim where id_penerimaan=%d' % p)
row = sql('select k.status, ifnull(k.bentuk_penyelesaian, "-"), d.penanggung_jawab from klaim k join detail_klaim d using(id_klaim) where k.id_klaim=%s' % k)[0] if k else None
pg1 = S.get('/klaim/sam/pengesahan/' + K1); pm1 = S.get('/klaim/sam/pemusnahan/' + K1)
L.post('/klaim/logistik/proses/%s/kembalikan' % K1, {'catatan': 'buka lagi'}, '/klaim/logistik/proses')
ok = row == ['Menunggu Verifikasi SAM', '-', 'Perusahaan'] and 'tidak sedang menunggu' in txt(pg1.text) + txt(pm1.text) and one('select status from klaim where id_klaim=1') == 'Selesai'
rec('S-K08', ok, 'Field siluman (penanggung_jawab=Distributor, status=Selesai, id_distributor=2) diabaikan: tersimpan %s. Membuka pengesahan/pemusnahan atau mengembalikan KLM-00001 yang sudah Selesai ditolak; status tetap Selesai.' % row)

aksi = sql("select aksi from log_aktivitas where modul='Klaim'")
jenis = sorted({re.sub(r' (klaim )?(#\d+|STF-\d+).*', '', a[0]) for a in aksi})
rec('S-K09', len(aksi) > 0 and one("select count(*) from log_aktivitas where modul='Klaim' and id_pengguna is null") == '0',
    'Log aktivitas modul Klaim memuat %d entri, semuanya tercatat dengan pelaku; jenis aksi: %s.' % (len(aksi), ', '.join(jenis)))

json.dump({'hasil': R, 'p01': tabel_p01}, open(OUT + '/nonfunc_klaim_result.json', 'w', encoding='utf-8'), indent=1, ensure_ascii=False)
print('%d/%d lulus' % (sum(v['lulus'] for v in R.values()), len(R)))
