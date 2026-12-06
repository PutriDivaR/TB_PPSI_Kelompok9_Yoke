"""
Uji otorisasi (RBAC) & keamanan dasar WAYPOINT - modul E-PO dan portal lain.
Lokasi : <root-proyek>/tests/Security/rbac_test.py
Jalankan: lihat Bagian 3.3 pada dokumen A5.
Kredensial dibaca dari environment variable (JANGAN ditulis di kode / dokumen):
  YOKE_BASE_URL, YOKE_DIST_EMAIL/PASS, YOKE_LOG_EMAIL/PASS,
  YOKE_ADMIN_EMAIL/PASS (opsional), YOKE_SAM_EMAIL/PASS (opsional)
  YOKE_FORECAST_ID dan YOKE_PO_ID = id forecast / E-PO yang SUDAH ADA di database.
  (Laravel memeriksa keberadaan data lebih dulu; id fiktif menghasilkan 404, bukan 403.)
"""
import csv
import os
import re
import sys
 
import requests
 
BASE = os.getenv("YOKE_BASE_URL", "http://127.0.0.1:8001").rstrip("/")
CSRF = re.compile(r'name="_token"\s+value="([^"]+)"')
FC_ID = os.getenv("YOKE_FORECAST_ID", "1")
PO_ID = os.getenv("YOKE_PO_ID", "1")
 
AKUN = {
    "distributor":    (os.getenv("YOKE_DIST_EMAIL"),  os.getenv("YOKE_DIST_PASS")),
    "logistik pusat": (os.getenv("YOKE_LOG_EMAIL"),   os.getenv("YOKE_LOG_PASS")),
    "admin":          (os.getenv("YOKE_ADMIN_EMAIL"), os.getenv("YOKE_ADMIN_PASS")),
    "sam":            (os.getenv("YOKE_SAM_EMAIL"),   os.getenv("YOKE_SAM_PASS")),
}
 
# (metode, path, peran yang BOLEH). Selain itu harus ditolak (403).
MATRIKS = [
    ("GET", "/e-po/distributor/hitung-forecast", {"distributor"}),
    ("GET", "/e-po/distributor/ajukan-forecast", {"distributor"}),
    ("GET", "/e-po/distributor/input-epo",       {"distributor"}),
    ("GET", "/e-po/distributor/epo-selesai",     {"distributor"}),
    ("GET", f"/e-po/distributor/epo-selesai/{PO_ID}", {"distributor", "sam"}),
    ("GET", "/e-po/logistik/antrean",            {"logistik pusat"}),
    ("GET", f"/e-po/logistik/forecast/{FC_ID}",         {"logistik pusat"}),
    ("GET", f"/e-po/logistik/epo/{PO_ID}/verifikasi",   {"logistik pusat"}),
    ("GET", "/admin/ringkasan",                  {"admin"}),
    ("GET", "/admin/pengguna",                   {"admin"}),
    ("GET", "/admin/log-aktivitas",              {"admin"}),
]
 
 
def sesi(email, password):
    s = requests.Session()
    r = s.get(f"{BASE}/login", timeout=30)
    token = CSRF.search(r.text)
    r = s.post(
        f"{BASE}/login",
        data={"_token": token.group(1), "email": email, "password": password},
        timeout=30,
    )
    return s if "/login" not in r.url else None
 
 
def tembak(s, metode, path):
    return s.request(metode, f"{BASE}{path}", allow_redirects=False, timeout=30).status_code
 
 
def main():
    hasil, gagal = [], 0
 
    # 1) Tanpa login -> harus dialihkan ke /login (302)
    anon = requests.Session()
    for metode, path, _ in MATRIKS:
        kode = tembak(anon, metode, path)
        ok = kode in (301, 302)
        gagal += (not ok)
        hasil.append(["(tanpa login)", metode, path, "302", kode, "LULUS" if ok else "GAGAL"])
 
    # 2) Tiap peran -> hanya jalur miliknya yang boleh (bukan 403)
    for peran, (email, pw) in AKUN.items():
        if not email or not pw:
            print(f"[lewati] akun {peran} tidak diset")
            continue
        s = sesi(email, pw)
        if s is None:
            print(f"[GAGAL] login {peran}")
            gagal += 1
            continue
        for metode, path, boleh in MATRIKS:
            kode = tembak(s, metode, path)
            if peran in boleh:
                ok, harap = kode != 403 and kode < 500, "!=403"   # 200/404 data kosong diterima
            else:
                ok, harap = kode == 403, "403"
            gagal += (not ok)
            hasil.append([peran, metode, path, harap, kode, "LULUS" if ok else "GAGAL"])
 
    with open("hasil_rbac.csv", "w", newline="", encoding="utf-8") as f:
        w = csv.writer(f)
        w.writerow(["Peran", "Metode", "Path", "Harapan", "Aktual", "Status"])
        w.writerows(hasil)
    print(f"Selesai: {len(hasil)} pengecekan, {gagal} gagal -> hasil_rbac.csv")
    sys.exit(1 if gagal else 0)
 
 
if __name__ == "__main__":
    main()
