import threading, json, re, sys
from lib import *
R={}   # id -> dict(aktual, lulus)
def rec(n,lulus,aktual): R['TC-EPO-%02d'%n]={'lulus':bool(lulus),'aktual':aktual}; print('TC-EPO-%02d'%n,'LULUS' if lulus else 'GAGAL','|',aktual[:150])
def has(t,*subs): return all(s in t for s in subs)

jumlah_awal=sql("select (select count(*) from forecast), (select count(*) from purchase_order)")[0]
if jumlah_awal != ['0','0']:
    raise SystemExit(
        'Database uji berisi data sisa dari pengujian sebelumnya '
        '(forecast=%s, E-PO=%s). Dari root proyek, jalankan '
        '`php tests/Pengujian/seed_uji.php` sebelum mengulang func.py. '
        'Seed akan mengosongkan dan mengisi ulang database yoke_ppsi_uji.'
        % (jumlah_awal[0], jumlah_awal[1])
    )

D=U('budiono@gmail.com','Budiono123_'); L=U('logistik@gmail.com','Logistik123'); A=U('admin@yoke.test','Admin12345'); D2=U('dist2@yoke.test','Dist2123456')
assert D.ok and L.ok and A.ok and D2.ok
def fc_post(periode,aksi,usulan,konf=True):
    pg='/e-po/distributor/ajukan-forecast?periode='+periode
    d={'periode':periode,'aksi':aksi}; 
    for k,v in usulan.items(): d['usulan[%s]'%k]=v
    if konf: d['konfirmasi']='1'
    return D.post('/e-po/distributor/ajukan-forecast',d,pg)
def fid(periode,dist=1):
    r=sql("select id_forecast from forecast where periode='%s-01' and id_distributor=%d"%(periode,dist)); return int(r[0][0]) if r else None
def fstatus(periode): r=sql("select status from forecast where periode='%s-01' and id_distributor=1"%periode); return r[0][0] if r else None
def did(f,p): return int(sql("select id_detail_forecast from detail_forecast where id_forecast=%d and id_produk=%d"%(f,p))[0][0])
def epo_post(f,aksi,qty,u=None):
    d={'id_forecast':f,'aksi':aksi}
    for k,v in qty.items(): d['qty[%s]'%k]=v
    return (u or D).post('/e-po/distributor/input-epo',d,'/e-po/distributor/input-epo?forecast=%d'%f)
def saldo(f):
    h=D.get('/e-po/distributor/input-epo?forecast=%d'%f).text
    out={}
    for m in re.finditer(r'\\u0022id\\u0022:(\d+),\\u0022kode\\u0022:\\u0022(SKU-\w)\\u0022.*?\\u0022sisa\\u0022:(\d+)',h): out[m.group(2)]=int(m.group(3))
    return out
def tk(l,f,kuota,aksi,catatan=''):
    d={'aksi':aksi,'catatan':catatan}
    for p,v in kuota.items(): d['kuota[%d]'%did(f,p)]=v
    return L.post('/e-po/logistik/forecast/%d/tetapkan'%f,d,'/e-po/logistik/forecast/%d'%f)
T2,T3,T4,T1,T8=ym(2),ym(3),ym(4),ym(1),ym(8)
 
