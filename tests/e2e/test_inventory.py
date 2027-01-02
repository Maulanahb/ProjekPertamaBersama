from playwright.sync_api import Page, expect


def test_admin_catalog_import_and_stock_isolation(page: Page, login_as):
    login_as("super_admin")
    page.goto("/ingredients")
    expect(page.get_by_role("heading", name="Master Data Bahan Baku")).to_be_visible()
    expect(page.get_by_role("button", name="Impor CSV")).to_be_visible()
    assert page.request.get("/ingredients/import/template").status == 200


def test_operational_admin_catalog_hides_stock_and_buy_price(page: Page, login_as):
    login_as("admin")
    with page.expect_response("**/ingredients") as catalog:
        page.get_by_role("link", name="Katalog Bahan (SKU)").click()
    expect(page.get_by_role("heading", name="Master Data Bahan Baku")).to_be_visible()
    ingredients = catalog.value.json()["props"]["ingredients"]["data"]
    assert ingredients
    assert all("current_stock" not in row and "standard_price" not in row for row in ingredients)
    assert page.request.get("/material-receipts").status == 403


def test_warehouse_inventory_and_buy_price_visibility(page: Page, login_as):
    login_as("gudang")
    menu = page.get_by_role("navigation")
    with page.expect_response("**/ingredients") as catalog:
        menu.get_by_role("link", name="Stok Bahan Baku").click()
    expect(page.get_by_role("heading", name="Master Data Bahan Baku")).to_be_visible()
    expect(page.get_by_role("button", name="Impor CSV")).to_be_hidden()
    ingredients = catalog.value.json()["props"]["ingredients"]["data"]
    assert ingredients, "Siapkan katalog uji yang berisi bahan dengan harga beli."
    assert all(row.get("standard_price") in (None, 0) for row in ingredients)
    assert page.request.get("/ingredients/import/template").status == 403

    menu.get_by_role("link", name="Kartu Stok").click()
    expect(page.get_by_role("heading", name="Buku Kartu Mutasi Stok Bahan Baku")).to_be_visible()

    with page.expect_response("**/material-receipts") as receipts:
        menu.get_by_role("link", name="Penerimaan Bahan").click()
    expect(page.get_by_role("heading", name="Penerimaan Bahan Baku")).to_be_visible()
    assert page.request.get("/material-receipts/create").status == 200

    response = receipts.value.json()
    for order in response["props"]["pendingPurchaseOrders"]:
        assert order.get("total_amount") in (None, 0)
    rows = response["props"]["receipts"]["data"]
    if rows:
        headers = {"X-Inertia": "true", "X-Inertia-Version": response["version"] or ""}
        detail = page.request.get(
            f"/material-receipts/{rows[0]['id']}", headers=headers
        ).json()["props"]
        assert detail["canViewPrices"] is False
        assert detail["receipt"]["details"]
        assert all(item.get("unit_price") is None for item in detail["receipt"]["details"])
