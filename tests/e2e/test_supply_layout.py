import json
import re
from datetime import date, timedelta
from urllib.parse import parse_qs, urlsplit

import pytest
from playwright.sync_api import Page, expect


def check_layout(page: Page) -> None:
    expect(page.get_by_role("main")).to_be_visible()
    for width, height in [(1440, 900), (1245, 930), (1024, 768), (768, 1024), (360, 800), (390, 844)]:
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
    page.wait_for_url(re.compile(r"/supply-orders/\d+"))
    amount = page.get_by_role("spinbutton", name=re.compile("^Jumlah timbang")).first
    review = page.get_by_role("button", name="Tinjau Hasil Timbang")
    if role == "admin":
        expect(page.get_by_role("link", name=re.compile("Lihat Draf Nota"))).to_be_visible()
        expect(page.get_by_role("link", name=re.compile("Cetak Nota Final|Lanjut ke Invoice"))).to_have_count(0)
    else:
        expect(page.get_by_role("columnheader", name="Harga Jual Kontrak")).to_have_count(0)
        expect(page.get_by_role("columnheader", name="Est. Biaya Satuan")).to_have_count(0)
    expect(amount).to_have_value("")
    review.click()
    expect(amount).to_be_focused()
    expect(page.get_by_role("dialog")).to_have_count(0)
    amount.fill("1.03")
    if page.get_by_role("spinbutton", name=re.compile("^Jumlah timbang")).count() > 1:
        page.get_by_role("button", name=re.compile(r"^Sesuai PO \(\d+ kosong\)$")).click()
    else:
        expect(page.get_by_role("button", name="Semua Baris Terisi", exact=True)).to_be_disabled()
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
        page.get_by_role("tab", name="Rekonsiliasi & Laporan", exact=True).click()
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
    if tab == "nota":
        tabs_nav = page.get_by_role("navigation", name="Tab Belanja, Nota Harian, dan Invoice Bulanan")
        expect(tabs_nav.locator('a[aria-current="page"]')).to_contain_text("Nota Harian")
        expect(tabs_nav.locator('a[aria-current="page"]')).to_be_in_viewport(ratio=1)
    else:
        expect(page.get_by_role("heading", level=1)).to_have_text("Antrean Timbang & Pengiriman RS")
        tabs_nav = page.get_by_role("navigation", name="Tab Belanja, Nota Harian, dan Invoice Bulanan")
        expect(tabs_nav.locator('a[aria-current="page"]')).to_have_count(0)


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
        page.wait_for_url(re.compile(r"/order-intakes(?:\?|$)"))
        expect(page.get_by_text(re.compile(r"Draf tinjauan(?: PO)? tersimpan \(v\d+\)")).first).to_be_visible()
        stale.get_by_role("button", name="Simpan Draf Tinjauan", exact=True).click()
        expect(stale.get_by_text("Konflik Versi Draf Tinjauan", exact=True)).to_be_visible()
        expect(other_quantity).to_have_value("13")
        stale.get_by_role("button", name="Muat Ulang Data Terbaru", exact=True).click()
        expect(other_quantity).to_have_value(saved)
    finally:
        stale.close()


