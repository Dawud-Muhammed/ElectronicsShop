import { chromium } from "playwright-core";
import assert from "node:assert/strict";
const app = "http://127.0.0.1:" + (Number(process.env.ELECTRO_PORT) || 8010);
const browser = await chromium.launch({
    executablePath: process.env.CHROME_BIN || "/usr/bin/chromium",
    args:
        process.env.CHROME_UNSANDBOXED === "yes"
            ? ["--no-sandbox", "--disable-dev-shm-usage", "--no-zygote"]
            : [],
});
const errors = [];
try {
    const p = await browser.newPage({
        baseURL: app,
        viewport: { width: 1366, height: 860 },
        reducedMotion: "reduce",
    });
    p.setDefaultTimeout(9000);
    p.on("pageerror", (err) => errors.push(err.message));
    p.on("response", (r) => {
        if (r.status() >= 400) errors.push([r.status(), r.url()]);
    });
    const click = async (name) => p.getByRole("button", { name, exact: true }).click();
    const follow = async (name) => p.getByRole("link", { name, exact: true }).first().click();
    const width = async () =>
        assert(
            await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1),
            "Layout overflow on " + p.url(),
        );
    await p.goto("/contact");
    await p.getByRole("heading", { name: "Contact us" }).waitFor();
    assert.equal(
        await p.locator('a[href="tel:+251900000000"], a[href="tel:+251900000001"]').count(),
        0,
    );
    await p.goto("/");
    await click("Orange");
    assert.equal(await p.locator('footer a[href="/staff/login"]').count(), 0);
    assert.match(await p.getByRole("link", { name: "Shop Aero H1" }).getAttribute("href"), /variant=/);
    await click("Next model");
    await p.locator(".hero h1").filter({ hasText: "Capture" }).waitFor();
    await click("Previous model");
    await click("Save Nova X Pro");
    await follow("Wishlist");
    await p.waitForURL("**/wishlist");
    assert.equal(await p.locator(".card-frame").count(), 1);
    await p.getByRole("searchbox").fill("NX-PRO-256");
    await p.getByRole("searchbox").press("Enter");
    await p.waitForURL("**/collection?q=NX-PRO-256");
    await p.getByText("1 product", { exact: true }).waitFor();
    await p.locator("article h3").first().click();
    await p.waitForURL("**/product/nova-x-pro?*");
    await click("Add to comparison");
    await follow("Compare");
    await p.waitForURL("**/compare");
    await p.getByLabel("Add a model").selectOption({ label: "Nova X" });
    assert.equal(await p.locator("thead th").count(), 3);
    await p.getByLabel("Show differences only").check();
    await p.getByRole("rowheader", { name: "Camera", exact: true }).waitFor();
    await p.setViewportSize({ width: 375, height: 810 });
    await width();
    await p.goto("/collection");
    await p.getByLabel("Compatible with").selectOption({ label: "Airbook 16" });
    const results = await p.locator(".card-info h3").allTextContents();
    assert(results.includes("Link Hub 6") && !results.includes("Volt 65"));
    await p.getByLabel("Shopping branch").selectOption({ label: "Addis Ababa" });
    await p.locator(".branch-picker span").filter({ hasText: "Addis Ababa" }).waitFor();
    await click("Add Link Hub 6 to bag");
    await follow("Shopping bag");
    await p.waitForURL("**/bag");
    await click("Increase Link Hub 6");
    await p.getByRole("heading", { name: "5,800 ETB" }).waitFor();
    await width();
    await follow("Checkout");
    await p.waitForURL("**/login*");
    await p.locator(".identity-form input[type=email]").fill("customer@electronics.test");
    await p
        .locator(".identity-form input[type=password]")
        .fill(process.env.ELECTRO_DEMO_PASSWORD || "ElectroDemo!26");
    await p.locator(".identity-form form button.btn").click();
    await p.waitForURL("**/checkout*");
    assert((await p.locator(".commerce").innerText()).includes("Addis Ababa"));
    await width();
    assert.deepEqual(errors, []);
    console.log(
        "Passed hero, saved items, exact SKU, comparison, compatibility, location, bag and authenticated checkout",
    );
} catch (err) {
    console.log(errors);
    for (const c of browser.contexts()) {
        for (const p of c.pages()) {
            console.error(p.url(), (await p.locator("body").innerText()).slice(0, 750));
        }
    }
    throw err;
} finally {
    await browser.close();
}
