import re
from playwright.sync_api import Page, expect


def _attach_error_guard(page: Page) -> list[str]:
    errors: list[str] = []
    page.on("pageerror", lambda exc: errors.append(f"pageerror: {exc}"))
    page.on(
        "console",
        lambda msg: errors.append(f"console.error: {msg.text}")
        if msg.type == "error" and "status of 409" not in msg.text
        else None,
    )
    return errors


def _logout(page: Page) -> None:
    page.get_by_title("Keluar Sistem", exact=True).click()
    page.get_by_role("button", name="Ya, Keluar").click()
    expect(page.get_by_label("Email atau ID Pengguna", exact=True)).to_be_visible()


def test_purchase_prices_owner_only_and_price_periods_publish_guard(page: Page, login_as):
    errors = _attach_error_guard(page)
    login_as("admin", fresh=True)

    page.get_by_role("link", name="Harga Beli", exact=True).click()
    expect(page).to_have_url(re.compile(r"/admin/purchase-prices"))
    expect(page.get_by_role("heading", name=re.compile(r"Harga Beli", re.I)).first).to_be_visible()

    page.goto("/admin/price-periods")
    expect(page.get_by_role("main")).to_be_visible()
    assert not errors, f"Unexpected browser errors: {errors}"

    _logout(page)

    login_as("operasional", fresh=True)
    assert page.request.get("/admin/purchase-prices").status == 403
    forbidden_urls: list[str] = []
    page.on("response", lambda r: forbidden_urls.append(f"{r.status} {r.url}") if r.status >= 400 else None)
    page.goto("/admin/price-periods")
    expect(page.get_by_role("main")).to_be_visible()
    expect(page.get_by_role("button", name=re.compile(r"^Terbitkan$", re.I))).to_have_count(0)
    assert not forbidden_urls, f"Unexpected HTTP >=400 for admin on /admin/price-periods: {forbidden_urls}"
    assert not errors, f"Unexpected browser errors for admin: {errors}"


def test_form_draft_persistence_restores_after_reload_and_clears_on_logout(page: Page, login_as):
    errors = _attach_error_guard(page)
    login_as("admin", fresh=True)
    page.goto("/customers/create")

    name_input = page.get_by_label(re.compile(r"Nama Rumah Sakit", re.I)).first
    name_input.fill("RS Uji Draft Persistence E2E")
    # Wait for useFormDraft 500ms debounce to write sessionStorage
    page.wait_for_timeout(800)

    page.reload()
    expect(page.get_by_label(re.compile(r"Nama Rumah Sakit", re.I)).first).to_have_value(
        "RS Uji Draft Persistence E2E"
    )
    expect(page.get_by_text(re.compile(r"Draf", re.I)).first).to_be_visible()

    _logout(page)

    # Draft keys in sessionStorage must be purged on logout
    remaining = page.evaluate(
        "Object.keys(sessionStorage).filter(k => k.startsWith('ptmas:draft:'))"
    )
    assert remaining == [], f"Draft keys leaked after logout: {remaining}"
    assert not errors, f"Unexpected browser errors: {errors}"


def test_flexible_invoice_period_selector_and_customer_portal_filters(page: Page, login_as):
    errors = _attach_error_guard(page)
    login_as("operasional", fresh=True)
    page.goto("/monthly-invoices")

    # Monthly mode must stay selected on initial load (regression check for appliedIsCustom)
    monthly_radio = page.get_by_role("radio", name="Bulanan")
    custom_radio = page.get_by_role("radio", name="Rentang Tanggal")
    expect(monthly_radio).to_be_checked()

    # Switch to custom date range and submit filter
    page.get_by_text("Rentang Tanggal", exact=True).click()
    expect(custom_radio).to_be_checked()
    page.locator('input[name="period_start"], #period-start').first.fill("20/11/2026")
    page.locator('input[name="period_end"], #period-end').first.fill("19/12/2026")
    page.get_by_role("button", name=re.compile(r"Periksa Nota|Tampilkan", re.I)).first.click()
    expect(page).to_have_url(re.compile(r"period_start=2026-11-20"))
    expect(page).to_have_url(re.compile(r"period_end=2026-12-19"))
    expect(custom_radio).to_be_checked()

    # Customer portal polish + invoice period filter
    _logout(page)

    login_as("customer", fresh=True)
    expect(page.get_by_text("Terbaru", exact=True).first).to_be_visible()

    page.set_viewport_size({"width": 390, "height": 844})
    page.goto("/portal/orders")
    nota_links = page.get_by_role("link", name="Unduh Nota PDF")
    if nota_links.count() > 0:
        expect(nota_links.first).to_be_visible()

    page.set_viewport_size({"width": 1440, "height": 900})
    page.goto("/portal/invoices")
    expect(page.locator("#billing-period")).to_have_count(1)
    expect(page.get_by_label("Dari tanggal")).to_be_visible()
    expect(page.get_by_label("Sampai tanggal")).to_be_visible()

    page.set_viewport_size({"width": 390, "height": 844})
    page.get_by_label("Dari tanggal").fill("01/01/2020")
    page.get_by_label("Sampai tanggal").fill("31/01/2020")
    expect(page.locator("div.md\\:hidden").get_by_text("Tidak ada invoice untuk periode ini.")).to_be_visible()
    assert not errors, f"Unexpected browser errors: {errors}"


def test_opt_in_owner_signature_web_print_and_role_isolation(page: Page, login_as):
    errors = _attach_error_guard(page)
    login_as("admin", fresh=True)

    # Open a delivered supply order's web print page
    page.goto("/supply-orders?status=delivered")
    print_link = page.locator('a[href$="/nota-print"]').first
    expect(print_link).to_be_visible()
    nota_print_href = print_link.get_attribute("href")
    assert nota_print_href

    page.goto(nota_print_href)
    expect(page.get_by_text("PT. Manggala Areta Solusindo")).to_be_visible()
    expect(page.get_by_role("button", name="Ttd Iwan")).to_be_visible()
    expect(page.get_by_role("button", name="Ttd Rumah Sakit")).to_be_visible()

    # Open owner signature modal and verify private preset route loads PNG with 200
    page.get_by_role("button", name="Ttd Iwan").click()
    with page.expect_response("**/admin/owner-signature/preset") as preset_res:
        page.get_by_role("button", name=re.compile(r"Ttd Otomatis", re.I)).click()
    assert preset_res.value.status == 200
    assert "image/png" in (preset_res.value.headers.get("content-type") or "")
    page.keyboard.press("Escape")

    # Logout and verify gudang sees Surat Jalan WITHOUT interactive signature or prices
    page.goto("/admin/margin")
    _logout(page)

    login_as("gudang", fresh=True)
    page.goto(nota_print_href)
    expect(page.get_by_text("SURAT JALAN")).to_be_visible()
    expect(page.get_by_role("button", name="Ttd Iwan")).to_have_count(0)
    expect(page.locator("#signatureCanvas")).to_have_count(0)
    assert page.request.get("/admin/owner-signature/preset").status == 403
    assert not errors, f"Unexpected browser errors: {errors}"
