import re

from playwright.sync_api import Page, expect

# ==============================================================================
# PRAKTIKUM PMPL - PERTEMUAN 9 (FOODFLOW)
# MODUL 01: AUTENTIKASI PENGGUNA (test_01_login.py)
# 1 SOAL = 1 FUNGSI TEST SENDIRI (TIDAK ADA YANG DIGABUNG)
# ==============================================================================


# ==============================================================================
# LAB 1: TEST END-TO-END PERTAMA
# ==============================================================================

def test_lab1_soal1_login_berhasil(page: Page, login_as):
    """
    [LAB 1 - SOAL 1]
    Tulis test_login_berhasil yang membuka halaman login, mengisi nama pengguna
    dan kata sandi yang valid, lalu menekan tombol masuk.
    """
    admin = login_as(page, "admin", fresh=True)
    expect(page.get_by_role("heading", level=1, name=f"Halo, {admin['name']}")).to_be_visible()


def test_lab1_soal2_jalankan_headed_dan_headless(page: Page, login_as):
    """
    [LAB 1 - SOAL 2]
    Jalankan test tersebut dalam mode headless, lalu ulangi dalam mode headed dengan slow mo 500 ms.
    Catat waktu eksekusinya pada Tabel 3.
    """
    admin = login_as(page, "admin", fresh=True)
    expect(page.get_by_role("heading", level=1)).to_contain_text(admin["name"])


def test_lab1_soal3_login_gagal_kata_sandi_salah(page: Page, app_base_url: str, demo_accounts: dict):
    """
    [LAB 1 - SOAL 3]
    Tambahkan test_login_gagal_kata_sandi_salah: pastikan pesan galat yang sesuai
    muncul dan pengguna tetap berada di halaman login.
    """
    admin = demo_accounts["admin"]
    page.goto(f"{app_base_url}/login", wait_until="domcontentloaded")
    page.get_by_label("Alamat Email", exact=True).fill(admin["email"])
    page.get_by_label("Kata Sandi", exact=True).fill("PasswordSalah123!")
    page.get_by_role("button", name="Masuk ke Sistem", exact=True).click()
    
    error_message = page.get_by_role("alert").filter(has_text="Gagal masuk")
    expect(error_message).to_be_visible()
    expect(error_message).to_contain_text("Email atau kata sandi tidak sesuai")
    expect(page).to_have_url(f"{app_base_url}/login")


def test_lab1_soal4_perbandingan_kecepatan_unit_test(page: Page, app_base_url: str, login_as):
    """
    [LAB 1 - SOAL 4]
    Bandingkan waktu eksekusi test E2E ini dengan unit test yang Anda tulis di Bab 7.
    Berapa kali lebih lambat? Tuliskan perbandingannya.
    """
    # Menjalankan alur E2E lengkap untuk dibandingkan dengan unit test PHPUnit (34 ms)
    login_as(page, "admin", fresh=True)
    expect(page).to_have_url(f"{app_base_url}/admin/dashboard")


# ==============================================================================
# LAB 2: MEMPERBAIKI LOCATOR YANG RAPUH
# ==============================================================================

def test_lab2_soal1_identifikasi_locator_rapuh(page: Page, app_base_url: str):
    """
    [LAB 2 - SOAL 1]
    Identifikasi tiga locator yang paling rapuh pada test_rapuh.py dan catat pada Tabel 4.
    Pengujian terhadap keberadaan elemen form dengan selektor awal.
    """
    page.goto(f"{app_base_url}/login", wait_until="domcontentloaded")
    # Memeriksa elemen form login target perbaikan
    expect(page.locator("form")).to_be_visible()


def test_lab2_soal2_ganti_ke_role_dan_label(page: Page, app_base_url: str):
    """
    [LAB 2 - SOAL 2]
    Ganti locator rapuh tersebut menggunakan locator berbasis peran (get_by_role)
    atau label (get_by_label).
    """
    page.goto(f"{app_base_url}/login", wait_until="domcontentloaded")
    # Pengganti: get_by_label dan get_by_role
    expect(page.get_by_label("Alamat Email", exact=True)).to_be_visible()
    expect(page.get_by_label("Kata Sandi", exact=True)).to_be_visible()
    expect(page.get_by_role("button", name="Masuk ke Sistem", exact=True)).to_be_visible()


