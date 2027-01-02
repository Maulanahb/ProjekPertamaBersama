import pytest
from playwright.sync_api import Page, expect


@pytest.mark.parametrize(
    ("role", "forbidden_path"),
    [
        ("super_admin", "/portal/dashboard"),
        ("admin", "/admin/margin"),
        ("admin", "/admin/purchase-prices"),
        ("admin", "/material-receipts"),
        ("gudang", "/admin/dashboard"),
        ("customer", "/ingredients"),
    ],
)
def test_dashboard_and_role_boundaries(page: Page, login_as, role: str, forbidden_path: str):
    dashboard = login_as(role)
    page.goto("/dashboard")
    expect(page).to_have_url(dashboard)
    assert page.goto(forbidden_path).status == 403


def test_invalid_credentials(page: Page, submit_login):
    submit_login("invalid@ptmas.test", "sandi-salah")
    expect(page.get_by_text("Email atau kata sandi tidak sesuai dengan data kami.")).to_be_visible()
    expect(page.get_by_role("button", name="Masuk ke Sistem", exact=True)).to_be_visible()


def test_spa_navigation_and_logout(page: Page, login_as):
    login_as("super_admin")
    with page.expect_response("**/ingredients") as navigation:
        page.get_by_role("link", name="Katalog Bahan (SKU)").click()
    assert navigation.value.request.headers.get("x-inertia") == "true"
    expect(page.get_by_role("heading", name="Master Data Bahan Baku")).to_be_visible()
    page.get_by_title("Keluar Sistem", exact=True).click()
    page.get_by_role("button", name="Ya, Keluar").click()
    expect(page.get_by_label("Email atau ID Pengguna", exact=True)).to_be_visible()
    page.goto("/dashboard")
    expect(page.get_by_label("Email atau ID Pengguna", exact=True)).to_be_visible()
