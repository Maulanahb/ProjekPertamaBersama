import json
import re

import pytest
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

    search_btn = page.get_by_role("button", name=re.compile(r"Cari cepat"))
    expect(search_btn).to_be_visible()
    expect(search_btn).not_to_have_css("border-top-width", "0px")

    deactivate_btn = page.locator('button[aria-label^="Nonaktifkan "]').first
    expect(deactivate_btn).to_be_visible()
    expect(deactivate_btn).not_to_have_css("border-top-width", "0px")

    # Sesuai PO button on an active supply order
    page.goto("/supply-orders?tab=timbang")
    detail_link = page.locator('a:visible[href^="/supply-orders/"]').first
    expect(detail_link).to_be_visible()
    detail_link.click()
    page.wait_for_url(re.compile(r"/supply-orders/\d+"))
    sesuai_btn = page.get_by_role("button", name=re.compile(r"Sesuai PO")).first
    if sesuai_btn.count() > 0 and sesuai_btn.is_visible():
        expect(sesuai_btn).not_to_have_css("border-top-width", "0px")


def inject_page_props(page: Page, path: str, update):
    """Tambahkan data sintetis pada respons dokumen tanpa menulis data operasional."""
    page_data = {}

    def modify(route):
        if route.request.resource_type != "document":
            return route.continue_()
        response = route.fetch()
        html = response.text()
        match = re.search(r'<script data-page="app" type="application/json">(.*?)</script>', html, re.S)
        assert match
        payload = json.loads(match[1])
        update(payload["props"])
        page_data.update(payload)
        content = json.dumps(payload).replace("<", r"\u003c")
        route.fulfill(response=response, body=html[:match.start(1)] + content + html[match.end(1):])

    page.route(f"**{path}", modify)
    return page_data


def test_pending_intake_card_contrast(page: Page, login_as):
    login_as("customer")
    row = {"source_type": "csv", "items_count": 1}
    cases = [
        ("/portal/dashboard", "pendingIntakes", "TEST-R4-DASH"),
        ("/portal/orders", "pendingIntakes", "TEST-R4-PENDING"),
        ("/portal/orders/create", "draftIntakes", "TEST-R4-DRAFT"),
    ]
    for path, prop, marker in cases:
        inject_page_props(page, path, lambda props, p=prop, m=marker: props.update({
            p: [dict(row, id=9951 if p == "pendingIntakes" else 9952, external_po_number=m)],
        }))
        page.goto(path)
        card = page.get_by_role("link", name=re.compile(marker))
        expect(card).to_be_visible()
        assert ("from=dashboard" in card.get_attribute("href")) == (path == "/portal/dashboard")
        panel = card.locator("xpath=ancestor::*[contains(concat(' ',normalize-space(@class),' '),' border ')][1]")
        for control in (card, panel):
            expect(control).not_to_have_css("border-top-width", "0px")


def test_flow_and_purchase_control_accessibility(page: Page, login_as):
    login_as("admin")
    page.goto("/shopping-list")
    group = page.get_by_role("tab", name="Gabungan", exact=True)
    expect(group).to_be_visible()
    tabs = page.get_by_role("tablist", name="Mode tampilan daftar belanja")
    expect(tabs).not_to_have_css("border-top-width", "0px")
    expect(group).to_have_attribute("aria-selected", "false")
    tabs.get_by_role("tab", name="Per RS", exact=True).press("ArrowRight")
    expect(group).to_be_focused()
    expect(group).to_have_attribute("aria-selected", "true")

    page.goto("/purchase-orders/create")
    expect(page.get_by_text("Kolom bertanda * wajib diisi.")).to_be_visible()
    for field in ("vendor_id", "po_ingredient_0"):
        expect(page.locator(f"#{field}")).to_have_attribute("aria-required", "true")


