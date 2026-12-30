import re
from urllib.parse import parse_qs, urlsplit

import pytest
from playwright.sync_api import Page, expect


def _assert_no_price_leakage_text(text: str) -> None:
    forbidden = ("Harga Jual", "Est. Margin", "Estimasi HPP", "Laba Kotor", "Rp")
    for token in forbidden:
        assert token not in text, f"Kebocoran teks finansial '{token}' pada tampilan Gudang."
    assert not re.search(r"(?<!Acuan )Harga Kontrak", text), "Kebocoran nilai Harga Kontrak pada tampilan Gudang."


def test_super_admin_sidebar_consolidated_with_divider_and_stock_mode(page: Page, login_as):
    login_as("admin")
    page.set_viewport_size({"width": 1440, "height": 900})

    menu = page.get_by_role("navigation", name="Menu modul")
    for absent in ("Pembelian Bahan Baku", "Vendor", "Gudang & Pengadaan"):
        expect(menu.get_by_text(absent, exact=True)).to_have_count(0)

    for required in (
        "Beranda & Margin",
        "Pesanan RS",
        "Belanja & Packing",
        "Riwayat Transaksi",
        "Harga Jual",
        "Katalog Bahan (SKU)",
        "Persediaan",
        "Manajemen Akun",
        "Cetak Laporan",
    ):
        expect(menu.get_by_role("link", name=required)).to_have_count(1)

    # Divider pemisah di atas Harga Jual dalam grup Operasional
    assert menu.locator("hr").count() >= 1

    # Switch Pesanan RS vs Untuk Persediaan di Belanja & Packing
    menu.get_by_role("link", name="Belanja & Packing").click()
    page.wait_for_url(re.compile(r"/shopping-list(?:\?|$)"))
    switch = page.get_by_role("group", name="Jenis belanja")
    expect(switch.get_by_role("button", name="Pesanan RS")).to_have_attribute("aria-pressed", "true")
    switch.get_by_role("button", name="Untuk Persediaan").click()
    page.wait_for_url(re.compile(r"/shopping-list\?.*mode=stock"))
    expect(switch.get_by_role("button", name="Untuk Persediaan")).to_have_attribute("aria-pressed", "true")
    expect(page.get_by_role("heading", name="Pembelian Stok (Untuk Persediaan)", exact=True)).to_be_visible()
    vendor_details = page.locator("details", has=page.locator("summary", has_text="Vendor (opsional)"))
    expect(vendor_details).not_to_have_attribute("open", "")


