import json
import re

from playwright.sync_api import Page, expect


CONTRAST_JS = """(el) => {
    function parseRgb(str) {
        const m = (str || '').match(/rgba?\\((\\d+),\\s*(\\d+),\\s*(\\d+)(?:,\\s*([\\d.]+))?\\)/);
        if (!m) return null;
        return [Number(m[1]), Number(m[2]), Number(m[3]), m[4] === undefined ? 1 : Number(m[4])];
    }
    function blend(fg, bg) {
        const a = fg[3];
        return [
            fg[0] * a + bg[0] * (1 - a),
            fg[1] * a + bg[1] * (1 - a),
            fg[2] * a + bg[2] * (1 - a),
        ];
    }
    function luminance(rgb) {
        const s = rgb.map((v) => {
            const c = v / 255;
            return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
        });
        return 0.2126 * s[0] + 0.7152 * s[1] + 0.0722 * s[2];
    }
    function effectiveBg(node) {
        let cur = node;
        const layers = [];
        while (cur && cur.nodeType === 1) {
            const bg = parseRgb(getComputedStyle(cur).backgroundColor);
            if (bg && bg[3] > 0) {
                layers.unshift(bg);
                if (bg[3] >= 0.999) break;
            }
            cur = cur.parentElement;
        }
        let acc = [255, 255, 255];
        for (const layer of layers) {
            acc = blend(layer, acc);
        }
        return acc;
    }
    const style = getComputedStyle(el);
    const border = parseRgb(style.borderTopColor);
    const parentBg = effectiveBg(el.parentElement);
    const borderRgb = blend(border, parentBg);
    const l1 = luminance(borderRgb);
    const l2 = luminance(parentBg);
    const ratio = (Math.max(l1, l2) + 0.05) / (Math.min(l1, l2) + 0.05);
    return { ratio, border: style.borderTopColor, parentBg };
}"""


def test_wcag02_border_contrast_residues_meet_3_to_1(page: Page, login_as):
    login_as("admin")
    page.set_viewport_size({"width": 1440, "height": 900})
    page.goto("/admin/users")

    logout_btn = page.get_by_role("button", name="Keluar Sistem")
    expect(logout_btn).to_be_visible()
    logout_res = logout_btn.evaluate(CONTRAST_JS)
    assert logout_res["ratio"] >= 3.0, f"Keluar border contrast < 3:1: {logout_res}"

    search_btn = page.get_by_role("button", name=re.compile(r"Cari cepat"))
    search_res = search_btn.evaluate(CONTRAST_JS)
    assert search_res["ratio"] >= 3.0, f"Cari cepat border contrast < 3:1: {search_res}"

    deactivate_btn = page.locator('button[aria-label^="Nonaktifkan "]').first
    expect(deactivate_btn).to_be_visible()
    danger_res = deactivate_btn.evaluate(CONTRAST_JS)
    assert danger_res["ratio"] >= 3.0, f"RowActionButton danger border contrast < 3:1: {danger_res}"

    # Sesuai PO button on an active supply order
    page.goto("/supply-orders?tab=timbang")
    detail_link = page.locator('a:visible[href^="/supply-orders/"]').first
    expect(detail_link).to_be_visible()
    detail_link.click()
    page.wait_for_url(re.compile(r"/supply-orders/\d+"))
    sesuai_btn = page.get_by_role("button", name=re.compile(r"Sesuai PO")).first
    if sesuai_btn.count() > 0 and sesuai_btn.is_visible():
        sesuai_res = sesuai_btn.evaluate(CONTRAST_JS)
        assert sesuai_res["ratio"] >= 3.0, f"Sesuai PO border contrast < 3:1: {sesuai_res}"


def test_wcag06_invoice_correction_uses_indonesian_errors_and_focus(page: Page, login_as):
    login_as("admin")
    page.set_viewport_size({"width": 1440, "height": 900})
    page.goto("/monthly-invoices?status=issued")
    invoice_link = page.locator('a:visible[href^="/monthly-invoices/"]').first
    if invoice_link.count() == 0:
        page.goto("/monthly-invoices")
        invoice_link = page.locator('a:visible[href^="/monthly-invoices/"]').first
    expect(invoice_link).to_be_visible()
    invoice_link.click()
    page.wait_for_url(re.compile(r"/monthly-invoices/\d+"))

    delta = page.locator("#delta")
    if delta.count() == 0:
        return

    submit = page.get_by_role("button", name="Simpan Koreksi", exact=True)
    submit.click()
    expect(delta).to_be_focused()
    expect(delta).to_have_attribute("aria-invalid", "true")
    expect(delta).to_have_attribute("aria-describedby", re.compile(r"delta-error"))
    expect(page.locator("#delta-error")).to_contain_text("wajib diisi")

    delta.fill("0")
    submit.click()
    expect(delta).to_be_focused()
    expect(page.locator("#delta-error")).to_contain_text("tidak boleh nol")

    delta.fill("5000")
    reason = page.locator("#reason")
    reason.fill("ab")
    submit.click()
    expect(reason).to_be_focused()
    expect(reason).to_have_attribute("aria-invalid", "true")
    expect(page.locator("#reason-error")).to_contain_text("minimal 3 karakter")


