"""
Pustaka bersama skrip pengujian WAYPOINT.
Lokasi: <root-proyek>/tests/Pengujian/lib.py
Konfigurasi lewat environment variable (semua opsional):
  YOKE_BASE_URL  (default http://127.0.0.1:8001)
  YOKE_DB_NAME   (default yoke_ppsi_uji; harus sama dengan DB_DATABASE di .env)
  YOKE_OUT       folder keluaran (default ./hasil)
  YOKE_NM        (opsional) folder node_modules berisi alpinejs & @fortawesome/fontawesome-free,
                 dipakai HANYA bila peramban uji tidak punya akses internet ke CDN.
"""
import os, re, html, subprocess, datetime, pathlib, requests
BASE = os.getenv('YOKE_BASE_URL', 'http://127.0.0.1:8001').rstrip('/')
OUT = os.getenv('YOKE_OUT', 'hasil'); pathlib.Path(OUT, 'screenshot').mkdir(parents=True, exist_ok=True)
CSRF = re.compile(r'name="_token"\s+value="([^"]+)"')
DB_NAME = os.getenv('YOKE_DB_NAME', 'yoke_ppsi_uji')
PROJECT_ROOT = pathlib.Path(__file__).resolve().parents[2]
DB_QUERY_HELPER = pathlib.Path(__file__).with_name('db_query.php')

if DB_NAME != 'yoke_ppsi_uji':
    raise RuntimeError('Pengujian dibatalkan: YOKE_DB_NAME harus yoke_ppsi_uji.')


def sql(q):
    r = subprocess.run(
        ['php', str(DB_QUERY_HELPER)],
        input=q,
        capture_output=True,
        text=True,
        cwd=PROJECT_ROOT,
    )
    if r.returncode != 0:
        raise RuntimeError('Query database uji gagal: ' + r.stderr.strip())
    return [l.split('\t') for l in r.stdout.strip().split('\n') if l]

def txt(h):
    h = re.sub(r'<(script|style)[^>]*>.*?</\1>', '', h, flags=re.S)
    return re.sub(r'\s+', ' ', html.unescape(re.sub(r'<[^>]+>', ' ', h)))
 
class U:
    """Satu pengguna = satu sesi HTTP yang sudah login."""
    def __init__(s, email, pw):
        s.s = requests.Session(); s.email = email
        t = CSRF.search(s.s.get(BASE + '/login').text).group(1)
        r = s.s.post(BASE + '/login', data={'_token': t, 'email': email, 'password': pw})
        s.ok = '/login' not in r.url
    def get(s, p, **k): return s.s.get(BASE + p, **k)
    def tok(s, p):
        m = CSRF.search(s.get(p).text); return m.group(1) if m else None
    def post(s, p, data, tokpage, method=None, **k):
        d = dict(data); d['_token'] = s.tok(tokpage)
        if method: d['_method'] = method
        return s.s.post(BASE + p, data=d, **k)
 
def months(n):
    t = datetime.date.today().replace(day=1); m = t.month - 1 + n
    return datetime.date(t.year + m // 12, m % 12 + 1, 1)
def ym(n): return months(n).strftime('%Y-%m')
 
def cdn_routes(ctx):
    """Pasang intercept CDN bila YOKE_NM diset (lingkungan tanpa internet). Jika tidak, CDN asli dipakai."""
    nm = os.getenv('YOKE_NM')
    if not nm: return
    NM = pathlib.Path(nm)
    def h(route):
        u = route.request.url
        if 'alpinejs' in u: return route.fulfill(path=str(NM / 'alpinejs/dist/cdn.min.js'), content_type='application/javascript')
        if u.endswith('all.min.css'): return route.fulfill(path=str(NM / '@fortawesome/fontawesome-free/css/all.min.css'), content_type='text/css')
        m = re.search(r'/webfonts/([^?]+)', u)
        f = NM / '@fortawesome/fontawesome-free/webfonts' / m.group(1) if m else None
        if f is not None and f.exists(): return route.fulfill(path=str(f))
        return route.abort()
    ctx.route(re.compile(r'https://(cdn\.jsdelivr\.net|cdnjs\.cloudflare\.com)/.*'), h)
    ctx.route(re.compile(r'https://(fonts\.[a-z.]+)/.*'), lambda r: r.abort())
