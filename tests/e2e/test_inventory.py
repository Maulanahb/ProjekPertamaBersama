import re
from uuid import uuid4

import pytest
from playwright.sync_api import Page, expect

FORBIDDEN_PRICE_KEYS = {
    "standard_price",
    "selling_price",
    "unit_price",
    "cost_price",
    "unit_cost_price",
    "subtotal_cost",
    "total_cost_amount",
    "total_sell_amount",
    "total_amount",
    "margin_amount",
    "po_unit_price",
    "has_price_discrepancy",
    "monthly_invoice_id",
    "invoice_number",
    "unbilled_nota",
}


def assert_no_forbidden_keys(node, forbidden: set[str], path: str = "props") -> None:
    if isinstance(node, dict):
        for key, value in node.items():
            assert key not in forbidden, f"Kunci khusus Admin '{key}' bocor di {path}.{key}"
            assert_no_forbidden_keys(value, forbidden, f"{path}.{key}")
    elif isinstance(node, list):
        for idx, item in enumerate(node):
            assert_no_forbidden_keys(item, forbidden, f"{path}[{idx}]")


def test_admin_catalog_import(page: Page, login_as):
    login_as("admin")
    with page.expect_response("**/ingredients") as catalog:
        page.goto("/ingredients")
    expect(page.get_by_role("heading", name="Master Data Bahan Baku")).to_be_visible()
    expect(page.get_by_title("Impor bahan baku dari berkas CSV")).to_be_visible()
    assert page.request.get("/ingredients/import/template").status == 200
    body = catalog.value.text()
    assert "standard_price" in body


def test_operasional_catalog_and_warehouse_isolation(page: Page, login_as):
    login_as("operasional")
    menu = page.get_by_role("navigation", name="Menu modul")
    expect(menu.get_by_role("link", name="Pembelian Bahan Baku")).to_have_count(0)
    expect(menu.get_by_role("link", name="Persediaan")).to_have_count(0)
    with page.expect_response("**/ingredients") as ops_catalog:
        menu.get_by_role("link", name="Katalog Bahan (SKU)").click()
    expect(page.get_by_role("heading", name="Master Data Bahan Baku")).to_be_visible()
    expect(page.get_by_title("Impor bahan baku dari berkas CSV")).to_be_visible()
    assert page.request.get("/ingredients/import/template").status == 200
    ops_props = ops_catalog.value.json()["props"]
    assert_no_forbidden_keys(
        ops_props,
        {"current_stock", "minimum_stock", "is_out_of_stock", "is_low_stock", "stock_deficit", "criticalCount", "standard_price"},
    )
    expect(page.get_by_label("Kondisi stok")).to_have_count(0)
    expect(page.get_by_role("columnheader", name="Stok Saat Ini")).to_have_count(0)
    assert page.request.get("/material-receipts/create").status == 403
    assert page.request.get("/material-receipts").status == 403
    assert page.request.get("/reports/inventory").status == 403
    assert page.request.get("/admin/price-periods/purchase-reference").status == 403