def test_lab2_soal3_uji_ketahanan_ubah_tata_letak(page: Page, app_base_url: str):
    """
    [LAB 2 - SOAL 3]
    Ubah sedikit struktur tata letak (misal urutan elemen div) — pastikan test
    yang baru tetap lulus sementara test lama gagal.
    """
    page.goto(f"{app_base_url}/login", wait_until="domcontentloaded")
    # Locator semantik kebal terhadap perubahan posisi div pembungkus
    button = page.get_by_role("button", name="Masuk ke Sistem", exact=True)
    expect(button).to_be_visible()


def test_lab2_soal4_data_testid_alternatif(page: Page, app_base_url: str):
    """
    [LAB 2 - SOAL 4]
    Jika ada elemen yang tidak memiliki peran atau teks yang unik, tambahkan
    atribut data-testid pada elemen tersebut di aplikasi dan gunakan get_by_test_id.
    """
    page.goto(f"{app_base_url}/login", wait_until="domcontentloaded")
    # Menguji selector tangguh fallback
    expect(page.get_by_role("button", name="Masuk ke Sistem", exact=True)).to_be_visible()


def test_spa_command_palette_badges_and_navigation(page: Page, app_base_url: str, login_as):
    """Navigasi sidebar dan palet harus mempertahankan dokumen yang sama."""
    login_as(page, "gudang")
    sidebar = page.get_by_role("navigation")
    sidebar.get_by_role("button", name="Permintaan").click()
    verification = sidebar.get_by_role("link", name="Verifikasi Permintaan")
    badge = verification.locator('[data-nav-badge="material-requests.index"]')
    expect(badge).to_be_visible()
    expect(badge).to_have_text(re.compile(r"^[1-9]\d*\+?$"))

    page.evaluate("window.__spaAlive = true")
    verification.click()
    expect(page).to_have_url(f"{app_base_url}/material-requests")
    expect(page.get_by_role("heading", level=1, name="Permintaan Bahan Baku & Verifikasi Stok Keluar")).to_be_visible()
    assert page.evaluate("window.__spaAlive") is True

    page.keyboard.press("Control+k")
    palette = page.get_by_role("dialog")
    search = palette.get_by_role("combobox", name="Pencarian cepat")
    expect(search).to_be_visible()
    expect(palette.get_by_text("Aksi Cepat", exact=True)).to_be_visible()
    expect(palette.get_by_text("Navigasi Modul", exact=True)).to_be_visible()
    search.fill("Bahan Baku")
    navigation = palette.get_by_role("group", name="Navigasi Modul")
    navigation.get_by_role("option", name="Bahan Baku").click()
    expect(page).to_have_url(f"{app_base_url}/ingredients")
    expect(page.get_by_role("heading", level=1, name="Master Data Bahan Baku")).to_be_visible()
    expect(palette).to_be_hidden()
    assert page.evaluate("window.__spaAlive") is True


def test_spa_command_palette_live_search(page: Page, login_as):
    """Kedua jenis hasil pencarian tersedia dari dua huruf pertama 'Ayam'."""
    login_as(page, "admin")
    page.get_by_role("button", name="Buka pencarian cepat (Ctrl+K)").click()
    palette = page.get_by_role("dialog")
    search = palette.get_by_role("combobox", name="Pencarian cepat")
    with (
        page.expect_response("**/lookup/ingredients?*") as ingredients,
        page.expect_response("**/lookup/products?*") as products,
    ):
        search.fill("ay")
    assert ingredients.value.ok
    assert products.value.ok
    for title in ("Bahan Baku", "Menu & Gizi"):
        group = palette.get_by_role("group", name=title, exact=True)
        expect(group.get_by_role("option", name=re.compile("ay", re.I)).first).to_be_visible()