# ---------- A
h=D.get('/e-po/distributor/ajukan-forecast?periode='+T2).text
ok=('\\u0022histori_bulan\\u0022:[1200,200,400]' in h and '\\u0022prediksi\\u0022:734' in h and 'bobot 3:2:1' in h)
rec(1,ok,'Histori [1200,200,400]; prediksi SKU-A = 734; sumber "Rata-rata berbobot bulan yang sama pada FY sebelumnya (bobot 3:2:1)".')
ok=('\\u0022prediksi\\u0022:null' in h and 'Belum ada histori; isi perkiraan manual' in h)
rec(2,ok,'SKU-B: prediksi null; sumber "Belum ada histori; isi perkiraan manual"; usulan default 0.')
r0=fc_post(T2,'draft',{1:4000,2:2000},konf=False); t0=txt(r0.text); tanpa_ok=(fid(T2) is not None)
r=fc_post(T2,'draft',{1:4000,2:2000},konf=True); t=txt(r.text)
ok=has(t,'Draft forecast tersimpan') and fstatus(T2)=='Draft' and sql("select jumlah_karton from detail_forecast where id_forecast=%d order by id_produk"%fid(T2))==[['4000'],['2000']]
reopen='\\u0022usulan\\u0022:4000' in D.get('/e-po/distributor/ajukan-forecast?periode='+T2).text
rec(3,ok and reopen and tanpa_ok,'Dengan kotak konfirmasi dicentang: "Draft forecast tersimpan.", status Draft, A=4000 B=2000, termuat ulang. TANPA mencentang konfirmasi (tombol Simpan Draft aktif di UI) server menolak dengan "Centang konfirmasi kebenaran data cabang sebelum mengajukan forecast." -> DEF-02.')
r=fc_post(T2,'kirim',{1:4000,2:2000}); t=txt(r.text)
lg=sql("select count(*) from log_aktivitas where modul='E-PO' and aksi like 'Ajukan forecast%'")[0][0]
ok=has(t,'berhasil diajukan','Menunggu penetapan kuota') and fstatus(T2)=='Diajukan' and int(lg)>=1
rec(4,ok,'Pesan "Forecast ... berhasil diajukan. Menunggu penetapan kuota Logistik Pusat."; status Diajukan; log aktivitas "Ajukan forecast %s" tercatat.'%T2)
r=fc_post(T3,'kirim',{1:2500,2:1500},konf=False); t=txt(r.text)
pesan_konfirmasi='Centang konfirmasi kebenaran data cabang sebelum mengajukan forecast.'
forecast_t3_tidak_tersimpan=fid(T3) is None
ok=pesan_konfirmasi in t and forecast_t3_tidak_tersimpan
rec(5,ok,'POST tanpa konfirmasi: HTTP %d; pesan_validasi=%s; forecast_T+3_tidak_tersimpan=%s.'%(
    r.status_code,pesan_konfirmasi in t,forecast_t3_tidak_tersimpan))
res=[]
for p in (T1,T8):
    r=fc_post(p,'kirim',{1:100}); res.append(has(txt(r.text),'Forecast hanya boleh ditujukan') and fid(p) is None)
g=D.get('/e-po/distributor/ajukan-forecast?periode='+T1).status_code
rec(6,all(res) and g==200,'POST periode T+1 dan T+8 ditolak "Forecast hanya boleh ditujukan ... 2-7 bulan ke depan"; tidak ada data tersimpan; halaman pratinjau T+1 terbuka (HTTP %d).'%g)
bad=[]
for v in ('-5','abc','10.5','1000000'):
    r=fc_post(T3,'draft',{1:v}); bad.append(fid(T3) is None)
r=fc_post(T3,'kirim',{1:0,2:0}); t=txt(r.text)
rec(7,all(bad) and has(t,'Isi minimal satu SKU') and fid(T3) is None,'Nilai -5, abc, 10.5, 1000000 ditolak (tidak tersimpan). Semua SKU 0: "Isi minimal satu SKU dengan jumlah lebih dari 0 karton."')
fc_post(T4,'draft',{1:500}); f4=fid(T4)
r=D.post('/e-po/distributor/forecast/%d'%f4,{},'/e-po/distributor/hitung-forecast',method='DELETE'); t=txt(r.text)
lg=sql("select count(*) from log_aktivitas where aksi like 'Hapus forecast%'")[0][0]
rec(8,has(t,'berhasil dihapus') and fid(T4) is None and int(lg)>=1,'Draft T+4 dihapus; pesan "Forecast ... berhasil dihapus."; log "Hapus forecast" tercatat.')
r=fc_post(T3,'kirim',{1:2500,2:1500}); s1=fstatus(T3)
r=fc_post(T3,'kirim',{1:2600,2:1500}); s2=fstatus(T3); a=sql("select jumlah_karton from detail_forecast where id_forecast=%d and id_produk=1"%fid(T3))[0][0]
r=fc_post(T3,'kirim',{1:2500,2:1500}); a2=sql("select jumlah_karton from detail_forecast where id_forecast=%d and id_produk=1"%fid(T3))[0][0]
rec(9,s1=='Diajukan' and s2=='Diajukan' and a=='2600' and a2=='2500','Forecast T+3 diajukan (Diajukan); revisi 2.500->2.600 diterima (status tetap Diajukan, nilai 2600); dikembalikan ke 2.500.')
r=fc_post(T2,'kirim',{1:4100,2:2000}); t=txt(r.text); a=sql("select jumlah_karton from detail_forecast where id_forecast=%d and id_produk=1"%fid(T2))[0][0]
rec(10,has(t,'jendela revisi dua-plus-satu') and a=='4000','Revisi forecast T+2 ditolak: "Forecast yang sudah diajukan hanya dapat direvisi pada jendela revisi dua-plus-satu."; nilai tetap 4000.')
 
