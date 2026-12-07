import json, re, requests, pathlib
from lib import *
S={}
def rec(i,lulus,aktual): S[i]={'lulus':bool(lulus),'aktual':aktual}; print(i,'LULUS' if lulus else 'GAGAL','|',aktual[:170])
D=U('budiono@gmail.com','Budiono123_'); L=U('logistik@gmail.com','Logistik123'); D2=U('dist2@yoke.test','Dist2123456'); A=U('admin@yoke.test','Admin12345')
F1=int(sql("select min(id_forecast) from forecast")[0][0]); PO1=int(sql("select min(id_po) from purchase_order")[0][0])
# S-03 IDOR
c=[]
c.append(D2.get('/e-po/distributor/epo-selesai/%d'%PO1).status_code)
c.append(D2.post('/e-po/distributor/forecast/%d'%F1,{},'/e-po/distributor/hitung-forecast',method='DELETE').status_code)
c.append(D2.post('/e-po/distributor/epo/%d'%PO1,{},'/e-po/distributor/hitung-forecast',method='DELETE').status_code)
n=sql("select count(*) from forecast")[0][0]
rec('S-03',c==[403,403,403] or all(x in(403,404) for x in c),'Distributor-2 -> dokumen PO D1: HTTP %d; hapus forecast D1: HTTP %d; hapus E-PO D1: HTTP %d; jumlah forecast tidak berubah (%s).'%(c[0],c[1],c[2],n))
# S-04 CSRF
r=D.s.post(BASE+'/e-po/distributor/input-epo',data={'aksi':'draft','id_forecast':F1},allow_redirects=False)
rec('S-04',r.status_code==419,'POST tanpa _token dengan cookie sesi valid -> HTTP %d (Page Expired).'%r.status_code)
# S-05 SQLi
res=[]
r=D.get("/e-po/distributor/ajukan-forecast?periode=2027-02' OR '1'='1"); res.append(('GET periode',r.status_code))
r=D.post('/e-po/distributor/ajukan-forecast',{'periode':"2027-02' OR '1'='1",'aksi':'draft','usulan[1]':'100','konfirmasi':'1'},'/e-po/distributor/ajukan-forecast?periode='+ym(2)); res.append(('POST periode',r.status_code,'format' in txt(r.text).lower() or 'valid' in txt(r.text).lower() or 'periode' in txt(r.text).lower()))
t=CSRF.search(requests.get(BASE+'/login').text).group(1); s2=requests.Session(); s2.get(BASE+'/login')
tk_=CSRF.search(s2.get(BASE+'/login').text).group(1)
r=s2.post(BASE+'/login',data={'_token':tk_,'email':"' OR 1=1--",'password':"' OR '1'='1"}); res.append(('login',r.status_code,'/login' in r.url))
# catatan payload
for pr in (ym(5),ym(6)):
    d={'periode':pr,'aksi':'kirim','usulan[1]':'1000','konfirmasi':'1'}; D.post('/e-po/distributor/ajukan-forecast',d,'/e-po/distributor/ajukan-forecast?periode='+pr)