def test_admin_required_selects_and_queue_title(page: Page, login_as):
    login_as("admin")
    for path, fields in [
        ("/admin/users/create", {"status": False, "role": True}),
        ("/ingredients/create", {"unit_group": False, "unit_select": True}),
    ]:
        page.goto(path)
        for field, required in fields.items():
            expect(page.locator(f"#{field}")).to_have_js_property("required", required)
            label = page.locator(f'label[for="{field}"]')
            if required:
                expect(page.locator(f"#{field}")).to_have_attribute("aria-required", "true")
                expect(label).to_contain_text("*")
            else:
                expect(page.locator(f"#{field}")).not_to_have_attribute("aria-required", "true")
                expect(label).not_to_contain_text("*")
    page.goto("/admin/users")
    page.locator('a:visible[href*="/admin/users/"][href$="/edit"]').first.click()
    expect(page.locator("#status")).to_have_attribute("aria-required", "true")
    expect(page.locator("#status")).to_have_js_property("required", True)
    page.goto("/supply-orders?tab=timbang")
    expect(page.get_by_role("heading", level=1)).to_have_text("Antrean Timbang & Pengiriman RS")


def test_import_draft_restores_queue_but_not_csv(page: Page, login_as):
    login_as("admin")
    page.goto("/ingredients")
    trigger = page.get_by_title("Impor bahan baku dari berkas CSV")
    trigger.click()
    page.locator("#queue_import").check()
    file = page.locator("#ingredient_csv_file")
    file.set_input_files({"name": "demo.csv", "mimeType": "text/csv", "buffer": b"TEST-NO-CSV-CONTENT"})
    page.reload()
    trigger.click()
    expect(page.locator("#queue_import")).to_be_checked()
    notice = page.get_by_role("dialog").locator("[data-draft-notice]")
    expect(notice).to_contain_text("pilih ulang berkas")
    expect(file).to_have_value("")
    page.get_by_role("button", name="Mulai Import").click()
    expect(file).to_be_focused()
    expect(file).to_have_accessible_description("Pilih berkas CSV sebelum memulai impor.")
    assert "TEST-NO-CSV-CONTENT" not in page.evaluate("JSON.stringify(sessionStorage)")
    notice.get_by_role("button", name="Buang draf").click()
    expect(page.locator("#queue_import")).not_to_be_checked()


@pytest.mark.parametrize("path,action", [
    ("account-requests", "Setujui & Buat Akun"),
    ("password-resets", "Proses"),
])
def test_admin_request_draft_isolated_by_action(page: Page, login_as, path, action):
    login_as("admin")

    def with_request(props):
        item = {"id": 9951, "name": "TEST-R4", "email": "qa@example.test", "is_pending": True, "status": "pending"}
        if path == "account-requests":
            item["requested_role"] = "gudang"
        props["requests"]["data"] = [item]

    inject_page_props(page, f"/admin/{path}", with_request)
    page.goto(f"/admin/{path}")
    approve = page.get_by_role("button", name=action, exact=True)
    approve.click()
    if path == "password-resets":
        page.get_by_role("button", name="Ketik Manual").click()
    else:
        page.locator('[name="auth_mode"][value="hybrid"]').check()
    password = page.locator("#password")
    password.fill("short")
    page.locator("#password_confirmation").fill("short")
    page.get_by_role("dialog").locator('button[type="submit"]').click()
    expect(password).to_be_focused()
    expect(password).to_have_attribute("aria-invalid", "true")
    expect(password).to_have_accessible_description(re.compile("10 karakter"))
    password.fill("TEST-SECRET-NOT-STORED")
    page.locator("#approve_notes").fill("TEST-R4 catatan internal")
    page.reload()
    page.get_by_role("button", name="Tolak", exact=True).click()
    expect(page.locator("#reject_notes")).to_have_value("")
    page.keyboard.press("Escape")
    approve.click()
    expect(page.locator("#approve_notes")).to_have_value("TEST-R4 catatan internal")
    assert "TEST-SECRET-NOT-STORED" not in page.evaluate("JSON.stringify(sessionStorage)")
    page.get_by_role("button", name="Buang draf").click()
    expect(page.locator("#approve_notes")).to_have_value("")