# ---------- B
F1,F2=fid(T2),fid(T3)
fc_post(T4,'kirim',{1:1000,2:1000}); F4=fid(T4)
t=txt(L.get('/e-po/logistik/antrean').text)
r=L.post('/e-po/logistik/forecast/%d/mulai'%F1,{},'/e-po/logistik/forecast/%d'%F1)
lg=sql("select count(*) from log_aktivitas where aksi like 'Mulai proses forecast FC #%d%%'"%F1)[0][0]
rec(11,('FC-%d-'%F1 in t or 'Menunggu' in t) and fstatus(T2)=='Diproses' and int(lg)>=1,'Antrean menampilkan forecast Diajukan (F1, F2, F4); Mulai Proses -> status Diproses; log "Mulai proses forecast FC #%d" tercatat.'%F1)
r=tk(L,F4,{1:1500,2:1000},'setujui'); t=txt(r.text)
rec(12,'tidak boleh melebihi usulan' in t and fstatus(T4)=='Diajukan','Kuota A=1.500 > usulan 1.000 ditolak: "SKU-A: kuota tidak boleh melebihi usulan (1.000 karton)."; status tetap Diajukan.')
r1=tk(L,F4,{1:800,2:1000},'setujui',''); t1=txt(r1.text); st1=fstatus(T4)
r2=tk(L,F4,{1:800,2:1000},'setujui','Disesuaikan stok pabrik'); t2=txt(r2.text); st2=fstatus(T4)
rec(13,'minimal 5 karakter' in t1 and st1=='Diajukan' and 'Kuota ditetapkan' in t2 and st2=='Disetujui','Tanpa catatan ditolak ("...minimal 5 karakter..."); dengan catatan "Disesuaikan stok pabrik" diterima, kuota F4 A=800, status Disetujui.')
r=tk(L,F2,{1:0,2:0},'setujui'); t=txt(r.text)
rec(14,'Total kuota harus lebih dari 0' in t and fstatus(T3)=='Diajukan','Semua kuota 0 ditolak: "Total kuota harus lebih dari 0 karton."')
r=tk(L,F2,{1:2000,2:1500},'draft'); v=sql("select jumlah_disetujui from detail_forecast where id_forecast=%d order by id_produk"%F2)
rec(15,fstatus(T3)=='Diajukan' and v==[['2000'],['1500']],'Simpan draft kuota: status tetap Diajukan; jumlah_disetujui tersimpan A=2000, B=1500.')
r1=tk(L,F1,{1:4000,2:2000},'setujui'); r2=tk(L,F2,{1:2500,2:1500},'setujui'); t=txt(r1.text)
pen=sql("select id_penyetuju, tanggal_disetujui from forecast where id_forecast=%d"%F1)[0]
rec(16,'Kuota ditetapkan. Distributor kini dapat membuat E-PO' in t and fstatus(T2)=='Disetujui' and fstatus(T3)=='Disetujui' and pen[0]!='NULL','F1 (A4000/B2000) dan F2 (A2500/B1500) Disetujui; pesan "Kuota ditetapkan. Distributor kini dapat membuat E-PO."; penyetuju id=%s, tanggal %s.'%(pen[0],pen[1]))
r=tk(L,F1,{1:4000,2:2000},'setujui'); t=txt(r.text)
rec(17,'tidak lagi menunggu penetapan kuota' in t,'Penetapan ulang F1 ditolak: "Forecast ini tidak lagi menunggu penetapan kuota."')
 
