import json, time, statistics as st
from playwright.sync_api import sync_playwright
from lib import *
out={}
def p95(v): v=sorted(v); return v[max(0,int(round(0.95*len(v)))-1)]
def measure(u,paths,n=30):
    rows=[]
    for p in paths:
        w=[]
        for _ in range(n):
            t=time.perf_counter(); r=(requests if p=='/login' else u.s).get(BASE+p); w.append((time.perf_counter()-t)*1000); assert r.status_code==200,(p,r.status_code)
        rows.append([p,n,round(st.mean(w)),round(st.median(w)),round(p95(w)),round(max(w)),round(len(r.content)/1024,1)])
    return rows
D=U('budiono@gmail.com','Budiono123_'); L=U('logistik@gmail.com','Logistik123')
F1=sql("select min(id_forecast) from forecast")[0][0]; F2=int(sql("select id_forecast from forecast where periode='%s-01'"%ym(3))[0][0])
out['dist']=measure(D,['/login','/e-po/distributor/hitung-forecast','/e-po/distributor/ajukan-forecast?periode='+ym(2),'/e-po/distributor/input-epo?forecast=%d'%F2,'/e-po/distributor/epo-selesai'])
out['log']=measure(L,['/e-po/logistik/antrean','/e-po/logistik/forecast/%s'%F1,'/monitoring'])
# P-03 validasi kuota
tok=D.tok('/e-po/distributor/input-epo?forecast=%d'%F2); w=[]
for _ in range(30):
    t=time.perf_counter(); r=D.s.post(BASE+'/e-po/distributor/input-epo',data={'_token':tok,'id_forecast':F2,'aksi':'kirim','qty[1]':'2001'}); w.append((time.perf_counter()-t)*1000)
ok='melebihi saldo kuota' in txt(r.text)
out['p03']=[round(st.mean(w)),round(st.median(w)),round(p95(w)),round(max(w)),ok]
print(json.dumps(out)[:600])
# Web vitals di browser
INIT="""window.__v={lcp:0,cls:0,tbt:0,fcp:0};
new PerformanceObserver(l=>{for(const e of l.getEntries())window.__v.lcp=e.startTime}).observe({type:'largest-contentful-paint',buffered:true});
new PerformanceObserver(l=>{for(const e of l.getEntries())if(!e.hadRecentInput)window.__v.cls+=e.value}).observe({type:'layout-shift',buffered:true});
new PerformanceObserver(l=>{for(const e of l.getEntries())if(e.duration>50)window.__v.tbt+=e.duration-50}).observe({type:'longtask',buffered:true});
new PerformanceObserver(l=>{for(const e of l.getEntries())if(e.name==='first-contentful-paint')window.__v.fcp=e.startTime}).observe({type:'paint',buffered:true});"""
PG=[('Login','anon','/login'),('Hitung Forecast','d','/e-po/distributor/hitung-forecast'),('Input E-PO','d','/e-po/distributor/input-epo?forecast=%d'%F2),('Antrean E-PO','l','/e-po/logistik/antrean')]
CR={'anon':None,'d':('budiono@gmail.com','Budiono123_'),'l':('logistik@gmail.com','Logistik123')}
vit=[]
with sync_playwright() as p:
    b=p.chromium.launch(args=['--no-sandbox'])
    for mode,(w,h,cpu,down,lat) in {'mobile':(360,800,4,1.6e6/8,150),'desktop':(1366,768,1,10e6/8,40)}.items():
        for name,role,url in PG:
            runs=[]
            for _ in range(3):
                ctx=b.new_context(viewport={'width':w,'height':h},is_mobile=(mode=='mobile')); cdn_routes(ctx)
                pg=ctx.new_page()
                c=CR[role]
                if c:
                    pg.goto(BASE+'/login'); pg.fill('input[name=email]',c[0]); pg.fill('input[name=password]',c[1]); pg.click('button[type=submit]'); pg.wait_for_load_state('networkidle')
                cdp=ctx.new_cdp_session(pg); cdp.send('Emulation.setCPUThrottlingRate',{'rate':cpu}); cdp.send('Network.enable'); cdp.send('Network.emulateNetworkConditions',{'offline':False,'latency':lat,'downloadThroughput':down,'uploadThroughput':down/2})
                pg.add_init_script(INIT); t=time.perf_counter(); pg.goto(BASE+url,wait_until='load'); pg.wait_for_timeout(1500)
                v=pg.evaluate('window.__v'); nav=pg.evaluate("(()=>{const n=performance.getEntriesByType('navigation')[0];return [n.responseStart,n.loadEventEnd,n.transferSize||0]})()")
                runs.append({'fcp':v['fcp'],'lcp':v['lcp'] or v['fcp'],'cls':v['cls'],'tbt':v['tbt'],'ttfb':nav[0],'load':nav[1]}); ctx.close()
            md={k:round(st.median([r[k] for r in runs]),3) for k in runs[0]}
            vit.append([name,mode,md]); print(name,mode,md)
    b.close()
out['vitals']=vit
json.dump(out,open(OUT+'/perf_result.json','w'),indent=1)
