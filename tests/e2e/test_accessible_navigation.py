import re

from playwright.sync_api import Page, expect


def test_empty_login_errors_and_contrast(page: Page):
    page.goto("/login")
    email = page.locator("#email")
    expect(email).to_be_focused()
    page.keyboard.press("Tab")
    expect(email).not_to_be_focused()
    expect(email).to_have_css("border-top-color", "rgb(107, 123, 143)")
    assert email.evaluate("el => getComputedStyle(el, '::placeholder').color") == "rgb(82, 96, 116)"
    page.get_by_role("button", name="Masuk ke Sistem", exact=True).click()
    expect(email).to_be_focused()
    for field in ("email", "password"):
        control = page.locator(f"#{field}")
        expect(control).to_have_attribute("aria-invalid", "true")
        expect(control).to_have_attribute("aria-describedby", re.compile(f"{field}-error"))
        alert = page.locator(f"#{field}-error")
        expect(alert).to_have_attribute("role", "alert")
        expect(alert).to_contain_text("wajib diisi")


def test_receipt_quantity_error_is_visible_and_announced(page: Page, login_as):
    login_as("admin")
    page.goto("/material-receipts/create")
    bought = page.locator('[id="items.0.bought"]')
    submit = page.get_by_role("button", name=re.compile("Kirim ke Gudang"))
    for value, message in (("", "wajib diisi"), ("-1", "tidak boleh negatif")):
        bought.fill(value)
        submit.click()
        expect(bought).to_be_focused()
        expect(bought).to_have_attribute("aria-invalid", "true")
        expect(bought).to_have_attribute("aria-describedby", "items.0.bought-error")
        expect(page.locator('[id="items.0.bought-error"]')).to_contain_text(message)
        expect(page.get_by_role("alert").filter(has_text=message).first).to_be_visible()


def assert_control_targets(page: Page):
    broken = page.locator("[aria-controls]").evaluate_all(
        r"""elements => elements.flatMap(button =>
            button.getAttribute('aria-controls').split(/\s+/).filter(id =>
                document.querySelectorAll('#' + CSS.escape(id)).length !== 1
            )
        )"""
    )
    assert not broken, f"Target kontrol hilang atau tidak unik: {broken}"


def test_admin_reflow_skip_link_and_palette_focus(page: Page, login_as):
    login_as("admin")
    page.goto("/admin/dashboard")
    skip = page.get_by_role("link", name="Lewati ke konten utama")
    expect(skip).to_be_attached()
    page.keyboard.press("Tab")
    expect(skip).to_be_focused()
    expect(skip).to_be_in_viewport()
    page.keyboard.press("Enter")
    main = page.get_by_role("main")
    expect(main).to_be_focused()
    assert_control_targets(page)

    search = page.get_by_role("button", name=re.compile(r"Cari cepat.*Ctrl K"))
    search.click()
    expect(page.get_by_role("dialog")).to_have_attribute("aria-modal", "true")
    page.keyboard.press("Escape")
    expect(search).to_be_focused()

    trigger = page.locator('[data-sidebar-group="Master Data"]')
    trigger.focus()
    page.keyboard.press("Control+k")
    expect(page.get_by_role("dialog")).to_be_visible()
    page.keyboard.press("Escape")
    expect(trigger).to_be_focused()

    page.set_viewport_size({"width": 320, "height": 800})
    page.evaluate("document.fonts.ready")
    page.wait_for_function("document.documentElement.scrollWidth <= 320", timeout=3000)


def test_warehouse_tabs_step_visibility_and_stock_dialog(page: Page, login_as):
    login_as("gudang")
    page.set_viewport_size({"width": 390, "height": 844})
    page.goto("/shopping-list")
    assert_control_targets(page)
    tabs = page.get_by_role("tablist", name="Mode tampilan daftar belanja")
    tabs.get_by_role("tab", name="Per RS").focus()
    for key, label in [("ArrowRight", "Gabungan"), ("ArrowLeft", "Per RS"), ("End", "Gabungan"), ("Home", "Per RS")]:
        page.keyboard.press(key)
        tab = tabs.get_by_role("tab", name=label)
        expect(tab).to_be_focused()
        expect(tab).to_have_attribute("tabindex", "0")
        expect(tab).to_have_attribute("aria-selected", "true")
        expect(page.get_by_role("tabpanel", name=label)).to_be_visible()
        expect(page.get_by_role("tabpanel")).to_have_count(1)

    steps = page.get_by_role("navigation", name="Alur kerja operasional Gudang").get_by_role("link")
    expect(steps).to_have_count(4)
    steps.first.focus()
    for i in range(4):
        if i:
            page.keyboard.press("Tab")
        step = steps.nth(i)
        expect(step).to_be_focused()
        expect(step).to_be_in_viewport(ratio=1)
        expect(step).to_have_accessible_name(re.compile(r"^" + str(i + 1) + r"\s"))

    page.goto("/stock-cards")
    detail = page.get_by_role("button", name=re.compile("^Detail mutasi ")).first
    detail.press("Enter")
    expect(page.get_by_role("dialog")).to_have_attribute("aria-modal", "true")
    page.keyboard.press("Escape")
    expect(detail).to_be_focused()