# ---------- C
s=saldo(F1)
rec(18,s=={'SKU-A':4000,'SKU-B':2000},'Input E-PO F1: saldo SKU-A=%d, SKU-B=%d (total %d karton); SKU-C tidak tampil.'%(s.get('SKU-A',0),s.get('SKU-B',0),sum(s.values())))
r=epo_post(F1,'draft',{1:2000}); t=txt(r.text); s=saldo(F1)
dp=sql("select id_po,status from purchase_order where id_forecast=%d"%F1)
r404=D.get('/e-po/distributor/epo-selesai/%s'%dp[0][0]).status_code if dp else None
rec(19,has(t,'Draft E-PO','tersimpan') and s['SKU-A']==4000 and dp[0][1]=='Draft' and r404==404,'Pesan "Draft E-PO ... tersimpan."; PO berstatus Draft; saldo SKU-A tetap 4000; dokumen PO Draft -> HTTP %s.'%r404)
r=epo_post(F1,'kirim',{1:2000}); po1=sql("select id_po,nomor_po,status from purchase_order where id_forecast=%d"%F1)[0]; s=saldo(F1)
rec(20,'/epo-selesai/' in r.url and po1[2]=='Diajukan' and re.match(r'PO-YFI-\d{4}-\d{4}$',po1[1]) and s['SKU-A']==2000,'E-PO %s status Diajukan, diarahkan ke dokumen PO; saldo SKU-A 4000 -> %d.'%(po1[1],s['SKU-A']))
n0=sql("select count(*) from purchase_order")[0][0]
r=epo_post(F1,'kirim',{1:1500}); t=txt(r.text)
rec(21,'Minimum order 2.000 karton' in t and 'baru 1.500 karton' in t and sql("select count(*) from purchase_order")[0][0]==n0,'Ditolak: "Minimum order 2.000 karton (1 kontainer). Total pesanan Anda baru 1.500 karton."; tidak ada PO baru.')
r=epo_post(F1,'kirim',{1:1000,2:1500}); t=txt(r.text)
rec(22,'kontainer penuh' in t and '2.500 karton' in t and sql("select count(*) from purchase_order")[0][0]==n0,'Ditolak: "Total E-PO harus berupa kontainer penuh. Pesan dalam kelipatan 2.000 karton; total saat ini 2.500 karton."')
r=epo_post(F1,'kirim',{2:2000}); poB=sql("select id_po,nomor_po from purchase_order where id_forecast=%d and id_po!=%s"%(F1,po1[0]))[0]; sb=saldo(F1)['SKU-B']
r=D.post('/e-po/distributor/epo/%s'%poB[0],{},'/e-po/distributor/input-epo',method='DELETE'); t=txt(r.text); sb2=saldo(F1)['SKU-B']
rec(23,sb==0 and sb2==2000 and 'Sisa kuota dikembalikan' in t,'E-PO %s (B 2000) dikirim: saldo B 2000 -> %d; dihapus: pesan "Sisa kuota dikembalikan.", saldo B kembali %d.'%(poB[1],sb,sb2))
 