def test_warehouse_inventory_and_buy_price_visibility(page: Page, login_as):
    login_as("gudang")
    menu = page.get_by_role("navigation", name="Menu modul")
    with page.expect_response("**/ingredients") as catalog:
        menu.get_by_role("link", name="Persediaan").click()
    expect(page.get_by_role("heading", name="Master Data Bahan Baku")).to_be_visible()
    expect(page.get_by_title("Impor bahan baku dari berkas CSV")).to_be_hidden()
    catalog_props = catalog.value.json()["props"]
    ingredients = catalog_props["ingredients"]["data"]
    assert ingredients, "Siapkan katalog uji yang berisi bahan dengan harga beli."
    for row in ingredients:
        assert "standard_price" not in row
        assert "selling_price" not in row
    assert_no_forbidden_keys(catalog_props, FORBIDDEN_PRICE_KEYS)
    assert page.request.get("/ingredients/import/template").status == 403

    inv_tabs = page.get_by_role("navigation", name="Navigasi Persediaan")
    inv_tabs.get_by_role("link", name="Kartu Stok", exact=True).click()
    expect(page.get_by_role("heading", name="Buku Kartu Mutasi Stok Bahan Baku")).to_be_visible()

    with page.expect_response("**/material-receipts") as receipts:
        inv_tabs.get_by_role("link", name="Penerimaan Fisik").click()
    expect(page.get_by_role("heading", name="Penerimaan Fisik", exact=True)).to_be_visible()
    expect(menu.get_by_role("link", name="Persediaan")).to_have_count(1)
    assert menu.get_by_role("link", name="Persediaan").get_attribute("aria-current") == "page"
    expect(menu.get_by_role("link", name="Pembelian Bahan Baku")).to_have_count(0)
    assert menu.get_by_role("link", name="Belanja & Packing").get_attribute("aria-current") is None
    assert page.request.get("/material-receipts/create").status == 200

    response = receipts.value.json()
    assert_no_forbidden_keys(response["props"], FORBIDDEN_PRICE_KEYS)
    for order in response["props"]["pendingPurchaseOrders"]:
        assert "total_amount" not in order
    rows = response["props"]["receipts"]["data"]
    assert rows, "Siapkan minimal satu penerimaan bahan untuk verifikasi detail Gudang."
    headers = {"X-Inertia": "true", "X-Inertia-Version": response["version"] or ""}
    detail = page.request.get(
        f"/material-receipts/{rows[0]['id']}", headers=headers
    ).json()["props"]
    assert detail["canViewPrices"] is False
    assert detail["receipt"]["details"]
    for item in detail["receipt"]["details"]:
        assert "unit_price" not in item
    assert_no_forbidden_keys(detail, FORBIDDEN_PRICE_KEYS)

    # Tab nota tetap dapat diakses Gudang (200) tanpa nilai finansial apa pun
    nota_res = page.request.get("/supply-orders?tab=nota", headers=headers)
    assert nota_res.status == 200
    assert_no_forbidden_keys(nota_res.json()["props"], FORBIDDEN_PRICE_KEYS)

    # Lookup bahan cepat tidak boleh mengirim harga beli maupun harga jual ke Gudang
    lookup_res = page.request.get("/lookup/ingredients?q=a")
    assert lookup_res.status == 200
    for row in lookup_res.json()["data"]:
        assert "standard_price" not in row
        assert "selling_price" not in row


@pytest.mark.parametrize("role", ["admin", "gudang"])
def test_purchase_vendor_dialog(page: Page, login_as, role):
    login_as(role)
    menu = page.get_by_role("navigation", name="Menu modul")
    expect(menu.get_by_role("link", name="Pembelian Bahan Baku")).to_have_count(0)
    menu.get_by_role("link", name="Belanja & Packing").click()
    page.get_by_role("group", name="Jenis belanja").get_by_role("button", name="Untuk Persediaan").click()
    expect(page.get_by_role("heading", name="Pembelian Stok (Untuk Persediaan)", exact=True)).to_be_visible()
    page.locator("summary", has_text="Vendor (opsional)").click()
    page.get_by_role("button", name="Tambah Vendor").click()
    dialog = page.get_by_role("dialog")
    name = "Vendor Uji " + uuid4().hex[:10]
    dialog.get_by_label("Nama vendor").fill(name)
    dialog.get_by_role("button", name="Simpan Vendor").click()
    expect(dialog).to_be_hidden()
    expect(page.get_by_role("combobox", name="Pilih Vendor")).to_have_value(name)
    link = page.get_by_role("link", name=re.compile("Lihat harga dan riwayat vendor"))
    if role == "admin":
        with page.expect_popup() as popup:
            link.click()
        expect(popup.value.get_by_role("heading", name="Pembelian terkonfirmasi")).to_be_visible()
        popup.value.close()
    else:
        expect(link).to_have_count(0)
