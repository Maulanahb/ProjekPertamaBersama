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


@pytest.mark.parametrize("role", ["super_admin", "gudang"])
def test_weight_review_requires_valid_amount_and_fresh_confirmation(page: Page, login_as, role):
    login_as(role)
    page.goto("/supply-orders?status=confirmed")
    page.locator('a[href^="/supply-orders/"]').first.click()
    amount = page.get_by_role("spinbutton", name=re.compile("^Jumlah timbang")).first
    review = page.get_by_role("button", name="Tinjau Hasil Timbang")
    amount.fill("")
    review.click()
    expect(amount).to_be_focused()
    expect(page.get_by_role("dialog")).to_have_count(0)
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
    if role == "super_admin":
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
    login_as("super_admin")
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
        ("super_admin", "/admin/margin?period=2026-12"),
        ("admin", "/admin/dashboard"),
        ("gudang", "/material-receipts"),
        ("customer", "/portal/orders/create"),
    ],
)
def test_supply_pages_fit_desktop_and_phone(page: Page, login_as, role: str, path: str):
    login_as(role)
    response = page.goto(path)
    assert response and response.status == 200 and page.url.endswith(path)
    check_layout(page)
    if role == "super_admin":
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
    login_as("super_admin")
    page.goto("/shopping-list")
    search = page.get_by_label("Cari PO atau RS")
    search.fill("RS")
    for mode in ["Per PO", "Gabungan"]:
        page.get_by_role("button", name=mode, exact=True).click()
        expect(search).to_have_value("RS")
        page.wait_for_function("document.documentElement.scrollWidth <= window.innerWidth", timeout=3000)