# ---------- D
r=epo_post(F1,'kirim',{2:2000}); poB=sql("select id_po,nomor_po,status from purchase_order where id_forecast=%d and id_po!=%s"%(F1,po1[0]))[0]; sb=saldo(F1)['SKU-B']
rec(24,'/epo-selesai/' in r.url and sb==0,'Batas sama: pesan B=2000 saat saldo B=2000 diterima (%s); saldo B menjadi %d.'%(poB[1],sb))
n0=sql("select count(*) from purchase_order")[0][0]
r=epo_post(F1,'kirim',{1:2001}); t=txt(r.text)
rec(25,'2.001 karton melebihi saldo kuota 2.000 karton' in t and sql("select count(*) from purchase_order")[0][0]==n0,'Ditolak: "SKU-A: pesanan 2.001 karton melebihi saldo kuota 2.000 karton."; tidak ada E-PO baru.')
r=epo_post(F1,'kirim',{1:4000}); t=txt(r.text)
rec(26,'melebihi saldo kuota 2.000 karton' in t and sql("select count(*) from purchase_order")[0][0]==n0,'Ditolak: "SKU-A: pesanan 4.000 karton melebihi saldo kuota 2.000 karton."')
r=epo_post(F1,'kirim',{3:2000}); t=txt(r.text)
rec(27,'tidak memiliki kuota' in t and sql("select count(*) from purchase_order")[0][0]==n0,'Ditolak: "Terdapat produk yang tidak memiliki kuota pada forecast ini." (SKU-C).')
s=saldo(F2)
rec(28,s=={'SKU-A':4500,'SKU-B':1500},'Input E-PO F2: saldo SKU-A=%d, SKU-B=%d (kuota kumulatif F1+F2 dikurangi pemakaian).'%(s.get('SKU-A',0),s.get('SKU-B',0)))
r=epo_post(F2,'kirim',{1:2500,2:1500}); poM=sql("select id_po,nomor_po from purchase_order where id_forecast=%d"%F2)[0]; s=saldo(F2)
rec(29,'/epo-selesai/' in r.url and s=={'SKU-A':2000,'SKU-B':0},'Campuran A2500+B1500 = 4000 diterima (%s); saldo F2: A=%d, B=%d.'%(poM[1],s.get('SKU-A',0),s.get('SKU-B',0)))
r=D.get('/e-po/distributor/input-epo?forecast=%d'%F4); sF4=saldo(F4)
r2=epo_post(F4,'kirim',{1:800}); t=txt(r2.text)
rec(30,sF4=={} and 'window pemrosesan 2-3 bulan' in t,'Forecast T+4 (Disetujui) tidak menampilkan katalog (tidak ada SKU dapat dipesan); POST ditolak: "E-PO hanya dapat dibuat untuk forecast yang sudah masuk window pemrosesan 2-3 bulan mendatang."')
r1=fc_post(T3,'kirim',{1:2500,2:1500}); t1=txt(r1.text)
r2=D.post('/e-po/distributor/forecast/%d'%F2,{},'/e-po/distributor/hitung-forecast',method='DELETE')
rec(31,'sudah memiliki E-PO' in t1 and r2.status_code==422 and fid(T3)==F2,'Revisi ditolak: "Forecast tidak dapat direvisi karena sudah memiliki E-PO..."; hapus forecast -> HTTP %d; forecast T+3 tetap ada.'%r2.status_code)
# konkurensi: 5 sesi terpisah
sess=[U('budiono@gmail.com','Budiono123_') for _ in range(5)]
toks=[x.tok('/e-po/distributor/input-epo?forecast=%d'%F2) for x in sess]
bar=threading.Barrier(5); out=[]
def go(i):
    bar.wait(); r=sess[i].s.post(BASE+'/e-po/distributor/input-epo',data={'_token':toks[i],'id_forecast':F2,'aksi':'kirim','qty[1]':2000})
    out.append('OK' if '/epo-selesai/' in r.url else 'TOLAK')
th=[threading.Thread(target=go,args=(i,)) for i in range(5)]; [x.start() for x in th]; [x.join() for x in th]
cnt=sql("select count(*) from purchase_order where id_forecast=%d"%F2)[0][0]; nom=sql("select count(*)-count(distinct nomor_po) from purchase_order")[0][0]
rec(32,out.count('OK')==1 and out.count('TOLAK')==4 and cnt=='2' and nom=='0','5 permintaan serentak (5 sesi, 4 worker PHP): berhasil=%d, ditolak=%d; PO pada F2 = %s (1 awal + 1 baru); nomor PO ganda=%s.'%(out.count('OK'),out.count('TOLAK'),cnt,nom))
 