def test_tinjau_po_v4_columns_process_label_and_save_draft_redirect(page: Page, login_as):
    login_as("operasional")
    page.set_viewport_size({"width": 1440, "height": 900})

    page.goto("/order-intakes?search=TEST-R4-02-PO-049&status=needs_review")
    expect(page.locator("td:visible, p:visible", has_text="TEST-R4-02-PO-049").first).to_be_visible()

    # Cek tombol Proses di modal Tambah Pesanan (tanpa branding Gemini)
    page.get_by_role("button", name="Tambah Pesanan").click()
    modal = page.get_by_role("dialog")
    expect(modal.get_by_role("button", name="Proses", exact=True)).to_be_visible()
    modal_text = modal.inner_text()
    for banned in ("Pindai dengan Gemini", "Baca dengan Gemini", "Gemini Flash AI"):
        assert banned not in modal_text, f"Label lama masih muncul di modal: {banned}"
    page.keyboard.press("Escape")
    expect(modal).to_be_hidden()

    page.locator("a:visible", has_text="Tinjau Pesanan").first.click()
    page.wait_for_url(re.compile(r"/order-intakes/\d+/review\?"))

    # Zero Gemini branding & no manual clarification toggle
    body_text = page.locator("main").inner_text()
    for banned in ("Pindai dengan Gemini", "Baca dengan Gemini", "Gemini Flash AI", "Tandai Klarifikasi"):
        assert banned not in body_text, f"Label lama masih muncul: {banned}"

    # Kolom Nama di PO RS min-width >= 200px & resizable, Harga Kontrak setelah Jumlah & Satuan
    name_th = page.get_by_role("columnheader", name="Nama di PO RS")
    expect(name_th).to_be_visible()
    box = name_th.bounding_box()
    assert box is not None and box["width"] >= 200, f"Lebar Nama di PO RS terlalu sempit: {box}"
    assert name_th.evaluate("el => getComputedStyle(el).resize") == "horizontal"

    headers = page.locator("table thead th").all_inner_texts()
    idx_qty = next(i for i, t in enumerate(headers) if "Jumlah" in t)
    idx_unit = next(i for i, t in enumerate(headers) if "Satuan" in t)
    idx_price = next(i for i, t in enumerate(headers) if "Harga Kontrak" in t)
    assert idx_price > idx_qty and idx_price > idx_unit, f"Urutan kolom tidak sesuai: {headers}"

    # Super Admin only button hidden for Admin Operasional
    expect(page.get_by_role("button", name="Setujui & Langsung Belanja")).to_have_count(0)
    expect(page.get_by_role("button", name=re.compile(r"^Setujui & Kirim ke Gudang"))).to_be_visible()

    # Simpan Draf Tinjauan kembali ke Antrean PO dengan filter tetap utuh
    page.get_by_role("button", name="Simpan Draf Tinjauan", exact=True).click()
    page.wait_for_url(re.compile(r"/order-intakes\?"))
    qs = parse_qs(urlsplit(page.url).query)
    assert qs.get("search") == ["TEST-R4-02-PO-049"]
    assert qs.get("status") == ["needs_review"]
    expect(page.get_by_text(re.compile(r"Draf tinjauan(?: PO)? tersimpan \(v\d+\)")).first).to_be_visible()