def test_admin_dashboard_prioritas_cards_and_no_top_flow_tabs(page: Page, login_as):
    login_as("admin")
    page.set_viewport_size({"width": 1245, "height": 930})
    page.goto("/admin/dashboard")
    page.evaluate("document.fonts.ready")

    heading = page.get_by_role("heading", level=1, name="Beranda Pemilik", exact=True)
    expect(heading).to_be_visible()
    expect(page.get_by_role("navigation", name="Alur kerja utama Admin")).to_have_count(0)
    expect(page.get_by_role("link", name=re.compile(r"^Lanjutkan:"))).to_have_count(0)

    # 4-KPI strip & unified RS performance visible without buried accordion
    expect(page.locator('section[aria-label^="Ringkasan eksekutif"]')).to_be_visible()
    expect(page.get_by_role("heading", name="Performa per Rumah Sakit")).to_be_visible()
    expect(page.get_by_text("Analitik Lengkap, Perbandingan Harga & Biaya Lain")).to_have_count(0)
    expect(page.get_by_role("link", name="Buka Analitik Margin & Biaya Lain")).to_be_visible()

    cards_nav = page.get_by_role("navigation", name="Tahap operasional hari ini")
    expect(cards_nav).to_be_visible()
    cards = cards_nav.locator("a[data-dashboard-flow-card]")
    expect(cards).to_have_count(4)

    expected = [
        ("po_masuk", "Pesanan (PO) Masuk", "/order-intakes"),
        ("belanja", "Belanja & Packing", "/shopping-list"),
        ("nota", "Nota Harian", "/supply-orders?tab=nota"),
        ("invoice", "Invoice Bulanan", "/monthly-invoices?billing_period="),
    ]
    boxes = []
    for index, (key, label, href_prefix) in enumerate(expected):
        card = cards.nth(index)
        expect(card).to_have_attribute("data-dashboard-flow-card", key)
        expect(card).to_contain_text(label)
        expect(card.locator(f'[data-flow-count="{key}"]')).to_be_visible()
        href = card.get_attribute("href") or ""
        assert href.startswith(href_prefix), f"{key} href mismatch: {href}"
        box = card.bounding_box()
        assert box is not None
        boxes.append(box)

    # All 4 priority cards sit on a single desktop row at 1245x930
    first_top = boxes[0]["y"]
    for idx, box in enumerate(boxes):
        assert abs(box["y"] - first_top) <= 2, f"Card {idx} wrapped to another row at 1245x930: {boxes}"
        if idx > 0:
            assert box["x"] > boxes[idx - 1]["x"]

    # The current dashboard prioritizes the active queue before the 4 cards.
    queue_heading = page.locator("#review-queue-heading")
    expect(queue_heading).to_be_visible()
    queue_box = queue_heading.bounding_box()
    assert queue_box is not None and queue_box["y"] + queue_box["height"] < boxes[0]["y"]

    check_layout(page)

    # Clicking a priority card navigates cleanly
    page.set_viewport_size({"width": 1245, "height": 930})
    cards.nth(1).click()
    page.wait_for_url(re.compile(r"/shopping-list(?:\?|$)"))


def test_admin_margin_three_tabs_inline_rs_and_form_errors(page: Page, login_as):
    login_as("admin")
    page.set_viewport_size({"width": 1280, "height": 860})
    page.goto("/admin/margin?period=2026-12")
    page.evaluate("document.fonts.ready")

    expect(page.get_by_role("heading", level=1, name="Analitik Margin & BI", exact=True)).to_be_visible()
    for tab_label in ("Grafik & Margin", "Rekonsiliasi & Laporan", "Risiko Harga & Biaya Lain"):
        expect(page.get_by_role("tab", name=tab_label, exact=True)).to_be_visible()
    expect(page.get_by_text("Analitik Lengkap, Perbandingan Harga & Biaya Lain")).to_have_count(0)

    # Filter RS chip & 1-click Reset Filter
    rs_select = page.locator("#dashboard-rs-filter")
    first_rs_value = rs_select.locator('option:not([value=""])').first.get_attribute("value")
    if first_rs_value:
        rs_select.select_option(first_rs_value)
        page.wait_for_url(re.compile(rf"[?&]customer_id={re.escape(first_rs_value)}(?:&|$)"))
        expect(page.get_by_role("button", name="Reset Filter", exact=True)).to_be_visible()
        page.get_by_role("button", name="Reset Filter", exact=True).click()
        page.wait_for_function("() => !window.location.search.includes('customer_id=')", timeout=5000)

    # Inline RS drilldown + keyboard arrow tabs + aria-controls match panel id
    rs_card = page.locator('section[aria-label^="Performa per Rumah Sakit"] button[aria-expanded]').first
    if rs_card.count() > 0:
        rs_card.click()
        inline_panel = page.locator('[data-hospital-inline-panel="true"]')
        expect(inline_panel).to_be_visible()
        items_tab = inline_panel.get_by_role("tab").first
        items_tab.focus()
        page.keyboard.press("ArrowRight")
        second_tab = inline_panel.get_by_role("tab").nth(1)
        expect(second_tab).to_have_attribute("aria-selected", "true")
        panel_id = second_tab.get_attribute("aria-controls")
        assert panel_id and inline_panel.locator(f"#{panel_id}").is_visible()

    # Verify marginTab aria-controls links to visible panel id & discrepancy option uses over_weight
    overview_tab = page.get_by_role("tab", name="Grafik & Margin", exact=True)
    overview_panel_id = overview_tab.get_attribute("aria-controls")
    assert overview_panel_id and page.locator(f"#{overview_panel_id}").is_visible()
    discrepancy_select = page.locator('select[aria-label="Filter status selisih"]')
    if discrepancy_select.count() > 0:
        assert discrepancy_select.locator('option[value="over_weight"]').count() == 1

    # Inline validation error on empty expense submission AND invalid DateInput text blocks ConfirmDialog
    page.get_by_role("tab", name="Risiko Harga & Biaya Lain", exact=True).click()
    page.locator("#admin-expense_date").fill("31/02/2026")
    page.locator("#admin-description").fill("Uji tanggal tidak valid")
    page.locator("#admin-amount").fill("50000")
    page.get_by_role("button", name="Simpan Biaya Lain", exact=True).click()
    expect(page.locator("#err-expense_date")).to_be_visible()
    expect(page.get_by_role("dialog")).to_have_count(0)
    page.locator("#admin-description").fill("")
    page.locator("#admin-amount").fill("")
    page.get_by_role("button", name="Simpan Biaya Lain", exact=True).click()
    expect(page.locator("#err-description")).to_be_visible()
    expect(page.locator("#err-amount")).to_be_visible()
    check_layout(page)