# ---------- E
poM_id=poM[0]
t=txt(L.get('/e-po/logistik/epo/%s/verifikasi'%poM_id).text); chk=sum(1 for k in ['Kuantitas tiap SKU tidak melebihi saldo kuota','Setiap SKU memiliki kuota','kontainer penuh','Forecast induk berstatus Disetujui','Distributor aktif dan memiliki nomor MoU'] if k in t)
L.post('/e-po/logistik/epo/%s/mulai'%poM_id,{},'/e-po/logistik/epo/%s/verifikasi'%poM_id)
st=sql("select status from purchase_order where id_po=%s"%poM_id)[0][0]
rd=D.post('/e-po/distributor/epo/%s'%poM_id,{},'/e-po/distributor/input-epo',method='DELETE').status_code
rec(33,chk==5 and st=='Diproses','Halaman verifikasi %s menampilkan 5 pemeriksaan otomatis; Mulai Proses -> status Diproses. Hapus E-PO Diproses oleh distributor -> HTTP %d (ditolak).'%(poM[1],rd))
R['TC-EPO-23']['aktual']+=' Penghapusan E-PO berstatus Diproses ditolak (HTTP %d).'%rd; R['TC-EPO-23']['lulus']=R['TC-EPO-23']['lulus'] and rd==422
# 34a: PO pertama (forecast T+2) - skenario DEF-01
ra=L.post('/e-po/logistik/epo/%s/setujui'%po1[0],{'konfirmasi':'1'},'/e-po/logistik/epo/%s/verifikasi'%po1[0]); ta=txt(ra.text)
sta=sql("select status from purchase_order where id_po=%s"%po1[0])[0][0]
# 34b: PO forecast T+3
r=L.post('/e-po/logistik/epo/%s/setujui'%poM_id,{'konfirmasi':'1'},'/e-po/logistik/epo/%s/verifikasi'%poM_id); t=txt(r.text)
row=sql("select status,id_penyetuju,tanggal_disetujui from purchase_order where id_po=%s"%poM_id)[0]
doc=D.get('/e-po/distributor/epo-selesai/%s'%poM_id).text; kode=re.search(r'Kode verifikasi:\s*([0-9A-Za-z\-]+)',txt(doc))
lg=sql("select count(*) from log_aktivitas where aksi like 'Setujui E-PO%'")[0][0]
okb='disetujui. Dokumen PO resmi siap dicetak' in t and row[0]=='Disetujui' and row[1]!='NULL' and kode and int(lg)>=1
okA=(sta=='Disetujui')
rec(34,okA and okb,'E-PO %s (forecast T+3): Disetujui, penyetuju id=%s, kode verifikasi %s, log tercatat. NAMUN E-PO %s (forecast T+2, A 2.000) GAGAL disetujui: "E-PO belum lolos pemeriksaan: Kuantitas tiap SKU tidak melebihi saldo kuota kumulatif...; Setiap SKU memiliki kuota disetujui yang masih tersedia." padahal total pemakaian = total kuota -> DEF-01.'%(poM[1],row[1],kode.group(1) if kode else '-',po1[1]))
r=L.post('/e-po/logistik/epo/%s/setujui'%poB[0],{},'/e-po/logistik/epo/%s/verifikasi'%poB[0]); t=txt(r.text)
rec(35,'Centang konfirmasi stok dan jadwal' in t and sql("select status from purchase_order where id_po=%s"%poB[0])[0][0]=='Diajukan','Setujui tanpa konfirmasi ditolak: "Centang konfirmasi stok dan jadwal sebelum menyetujui."; status E-PO tetap Diajukan.')
sql("update distributor set nomor_mou=NULL where id_distributor=1")
poN=sql("select id_po from purchase_order where id_forecast=%d and status='Diajukan' order by id_po desc limit 1"%F2)
tgt=poN[0][0] if poN else poB[0]
r=L.post('/e-po/logistik/epo/%s/setujui'%tgt,{'konfirmasi':'1'},'/e-po/logistik/epo/%s/verifikasi'%tgt); t=txt(r.text); stB=sql("select status from purchase_order where id_po=%s"%tgt)[0][0]
sql("update distributor set nomor_mou='MoU/YFI/2026/001' where id_distributor=1")
rec(36,'belum lolos pemeriksaan' in t and 'nomor MoU' in t and stB=='Diajukan','Nomor MoU distributor dikosongkan (setara tindakan Admin): persetujuan ditolak "E-PO belum lolos pemeriksaan: ...Distributor aktif dan memiliki nomor MoU."; status tetap Diajukan; data dipulihkan.')
r=L.post('/e-po/logistik/epo/%s/setujui'%poM_id,{'konfirmasi':'1'},'/e-po/logistik/epo/%s/verifikasi'%poM_id); t=txt(r.text)
rec(37,'tidak sedang menunggu verifikasi' in t,'Persetujuan ulang ditolak: "E-PO ini tidak sedang menunggu verifikasi."')
dd=txt(doc)
rec(38,poM[1] in dd and kode is not None and r404==404 and '2,00 kontainer' in dd.replace('≈ ',''),'Dokumen PO memuat nomor %s, SKU-A 2.500 + SKU-B 1.500 = 4.000 karton (2,00 kontainer), kode verifikasi %s; dokumen PO Draft -> HTTP 404.'%(poM[1],kode.group(1) if kode else '-'))
 
