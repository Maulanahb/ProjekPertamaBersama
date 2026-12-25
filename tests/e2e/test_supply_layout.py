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


@pytest.mark.parametrize("path", ["/admin/dashboard", "/admin/margin?period=2026-12"])
def test_admin_dashboard_prioritas_cards_and_no_top_flow_tabs(page: Page, login_as, path: str):
    login_as("admin")
    page.set_viewport_size({"width": 1245, "height": 930})
    page.goto(path)
    page.evaluate("document.fonts.ready")

    heading = page.get_by_role("heading", level=1, name="Beranda Admin", exact=True)
    expect(heading).to_be_visible()
    expect(page.get_by_role("navigation", name="Alur kerja utama Admin")).to_have_count(0)
    expect(page.get_by_role("link", name=re.compile(r"^Lanjutkan:"))).to_have_count(0)
    expect(page.get_by_role("main")).not_to_contain_text("hari ini di atas")

    cards_nav = page.get_by_role("navigation", name="Tahap operasional hari ini")
    expect(cards_nav).to_be_visible()
    cards = cards_nav.locator("a[data-dashboard-flow-card]")
    expect(cards).to_have_count(5)

    expected = [
        ("po_masuk", "PO Masuk", "/order-intakes"),
        ("belanja", "Belanja", "/shopping-list"),
        ("timbang", "Timbang", "/supply-orders?tab=timbang"),
        ("nota", "Nota Harian", "/supply-orders?tab=nota"),
        ("invoice", "Invoice", "/monthly-invoices?billing_period="),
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

    # All 5 priority cards must sit on a single desktop row at 1245x930
    count_tops = cards_nav.locator("[data-flow-count]").evaluate_all(
        "elements => elements.map(element => element.getBoundingClientRect().top)"
    )
    assert len(count_tops) == 5 and max(count_tops) - min(count_tops) <= 2
    first_top = boxes[0]["y"]
    for idx, box in enumerate(boxes):
        assert abs(box["y"] - first_top) <= 2, f"Card {idx} wrapped to another row at 1245x930: {boxes}"
        if idx > 0:
            assert box["x"] > boxes[idx - 1]["x"]

    expect(cards.nth(0)).to_contain_text("Semua perlu ditinjau")
    expect(cards.nth(0)).to_contain_text("baru ")
    expect(cards.nth(4)).to_contain_text("Nota siap ditagih RS aktif")

    # Priority queue sits close below the 5 cards and shortcuts + analytics remain available
    queue_heading = page.locator("#review-queue-heading")
    expect(queue_heading).to_be_visible()
    queue_box = queue_heading.bounding_box()
    assert queue_box is not None and queue_box["y"] > boxes[0]["y"] + boxes[0]["height"]
    expect(page.get_by_role("link", name="Beranda Gudang")).to_be_visible()
    expect(page.get_by_role("link", name="Periode Harga")).to_be_visible()
    expect(page.get_by_role("tab", name="Ringkasan & Grafik")).to_be_visible()

    check_layout(page)

    # Clicking a priority card navigates cleanly
    page.set_viewport_size({"width": 1245, "height": 930})
    cards.nth(1).click()
    page.wait_for_url(re.compile(r"/shopping-list(?:\?|$)"))


def test_admin_operational_compact_stepper_below_title_and_mobile_reachable(page: Page, login_as):
    login_as("admin")
    stages = [
        ("/order-intakes", "po_masuk"),
        ("/shopping-list", "belanja"),
        ("/supply-orders?tab=timbang", "timbang"),
        ("/supply-orders?tab=nota", "nota"),
        ("/monthly-invoices", "invoice"),
    ]
    for path, active_key in stages:
        page.set_viewport_size({"width": 1245, "height": 930})
        page.goto(path)
        page.evaluate("document.fonts.ready")

        heading = page.get_by_role("heading", level=1).first
        flow = page.get_by_role("navigation", name="Alur kerja utama Admin")
        expect(heading).to_be_visible()
        expect(flow).to_be_visible()

        h1_box = heading.bounding_box()
        flow_box = flow.bounding_box()
        assert h1_box is not None and flow_box is not None
        assert flow_box["y"] > h1_box["y"], f"Stepper must sit below h1 on {path}"
        assert flow_box["height"] < 72, f"Stepper should stay compact on {path}: {flow_box['height']}px"

        expect(flow.locator("a")).to_have_count(5)
        expect(flow.locator("p")).to_have_count(0)
        expect(flow.get_by_role("link", name=re.compile(r"^Lanjutkan:"))).to_have_count(0)

        active_link = flow.locator('a[aria-current="page"]')
        expect(active_link).to_have_count(1)
        expect(active_link.locator(f'[data-flow-count="{active_key}"]')).to_be_visible()
        bg = active_link.evaluate("el => getComputedStyle(el).backgroundColor")
        assert bg == "rgb(62, 104, 168)", f"Expected PT MAS primary blue on active stage {active_key}, got {bg}"

        # Mobile: active step stays in viewport, no page horizontal overflow, all 5 links reachable
        for width, height in [(360, 800), (390, 844)]:
            page.set_viewport_size({"width": width, "height": height})
            page.wait_for_function(
                "document.documentElement.scrollWidth <= window.innerWidth",
                timeout=3000,
            )
            expect(active_link).to_be_in_viewport(ratio=1)

    # From /monthly-invoices on mobile, scrolling first step into view and clicking navigates to PO Masuk
    first_step = page.get_by_role("navigation", name="Alur kerja utama Admin").locator("a").first
    first_step.scroll_into_view_if_needed()
    first_step.click()
    page.wait_for_url(re.compile(r"/order-intakes(?:\?|$)"))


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
    expect(page.get_by_text(re.compile(r"Draf tinjauan tersimpan \(v\d+\)"))).to_be_visible()
    page.reload()
    reloaded_qs = parse_qs(urlsplit(page.url).query)
    assert reloaded_qs.get("search") == ["TEST-R4-02-PO-007"]
    assert reloaded_qs.get("status") == ["needs_review"]

    page.get_by_role("link", name="Kembali ke Antrean PO").click()
    page.wait_for_url(re.compile(r"/order-intakes\?"))
    back_qs = parse_qs(urlsplit(page.url).query)
    assert back_qs.get("search") == ["TEST-R4-02-PO-007"]
    assert back_qs.get("status") == ["needs_review"]
    expect(page.locator("#intake-search")).to_have_value("TEST-R4-02-PO-007")

    # 2. Akses langsung tanpa query tetap fallback ke /order-intakes polos, dan param eksternal dibuang
    direct_path = "/" + review_path.split("?", 1)[0]
    page.goto(direct_path + "?return=https://evil.example/phish")
    back_link = page.get_by_role("link", name="Kembali ke Antrean PO")
    assert (back_link.get_attribute("href") or "") == "/order-intakes"

    # 3. Paginasi 51+ PO (page > 1) ikut dipertahankan (desktop)
    if width >= 768:
        page.goto("/order-intakes?status=needs_review&page=2")
        expect(page.get_by_role("navigation", name="Navigasi halaman")).to_be_visible()
        page.locator('a:visible', has_text="Tinjau Pesanan").first.click()
        page.wait_for_url(re.compile(r"/order-intakes/\d+/review\?"))
        assert parse_qs(urlsplit(page.url).query).get("page") == ["2"]
        page.get_by_role("link", name="Kembali ke Antrean PO").click()
        page.wait_for_url(re.compile(r"/order-intakes\?"))
        assert parse_qs(urlsplit(page.url).query).get("page") == ["2"]
        assert parse_qs(urlsplit(page.url).query).get("status") == ["needs_review"]