def test_wcag08_no_focusable_sr_only_search_submit_buttons(page: Page, login_as):
    login_as("admin")
    page.set_viewport_size({"width": 1440, "height": 900})
    for path in ("/customers", "/suppliers", "/admin/account-requests", "/admin/users"):
        page.goto(path)
        expect(page.get_by_role("main")).to_be_visible()
        bad = page.locator('button.sr-only[type="submit"]').evaluate_all(
            "els => els.filter(el => el.tabIndex >= 0).map(el => el.outerHTML)"
        )
        assert not bad, f"Focusable sr-only submit button on {path}: {bad}"


def test_wcag11_state_driven_dialogs_restore_focus_on_escape(page: Page, login_as):
    login_as("admin")
    page.set_viewport_size({"width": 1440, "height": 900})

    # 1. ConfirmDialog kondisional (Nonaktifkan Akun)
    page.goto("/admin/users")
    deactivate_btn = page.locator('button[aria-label^="Nonaktifkan "]').first
    expect(deactivate_btn).to_be_visible()
    deactivate_btn.focus()
    deactivate_btn.click()
    dialog = page.get_by_role("dialog")
    expect(dialog).to_be_visible()
    expect(dialog).to_have_attribute("aria-modal", "true")
    page.keyboard.press("Escape")
    expect(dialog).to_be_hidden()
    expect(deactivate_btn).to_be_focused()

    # 2. Dialog Bagikan Nota Final pada pesanan delivered
    page.goto("/supply-orders?status=delivered")
    detail_link = page.locator('a:visible[href^="/supply-orders/"]').filter(has_text=re.compile(r"^Detail$")).first
    expect(detail_link).to_be_visible()
    detail_link.click()
    page.wait_for_url(re.compile(r"/supply-orders/\d+"))
    share_btn = page.get_by_role("button", name=re.compile(r"^Bagikan (Nota Final|Surat Jalan)$")).first
    expect(share_btn).to_be_visible()
    share_btn.focus()
    share_btn.click()
    expect(page.get_by_role("dialog")).to_be_visible()
    page.keyboard.press("Escape")
    expect(page.get_by_role("dialog")).to_be_hidden()
    expect(share_btn).to_be_focused()