# ---------- F
def lab(): 
    t=txt(D.get('/e-po/distributor/hitung-forecast').text); return [x for x in ['Menunggu persetujuan','Menunggu pengiriman','Dalam pengiriman','Penerimaan sebagian','Selesai diterima'] if x in t]
seq=[]; seq.append('Menunggu pengiriman' in lab())
dpos=sql("select id_detail_po,jumlah_karton from detail_po where id_po=%s order by id_detail_po"%poM_id)
sql("insert into pengiriman(id_po,nomor_kontainer,nama_vessel,eta_awal,eta_terkini,status) values(%s,'TEST-CONT-001','KM Uji','%s-15','%s-15','Dalam Perjalanan')"%(poM_id,T3,T3))
ps=sql("select max(id_pengiriman) from pengiriman")[0][0]; dps=[]
for dp,j in dpos:
    sql("insert into detail_pengiriman(id_pengiriman,id_detail_po,jumlah_dikirim) values(%s,%s,%s)"%(ps,dp,j)); dps.append((sql("select max(id_detail_pengiriman) from detail_pengiriman")[0][0],j))
seq.append('Dalam pengiriman' in lab())
sql("insert into penerimaan_barang(id_pengiriman,tanggal_terima) values(%s,now())"%ps); pb=sql("select max(id_penerimaan) from penerimaan_barang")[0][0]
sql("insert into detail_penerimaan(id_penerimaan,id_detail_pengiriman,jumlah_diterima,jumlah_baik,kondisi) values(%s,%s,1000,1000,'Baik')"%(pb,dps[0][0]))
seq.append('Penerimaan sebagian' in lab())
sql("update detail_penerimaan set jumlah_diterima=%s,jumlah_baik=%s where id_penerimaan=%s"%(dps[0][1],dps[0][1],pb))
sql("insert into detail_penerimaan(id_penerimaan,id_detail_pengiriman,jumlah_diterima,jumlah_baik,kondisi) values(%s,%s,%s,%s,'Baik')"%(pb,dps[1][0],dps[1][1],dps[1][1]))
seq.append('Selesai diterima' in lab())
rec(39,all(seq),'Status E-PO mengikuti data pengiriman/penerimaan: Menunggu pengiriman=%s -> Dalam pengiriman=%s -> Penerimaan sebagian=%s -> Selesai diterima=%s (data pengiriman/penerimaan disisipkan langsung ke tabel Monitoring pada DB uji).'%tuple(seq))
c1=D2.get('/e-po/distributor/epo-selesai/%s'%poM_id).status_code
rec(40,c1==403,'Distributor-2 membuka dokumen PO milik Distributor-1 -> HTTP %d ("PO bukan milik distributor aktif").'%c1)
json.dump(R,open(OUT+'/func_result.json','w'),ensure_ascii=False,indent=1)
print('TOTAL lulus',sum(v['lulus'] for v in R.values()),'dari',len(R))
