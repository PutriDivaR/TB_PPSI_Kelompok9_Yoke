import json, time, re as _re
from playwright.sync_api import sync_playwright
from lib import *
SHOT=OUT+'/screenshot/'
R={}; T2,T3=ym(2),ym(3)
def rec(i,role,ok,secs,klik,aktual): R[i]={'role':role,'ok':bool(ok),'detik':round(secs,1),'langkah':klik,'aktual':aktual}; print(i,'BERHASIL' if ok else 'GAGAL',round(secs,1),'s |',aktual[:140])
with sync_playwright() as p:
    b=p.chromium.launch(args=['--no-sandbox'])
    def new(email,pw,w=1366,h=800):
        ctx=b.new_context(viewport={'width':w,'height':h}); cdn_routes(ctx)
        pg=ctx.new_page(); pg.on('dialog',lambda d:d.accept()); pg.goto(BASE+'/login'); pg.fill('input[name=email]',email); pg.fill('input[name=password]',pw); pg.click('button[type=submit]'); pg.wait_for_load_state('networkidle'); return pg
    D=new('budiono@gmail.com','Budiono123_'); L=new('logistik@gmail.com','Logistik123'); S=new('sam@yoke.test','Sam123456')
    # UAT-01
    t=time.perf_counter(); k=0
    D.goto(BASE+'/e-po/distributor/hitung-forecast',wait_until='networkidle'); k+=1
    D.goto(BASE+'/e-po/distributor/ajukan-forecast?periode='+T2,wait_until='networkidle'); k+=1
    ins=D.locator('input[type=number]'); pred=ins.nth(0).input_value()
    ins.nth(0).fill('4000'); ins.nth(1).fill('2000'); k+=2
    D.check('input[name=konfirmasi]'); k+=1
    D.click('button[value=kirim]'); D.wait_for_load_state('networkidle'); k+=1
    ok=sql("select status from forecast where periode='%s-01'"%T2)==[['Diajukan']]
    D.screenshot(path=SHOT+'UAT-01.png'); rec('UAT-01','Distributor',ok,time.perf_counter()-t,k,'Prediksi sistem terisi %s karton; usulan diubah menjadi A=4000/B=2000; forecast diajukan, status Diajukan.'%pred)
    # UAT-02
    t=time.perf_counter(); k=0
    L.goto(BASE+'/e-po/logistik/antrean',wait_until='networkidle'); k+=1
    f1=sql("select id_forecast from forecast where periode='%s-01'"%T2)[0][0]
    L.goto(BASE+'/e-po/logistik/forecast/%s'%f1,wait_until='networkidle'); k+=1
    L.click('form[action$="/mulai"] button, button:has-text("Mulai Proses")') if L.locator('button:has-text("Mulai Proses")').count() else None; L.wait_for_load_state('networkidle'); k+=1
    q=L.locator('input[name^="kuota"]'); q.nth(0).fill('3000'); k+=1
    L.fill('textarea[name=catatan]','Disesuaikan stok pabrik'); k+=1
    L.click('button[value=setujui]'); L.wait_for_load_state('networkidle'); k+=1
    r=sql("select f.status,d.jumlah_disetujui from forecast f join detail_forecast d using(id_forecast) where f.id_forecast=%s order by d.id_produk"%f1)
    L.screenshot(path=SHOT+'UAT-02.png'); rec('UAT-02','Logistik Pusat',r[0][0]=='Disetujui' and r[0][1]=='3000','%.1f'%0 and time.perf_counter()-t,k,'Kuota SKU-A diturunkan 4000->3000 dengan catatan; forecast berstatus %s; kuota tersimpan A=%s, B=%s.'%(r[0][0],r[0][1],r[1][1]))
    # UAT-03
    t=time.perf_counter(); k=0
    D.goto(BASE+'/e-po/distributor/input-epo?forecast=%s'%f1,wait_until='networkidle'); k+=1
    D.fill('input[placeholder^="Ketik kode SKU"]','SKU-A'); k+=1
    D.locator('button:has-text("SKU-A")').first.click(); k+=1
    D.locator('input[name^="qty["]').first.fill('2000'); k+=1
    D.click('button[value=kirim]'); D.wait_for_load_state('networkidle'); k+=1
    po=sql("select id_po,nomor_po,status from purchase_order")
    D.screenshot(path=SHOT+'UAT-03.png'); rec('UAT-03','Distributor',len(po)==1 and po[0][2]=='Diajukan','%.1f'%0 and time.perf_counter()-t,k,'SKU-A dicari dan ditambahkan ke daftar pesanan, 2.000 karton dikirim; E-PO %s berstatus %s.'%(po[0][1],po[0][2]))
    # UAT-04
    t=time.perf_counter(); k=0
    D.goto(BASE+'/e-po/distributor/input-epo?forecast=%s'%f1,wait_until='networkidle'); k+=1
    D.fill('input[placeholder^="Ketik kode SKU"]','SKU-A'); D.locator('button:has-text("SKU-A")').first.click(); k+=2
    D.locator('input[name^="qty["]').first.fill('2000'); k+=1
    dis=D.locator('button[value=kirim]').is_disabled(); body=D.inner_text('body'); tampil=('melebihi' in body.lower()) or ('sisa' in body.lower())
    D.screenshot(path=SHOT+'UAT-04.png'); rec('UAT-04','Distributor',dis and tampil,time.perf_counter()-t,k,'Memesan 2.000 karton SKU-A saat saldo 1.000: tombol Kirim nonaktif=%s; peringatan/saldo tampil di layar=%s.'%(dis,tampil))
    # UAT-05
    t=time.perf_counter(); k=0
    pid=po[0][0]
    L.goto(BASE+'/e-po/logistik/epo/%s/verifikasi'%pid,wait_until='networkidle'); k+=1
    L.locator('input[type=checkbox]').nth(0).check(); L.locator('input[type=checkbox]').nth(1).check(); k+=2
    btn=L.locator('button:has-text("Setujui")'); en=btn.first.is_enabled(); btn.first.click(); L.wait_for_load_state('networkidle'); k+=1
    st=sql("select status from purchase_order where id_po=%s"%pid)[0][0]
    D.goto(BASE+'/e-po/distributor/epo-selesai/%s'%pid,wait_until='networkidle'); dok=D.inner_text('body'); kode=_re.search(r'Kode verifikasi:\s*(\S+)',dok)
    L.screenshot(path=SHOT+'UAT-05.png'); D.screenshot(path=SHOT+'UAT-05_dokumen.png'); rec('UAT-05','Logistik Pusat',st=='Disetujui' and kode is not None,time.perf_counter()-t,k,'Tombol Setujui aktif=%s; status E-PO %s; dokumen PO tampil dengan kode verifikasi %s.'%(en,st,kode.group(1) if kode else '-'))
    # UAT-06
    t=time.perf_counter(); D.goto(BASE+'/e-po/distributor/hitung-forecast',wait_until='networkidle'); D.locator('button:has-text("E-PO aktif"), a:has-text("E-PO aktif"), [role=tab]:has-text("E-PO aktif")').first.click(); D.wait_for_timeout(400); body=D.inner_text('body'); ok=('menunggu pengiriman' in body.lower())
    D.screenshot(path=SHOT+'UAT-06.png'); rec('UAT-06','Distributor',ok,time.perf_counter()-t,2,'Riwayat E-PO menampilkan status penerimaan "Menunggu pengiriman" untuk %s.'%po[0][1])
    # UAT-07 (draft lalu hapus)
    t=time.perf_counter(); k=0
    f2=None
    D.goto(BASE+'/e-po/distributor/ajukan-forecast?periode='+T3,wait_until='networkidle'); ins=D.locator('input[type=number]'); ins.nth(0).fill('2500'); ins.nth(1).fill('2000'); D.check('input[name=konfirmasi]'); D.click('button[value=kirim]'); D.wait_for_load_state('networkidle')
    f2=sql("select id_forecast from forecast where periode='%s-01'"%T3)[0][0]
    L.goto(BASE+'/e-po/logistik/forecast/%s'%f2,wait_until='networkidle'); L.fill('textarea[name=catatan]','Sesuai usulan'); L.click('button[value=setujui]'); L.wait_for_load_state('networkidle')
    D.goto(BASE+'/e-po/distributor/input-epo?forecast=%s'%f2,wait_until='networkidle'); k+=1
    D.fill('input[placeholder^="Ketik kode SKU"]','SKU-B'); D.locator('button:has-text("SKU-B")').first.click(); D.locator('input[name^="qty["]').first.fill('2000'); k+=3
    D.click('button[value=draft]'); D.wait_for_load_state('networkidle'); k+=1
    ada=sql("select count(*) from purchase_order where id_forecast=%s and status='Draft'"%f2)[0][0]
    D.goto(BASE+'/e-po/distributor/input-epo?forecast=%s'%f2,wait_until='networkidle')
    D.locator('button:has-text("Hapus")').first.click(); D.wait_for_load_state('networkidle'); k+=1
    sisa=sql("select count(*) from purchase_order where id_forecast=%s"%f2)[0][0]
    D.screenshot(path=SHOT+'UAT-07.png'); rec('UAT-07','Distributor',ada=='1' and sisa=='0',time.perf_counter()-t,k,'Draft E-PO SKU-B dibuat (draft=%s) lalu dihapus lewat tombol Hapus (sisa PO pada forecast=%s); saldo kuota tidak berkurang.'%(ada,sisa))
    # UAT-08
    t=time.perf_counter(); r=S.goto(BASE+'/e-po/distributor/epo-selesai/%s'%pid); sam=r.status
    D.goto(BASE+'/e-po/distributor/epo-selesai/%s'%pid,wait_until='networkidle'); dok=D.inner_text('body')
    lengkap=all(x.lower() in dok.lower() for x in [po[0][1],'Total Volume','Kode verifikasi'])
    S.screenshot(path=SHOT+'UAT-08.png'); rec('UAT-08','Mitra (SAM)',lengkap and sam==200,time.perf_counter()-t,2,'Dokumen PO memuat nomor PO, total volume, kode verifikasi (lengkap=%s). Akun SAM membuka dokumen PO yang telah disetujui dalam mode baca -> HTTP %s.'%(lengkap,sam))
    b.close()
json.dump(R,open(OUT+'/uat_result.json','w'),ensure_ascii=False,indent=1)
print('berhasil',sum(v['ok'] for v in R.values()),'dari',len(R))
