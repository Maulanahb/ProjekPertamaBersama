import re
from datetime import date, timedelta
from urllib.parse import parse_qs, urlsplit

import pytest
from playwright.sync_api import Page, expect


def check_layout(page: Page) -> None:
    expect(page.get_by_role("main")).to_be_visible()
    for width, height in [(1440, 900), (1024, 768), (768, 1024), (360, 800), (390, 844)]:
        page.set_viewport_size({"width": width, "height": height})
        page.evaluate("document.fonts.ready")
        page.wait_for_function(
            "document.documentElement.scrollWidth <= window.innerWidth",
            timeout=3000,
        )


@pytest.mark.parametrize("role", ["admin", "gudang"])
def test_weight_review_requires_valid_amount_and_fresh_confirmation(page: Page, login_as, role):
    login_as(role)
    page.goto("/supply-orders?status=confirmed")
    page.locator('a[href^="/supply-orders/"]').first.click()
    amount = page.get_by_role("spinbutton", name=re.compile("^Jumlah timbang")).first
    review = page.get_by_role("button", name="Tinjau Hasil Timbang")
    if role == "admin":
        expect(page.get_by_role("link", name=re.compile("Lihat Draf Nota"))).to_be_visible()
        expect(page.get_by_role("link", name=re.compile("Cetak Nota Final|Lanjut ke Invoice"))).to_have_count(0)
    else:
        expect(page.get_by_role("columnheader", name="Harga Jual Kontrak")).to_be_visible()
        expect(page.get_by_role("columnheader", name="Est. Biaya Satuan")).to_have_count(0)
    expect(amount).to_have_value("")
    review.click()
    expect(amount).to_be_focused()
    expect(page.get_by_role("dialog")).to_have_count(0)
    amount.fill("1.03")
    page.get_by_role("button", name=re.compile(r"^Sesuai PO \(\d+ kosong\)$")).click()
    expect(amount).to_have_value("1.03")
    for field in page.get_by_role("spinbutton", name=re.compile("^Jumlah timbang")).all():
        expect(field).not_to_have_value("")
    amount.fill("1.035")
    assert amount.evaluate("input => input.checkValidity()")
    review.click()
    expect(amount).to_be_focused()
    expect(amount).to_have_value("1.035")
    expect(page.get_by_role("dialog")).to_have_count(0)
    amount.fill("1.0351")
    assert not amount.evaluate("input => input.checkValidity()")
    amount.fill("1.5")
    check_layout(page)
    amount.press("Enter")
    dialog = page.get_by_role("dialog", name="Konfirmasi hasil timbang")
    expect(dialog).to_be_visible()
    expect(dialog).to_contain_text(re.compile(r" v[1-9]\d*"))
    assert dialog.evaluate("el => el.scrollWidth <= el.clientWidth")
    if role == "admin":
        expect(dialog).to_contain_text("Estimasi PO")
        expect(dialog).to_contain_text("Estimasi timbang")
    else:
        expect(dialog).not_to_contain_text("Rp")
    checkbox = dialog.get_by_role("checkbox")
    dialog.get_by_role("button", name="Konfirmasi & Tandai Terkirim").click()
    expect(checkbox).to_be_focused()
    checkbox.check()
    page.keyboard.press("Escape")
    expect(review).to_be_focused()
    amount.fill("1.2")
    review.click()
    expect(checkbox).not_to_be_checked()


def test_admin_can_scroll_po_lines_without_moving_the_page(page: Page, login_as):
    login_as("admin")
    page.goto("/order-intakes")
    page.get_by_role("link", name="Tinjau Pesanan", exact=True).first.click()
    lines = page.get_by_role("region", name=re.compile("Hasil Ekstraksi"))
    expect(lines).to_be_visible()
    check_layout(page)
    lines.focus()
    lines.press("ArrowRight")
    page.wait_for_function("document.activeElement.scrollLeft > 0", timeout=3000)
    assert page.evaluate("window.scrollX") == 0