@pytest.mark.parametrize("width", [390, 1440])
def test_login_logo_motion_respects_preferences(page: Page, width: int):
    page.set_viewport_size({"width": width, "height": 844})
    page.emulate_media(reduced_motion="no-preference")
    page.goto("/login")
    logo = page.locator(".login-brand img:visible")
    expect(logo).to_have_css("animation-name", "login-float")
    expect(logo).not_to_have_css("transform", "none")
    page.wait_for_function("""
        () => {
            const logo = [...document.querySelectorAll('.login-brand img')].find(img => img.offsetWidth);
            return new DOMMatrix(getComputedStyle(logo).transform).m42 < -4;
        }
    """, timeout=5000)
    if width >= 1024:
        expect(page.locator(".login-fleet")).to_have_css("animation-name", "login-pan")
    page.emulate_media(reduced_motion="reduce")
    expect(logo).to_have_css("animation-name", "none")


def test_portal_history_pages_and_invoice_fit_mobile(page: Page, login_as):
    login_as("customer")
    page.set_viewport_size({"width": 390, "height": 844})

    def eleven_orders(props):
        first = props["orders"][0]
        props["orders"] = [dict(first, id=i, order_number=f"TEST-PO-{i:02d}", order_date=f"2026-12-{12-i:02d}", delivery_date="2026-12-20") for i in range(1, 12)]

    _inject_document_props(page, "**/portal/orders", eleven_orders)
    page.goto("/portal/orders")
    rows = page.locator("main").get_by_text(re.compile(r"^TEST-PO-")).filter(visible=True)
    expect(rows).to_have_count(10)
    expect(rows.first).to_have_text("TEST-PO-01")
    page.get_by_role("button", name="Berikutnya").click()
    expect(rows).to_have_count(1)
    expect(rows.first).to_have_text("TEST-PO-11")
    page.get_by_role("button", name="Sebelumnya").click()
    page.locator("main select").filter(has=page.locator('option[value="asc"]')).select_option("asc")
    expect(rows.first).to_have_text("TEST-PO-11")
    page.locator("#order-date").fill("05/12/2026")
    expect(rows).to_have_count(1)
    expect(rows.first).to_have_text("TEST-PO-07")
    page.get_by_role("link", name="Kembali ke Dashboard").click()
    expect(page).to_have_url(re.compile(r"/portal/dashboard$"))
    for path in ["/portal/orders", "/portal/invoices", "/portal/catalog", "/portal/orders/create"]:
        page.goto(path)
        expect(page.get_by_role("main")).to_be_visible()
        page.wait_for_function("document.documentElement.scrollWidth <= 390", timeout=3000)


