"""
Stress/Load test WAYPOINT (modul E-PO + halaman umum).
Lokasi : <root-proyek>/tests/Load/locustfile.py
Jalankan: lihat Bagian 4 (Stress Test) pada dokumen A5.
"""
import os
import re
from datetime import date
 
from locust import HttpUser, between, task
 
CSRF = re.compile(r'name="_token"\s+value="([^"]+)"')
 
DIST_EMAIL = os.getenv("YOKE_DIST_EMAIL", "budiono@gmail.com")
DIST_PASS = os.getenv("YOKE_DIST_PASS", "")
LOG_EMAIL = os.getenv("YOKE_LOG_EMAIL", "logistik@gmail.com")
LOG_PASS = os.getenv("YOKE_LOG_PASS", "")
WRITE = os.getenv("YOKE_WRITE", "0") == "1"          # 1 = ikut uji tulis (draft forecast)
PRODUCT_ID = os.getenv("YOKE_PRODUCT_ID", "1")        # id_produk valid untuk uji tulis
 
 
def periode_min():
    """Bulan target minimum forecast = bulan ini + 2 (aturan EpoService)."""
    m = date.today().month - 1 + 2
    return f"{date.today().year + m // 12}-{m % 12 + 1:02d}"
 
 
def masuk(client, email, password):
    r = client.get("/login", name="GET /login")
    token = CSRF.search(r.text)
    if not token:
        return False
    with client.post(
        "/login",
        data={"_token": token.group(1), "email": email, "password": password},
        name="POST /login",
        catch_response=True,
    ) as resp:
        if "/login" in resp.url:            # masih di halaman login = gagal
            resp.failure("Login gagal")
            return False
        resp.success()
        return True
 
 
class Distributor(HttpUser):
    weight = 7
    wait_time = between(1, 3)               # waktu berpikir pengguna (detik)
 
    def on_start(self):
        self.ok = masuk(self.client, DIST_EMAIL, DIST_PASS)
 
    @task(5)
    def hitung_forecast(self):
        if self.ok:
            self.client.get("/e-po/distributor/hitung-forecast", name="GET hitung-forecast")
 
    @task(3)
    def ajukan_forecast(self):
        if self.ok:
            self.client.get(
                f"/e-po/distributor/ajukan-forecast?periode={periode_min()}",
                name="GET ajukan-forecast",
            )
 
    @task(3)
    def input_epo(self):
        if self.ok:
            self.client.get("/e-po/distributor/input-epo", name="GET input-epo")
 
    @task(1)
    def dokumen_po(self):
        if self.ok:
            self.client.get("/e-po/distributor/epo-selesai", name="GET epo-selesai")
 
    @task(1)
    def simpan_draft_forecast(self):
        if not (self.ok and WRITE):
            return
        halaman = self.client.get(
            f"/e-po/distributor/ajukan-forecast?periode={periode_min()}",
            name="GET ajukan-forecast (form)",
        )
        t = CSRF.search(halaman.text)
        if t:
            self.client.post(
                "/e-po/distributor/ajukan-forecast",
                data={
                    "_token": t.group(1),
                    "periode": periode_min(),
                    "aksi": "draft",
                    f"usulan[{PRODUCT_ID}]": "100",
                },
                name="POST ajukan-forecast (draft)",
            )
 
 
class Logistik(HttpUser):
    weight = 3
    wait_time = between(1, 3)
 
    def on_start(self):
        self.ok = masuk(self.client, LOG_EMAIL, LOG_PASS)
 
    @task(5)
    def antrean(self):
        if self.ok:
            self.client.get("/e-po/logistik/antrean", name="GET antrean")
