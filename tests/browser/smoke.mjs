/**
 * Run against a local seeded shop with email challenges skipped for the demo.
 * Set ELECTRO_WRITE_DEMO=yes to actually sell one demo phone and register it.
 */
import { chromium } from "playwright-core";
import assert from "node:assert/strict";
const base = "http://127.0.0.1:" + (Number(process.env.ELECTRO_PORT) || 8010);
const browser = await chromium.launch({
    executablePath: process.env.CHROME_BIN || "/usr/bin/chromium",
    args:
        process.env.CHROME_UNSANDBOXED === "yes"
            ? ["--no-sandbox", "--disable-dev-shm-usage", "--no-zygote"]
            : [],
});
const issues = [];
async function open(width) {
    const p = await browser.newPage({ baseURL: base, viewport: { width, height: 844 } });
    p.setDefaultTimeout(12000);
    p.on("pageerror", (e) => issues.push(p.url() + " " + e));
    p.on("response", (r) => {
        if (r.status() >= 400) issues.push(r.status() + " " + r.url());
    });
    return p;
}
const button = (p, name) => p.getByRole("button", { name, exact: true });
async function checkWidth(p) {
    await p.evaluate(() => document.fonts.ready);
    const extra = await p.evaluate(() => document.documentElement.scrollWidth - innerWidth);
    if (extra > 1) issues.push(p.url() + " overflow " + extra + "px at " + p.viewportSize().width);
}
async function visit(p, url) {
    const response = await p.goto(url, { waitUntil: "domcontentloaded" });
    assert(response?.ok(), url + " " + response?.status());
    await p.waitForSelector("#app > *");
    assert((await p.locator("body").innerText()).length > 20, url);
    await checkWidth(p);
}
async function login(p, owner = false) {
    await p
        .locator(".identity-form input[type=email]")
        .fill((owner ? "owner" : "customer") + "@electronics.test");
    await p
        .locator(".identity-form input[type=password]")
        .fill(process.env.ELECTRO_DEMO_PASSWORD || "ElectroDemo!26");
    await p.locator(".identity-form form button.btn").click();
    await p.waitForURL(owner ? "**/desk" : "**/checkout*");
}
async function transition(p, label, action) {
    const response = p.waitForResponse(
        (r) => new URL(r.url()).pathname.endsWith("/" + action) && r.request().method() === "POST",
    );
    await button(p, label).click();
    assert([302, 303].includes((await response).status()), "Failed " + action);
    await p.waitForLoadState("networkidle");
    assert(
        !(await p.locator(".toast.problem").count()),
        action + " " + (await p.locator(".toast.problem").allTextContents()).join(" "),
    );
    await checkWidth(p);
    console.log("  " + label);
}
const customer = await open(390);
const staff = await open(1366);
try {
    await visit(customer, "/");
    const props = await customer.evaluate(() => {
        const page =
            document.querySelector("#app")?.dataset.page ??
            document.querySelector('script[data-page="app"]')?.textContent;
        return JSON.parse(page).props;
    });
    const branch = props.locations.find((b) => b.pickup);
    const phone = props.products.find((p) => p.slug === "nova-x-pro");
    const variant = phone?.variants.find((v) => v.sku === "NX-PRO-256");
    assert(
        branch && variant && variant.stock[branch.id] > 0,
        "Seed the demo shop and make sure Nova X Pro is in stock",
    );
    await visit(customer, "/checkout?items=" + variant.id + ":1&branch=" + branch.id);
    await customer.waitForURL("**/login*");
    await login(customer);
    await button(customer, "Request order").waitFor();
    assert.match(await customer.locator(".commerce-basket").innerText(), /NX-PRO-256/);
    await checkWidth(customer);
    await visit(staff, "/staff/login");
    await login(staff, true);
    const select = staff.locator('select[aria-label="Active branch"]');
    assert.equal(await select.inputValue(), String(branch.id));
    console.log("Customer and staff sessions, login redirect, phone checkout");
    if (process.env.ELECTRO_WRITE_DEMO === "yes") {
        const id = Date.now();
        const serial = "PHONE-" + id;
        await button(customer, "Request order").click();
        await customer.waitForURL(/\/orders\/\d+$/);
        const url = new URL(customer.url()).pathname;
        assert.equal(await customer.locator("input[name=proof]").count(), 0);
        await visit(staff, "/desk" + url);
        await transition(staff, "Accept order", "accept");
        await visit(customer, url);
        await customer.locator("input[name=reference]").fill("DEMO-" + id);
        const proof = Buffer.from(
            "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aNxoAAAAASUVORK5CYII=",
            "base64",
        );
        await customer
            .locator("input[name=proof]")
            .setInputFiles({ name: "sample-test.png", mimeType: "image/png", buffer: proof });
        await transition(customer, "Submit payment proof", "proof");
        await visit(staff, "/desk" + url);
        await transition(staff, "Start review", "review");
        await staff
            .locator("form")
            .filter({ hasText: "Verify transfer" })
            .locator("[name=verified]")
            .check();
        await transition(staff, "Verify transfer", "approve");
        await transition(staff, "Start preparing", "prepare");
        await transition(staff, "Ready for collection", "ready");
        await visit(customer, url);
        const code = await customer.locator(".commerce-code strong").innerText();
        await staff.locator("[name=code]").fill(code);
        await staff.locator("[name=collector]").fill("Demo customer");
        await staff
            .locator('textarea[name="serials_' + variant.id + '"]')
            .fill(serial + ",35" + id + ",86" + id);
        await staff
            .locator("form")
            .filter({ hasText: "Complete handover" })
            .locator("[name=verified]")
            .check();
        await transition(staff, "Complete handover", "handover");
        await visit(customer, url);
        assert.equal(await customer.locator(".commerce-code").count(), 0);
        assert((await customer.locator("body").innerText()).includes(serial));
        await customer.getByRole("link", { name: "Devices & warranty", exact: true }).click();
        await customer.waitForURL("**/devices?q=*");
        await customer.locator(".service-serial").filter({ hasText: serial }).waitFor();
        console.log("  Device registration and customer warranty");
    }
    for (const url of [
        "/account",
        "/inbox",
        "/profile",
        "/orders",
        "/devices",
        "/collection",
        "/product/nova-x-pro",
        "/compare",
        "/wishlist",
        "/bag",
        "/stores",
        "/contact",
        "/support",
        "/policies",
        "/new",
        "/deals",
    ])
        await visit(customer, url);
    console.log("Storefront and customer account at mobile width");
    for (const page of [
        "",
        "orders",
        "counter",
        "shifts",
        "payments",
        "products",
        "stock",
        "devices",
        "team",
        "settings",
        "customers",
        "roles",
        "branches",
        "reports",
        "audit",
    ]) {
        await visit(staff, "/desk" + (page ? "/" + page : ""));
        await staff.locator(".desk-main").first().waitFor();
    }
    const value = await select.inputValue();
    await select.selectOption({ index: 1 });
    await staff.waitForURL("**/desk");
    assert.notEqual(await select.inputValue(), value);
    console.log("Staff screens and branch switch");
    assert.deepEqual(issues, []);
} catch (e) {
    console.error(issues);
    for (const p of [customer, staff])
        console.error(p.url(), (await p.locator("body").innerText()).slice(-950));
    throw e;
} finally {
    await browser.close();
}