def test_handoff_operasional_to_gudang_option_b_surplus_and_back(page: Page, login_as):
    # 1. Admin Operasional menyetujui PO-050 -> kirim ke Gudang
    login_as("operasional")
    page.set_viewport_size({"width": 1440, "height": 900})
    page.goto("/order-intakes?search=TEST-R4-02-PO-050&status=needs_review")
    page.locator("a:visible", has_text="Tinjau Pesanan").first.click()
    page.wait_for_url(re.compile(r"/order-intakes/\d+/review\?"))

    # Pastikan tidak ada tombol Gemini atau Susut
    page.get_by_role("button", name=re.compile(r"^Setujui & Kirim ke Gudang")).click()
    page.wait_for_url(re.compile(r"/order-intakes(?:\?|$)"))
    expect(page.get_by_text(re.compile(r"TEST-R4-02-PO-050|dikirim ke Gudang|Gudang", re.I)).first).to_be_visible()

    # Admin Operasional tetap tidak bisa membuka /shopping-list
    assert page.request.get("/shopping-list").status == 403

    # 2. Gudang membuka notifikasi -> langsung masuk ke input belanja/packing PO tersebut
    ctx_gudang = page.context.browser.new_context(base_url=page.url.split("/", 3)[0] + "//" + urlsplit(page.url).netloc)
    try:
        gp = ctx_gudang.new_page()
        gp.set_viewport_size({"width": 1440, "height": 900})
        gp.goto("/login")
        gp.get_by_label("Email atau ID Pengguna", exact=True).fill("gudang@ptmas.test")
        gp.get_by_label("Kata Sandi", exact=True).fill("password123")
        gp.get_by_role("button", name="Masuk ke Sistem", exact=True).click()
        expect(gp).to_have_url(re.compile(r"/gudang/dashboard$"), timeout=45000)

        bell = gp.get_by_role("button", name=re.compile(r"^Notifikasi"))
        bell.click()
        notif_item = gp.get_by_role("button", name=re.compile(r"PO Baru dari Admin.*siap dibelanjakan dan dipacking")).first
        expect(notif_item).to_be_visible()
        notif_item.click()
        gp.wait_for_url(re.compile(r"/shopping-list\?.*order_id="))

        # Satu tabel terpadu tanpa tabel bawah duplikat atau label teknis AI
        expect(gp.get_by_text("Sedang Dibuka")).to_have_count(0)
        expect(gp.get_by_role("button", name="Tambah Nota", exact=True)).to_be_visible()
        main_text = gp.locator("main").inner_text()
        for banned in ("Tambah Nota AI", "pembaca nota AI", "nota AI"):
            assert banned not in main_text, f"Label teknis AI masih muncul: {banned}"

        table = gp.get_by_role("region", name="Tabel realisasi belanja dan packing")
        expect(table).to_be_visible()
        headers = table.locator("thead th").all_inner_texts()
        assert "Bahan" in headers[0] and "Kebutuhan" in headers[1] and "Gunakan Stok" in headers[2] and "Dibeli" in headers[3], f"Urutan kolom tidak sesuai: {headers}"
        expect(table.get_by_role("columnheader", name="Kontrak")).to_have_count(0)
        expect(table.get_by_role("columnheader", name="Tagihan")).to_have_count(0)

        master_cb = gp.get_by_label("Gunakan stok tersedia untuk semua bahan")
        expect(master_cb).to_be_attached()

        bought = table.locator('input[aria-label^="Dibeli "]').first
        delivered = table.locator('input[aria-label^="Dikirim "]').first
        price = table.locator('input[aria-label^="Harga pasar "]').first
        expect(delivered).to_have_value("")
        expect(price).to_have_value("")

        # Jika ada stok, toggle Gunakan Stok tidak menimpa nilai manual Dibeli
        row_stock_cb = table.locator('input[type="checkbox"][aria-label^="Gunakan stok "]').first
        bought.fill("21")
        if row_stock_cb.count() > 0:
            row_stock_cb.uncheck()
            expect(bought).to_have_value("21")

        # Tidak ada jargon Susut
        expect(table.get_by_text(re.compile(r"susut", re.I))).to_have_count(0)

        # Desimal Indonesia + Option B: beli 21, kirim 20,1 -> sisa 0,9 + checkbox checked default
        price.fill("35000")
        delivered.fill("20,1")
        expect(table.get_by_text(re.compile(r"Sisa 0,9 "))).to_be_visible()
        keep_checkbox = table.get_by_label("Simpan sisa ke inventori")
        expect(keep_checkbox).to_be_checked()

        # Tidak ada sisa -> kotak tersembunyi
        delivered.fill("21")
        expect(table.get_by_text(re.compile(r"Sisa \d"))).to_have_count(0)

        # Kembali ada sisa -> checkbox muncul lagi dan tetap tersimpan saat draf disimpan
        delivered.fill("20,1")
        keep_checkbox.uncheck()
        expect(keep_checkbox).not_to_be_checked()
        with gp.expect_response(lambda r: "/complete-packing" in r.url and r.request.method == "POST"):
            gp.get_by_role("button", name="Simpan Draf", exact=True).click()
        gp.wait_for_load_state("networkidle")
        gp.reload()
        table = gp.get_by_role("region", name="Tabel realisasi belanja dan packing")
        expect(table.get_by_label("Simpan sisa ke inventori")).not_to_be_checked()

        # Satu klik Selesaikan Packing tanpa dialog konfirmasi tambahan -> selesai & bebas harga jual
        gp.get_by_role("button", name="Selesaikan Packing", exact=True).click()
        gp.wait_for_url(re.compile(r"/supply-orders/\d+"))
        expect(gp.get_by_role("dialog")).to_have_count(0)
        _assert_no_price_leakage_text(gp.locator("main").inner_text())
    finally:
        ctx_gudang.close()

    # 3. Admin Operasional menerima notifikasi packing selesai dan bisa membuka nota final
    page.reload()
    page.get_by_role("button", name=re.compile(r"^Notifikasi")).click()
    done_item = page.get_by_role("button", name=re.compile(r"Packing Selesai")).first
    expect(done_item).to_be_visible()
    done_item.click()
    page.wait_for_url(re.compile(r"/supply-orders/\d+"))
    expect(page.get_by_role("main")).to_be_visible()