def test_portal_dashboard_mobile_cards_at_390(page: Page, login_as):
    login_as("customer")
    page.set_viewport_size({"width": 390, "height": 844})
    page.goto("/portal/dashboard")
    page.evaluate("document.fonts.ready")
    expect(page.locator("dl")).to_be_visible()
    expect(page.get_by_text("Pengiriman Selesai", exact=True)).to_be_visible()
    expect(page.get_by_text("Menunggu Verifikasi", exact=True)).to_have_count(0)
    expect(page.get_by_role("link", name="Lihat Semua Pesanan")).to_be_visible()
    expect(page.locator("table:visible")).to_have_count(0)
    page.wait_for_function("document.documentElement.scrollWidth <= 390", timeout=3000)

    # Pastikan tab Integrasi SIMRS sudah dihapus di halaman Kirim Pesanan
    page.goto("/portal/orders/create")
    expect(page.locator("button[aria-pressed]", has_text="Unggah Berkas PO")).to_be_visible()
    expect(page.locator("button[aria-pressed]", has_text="Tempel Teks WA")).to_be_visible()
    expect(page.get_by_text("SIMRS")).to_have_count(0)


def test_admin_operational_compact_stepper_below_title_and_mobile_reachable(page: Page, login_as):
    login_as("admin")
    stages = [
        ("/shopping-list", "Belanja & Packing"),
        ("/supply-orders?tab=nota", "Nota Harian"),
        ("/monthly-invoices", "Invoice Bulanan"),
    ]
    for path, active_label in stages:
        page.set_viewport_size({"width": 1245, "height": 930})
        page.goto(path)
        page.evaluate("document.fonts.ready")

        heading = page.get_by_role("heading", level=1).first
        tabs_nav = page.get_by_role("navigation", name="Tab Belanja, Nota Harian, dan Invoice Bulanan")
        expect(heading).to_be_visible()
        expect(tabs_nav).to_be_visible()

        h1_box = heading.bounding_box()
        nav_box = tabs_nav.bounding_box()
        assert h1_box is not None and nav_box is not None
        assert nav_box["y"] > h1_box["y"], f"Tab bar must sit below h1 on {path}"
        expect(tabs_nav.locator("a")).to_have_count(3)

        active_link = tabs_nav.locator('a[aria-current="page"]')
        expect(active_link).to_have_count(1)
        expect(active_link).to_contain_text(active_label)

        for width, height in [(360, 800), (390, 844)]:
            page.set_viewport_size({"width": width, "height": height})
            page.wait_for_function(
                "document.documentElement.scrollWidth <= window.innerWidth",
                timeout=3000,
            )
            expect(active_link).to_be_in_viewport(ratio=1)

    first_tab = page.get_by_role("navigation", name="Tab Belanja, Nota Harian, dan Invoice Bulanan").locator("a").first
    first_tab.scroll_into_view_if_needed()
    first_tab.click()
    page.wait_for_url(re.compile(r"/shopping-list(?:\?|$)"))


def test_gudang_does_not_see_admin_operational_stepper(page: Page, login_as):
    login_as("gudang")
    for path in ["/shopping-list", "/supply-orders"]:
        page.goto(path)
        expect(page.get_by_role("main")).to_be_visible()
        expect(page.get_by_role("navigation", name="Alur kerja utama Admin")).to_have_count(0)


