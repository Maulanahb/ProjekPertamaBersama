import re
from datetime import date, timedelta

import pytest
from playwright.sync_api import Page, expect


def check_layout(page: Page) -> None:
    expect(page.get_by_role("main")).to_be_visible()
    for width, height in [(1440, 900), (390, 844)]:
        page.set_viewport_size({"width": width, "height": height})
        page.evaluate("document.fonts.ready")
        page.wait_for_function(
            "document.documentElement.scrollWidth <= window.innerWidth",
            timeout=3000,
        )


def test_admin_can_scroll_po_lines_without_moving_the_page(page: Page, login_as):
    login_as("admin")
    page.goto("/order-intakes")
    page.get_by_role("link", name="Tinjau PO", exact=True).first.click()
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
    search = page.get_by_label("Cari PO atau RS")
    search.fill("RS")
    for mode in ["Per PO", "Gabungan"]:
        page.get_by_role("button", name=mode, exact=True).click()
        expect(search).to_have_value("RS")
        page.wait_for_function("document.documentElement.scrollWidth <= window.innerWidth", timeout=3000)