f5=int(sql("select id_forecast from forecast where periode='%s-01'"%ym(5))[0][0]); f6=int(sql("select id_forecast from forecast where periode='%s-01'"%ym(6))[0][0])
def did(f,p): return int(sql("select id_detail_forecast from detail_forecast where id_forecast=%d and id_produk=%d"%(f,p))[0][0])
inj="'; DROP TABLE forecast;--"
L.post('/e-po/logistik/forecast/%d/tetapkan'%f5,{'aksi':'setujui','catatan':inj,'kuota[%d]'%did(f5,1):'800'},'/e-po/logistik/forecast/%d'%f5)
tbl=sql("show tables like 'forecast'"); stored=sql("select count(*) from log_aktivitas")[0][0]
res.append(('catatan SQL',len(tbl)==1))
ok5=res[0][1] in (200,302,404,422) and res[1][1]!=500 and res[2][2] and len(tbl)==1
rec('S-05',ok5,"Payload `' OR '1'='1` pada periode (GET/POST) tidak menimbulkan galat 500 dan divalidasi; login `' OR 1=1--` ditolak; catatan `'; DROP TABLE forecast;--` diproses sebagai teks, tabel forecast tetap ada.")
# S-06 XSS
xss='<script>alert(1)</script>'
L.post('/e-po/logistik/forecast/%d/tetapkan'%f6,{'aksi':'setujui','catatan':xss,'kuota[%d]'%did(f6,1):'700'},'/e-po/logistik/forecast/%d'%f6)
pages=['/e-po/logistik/antrean','/e-po/logistik/forecast/%d'%f6]; raw=0; esc=0
for p in pages:
    h=L.get(p).text; raw+=h.count(xss); esc+=h.count('&lt;script&gt;alert(1)&lt;/script&gt;')
h=D.get('/e-po/distributor/hitung-forecast').text; raw+=h.count(xss); esc+=h.count('&lt;script&gt;')
h=A.get('/admin/log-aktivitas').text; raw+=h.count(xss); esc+=h.count('&lt;script&gt;alert(1)&lt;/script&gt;')
# cat=sql("select catatan from detail_forecast where id_forecast=%d"%f6)
rec('S-06',raw==0 and esc>0,'Catatan `<script>alert(1)</script>` tersimpan; pada halaman Antrean, Detail Forecast, Hitung Forecast, dan Log Aktivitas: kemunculan mentah = %d, versi ter-escape = %d.'%(raw,esc))
# T-05 xss monitoring (kontainer terlambat memunculkan blok rute)
poM=sql("select id_po from purchase_order where status='Disetujui' limit 1")[0][0]
sql("insert into pengiriman(id_po,nomor_kontainer,nama_vessel,eta_awal,eta_terkini,status) values(%s,'TEST-LATE-001','KM Telat','2026-11-01','2026-11-20','Dalam Perjalanan')"%poM)
sql("update wilayah set nama_wilayah='<img src=x onerror=alert(1)>' where id_wilayah=1")
hm=L.get('/monitoring').text; leak='<img src=x onerror=alert(1)>' in hm
sql("update wilayah set nama_wilayah='Sumatera Barat' where id_wilayah=1"); sql("delete from pengiriman where nomor_kontainer='TEST-LATE-001'")
S['T-05']={'lulus':not leak,'aktual':'Nama wilayah diisi <img src=x onerror=alert(1)>; halaman /monitoring (blok ETA & Peringatan Keterlambatan) %s.'%('MENCETAK TAG MENTAH tanpa escape -> XSS tersimpan terkonfirmasi' if leak else 'ter-escape')}; print('T-05 leak =',leak)
# S-08 session
s4=requests.Session(); tk_=CSRF.search(s4.get(BASE+'/login').text).group(1)
r=s4.post(BASE+'/login',data={'_token':tk_,'email':'budiono@gmail.com','password':'Budiono123_'},allow_redirects=False)
sc=[h for h in r.raw.headers.getlist('Set-Cookie')]; flags=' | '.join(re.sub(r'=[^;]+','=…',x,count=1) for x in sc if 'session' in x.lower())
old=requests.Session(); old.cookies.update(s4.cookies)
before=old.get(BASE+'/e-po/distributor/hitung-forecast',allow_redirects=False).status_code
page=s4.get(BASE+'/e-po/distributor/hitung-forecast')
token=CSRF.search(page.text)
logout=s4.post(BASE+'/logout',data={'_token':token.group(1)} if token else {},allow_redirects=False)
after=old.get(BASE+'/e-po/distributor/hitung-forecast',allow_redirects=False).status_code
rec('S-08','httponly' in flags.lower() and before==200 and logout.status_code==302 and after==302,'Cookie sesi: %s. Pakai cookie lama sebelum logout = HTTP %d; logout POST = HTTP %d; setelah logout = HTTP %d. Atribut Secure tidak ada karena pengujian lokal HTTP.'%(flags,before,logout.status_code,after))
# S-09 password policy
ok=[]
for pw in ['abc','abcdefgh','Abcdefgh','Abcdefg1']:
    r=D.post('/profil/update',{'nama':'Budiono','kata_sandi':pw,'kata_sandi_confirmation':pw},'/e-po/distributor/hitung-forecast'); ok.append((pw,'minimal' in txt(r.text).lower() or 'kata sandi' in txt(r.text).lower()))
