import re

from playwright.sync_api import Locator, Page, expect


def check_disclosure(button: Locator) -> None:
    expect(button).to_have_attribute("aria-expanded", "false")
    assert button.get_attribute("aria-controls") is None
    button.press("Enter")
    expect(button).to_have_attribute("aria-expanded", "true")
    panel_id = button.get_attribute("aria-controls")
    assert panel_id
    panel = button.page.locator(f"#{panel_id}")
    expect(panel).to_be_visible()
    button.press("Space")
    expect(button).to_have_attribute("aria-expanded", "false")
    expect(panel).to_be_hidden()
    assert button.get_attribute("aria-controls") is None


def test_admin_price_and_po_source_panels_have_valid_targets(page: Page, login_as):
    login_as("admin")
    page.goto("/admin/price-periods")
    prices = page.get_by_role("main").get_by_role("button", name=re.compile(r"^(Lihat Harga|Tutup)$"))
    check_disclosure(prices.first)

    page.goto("/order-intakes?status=needs_review")
    page.get_by_role("link", name="Tinjau Pesanan", exact=True).first.click()
    source = page.locator("button[aria-expanded]").filter(has_text=re.compile(r"Sumber Asli$"))
    source.click()
    check_disclosure(source)