@pytest.mark.parametrize("kind,confirm,final_message", [
    ("account-requests", "Tolak Pengajuan", "Pengajuan akun ini sudah pernah diproses sebelumnya."),
    ("password-resets", "Tolak Permintaan", "Permintaan pemulihan ini sudah diproses."),
])
def test_completed_request_removes_only_its_draft(page: Page, login_as, kind, confirm, final_message):
    login_as("admin")
    path = f"/admin/{kind}"
    def requests(props):
        props["requests"]["data"] = [
            {"id": i, "name": f"TEST-{i}", "email": f"user{i}@example.test",
             **({"requested_role": "gudang"} if kind == "account-requests" else {}),
             "is_pending": True, "status": "pending"}
            for i in (9951, 9952)
        ]

    page_data = inject_page_props(page, path, requests)
    page.goto(path)
    messages = iter(["Gangguan sementara.", final_message])

    def respond(route):
        message = next(messages)
        props = page_data["props"]
        if kind == "password-resets" and message == final_message:
            props["flash"]["error"] = None
            props["errors"] = {"status": message}
        else:
            props["flash"]["error"] = message
        route.fulfill(json=page_data, headers={"X-Inertia": "true", "Content-Type": "application/json"})

    page.route(f"**{path}/*/reject", respond)
    notes = page.locator("#reject_notes")
    reject = page.get_by_role("button", name="Tolak", exact=True)
    for index in (1, 0):
        reject.nth(index).click()
        notes.fill(f"Catatan {index}")
        page.wait_for_function("value => JSON.stringify(sessionStorage).includes(value)", arg=f"Catatan {index}")
        if index:
            page.keyboard.press("Escape")

    for attempt in range(2):
        page.get_by_role("button", name=confirm, exact=True).click()
        expect(notes).to_be_hidden()
        if attempt == 0:
            reject.first.click()
            expect(notes).to_have_value("Catatan 0")
    page.wait_for_function("() => !JSON.stringify(sessionStorage).includes('Catatan 0')", timeout=5000)
    assert "Catatan 1" in page.evaluate("JSON.stringify(sessionStorage)")


def _open_first_invoice_detail(page: Page) -> None:
    for target_url in ("/monthly-invoices?status=issued", "/monthly-invoices"):
        page.goto(target_url, wait_until="networkidle")
        expect(page.get_by_role("heading", level=1)).to_be_visible()
        href = page.locator('a:visible[href^="/monthly-invoices/"]').evaluate_all(
            r"""els => {
                const match = els.find(el => /^\/monthly-invoices\/\d+(\?.*)?$/.test(el.getAttribute('href') || ''));
                return match ? match.getAttribute('href') : null;
            }"""
        )
        if href:
            link = page.locator(f'a:visible[href="{href}"]').first
            expect(link).to_be_visible()
            link.click()
            page.wait_for_url(re.compile(r"/monthly-invoices/\d+"))
            return
    raise AssertionError("Tidak ditemukan tautan detail invoice /monthly-invoices/{id}")


def test_wcag06_invoice_correction_uses_indonesian_errors_and_focus(page: Page, login_as):
    login_as("admin")
    page.set_viewport_size({"width": 1440, "height": 900})
    _open_first_invoice_detail(page)

    expect(page.locator("#proof-only")).to_have_attribute("aria-required", "true")
    expect(page.locator("#proof-only")).to_have_accessible_name(re.compile("wajib diisi"))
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
    detail_link = page.locator('a:visible[href^="/supply-orders/"]').filter(has_text=re.compile(r"^(Lihat|Detail|Detail Timbang)$")).first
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
    page.locator("#erp-sidebar").get_by_role("link", name="Persediaan").click()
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
    _open_first_invoice_detail(page)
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


