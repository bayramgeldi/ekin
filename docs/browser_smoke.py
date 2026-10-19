"""Run against a development API on :8000 and the Expo web export on :8081.

Requires Python Playwright and Chromium. Creates a disposable smoke-test account.
Run from the project root: python docs/browser_smoke.py
"""
from pathlib import Path
from uuid import uuid4
from playwright.sync_api import sync_playwright, expect

with sync_playwright() as p:
    browser = p.chromium.launch(headless=True)
    page = browser.new_page(viewport={"width": 1280, "height": 1000})
    errors = []
    page.on("pageerror", lambda error: errors.append(str(error)))
    page.goto("http://localhost:8081")
    page.get_by_label("Your name", exact=True).fill("Alex Grower")
    page.get_by_label("Email", exact=True).fill(f"smoke-{uuid4().hex[:12]}@example.com")
    page.get_by_label("Password", exact=True).fill("smoke-test-password-123")
    page.get_by_role("button", name="Create my garden", exact=True).click()
    expect(page.get_by_text("Hello, Alex.", exact=False)).to_be_visible()
    page.get_by_role("button", name="+ Add a growing space", exact=True).click()
    page.get_by_label("Space name", exact=True).fill("Kitchen windowsill")
    page.get_by_role("switch").nth(0).click()
    page.get_by_label("Latitude", exact=True).fill("37.9838")
    page.get_by_label("Longitude", exact=True).fill("23.7275")
    page.get_by_role("button", name="Save growing space", exact=True).click()
    expect(page.get_by_role("button", name="+ Add a plant", exact=True)).to_be_visible()
    page.get_by_role("button", name="+ Add a plant", exact=True).click()
    page.get_by_label("Plant nickname", exact=True).fill("My kitchen basil")
    page.get_by_role("button", name="Add plant & plan care", exact=True).click()
    expect(page.get_by_text("My kitchen basil", exact=True)).to_be_visible()
    page.get_by_role("tab", name="Care checklist", exact=True).click()
    expect(page.get_by_text("Check the top 2 cm", exact=False)).to_be_visible()
    page.get_by_role("button", name="Checked — schedule next", exact=True).click()
    expect(page.get_by_role("button", name="Checked — schedule next", exact=True)).to_have_count(1)
    page.get_by_role("tab", name="My garden", exact=True).click()
    page.get_by_role("button", name="Care & advice ↗", exact=True).click()
    page.get_by_label("What would you like to know?", exact=True).fill("How do I check whether my basil needs water?")
    page.get_by_role("button", name="Ask my plant helper", exact=True).click()
    expect(page.get_by_text("BASELINE CARE RULES · AI UNAVAILABLE", exact=True)).to_be_visible()
    expect(page.get_by_text("This is a baseline care suggestion", exact=False)).to_be_visible()
    page.get_by_role("tab", name="My garden", exact=True).click()
    page.get_by_role("button", name="+ Add a growing space", exact=True).click()
    page.get_by_label("Space name", exact=True).fill("Garden bed")
    page.get_by_role("button", name="plot", exact=True).click()
    page.get_by_label("Latitude", exact=True).fill("37.9838")
    page.get_by_label("Longitude", exact=True).fill("23.7275")
    map_area = page.frame_locator("iframe").locator("#map")
    expect(page.frame_locator("iframe").locator(".leaflet-container")).to_be_visible()
    for x, y in [(80, 100), (180, 100), (180, 220)]:
        map_area.click(position={"x": x, "y": y})
    expect(page.get_by_text("Tap the corners of your growing area (3/100)", exact=True)).to_be_visible()
    page.get_by_role("button", name="Save growing space", exact=True).click()
    page.get_by_role("tab", name="Growing spaces", exact=True).click()
    expect(page.get_by_text("3 outline points", exact=False)).to_be_visible()
    page.get_by_role("tab", name="My garden", exact=True).click()
    Path("docs/previews").mkdir(parents=True, exist_ok=True)
    page.screenshot(path="docs/previews/garden-desktop.png", full_page=True)
    page.set_viewport_size({"width": 390, "height": 844})
    page.screenshot(path="docs/previews/garden-phone-width.png", full_page=True)
    assert page.evaluate("document.documentElement.scrollWidth <= window.innerWidth"), "Horizontal overflow on mobile"
    assert not errors, errors
    page.get_by_text("Sign out", exact=True).click()
    expect(page.get_by_role("button", name="Create my garden", exact=True)).to_be_visible()
    browser.close()
    print("PASS: register, create indoor pot, add basil, complete care, helper fallback, draw and save plot, responsive layout, logout; no browser errors.")