@pytest.mark.parametrize(
    "role, path",
    [
        ("admin", "/admin/margin?period=2026-12"),
        ("gudang", "/material-receipts"),
        ("customer", "/portal/orders/create"),
    ],
)
def test_supply_pages_fit_desktop_and_phone(page: Page, login_as, role: str, path: str):
    login_as(role)
    response = page.goto(path)
    assert response and response.status == 200 and page.url.endswith(path)
    check_layout(page)
    if role == "admin":
        page.get_by_text("Laporan Keuangan", exact=True).first.click()
        page.get_by_text("Per Barang", exact=True).first.click()
        page.get_by_role("button", name=re.compile("Rincian", re.I)).first.click()
        dialog = page.get_by_role("dialog")
        expect(dialog).to_be_visible()
        assert dialog.evaluate("el => el.scrollWidth <= el.clientWidth")
        page.keyboard.press("Escape")
        expect(dialog).to_be_hidden()


@pytest.mark.parametrize("width,height", [(390, 844), (1440, 900)])
def test_upload_and_correct_csv(page: Page, login_as, width, height):
    page.set_viewport_size({"width": width, "height": height})
    login_as("customer")
    page.goto("/portal/orders/create")
    date_field = page.locator("#file-date")
    expect(date_field).to_have_value("")
    date_field.fill((date.today() + timedelta(days=1)).strftime("%d/%m/%Y"))
    page.locator("#po-file").set_input_files({
        "name": f"uji-{width}.csv",
        "mimeType": "text/csv",
        "buffer": b"Nama Barang,Jumlah,Satuan\nAyam dada,12,kg\n",
    })
    page.get_by_role("button", name="Baca dan Periksa PO").click()
    quantity = page.get_by_label(re.compile("^Jumlah ")).first
    expect(quantity).to_have_value("12")
    quantity.fill("15")
    expect(quantity).to_have_value("15")
    check_layout(page)


@pytest.mark.parametrize("width,height", [(390, 844), (1440, 900)])
def test_shopping_modes(page: Page, login_as, width, height):
    page.set_viewport_size({"width": width, "height": height})
    login_as("admin")
    page.goto("/shopping-list")
    search = page.get_by_role("searchbox", name=re.compile("Cari.*RS"))
    search.fill("RS")
    expect(page.get_by_role("tab", name="Per RS", exact=True)).to_have_attribute("aria-selected", "true")
    for mode in ["Gabungan", "Per RS"]:
        tab = page.get_by_role("tab", name=mode, exact=True)
        tab.click()
        expect(tab).to_have_attribute("aria-selected", "true")
        expect(search).to_have_value("RS")
        page.wait_for_function("document.documentElement.scrollWidth <= window.innerWidth", timeout=3000)


@pytest.mark.parametrize("tab", ["nota", "timbang"])
def test_search_preserves_supply_queue(page: Page, login_as, tab: str):
    login_as("admin")
    page.goto(f"/supply-orders?tab={tab}")
    search = page.get_by_placeholder(re.compile("Cari.*RS"))
    search.fill("RS")
    search.press("Enter")
    page.wait_for_url(re.compile(r"[?&]search=RS(?:&|$)"))
    assert parse_qs(urlsplit(page.url).query).get("tab") == [tab]
    check_layout(page)
    flow = page.get_by_role("navigation", name="Alur kerja utama Admin")
    expect(flow.locator(f'a[aria-current="page"] [data-flow-count="{tab}"]')).to_be_in_viewport(ratio=1)


def test_review_draft_conflict_keeps_local_edits_until_reload(page: Page, login_as):
    login_as("admin")
    page.goto("/order-intakes")
    page.get_by_role("link", name="Tinjau Pesanan", exact=True).first.click()
    quantity = page.get_by_label("Jumlah baris 1", exact=True)
    expect(quantity).to_be_visible()
    saved = "11" if quantity.input_value() != "11" else "12"
    stale = page.context.new_page()
    try:
        stale.goto(page.url)
        other_quantity = stale.get_by_label("Jumlah baris 1", exact=True)
        other_quantity.fill("13")
        quantity.fill(saved)
        page.get_by_role("button", name="Simpan Draf Tinjauan", exact=True).click()
        expect(page.get_by_text(re.compile(r"Draf tinjauan tersimpan \(v\d+\)"))).to_be_visible()
        stale.get_by_role("button", name="Simpan Draf Tinjauan", exact=True).click()
        expect(stale.get_by_text("Konflik Versi Draf Tinjauan", exact=True)).to_be_visible()
        expect(other_quantity).to_have_value("13")
        stale.get_by_role("button", name="Muat Ulang Data Terbaru", exact=True).click()
        expect(other_quantity).to_have_value(saved)
    finally:
        stale.close()