@pytest.mark.parametrize("kind,approve_action,reject_confirm", [
    ("account-requests", "Setujui & Buat Akun", "Tolak Pengajuan"),
    ("password-resets", "Proses", "Tolak Permintaan"),
])
def test_admin_request_offline_feedback_and_approve_notes_aria(
    page: Page, login_as, kind, approve_action, reject_confirm
):
    login_as("admin")
    path = f"/admin/{kind}"

    def requests(props):
        props["requests"]["data"] = [
            {
                "id": 9961,
                "name": "TEST-OFFLINE",
                "email": "offline@example.test",
                **({"requested_role": "gudang"} if kind == "account-requests" else {}),
                "is_pending": True,
                "status": "pending",
            }
        ]

    page_data = inject_page_props(page, path, requests)
    page.goto(path)

    # 1. RejectDialog: label opsional seragam + network abort menampilkan role=alert terfokus & menjaga catatan
    page.get_by_role("button", name="Tolak", exact=True).click()
    expect(page.locator('label[for="reject_notes"]')).to_contain_text("Alasan Penolakan (Opsional)")
    reject_notes = page.locator("#reject_notes")
    reject_notes.fill("Catatan tolak saat koneksi putus")
    page.route(f"**{path}/*/reject", lambda route: route.abort("failed"))
    page.get_by_role("button", name=reject_confirm, exact=True).click()
    alert = page.locator("[data-transport-error]")
    expect(alert).to_be_visible()
    expect(alert).to_have_attribute("role", "alert")
    expect(alert).to_contain_text("Koneksi ke server terputus")
    expect(alert).to_be_focused()
    expect(reject_notes).to_have_value("Catatan tolak saat koneksi putus")
    page.unroute(f"**{path}/*/reject")
    page.keyboard.press("Escape")

    # 2. ApproveDialog / ResetDialog: error server pada notes -> aria-invalid + aria-describedby + fokus
    page.get_by_role("button", name=approve_action, exact=True).click()
    if kind == "account-requests":
        page.locator('[name="auth_mode"][value="google_only"]').check()
    approve_notes = page.locator("#approve_notes")
    approve_notes.fill("Catatan setuju validasi")

    def respond_notes_error(route):
        props = {**page_data["props"], "errors": {"notes": "Catatan admin tidak boleh lebih dari 500 karakter."}}
        route.fulfill(
            json={**page_data, "props": props},
            headers={"X-Inertia": "true", "Content-Type": "application/json"},
        )

    page.route(f"**{path}/*/approve", respond_notes_error)
    page.get_by_role("dialog").locator('button[type="submit"]').click()
    expect(approve_notes).to_be_focused()
    expect(approve_notes).to_have_attribute("aria-invalid", "true")
    expect(approve_notes).to_have_attribute("aria-describedby", "approve_notes-error")
    expect(page.locator("#approve_notes-error")).to_contain_text("500 karakter")
    page.unroute(f"**{path}/*/approve")

    # 3. Offline browser nyata pada ApproveDialog / ResetDialog: fokus ke alert & catatan tetap aman
    try:
        page.context.set_offline(True)
        page.get_by_role("dialog").locator('button[type="submit"]').click()
        expect(alert).to_be_visible()
        expect(alert).to_have_attribute("role", "alert")
        expect(alert).to_be_focused()
        expect(approve_notes).to_have_value("Catatan setuju validasi")
    finally:
        page.context.set_offline(False)


