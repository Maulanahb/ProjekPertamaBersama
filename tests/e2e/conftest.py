import os
from pathlib import Path

import pytest
from playwright.sync_api import BrowserType, Page, expect

expect.set_options(timeout=15000)

ACCOUNTS = {
    "admin": ("admin@ptmas.test", "/admin/dashboard"),
    "operasional": ("operasional@ptmas.test", "/admin/dashboard"),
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


@pytest.fixture(scope="session")
def _role_session_cookies(browser, base_url: str, browser_context_args: dict):
    """Cache sesi login per role agar tes E2E tidak memicu throttle login 5/menit."""
    cache: dict[str, list[dict]] = {}

    def get_cookies(role: str) -> list[dict]:
        if role not in cache:
            email, path = ACCOUNTS[role]
            context = browser.new_context(**{**browser_context_args, "base_url": base_url})
            try:
                page = context.new_page()
                page.goto("/login")
                page.get_by_label("Email atau ID Pengguna", exact=True).fill(email)
                page.get_by_label("Kata Sandi", exact=True).fill(os.getenv("E2E_PASSWORD", "password123"))
                page.get_by_role("button", name="Masuk ke Sistem", exact=True).click()
                expect(page).to_have_url(base_url.rstrip("/") + path, timeout=45000)
                cache[role] = context.cookies()
            finally:
                context.close()
        return cache[role]

    return get_cookies


@pytest.fixture
def login_as(page: Page, base_url: str, submit_login, _role_session_cookies):
    def login(role: str, *, fresh: bool = False) -> str:
        email, path = ACCOUNTS[role]
        dashboard = base_url.rstrip("/") + path
        if fresh:
            submit_login(email, os.getenv("E2E_PASSWORD", "password123"))
        else:
            page.context.add_cookies(_role_session_cookies(role))
            page.goto(dashboard)
        expect(page).to_have_url(dashboard, timeout=45000)
        return dashboard

    return login