def test_persist_operational_draft_guard_security_and_logout_cleanup(page: Page, login_as):
    # 1. PERSIST-01: ReceiptForm autosave, sidebar guard confirm, refresh restore, discard
    login_as("admin")
    page.set_viewport_size({"width": 1440, "height": 900})
    page.goto("/material-receipts/create")
    bought = page.locator('[id="items.0.bought"]')
    expect(bought).to_be_visible()
    bought.fill("12.5")

    # Klik menu sidebar saat dirty memicu window.confirm; batal menjaga pengguna tetap di form
    dialog_messages = []

    def dismiss_once(dialog):
        dialog_messages.append(dialog.message)
        dialog.dismiss()

    page.once("dialog", dismiss_once)
    page.locator("#erp-sidebar").get_by_role("link", name="Kartu Stok").click()
    assert dialog_messages, "Guard perubahan belum disimpan tidak muncul saat klik sidebar"
    assert "/material-receipts/create" in page.url

    # Refresh memulihkan isian + menampilkan banner draf + localStorage kosong
    page.reload()
    expect(page.locator('[id="items.0.bought"]')).to_have_value("12.5")
    notice = page.locator('[data-draft-notice^="material-receipt:create"]')
    expect(notice).to_be_visible()
    expect(notice).to_contain_text("Draf lokal dipulihkan")
    local_len = page.evaluate("() => window.localStorage.length")
    assert local_len == 0, f"localStorage harus kosong, ditemukan {local_len} kunci"

    # Buang draf membersihkan isian dan banner
    notice.get_by_role("button", name="Buang draf").click()
    expect(notice).to_be_hidden()
    expect(page.locator('[id="items.0.bought"]')).to_have_value("")

    # 2. PERSIST-04 + Keamanan: UserForm TIDAK PERNAH menyimpan password ke sessionStorage
    page.goto("/admin/users/create")
    page.locator("#name").fill("Uji Persist Akun")
    page.locator("#email").fill("uji-persist@ptmas.test")
    password_input = page.locator("#password")
    if password_input.count() > 0 and password_input.is_visible():
        password_input.fill("RahasiaSuper123!")
    page.reload()
    expect(page.locator("#name")).to_have_value("Uji Persist Akun")
    expect(page.locator("#email")).to_have_value("uji-persist@ptmas.test")
    if page.locator("#password").count() > 0:
        expect(page.locator("#password")).to_have_value("")
    storage_dump = page.evaluate("() => JSON.stringify(window.sessionStorage)")
    assert "RahasiaSuper123!" not in storage_dump, "Password tidak boleh masuk sessionStorage!"
    assert '"password"' not in storage_dump, "Key password tidak boleh masuk sessionStorage!"

    # 3. Logout (intercept POST /logout agar cookie sesi bersama tidak hangus) membersihkan seluruh draf
    page.route("**/logout", lambda route: route.fulfill(status=200, content_type="text/plain", body="ok"))
    page.get_by_role("button", name="Keluar Sistem").click()
    page.get_by_role("button", name="Ya, Keluar").click()
    page.wait_for_function(
        "() => Object.keys(window.sessionStorage).filter(k => k.startsWith('ptmas:draft:')).length === 0",
        timeout=5000,
    )
    page.unroute("**/logout")

    # 4. Gudang: StockCards/Adjustment pulih saat refresh & sessionStorage bebas harga beli/margin
    login_as("gudang")
    page.goto("/stock-adjustments/create")
    expect(page.locator("#physical_count")).to_be_visible()
    page.locator("#physical_count").fill("7.25")
    page.locator("#notes").fill("Uji opname Gudang persist")
    page.reload()
    expect(page.locator("#physical_count")).to_have_value("7.25")
    expect(page.locator("#notes")).to_have_value("Uji opname Gudang persist")
    gudang_dump = page.evaluate("() => JSON.stringify(window.sessionStorage)")
    for forbidden in ("unit_price", "standard_price", "cost_price", "purchase_price", "margin"):
        assert forbidden not in gudang_dump, f"Storage Gudang membocorkan kunci terlarang: {forbidden}"
    page.locator('[data-draft-notice^="stock-adjustment:create"]').get_by_role("button", name="Buang draf").click()

    # 5. Customer: CreateOrder WA text pulih saat refresh & localStorage kosong
    login_as("customer")
    page.goto("/portal/orders/create")
    page.get_by_role("button", name=re.compile(r"Tempel Teks WA")).click()
    page.locator("#po-text").fill("Ayam Dada 5 kg\nWortel 3 kg")
    page.reload()
    expect(page.locator("#po-text")).to_have_value("Ayam Dada 5 kg\nWortel 3 kg")
    expect(page.locator('[data-draft-notice^="portal-order:create"]')).to_be_visible()
    assert page.evaluate("() => window.localStorage.length") == 0
    page.locator('[data-draft-notice^="portal-order:create"]').get_by_role("button", name="Buang draf").click()


def test_persist02_and_persist03_shopping_supply_and_invoice_correction(page: Page, login_as):
    login_as("admin")
    page.set_viewport_size({"width": 1440, "height": 900})

    # PERSIST-02: ShoppingList PO selection survives refresh & discards cleanly
    page.goto("/shopping-list?all=1")
    checkbox = page.locator('input[type="checkbox"][aria-label^="Pilih PO "]').first
    expect(checkbox).to_be_visible()
    initial_checked = checkbox.is_checked()
    checkbox.click()
    assert checkbox.is_checked() != initial_checked
    page.reload()
    checkbox_after = page.locator('input[type="checkbox"][aria-label^="Pilih PO "]').first
    assert checkbox_after.is_checked() != initial_checked
    shopping_notice = page.locator('[data-draft-notice^="shopping-list:selection"]')
    expect(shopping_notice).to_be_visible()
    shopping_notice.get_by_role("button", name="Buang draf").click()
    expect(shopping_notice).to_be_hidden()

    # PERSIST-03: MonthlyInvoices/Show CorrectionForm survives refresh & discards cleanly
    page.goto("/monthly-invoices?status=issued")
    invoice_link = page.locator('a:visible[href^="/monthly-invoices/"]').first
    if invoice_link.count() == 0:
        page.goto("/monthly-invoices")
        invoice_link = page.locator('a:visible[href^="/monthly-invoices/"]').first
    expect(invoice_link).to_be_visible()
    invoice_link.click()
    page.wait_for_url(re.compile(r"/monthly-invoices/\d+"))
    if page.locator("#delta").count() > 0:
        page.locator("#delta").fill("12500")
        page.locator("#reason").fill("Koreksi uji persistensi lokal")
        page.reload()
        expect(page.locator("#delta")).to_have_value("12500")
        expect(page.locator("#reason")).to_have_value("Koreksi uji persistensi lokal")
        corr_notice = page.locator('[data-draft-notice^="monthly-invoice:correction"]')
        expect(corr_notice).to_be_visible()
        corr_notice.get_by_role("button", name="Buang draf").click()
        expect(corr_notice).to_be_hidden()