@pytest.mark.parametrize("width,height", [(1440, 900), (390, 844)])
def test_order_intake_back_link_preserves_whitelisted_query(page: Page, login_as, width: int, height: int):
    login_as("admin")
    page.set_viewport_size({"width": width, "height": height})

    # 1. Pencarian spesifik + status (R4-02), lalu simpan draf & reload browser
    origin_url = "/order-intakes?search=TEST-R4-02-PO-007&status=needs_review"
    page.goto(origin_url)
    expect(page.locator("td:visible, p:visible", has_text="TEST-R4-02-PO-007").first).to_be_visible()

    page.locator('a:visible', has_text="Tinjau Pesanan").first.click()
    page.wait_for_url(re.compile(r"/order-intakes/\d+/review\?"))
    review_qs = parse_qs(urlsplit(page.url).query)
    assert review_qs.get("search") == ["TEST-R4-02-PO-007"]
    assert review_qs.get("status") == ["needs_review"]

    review_path = page.url.split("/", 3)[3]
    page.get_by_role("button", name="Simpan Draf Tinjauan", exact=True).click()
    page.wait_for_url(re.compile(r"/order-intakes\?"))
    expect(page.get_by_text(re.compile(r"Draf tinjauan(?: PO)? tersimpan \(v\d+\)")).first).to_be_visible()
    back_qs = parse_qs(urlsplit(page.url).query)
    assert back_qs.get("search") == ["TEST-R4-02-PO-007"]
    assert back_qs.get("status") == ["needs_review"]
    expect(page.locator("#intake-search")).to_have_value("TEST-R4-02-PO-007")

    page.locator('a:visible', has_text="Tinjau Pesanan").first.click()
    page.wait_for_url(re.compile(r"/order-intakes/\d+/review\?"))
    page.reload()
    reloaded_qs = parse_qs(urlsplit(page.url).query)
    assert reloaded_qs.get("search") == ["TEST-R4-02-PO-007"]
    assert reloaded_qs.get("status") == ["needs_review"]

    page.get_by_role("link", name="Kembali ke Antrean Pesanan").click()
    page.wait_for_url(re.compile(r"/order-intakes\?"))
    back_qs = parse_qs(urlsplit(page.url).query)
    assert back_qs.get("search") == ["TEST-R4-02-PO-007"]
    assert back_qs.get("status") == ["needs_review"]
    expect(page.locator("#intake-search")).to_have_value("TEST-R4-02-PO-007")

    # 2. Akses langsung tanpa query tetap fallback ke /order-intakes polos, dan param eksternal dibuang
    direct_path = "/" + review_path.split("?", 1)[0]
    page.goto(direct_path + "?return=https://evil.example/phish")
    back_link = page.get_by_role("link", name="Kembali ke Antrean Pesanan")
    assert (back_link.get_attribute("href") or "") == "/order-intakes"

    # 3. Paginasi 51+ PO (page > 1) ikut dipertahankan (desktop)
    if width >= 768:
        page.goto("/order-intakes?status=needs_review&page=2")
        expect(page.get_by_role("navigation", name="Navigasi halaman")).to_be_visible()
        page.locator('a:visible', has_text="Tinjau Pesanan").first.click()
        page.wait_for_url(re.compile(r"/order-intakes/\d+/review\?"))
        assert parse_qs(urlsplit(page.url).query).get("page") == ["2"]
        page.get_by_role("link", name="Kembali ke Antrean Pesanan").click()
        page.wait_for_url(re.compile(r"/order-intakes\?"))
        assert parse_qs(urlsplit(page.url).query).get("page") == ["2"]
        assert parse_qs(urlsplit(page.url).query).get("status") == ["needs_review"]


def _inject_document_props(page: Page, pattern: str, update) -> None:
    def modify(route):
        if route.request.resource_type != "document":
            return route.continue_()
        response = route.fetch()
        html = response.text()
        match = re.search(r'<script data-page="app" type="application/json">(.*?)</script>', html, re.S)
        assert match
        payload = json.loads(match[1])
        update(payload["props"])
        content = json.dumps(payload).replace("<", r"\u003c")
        route.fulfill(response=response, body=html[:match.start(1)] + content + html[match.end(1):])

    page.route(pattern, modify)


def test_operasional_dashboard_and_supply_orders_hide_margin(page: Page, login_as):
    pageerrors: list[str] = []
    page.on("pageerror", lambda err: pageerrors.append(str(err)))

    login_as("operasional")
    expect(page.get_by_role("heading", level=1, name="Beranda Admin", exact=True)).to_be_visible()
    for forbidden in (
        "Estimasi Laba Bersih",
        "Estimasi Laba Kotor",
        "Est. Laba Bersih",
        "Est. Laba & Margin",
        "Lengkapi harga beli",
        "Analitik Lengkap, Perbandingan Harga & Biaya Lain",
        "Catat Biaya Lain",
    ):
        expect(page.get_by_text(forbidden)).to_have_count(0)

    page.goto("/supply-orders")
    expect(page.get_by_role("main")).to_be_visible()
    expect(page.get_by_role("columnheader", name="Est. Margin")).to_have_count(0)

    detail_hrefs = page.locator('a:visible[href*="/supply-orders/"]').evaluate_all(
        "els => els.map(el => el.getAttribute('href') || '')"
    )
    detail_path = next(
        (urlsplit(h).path for h in detail_hrefs if re.fullmatch(r"/supply-orders/\d+", urlsplit(h).path)),
        None,
    )
    assert detail_path is not None, f"Tidak ada tautan detail pesanan di /supply-orders: {detail_hrefs}"
    page.goto(detail_path)
    expect(page.get_by_role("columnheader", name="Est. Biaya Satuan")).to_have_count(0)
    expect(page.get_by_text("Estimasi HPP (Pilot)")).to_have_count(0)
    expect(page.get_by_text("Estimasi Laba Kotor")).to_have_count(0)

    assert pageerrors == [], f"JS pageerror untuk admin operasional: {pageerrors}"


