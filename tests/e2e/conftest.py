import os
from pathlib import Path

import pytest
from playwright.sync_api import BrowserType, Page, expect

expect.set_options(timeout=15000)

ACCOUNTS = {
    "super_admin": ("admin@ptmas.test", "/admin/dashboard"),
    "admin": ("operasional@ptmas.test", "/admin/dashboard"),
    "gudang": ("gudang@ptmas.test", "/gudang/dashboard"),
    "customer": (os.getenv("E2E_CUSTOMER_EMAIL", "customer@rsmalang.test"), "/portal/dashboard"),
}


@pytest.fixture(scope="session")
def browser_type_launch_args(browser_type_launch_args: dict, browser_type: BrowserType):
    """Pertahankan opsi pytest-playwright, termasuk --headed dan --browser-channel."""
    options = browser_type_launch_args.copy()
    if browser_type.name != "chromium" or "channel" in options or "executable_path" in options:
        return options

    if channel := os.getenv("PW_CHANNEL"):
        options["channel"] = channel
        return options

    executable = Path(browser_type.executable_path)
    available = executable.is_file()
    if options.get("headless", True):
        # Playwright menyimpan shell headless terpisah dari Chromium versi penuh.
        for parent in executable.parents:
            if parent.name.startswith("chromium-"):
                shell = parent.with_name(parent.name.replace("chromium-", "chromium_headless_shell-"))
                available = any(shell.glob("*/*headless*shell*"))
                break
    if not available:
        options["channel"] = "chrome"
    return options


@pytest.fixture
def submit_login(page: Page):
    def submit(email: str, password: str) -> None:
        page.goto("/login")
        page.get_by_label("Email atau ID Pengguna", exact=True).fill(email)
        page.get_by_label("Kata Sandi", exact=True).fill(password)
        page.get_by_role("button", name="Masuk ke Sistem", exact=True).click()

    return submit


@pytest.fixture
def login_as(page: Page, base_url: str, submit_login):
    def login(role: str) -> str:
        email, path = ACCOUNTS[role]
        submit_login(email, os.getenv("E2E_PASSWORD", "password123"))
        dashboard = base_url.rstrip("/") + path
        expect(page).to_have_url(dashboard)
        return dashboard

    return login
