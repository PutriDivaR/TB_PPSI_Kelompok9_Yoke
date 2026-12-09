import json, os
from playwright.sync_api import sync_playwright
from lib import *
SHOT=OUT+'/screenshot'
poM=sql("select id_po from purchase_order where status='Disetujui' order by id_po desc limit 1")[0][0]
F1=sql("select min(id_forecast) from forecast")[0][0]; poV=sql("select id_po from purchase_order where status='Diajukan' limit 1")[0][0]
T2=ym(2)
P=[('Login','anon','/login'),('Hitung Forecast','d','/e-po/distributor/hitung-forecast'),('Ajukan Forecast','d','/e-po/distributor/ajukan-forecast?periode='+T2),
 ('Input E-PO','d','/e-po/distributor/input-epo?forecast=%s'%sql("select id_forecast from forecast where periode='%s-01'"%ym(3))[0][0]),('Dokumen PO','d','/e-po/distributor/epo-selesai/%s'%poM),
 ('Antrean E-PO','l','/e-po/logistik/antrean'),('Penetapan Kuota','l','/e-po/logistik/forecast/%s'%F1),('Verifikasi E-PO','l','/e-po/logistik/epo/%s/verifikasi'%poV),
 ('Monitoring','l','/monitoring'),('Verifikasi Klaim SAM','s','/klaim/sam/antrean'),('Pelaporan','d','/pelaporan'),('Portal Admin','a','/admin/ringkasan')]
CR={'anon':None,'d':('budiono@gmail.com','Budiono123_'),'l':('logistik@gmail.com','Logistik123'),'s':('sam@yoke.test','Sam123456'),'a':('admin@yoke.test','Admin12345')}
VP={'360':(360,800),'768':(768,1024),'1366':(1366,768)}
 
res={}
JS="""()=>{const vw=document.documentElement.clientWidth;let n=0;const bad=[];
 document.querySelectorAll('body *').forEach(e=>{const r=e.getBoundingClientRect();if(r.width>0&&r.right>vw+1){let p=e.parentElement,scroll=false;while(p){const s=getComputedStyle(p);if(['auto','scroll','hidden'].includes(s.overflowX)&&p!==document.body&&p!==document.documentElement){scroll=true;break}p=p.parentElement}
 if(!scroll){n++;if(bad.length<3)bad.push(e.tagName+'.'+(e.className||'').toString().slice(0,40))}}});
 return {sw:document.documentElement.scrollWidth,vw:vw,over:n,bad:bad,text:document.body.innerText.length}}"""
with sync_playwright() as p:
    b=p.chromium.launch(args=['--no-sandbox'])
    for vk,(w,h) in VP.items():
        ctxs={}
        for role,c in CR.items():
            ctx=b.new_context(viewport={'width':w,'height':h},device_scale_factor=1,is_mobile=(w<500),has_touch=(w<800)); pg=ctx.new_page(); cdn_routes(ctx)
            if c:
                pg.goto(BASE+'/login'); pg.fill('input[name=email]',c[0]); pg.fill('input[name=password]',c[1]); pg.click('button[type=submit]'); pg.wait_for_load_state('networkidle')
            ctxs[role]=(ctx,pg)
        for name,role,url in P:
            ctx,pg=ctxs[role]
            try:
                r=pg.goto(BASE+url,wait_until='networkidle'); st=r.status if r else 0
                m=pg.evaluate(JS); fn='%s_%s.png'%(name.replace(' ','_'),vk)
                pg.screenshot(path=SHOT+'/'+fn,full_page=False)
                res[(name,vk)]={'status':st,'scrollW':m['sw'],'viewW':m['vw'],'overflowEls':m['over'],'sample':m['bad'],'pageOverflow':m['sw']>m['vw']+1,'file':fn}
            except Exception as e: res[(name,vk)]={'status':0,'err':str(e)[:80]}
            print(name,vk,res[(name,vk)].get('status'),res[(name,vk)].get('scrollW'),res[(name,vk)].get('viewW'),res[(name,vk)].get('overflowEls'))
        for c,_ in ctxs.values(): c.close()
    b.close()
json.dump({'%s|%s'%k:v for k,v in res.items()},open(OUT+'/ui_result.json','w'),ensure_ascii=False,indent=1)