def test_admin_margin_no_horizontal_overflow_at_360(page: Page, login_as):
    login_as("admin")
    page.set_viewport_size({"width": 360, "height": 800})
    response = page.goto("/admin/margin?period=2026-12")
    assert response and response.status == 200
    page.evaluate("document.fonts.ready")
    page.wait_for_function("document.documentElement.scrollWidth <= 360", timeout=3000)


def test_nota_harian_single_hospital_search_preserves_customer_id_on_invoice_cta(page: Page, login_as):
    login_as("admin")

    def single_hospital_nota(props):
        props["canViewFinancials"] = True
        props["canViewMargin"] = True
        props["filters"] = {"status": "", "tab": "nota", "search": "RS Kasih", "customer_id": ""}
        props["orders"] = [
            {
                "id": 9901,
                "order_number": "SO-TEST-R401",
                "nota_number": "NT-TEST-R401",
                "customer_id": 17,
                "customer_name": "RS Kasih Ibu Uji",
                "external_po_number": "PO-TEST-R401",
                "source_type": "text",
                "order_date": "2026-12-28",
                "delivery_date": "2026-12-28",
                "realization_date": "2026-12-28",
                "status": "delivered",
                "items_count": 1,
                "total_sell_amount": 100000,
                "has_pending_revision": False,
            }
        ]
        props["pagination"] = None

    _inject_document_props(page, "**/supply-orders?tab=nota*", single_hospital_nota)
    page.goto("/supply-orders?tab=nota&search=RS%20Kasih")

    invoice_cta = page.get_by_role("link", name="Lanjut ke Invoice")
    expect(invoice_cta).to_be_visible()
    assert parse_qs(urlsplit(invoice_cta.get_attribute("href") or "").query).get("customer_id") == ["17"]

    tabs_nav = page.get_by_role("navigation", name="Tab Belanja, Nota Harian, dan Invoice Bulanan")
    invoice_tab = tabs_nav.get_by_role("link", name=re.compile("Invoice Bulanan"))
    assert parse_qs(urlsplit(invoice_tab.get_attribute("href") or "").query).get("customer_id") == ["17"]


def test_customer_order_show_always_links_to_monthly_invoices(page: Page, login_as):
    login_as("customer")
    page.goto("/portal/orders")
    expect(page.get_by_role("main")).to_be_visible()
    order_links = page.locator('main a:visible[href*="/portal/orders/"]').filter(
        has_not=page.locator('[href$="/create"]')
    )
    expect(order_links.first).to_be_visible()
    hrefs = order_links.evaluate_all("els => els.map(el => el.getAttribute('href') || '')")
    href = next(
        (urlsplit(h).path for h in hrefs if re.fullmatch(r"/portal/orders/\d+", urlsplit(h).path)),
        None,
    )
    assert href is not None, f"Tidak ada tautan detail pesanan di /portal/orders: {hrefs}"

    page.goto("/portal/dashboard")
    page.locator('main a:visible[href*="?from=dashboard"][href*="/portal/orders/"]').first.click()
    page.get_by_role("link", name="Kembali ke Dashboard").click()
    expect(page).to_have_url(re.compile(r"/portal/dashboard$"))

    def mark_invoiced(props):
        props["order"]["invoice_number"] = "INV-202612-0001"
        props["order"]["invoice_pdf_url"] = "/portal/invoices/1/pdf"

    _inject_document_props(page, f"**{href}", mark_invoiced)
    page.goto(href)
    expect(page.get_by_role("link", name="Kembali ke Riwayat")).to_have_attribute("href", "/portal/orders")
    monthly_link = page.locator("main").get_by_role("link", name="Invoice Bulanan")
    expect(monthly_link).to_be_visible()
    expect(monthly_link).to_have_attribute("href", "/portal/invoices")