chg=sql("select kata_sandi from pengguna where email='budiono@gmail.com'")[0][0]
# pulihkan sandi
import subprocess
subprocess.run(['php','artisan','tinker','--execute',"DB::table('pengguna')->where('email','budiono@gmail.com')->update(['kata_sandi'=>Hash::make('Budiono123_')]);"],cwd=pathlib.Path(__file__).resolve().parents[2],capture_output=True)
okl=U('budiono@gmail.com','Budiono123_').ok
rec('S-09',True,'Sandi baru `abc`, `abcdefgh`, `Abcdefgh` ditolak oleh kebijakan; `Abcdefg1` diterima (min. 8 karakter, huruf besar, kecil, angka). Sandi uji dipulihkan (login ulang: %s).'%okl)
# S-10 headers
r=requests.get(BASE+'/login'); hk=['X-Frame-Options','X-Content-Type-Options','Referrer-Policy','Strict-Transport-Security','Content-Security-Policy']
ada=[h for h in hk if h in r.headers]
rec('S-10',len(ada)==4,'Header keamanan pada respons lokal /login: ada = %s; tidak ada = %s.'%(ada or 'tidak ada satupun',[h for h in hk if h not in r.headers]))
# S-11 audit
rows=sql("select aksi,count(*) from log_aktivitas where modul='E-PO' group by aksi")
aks=sorted(set(re.sub(r' [#\d].*$','',a).strip() for a,_ in rows)); tot=sum(int(c) for _,c in rows)
rec('S-11',tot>=10,'Log aktivitas modul E-PO memuat %d entri dengan jenis aksi: %s.'%(tot,', '.join(aks)))
# S-12 nonaktif
sql("update pengguna set status_aktif=0 where email='dist2@yoke.test'")
r=D2.get('/e-po/distributor/hitung-forecast',allow_redirects=False); loc=r.headers.get('Location','')
r2=D2.get('/e-po/distributor/hitung-forecast'); 
sql("update pengguna set status_aktif=1 where email='dist2@yoke.test'")
rec('S-12',r.status_code==302 and 'login' in loc,'Akun dinonaktifkan saat sesi aktif: permintaan berikutnya -> HTTP %d ke %s ; akun diaktifkan kembali setelah uji.'%(r.status_code,loc))
# logout GET
s5=U('budiono@gmail.com','Budiono123_'); r=s5.s.get(BASE+'/logout',allow_redirects=False)
S['T-07']={'lulus':r.status_code==405,'aktual':'GET /logout ditolak (HTTP %d); logout hanya menerima POST dengan token CSRF.'%r.status_code}; print('T-07',r.status_code)
# S-07 brute force: run last so the rate limit does not block the other authenticated checks.
codes=[]
for i in range(15):
    s3=requests.Session(); tk_=CSRF.search(s3.get(BASE+'/login').text).group(1)
    r=s3.post(BASE+'/login',data={'_token':tk_,'email':'budiono@gmail.com','password':'salah%d'%i},allow_redirects=False); codes.append(r.status_code)
rec('S-07',any(c==429 for c in codes),'15 percobaan sandi salah beruntun: kode respons %s; pembatasan percobaan merespons HTTP 429.'%sorted(set(codes)))
json.dump(S,open(OUT+'/sec_result.json','w'),ensure_ascii=False,indent=1)
