import re
from urllib.parse import parse_qs, urlsplit

from playwright.sync_api import Page, expect


def test_gudang_dashboard_cta_order_and_no_forbidden_po_links(page: Page, login_as):
    login_as("gudang")
    page.set_viewport_size({"width": 1280, "height": 900})

    # Urutan CTA Beranda Gudang: Daftar Belanja -> Pembelian & Penerimaan -> Kartu Stok -> Antrean Timbang
    cta_links = page.locator("main a").filter(
        has_text=re.compile(r"^(Daftar Belanja \(|Pembelian & Penerimaan \(|Kartu Stok$|Antrean Timbang \()")
    )
    expect(cta_links).to_have_count(4)
    labels = [cta_links.nth(i).inner_text().strip() for i in range(4)]
    assert labels[0].startswith("Daftar Belanja (")
    assert labels[1].startswith("Pembelian & Penerimaan (")
    assert labels[2] == "Kartu Stok"
    assert labels[3].startswith("Antrean Timbang (")

    # Kembali dari detail pesanan yang dibuka dari Beranda Gudang kembali ke /gudang/dashboard
    queue_link = page.locator('a:visible[href^="/supply-orders/"][href*="from=gudang-dashboard"]').first
    expect(queue_link).to_be_visible()
    queue_link.click()
    page.wait_for_url(re.compile(r"/supply-orders/\d+"))
    back_btn = page.get_by_role("link", name="Kembali ke Beranda Gudang")
    expect(back_btn).to_be_visible()
    back_btn.click()
    page.wait_for_url(re.compile(r"/gudang/dashboard(?:\?|$)"))

    # Penerimaan Bahan Gudang: ZERO link ke /purchase-orders/* (cegah 403 di MaterialReceipts/Index)
    page.goto("/material-receipts")
    expect(page.get_by_role("main")).to_be_visible()
    expect(page.locator('a[href*="/purchase-orders/"]')).to_have_count(0)

    # Kartu Stok menyediakan navigasi langsung ke Antrean Timbang
    page.goto("/stock-cards")
    expect(page.get_by_role("main").get_by_role("link", name="Antrean Timbang", exact=True)).to_be_visible()


def test_admin_shopping_selection_dirty_banner_and_back_to_shopping_context(page: Page, login_as):
    login_as("admin")
    page.set_viewport_size({"width": 1280, "height": 900})

    # Buka Belanja dengan semua tanggal agar ada PO untuk diuji
    page.goto("/shopping-list?all=1")
    expect(page.get_by_role("main")).to_be_visible()

    checkboxes = page.locator('input[type="checkbox"][aria-label^="Pilih PO "]')
    expect(checkboxes.first).to_be_visible()
    first_checkbox = checkboxes.first
    was_checked = first_checkbox.is_checked()
    first_checkbox.click()
    # Tanpa membuka panel Pilih PO, banner status belum tersimpan + tombol Simpan wajib muncul
    expect(page.get_by_text("Perubahan pilihan PO belum disimpan untuk Gudang")).to_be_visible()
    expect(page.get_by_role("button", name=re.compile(r"^Simpan pilihan untuk Gudang"))).to_be_visible()
    # Batalkan perubahan agar tidak mengubah data seed
    page.get_by_role("button", name="Batalkan Perubahan").click()
    assert first_checkbox.is_checked() == was_checked

    # Klik ke detail pesanan dari Belanja membawa konteks kembali ke Belanja
    order_link = page.locator('a[href^="/supply-orders/"][href*="from=shopping-list"]').first
    expect(order_link).to_be_visible()
    order_link.click()
    page.wait_for_url(re.compile(r"/supply-orders/\d+\?.*from=shopping-list"))
    back_to_shopping = page.get_by_role("link", name="Kembali ke Belanja")
    expect(back_to_shopping).to_be_visible()
    back_to_shopping.click()
    page.wait_for_url(re.compile(r"/shopping-list\?.*all=1"))


def test_admin_delivered_order_and_invoice_filter_context_roundtrip(page: Page, login_as):
    login_as("admin")
    page.set_viewport_size({"width": 1280, "height": 900})

    # Dari pesanan delivered, Admin mendapat akses langsung Nota Final + tautan Invoice ber-konteks (bukan polos)
    page.goto("/supply-orders?status=delivered")
    detail_links = page.locator('a:visible[href^="/supply-orders/"]').filter(has_text=re.compile(r"^Detail$"))
    expect(detail_links.first).to_be_visible()
    detail_links.first.click()
    page.wait_for_url(re.compile(r"/supply-orders/\d+"))
    expect(page.get_by_role("link", name="Cetak Nota Final", exact=True).first).to_be_visible()
    invoice_cta = page.get_by_role("link", name=re.compile(r"^(Lanjut ke Invoice|Buka Invoice)"))
    expect(invoice_cta.first).to_be_visible()
    href = invoice_cta.first.get_attribute("href") or ""
    assert href != "/monthly-invoices", f"Tautan invoice tidak boleh polos: {href}"
    assert re.search(r"/monthly-invoices/\d+|(?:customer_id=\d+.*billing_period=\d{4}-\d{2})", href)

    invoice_cta.first.click()
    page.wait_for_url(re.compile(r"/monthly-invoices(?:/|\?)"))
    assert urlsplit(page.url).path == urlsplit(href).path
    assert parse_qs(urlsplit(page.url).query) == parse_qs(urlsplit(href).query)

    # Filter status Daftar Invoice tetap terjaga saat buka detail dan klik Kembali ke Daftar
    page.goto("/monthly-invoices?status=issued")
    expect(page.get_by_role("main")).to_be_visible()
    invoice_row_link = page.locator('a:visible[href^="/monthly-invoices/"][href*="status=issued"]').first
    expect(invoice_row_link).to_be_visible()
    invoice_row_link.click()
    page.wait_for_url(re.compile(r"/monthly-invoices/\d+\?.*status=issued"))
    back_link = page.get_by_role("link", name="Kembali ke Daftar")
    expect(back_link).to_be_visible()
    back_link.click()
    page.wait_for_url(re.compile(r"/monthly-invoices\?"))
    qs = parse_qs(urlsplit(page.url).query)
    assert qs.get("status") == ["issued"]
