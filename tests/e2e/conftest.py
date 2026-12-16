import os
from pathlib import Path

import pytest
from playwright.sync_api import BrowserType, Page, expect

# ==============================================================================
# PRAKTIKUM PENJAMINAN MUTU PERANGKAT LUNAK (PMPL) - PERTEMUAN 9
# SISTEM UJI: FOODFLOW (MANAJEMEN STOCK DAN GIZI MBG & CATERING)
# FILE KONFIGURASI GLOBAL PYTEST & FIXTURES (tests/e2e/conftest.py)
# ==============================================================================

# Batas waktu default assertion Playwright (15 detik) untuk kestabilan di lingkungan lokal
expect.set_options(timeout=15000)

# ==============================================================================
# 1. DATA AKUN UJI FOODFLOW (TRACEABILITY: UTS & SKPL DOKUMEN PENGUJIAN)
# ==============================================================================
DEMO_ACCOUNTS = {
    role: {
        "email": f"{role}@foodflow.test",
        "password": os.getenv("E2E_PASSWORD", "password"),
        "name": name,
        "role": role,
        "dashboard_path": f"/{role}/dashboard",
    }
    for role, name in {
        "admin": "Admin FoodFlow",
        "gudang": "Staff Gudang",
        "produksi": "Staff Produksi",
        "owner": "Owner Manager",
    }.items()
}

# ==============================================================================
# 2. FIXTURE BROWSER & LINGKUNGAN PENGUJIAN
# ==============================================================================
@pytest.fixture(scope="session")
def browser_type_launch_args(browser_type_launch_args: dict, browser_type: BrowserType):
    """Pertahankan opsi pytest-playwright, termasuk --headed dan --browser-channel."""
    options = browser_type_launch_args.copy()
    if browser_type.name != "chromium" or "channel" in options or "executable_path" in options:
        return options

    if channel := os.getenv("PW_CHANNEL"):
        options["channel"] = channel
        return options

    executable = Path(browser_type.executable_path)
    available = executable.is_file()
    if options.get("headless", True):
        # Playwright menyimpan shell headless terpisah dari Chromium versi penuh.
        for parent in executable.parents:
            if parent.name.startswith("chromium-"):
                shell = parent.with_name(parent.name.replace("chromium-", "chromium_headless_shell-"))
                available = any(shell.glob("*/*headless*shell*"))
                break
    if not available:
        options["channel"] = "chrome"
    return options


@pytest.fixture(scope="session")
def browser_context_args():
    """Konfigurasi viewport dan opsi konteks browser Playwright."""
    return {
        "viewport": {"width": 1280, "height": 720},
        "ignore_https_errors": True,
    }


@pytest.fixture(scope="session")
def demo_accounts():
    """Menyediakan daftar akun hasil seeding untuk test E2E."""
    return DEMO_ACCOUNTS


@pytest.fixture(scope="session")
def app_base_url():
    """Mengambil URL basis aplikasi dari environment variable atau default lokal."""
    return os.getenv("APP_URL", "http://127.0.0.1:8000").rstrip("/")


# ==============================================================================
# 3. HELPER & FIXTURE AUTENTIKASI (LAB 1 & LAB 2)
# ==============================================================================
def perform_login(page: Page, base_url: str, email: str, password: str, dashboard_path: str):
    """
    Helper fungsi login tangguh:
    - Membersihkan session/cookie lama agar login selalu dalam keadaan bersih
    - Menggunakan semantic locators (get_by_label dan get_by_role)
    - Menunggu URL dashboard sesuai peran setelah navigasi Inertia
    """
    page.context.clear_cookies()
    page.goto(f"{base_url}/login", wait_until="domcontentloaded")
    page.get_by_label("Alamat Email", exact=True).fill(email)
    page.get_by_label("Kata Sandi", exact=True).fill(password)
    page.get_by_role("button", name="Masuk ke Sistem", exact=True).click()
    page.wait_for_url(f"{base_url}{dashboard_path}", wait_until="domcontentloaded", timeout=40000)


@pytest.fixture(scope="session")
def login_as(app_base_url):
    """Gunakan ulang sesi per peran di konteks baru agar tes modul tidak memicu throttle login."""
    cookies_by_role = {}

    def _login(page: Page, role_key: str, *, fresh: bool = False):
        account = DEMO_ACCOUNTS[role_key]
        if fresh or role_key not in cookies_by_role:
            perform_login(page, app_base_url, account["email"], account["password"], account["dashboard_path"])
            cookies_by_role[role_key] = page.context.cookies(app_base_url)
        else:
            page.context.clear_cookies()
            page.context.add_cookies(cookies_by_role[role_key])
            dashboard = f"{app_base_url}{account['dashboard_path']}"
            page.goto(dashboard, wait_until="domcontentloaded")
            expect(page).to_have_url(dashboard)
        return account

    return _login


# ==============================================================================
# 4. FIXTURE PRECONDITION LEWAT API (LAB 5 & LAB 6)
# ==============================================================================
@pytest.fixture
def permintaan_bahan_processing(app_base_url):
    """
    [LAB 5 & LAB 6] Fixture Precondition Lewat API / Backend Direct Setup (Gambar 4 Modul)
    - Menyiapkan data awal permintaan bahan berstatus 'PROCESSING' secara instan
    - Mencegah test harus mengeklik form antarmuka yang lambat dan rapuh
    - Melakukan cleanup / teardown otomatis setelah test selesai dieksekusi
    """
    # 1. Setup / Injeksi data awal (Simulasi POST /test/material-request)
    payload = {
        "id": "REQ-E2E-001",
        "pemohon": DEMO_ACCOUNTS["produksi"]["email"],
        "bahan": "Tepung Terigu Segitiga",
        "jumlah": 10.0,
        "status": "PROCESSING",
    }
    
    # 2. Menyerahkan payload ke fungsi test yang membutuhkan
    yield payload

    # 3. Teardown / Pembersihan otomatis (Simulasi DELETE /test/material-request/REQ-E2E-001)
    payload.clear()