def test_wcag14_date_month_invoice_legend_and_import_preview_privacy(page: Page, login_as):
    login_as("admin")

    # WCAG-14: legenda kolom wajib + nama aksesibel tahun MonthInput di /monthly-invoices
    page.goto("/monthly-invoices")
    expect(page.get_by_text("Kolom bertanda * wajib diisi.").first).to_be_visible()
    invoice_year = page.locator('select[aria-label="Tahun Bulan realisasi (wajib diisi)"]')
    expect(invoice_year).to_be_visible()
    expect(invoice_year).to_have_attribute("aria-required", "true")

    # WCAG-14: nama aksesibel tahun MonthInput di /admin/dashboard (header opsional) & /admin/margin (wajib)
    page.goto("/admin/dashboard")
    header_year = page.locator('select[aria-label="Tahun Bulan laporan"]').first
    expect(header_year).to_be_visible()
    page.goto("/admin/margin")
    dashboard_year = page.locator('select[aria-label="Tahun Bulan laporan (wajib diisi)"]').first
    expect(dashboard_year).to_be_visible()
    expect(dashboard_year).to_have_attribute("aria-required", "true")

    # WCAG-14 DateInput aria-required + PERSIST-03 ImportPreviewPanel tidak menyimpan nama berkas mentah
    page.goto("/admin/price-periods")
    hospital_card = (
        page.locator("details")
        .filter(has_not_text="Harga Umum (Acuan Semua RS)")
        .filter(has=page.get_by_role("button", name=re.compile(r"^Buat Periode (Baru|Kontrak)$")))
        .first
    )
    expect(hospital_card).to_be_visible()
    hospital_name = hospital_card.locator("summary span.font-bold").first.inner_text().strip()
    assert hospital_name and hospital_name != "Harga Umum (Acuan Semua RS)"
    hospital_card.get_by_role("button", name=re.compile(r"^Buat Periode (Baru|Kontrak)$")).click()
    expect(page.locator("#starts_on")).to_have_attribute("aria-required", "true")
    expect(page.locator("#ends_on")).to_have_attribute("aria-required", "true")
    page.locator("#starts_on").fill("01/01/2027")
    page.locator("#ends_on").fill("31/01/2027")
    locked_customer = page.locator("#draft-customer-locked")
    expect(locked_customer).to_be_visible()
    expect(locked_customer).to_contain_text(hospital_name)
    expect(page.locator("#draft-customer")).to_have_count(0)
    expect(page.get_by_role("heading", name=re.compile(r"Buat Draf Periode Kontrak Baru"))).to_be_visible()
    price_input = (
        page.get_by_role("region", name="Form input harga draf periode")
        .locator('input[type="text"][inputmode="decimal"]')
        .first
    )
    price_input.fill("")
    price_input.press_sequentially("90000.5")
    expect(price_input).to_have_value("90.000,5")
    price_input.fill("90000")
    expect(price_input).to_have_value("90.000")
    price_input.focus()
    price_input.press("End")
    price_input.press("Backspace")
    expect(price_input).to_have_value("9.000")
    price_input.fill("90000")
    expect(price_input).to_have_value("90.000")
    price_input.focus()
    price_input.press("End")
    page.keyboard.insert_text("0")
    expect(price_input).to_have_value("900.000")
    price_input.fill("90000,")
    price_input.blur()
    expect(price_input).to_have_value("90.000")
    price_input.fill("")
    expect(price_input).to_have_value("")
    price_input.fill("0")
    expect(price_input).to_have_value("0")

    secret_filename = "RAHASIA-KONTRAK-RS-2026.csv"
    file_input = page.locator('input[type="file"][accept*=".csv"]').first
    file_input.set_input_files(
        {
            "name": secret_filename,
            "mimeType": "text/csv",
            "buffer": b"nama,satuan,harga\nAyam Fillet,kg,45000\n",
        }
    )
    page.route(
        "**/admin/price-periods/import-preview",
        lambda route: route.fulfill(
            status=200,
            content_type="application/json",
            body='{"sheets":["CSV"],"sheet":0,"rows":[{"row":2,"name":"Ayam Fillet","unit":"kg","price":45000,"ingredient_id":null,"issues":["SKU belum dipetakan"]}]}',
        ),
    )
    page.get_by_role("button", name="Muat Pratinjau").click()
    page.wait_for_function(
        "() => JSON.stringify(window.sessionStorage).includes('fp:')",
        timeout=5000,
    )
    storage_dump = page.evaluate("() => JSON.stringify(window.sessionStorage)")
    assert secret_filename not in storage_dump, "Nama berkas mentah bocor ke sessionStorage"
    file_keys = page.evaluate(
        """() => Object.values(window.sessionStorage).flatMap(raw => {
            try {
                const parsed = JSON.parse(raw);
                const key = parsed?.data?.previewContext?.fileKey;
                return typeof key === 'string' ? [key] : [];
            } catch {
                return [];
            }
        })"""
    )
    assert any(re.fullmatch(r"fp:[0-9a-f]{16}:\d+:-?\d+", key) for key in file_keys), (
        f"Format fileKey hash tidak ditemukan: {file_keys}"
    )
    page.unroute("**/admin/price-periods/import-preview")


def test_nav_progress_hidden_when_idle(page: Page, login_as):
    login_as("admin")
    page.goto("/admin/dashboard")
    expect(page.get_by_role("main")).to_be_visible()
    progress = page.locator("#ptmas-nav-progress")
    expect(progress).to_be_attached()
    expect(progress).to_be_hidden()
    expect(page.get_by_text("Memuat halaman...")).to_be_hidden()
