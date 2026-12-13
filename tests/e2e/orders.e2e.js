/* End-to-end tests for online ordering (Phase 3), in a real browser against the real PHP endpoint and database.
 * Needs: the site + API served at BASE (tests/support/build-layout.sh), the test database, and the SMTP test
 * server writing to MAIL_DIR. Run: node tests/e2e/orders.e2e.js
 */
"use strict";
const { chromium, devices } = require("playwright");
const { execFileSync } = require("child_process");
const fs = require("fs");
const path = require("path");

const BASE = process.env.BASE || "http://127.0.0.1:8790";
const MAIL_DIR = process.env.MAIL_DIR || "/tmp/tj-e2e-mail";
const FAKE_PAYSTACK = process.env.FAKE_PAYSTACK || "http://127.0.0.1:8791"; // tests/support/fake-paystack.py
const DB = {
  host: process.env.TJ_TEST_DB_HOST || "127.0.0.1", port: process.env.TJ_TEST_DB_PORT || "3306", name: process.env.TJ_TEST_DB_NAME || "tj_test",
  user: process.env.TJ_TEST_DB_ADMIN_USER || "tjadmin", pass: process.env.TJ_TEST_DB_ADMIN_PASS || "local-test-only"
};
const STAFF_TOKEN = "e2e-staff-token-0123456789abcdef0123456789abcdef";
const REF_RE = /^TJ-\d{6}-[ABCDEFGHJKLMNPQRSTUVWXYZ23456789]{5}$/;
const FORBIDDEN = ["payment received", "payment confirmed", "payment successful", "transaction successful", "paid in full", "invoice", "amount paid", "thank you for your payment"];
const cases = JSON.parse(fs.readFileSync(path.join(__dirname, "../fixtures/validation-cases.json"), "utf8"));

let passed = 0, failed = 0;
function check(name, ok, detail) {
  if (ok) { passed++; } else { failed++; console.log("FAIL:", name, detail === undefined ? "" : JSON.stringify(detail)); }
}
function sql(q) {
  return execFileSync("mysql", ["--default-character-set=utf8mb4", "-h", DB.host, "-P", DB.port, "-u", DB.user, "-p" + DB.pass, DB.name, "-N", "-B", "-e", q], { encoding: "utf8" }).trim();
}
function resetDb() {
  sql("SET FOREIGN_KEY_CHECKS=0; TRUNCATE payments; TRUNCATE order_events; TRUNCATE email_outbox; TRUNCATE order_items; TRUNCATE orders; TRUNCATE rate_limits; SET FOREIGN_KEY_CHECKS=1;");
}
function mailsFor(ref) {
  if (!fs.existsSync(MAIL_DIR)) return [];
  return fs.readdirSync(MAIL_DIR).map((f) => fs.readFileSync(path.join(MAIL_DIR, f), "utf8")).filter((m) => m.includes(ref));
}
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

async function newPage(browser, opts = {}) {
  const ctx = await browser.newContext(opts.device ? { ...devices[opts.device] } : { viewport: { width: 1280, height: 900 } });
  // online: true (default) = switch on; "staff" = staff test only; false = switch off (ordersApi:false),
  // forced here so the off-switch behaviour is tested whatever value the shipped pages carry.
  const sw = opts.online === undefined ? true : opts.online;
  await ctx.addInitScript((value) => {
    let v;
    Object.defineProperty(window, "TJ_CONFIG", { configurable: true, get() { return v; }, set(x) { v = Object.assign({}, x, { ordersApi: value }); } });
  }, sw);
  await ctx.addInitScript((items) => {
    if (!sessionStorage.getItem("tj_seeded")) {
      localStorage.setItem("tj_cart_v1", JSON.stringify({ v: 1, items, updatedAt: Date.now() }));
      sessionStorage.setItem("tj_seeded", "1");
    }
  }, opts.items || [{ id: "opulence", qty: 2 }]);
  const page = await ctx.newPage();
  page.on("pageerror", (e) => check("no page errors", false, String(e)));
  return { ctx, page };
}

async function fillDetails(page, v = {}) {
  const val = Object.assign({ name: "Ngozi Okonjo-Iweala", email: "ngozi@example.com", phone: "0803 123 4567", state: "Lagos", city: "Ikeja", address: "12 Allen Avenue, Ikeja", notes: "" }, v);
  await page.fill("#co-name", val.name);
  await page.fill("#co-email", val.email);
  await page.fill("#co-phone", val.phone);
  await page.selectOption("#co-state", val.state);
  await page.fill("#co-city", val.city);
  await page.fill("#co-address", val.address);
  if (val.notes) await page.fill("#co-notes", val.notes);
  await page.click(".tj-co-next");
  await page.waitForSelector("[data-co-review]");
}

async function toReview(page, v) {
  await page.goto(BASE + "/checkout");
  await page.waitForSelector("[data-co-form]");
  await fillDetails(page, v);
  await page.check("[data-co-confirm]");
  await sleep(1100); // the server refuses forms completed impossibly fast
}

(async () => {
  const browser = await chromium.launch();
  try {
    /* 1. Browser validation rules agree with the shared cases (same file the PHP tests use). */
    {
      const { ctx, page } = await newPage(browser, { online: false });
      await page.goto(BASE + "/checkout");
      await page.waitForSelector("[data-co-form]");
      const r = await page.evaluate((c) => {
        const R = window.TJCheckout.rules, out = [];
        c.name.valid.forEach((n) => out.push(["name valid", n, R.name(n) === ""]));
        c.name.invalid.forEach((n) => out.push(["name invalid", n, R.name(n) !== ""]));
        c.email.valid.forEach((n) => out.push(["email valid", n, R.email(n) === ""]));
        c.email.invalid.forEach((n) => out.push(["email invalid", n, R.email(n) !== ""]));
        c.phone.valid.forEach(([i, o]) => out.push(["phone valid", i, window.TJCheckout.normalisePhone(i) === o]));
        c.phone.invalid.forEach((n) => out.push(["phone invalid", n, window.TJCheckout.normalisePhone(n) === null]));
        return out;
      }, cases);
      r.forEach(([kind, input, ok]) => check("JS " + kind + ": " + input, ok));
      await ctx.close();
    }

    /* 2. Switch OFF (as shipped): checkout is exactly the WhatsApp / email flow; no request to the API. */
    {
      resetDb();
      const { ctx, page } = await newPage(browser, { online: false });
      let apiCalls = 0;
      page.on("request", (rq) => { if (rq.url().includes("/api/")) apiCalls++; });
      await toReview(page);
      check("off: no Place order button", await page.locator("[data-place-order]").count() === 0);
      check("off: WhatsApp + email buttons", await page.locator("[data-send]").count() === 2);
      check("off: original wording", (await page.textContent(".tj-rv-send__title")) === "Send your order");
      check("off: TJ- reference (not TJW-)", (await page.evaluate(() => window.TJCheckout.buildOrder().reference)).startsWith("TJ-"));
      check("off: online flag false", (await page.evaluate(() => window.TJCheckout.online)) === false);
      check("off: no API calls", apiCalls === 0, apiCalls);
      await ctx.close();
    }

    /* 3. Happy path (desktop): order saved, confirmation (not a receipt), cart cleared, emails sent. */
    let firstRef;
    {
      resetDb();
      const { ctx, page } = await newPage(browser, { items: [{ id: "opulence", qty: 2 }, { id: "essentials", qty: 1 }] });
      await toReview(page, { name: "Adébáyọ̀ O’Brien", notes: "Call on arrival" });
      check("on: Place order shown", await page.locator('[data-place-order="main"]').isVisible());
      check("on: fallback WhatsApp/email kept", await page.locator("[data-fallback] [data-send]").count() === 2);
      check("on: fallback enabled after confirm", await page.locator("[data-fallback] [data-send='wa']").isEnabled());
      check("on: fallback reference uses TJW-", (await page.evaluate(() => window.TJCheckout.buildOrder().reference)).startsWith("TJW-"));
      check("on: privacy link", (await page.getAttribute(".tj-privacy--place a", "href")) === "/privacy");
      check("on: real order, test key: review promises no online payment", (await page.textContent("[data-place-pay]")).includes("tell you how to pay"));
      const priv = await page.context().request.get(BASE + "/privacy/");
      const privText = await priv.text();
      check("privacy page published", priv.status() === 200 && privText.includes("Mani Pictures Production Ltd") && privText.includes("RC 7081645") && !privText.includes("TO CONFIRM") && !privText.includes("noindex"));
      const [resp] = await Promise.all([page.waitForResponse((r) => r.url().endsWith("/api/orders.php")), page.click("[data-place-order]")]);
      check("on: 201", resp.status() === 201, resp.status());
      await page.waitForSelector("[data-confirmation]");
      firstRef = (await page.textContent("[data-conf-ref]")).trim();
      check("confirmation reference format", REF_RE.test(firstRef), firstRef);
      const text = await page.textContent("[data-confirmation]");
      check("confirmation says not a payment receipt", text.includes("It is not a payment receipt. No payment has been taken."));
      check("confirmation heading", (await page.textContent("[data-confirmation] h2")).trim() === "Order received");
      check("confirmation hamper payment not yet paid", text.includes("Hamper payment") && text.includes("Not yet paid."));
      check("confirmation delivery separate", text.includes("Delivery charge") && text.includes("paid separately"));
      check("real order: no Pay button while Paystack is in test mode", await page.locator("[data-pay]").count() === 0);
      check("confirmation subtotal from server", (await page.textContent("[data-conf-subtotal]")).replace(/\s/g, "") === "₦500,000");
      check("confirmation delivery message", text.includes("Our team will contact you with the delivery details once your order is ready.") && text.includes("Thank you for choosing Trillion Joy!"));
      FORBIDDEN.forEach((f) => check("confirmation avoids '" + f + "'", !text.toLowerCase().includes(f)));
      check("confirmation 'receipt' only in 'not a payment receipt'", (text.toLowerCase().match(/receipt/g) || []).length === (text.toLowerCase().match(/not a payment receipt/g) || []).length);
      check("cart cleared", JSON.parse(await page.evaluate(() => localStorage.getItem("tj_cart_v1"))).items.length === 0);
      check("header badge empty", await page.locator("[data-cart-count]").first().evaluate((e) => e.classList.contains("is-empty")));
      const row = sql(`SELECT order_status, hamper_payment_status, delivery_payment_status, IFNULL(delivery_fee_kobo,'NULL'), items_subtotal_kobo, item_count, customer_name, is_test FROM orders WHERE reference='${firstRef}'`).split("\t");
      check("DB row statuses", row.slice(0, 4).join(",") === "new,unpaid,not_quoted,NULL", row);
      check("DB server-priced subtotal", row[4] === "50000000" && row[5] === "3", row);
      check("DB name stored normalised", row[6] === "Adébáyọ̀ O'Brien".normalize("NFC"), row[6]);
      check("DB not a test order", row[7] === "0");
      check("DB items snapshot", sql(`SELECT GROUP_CONCAT(product_id,':',quantity,':',unit_price_kobo ORDER BY product_id) FROM order_items`) === "essentials:1:10000000,opulence:2:20000000");
      // Refresh keeps the confirmation; nothing is sent again.
      await page.reload();
      await page.waitForSelector("[data-confirmation]");
      check("refresh keeps confirmation", (await page.textContent("[data-conf-ref]")).trim() === firstRef);
      check("refresh created nothing", sql("SELECT COUNT(*) FROM orders") === "1");
      // Emails are sent after the response.
      let mails = [];
      for (let i = 0; i < 30 && mails.length < 2; i++) { await sleep(200); mails = mailsFor(firstRef); }
      check("two emails sent (team + customer)", mails.length === 2, mails.length);
      const cust = mails.find((m) => /X-Envelope-To: ngozi@example\.com/.test(m)) || "";
      check("customer email subject", cust.includes(`Subject: Order received: ${firstRef} (payment pending)`));
      check("outbox marked sent", sql("SELECT GROUP_CONCAT(status) FROM email_outbox") === "sent,sent");
      await ctx.close();
    }

    /* 4. Double click: one request, one order. */
    {
      resetDb();
      const { ctx, page } = await newPage(browser);
      let posts = 0;
      page.on("request", (rq) => { if (rq.url().endsWith("/api/orders.php") && rq.method() === "POST") posts++; });
      await toReview(page);
      await page.evaluate(() => { const b = document.querySelector("[data-place-order]"); b.click(); b.click(); b.click(); });
      await page.waitForSelector("[data-confirmation]");
      check("double click: one request", posts === 1, posts);
      check("double click: one order", sql("SELECT COUNT(*) FROM orders") === "1");
      await ctx.close();
    }

    /* 5. Network failure, then retry: same key, one order, fallback offered meanwhile. */
    {
      resetDb();
      const { ctx, page } = await newPage(browser);
      const keys = [];
      await page.route("**/api/orders.php", async (route, rq) => {
        keys.push(JSON.parse(rq.postData()).idempotency_key);
        if (keys.length === 1) return route.abort("failed");
        return route.continue();
      });
      await toReview(page);
      await page.click("[data-place-order]");
      await page.waitForSelector("[data-place-error]:not([hidden])");
      const err = await page.textContent("[data-place-error]");
      check("network: message", err.includes("couldn't connect"));
      check("network: maybe-received note", err.includes("You don't need to send it again"));
      check("network: fallback buttons promoted", await page.locator("[data-place-error] [data-send]").count() === 2);
      check("network: fallback buttons usable", await page.locator("[data-place-error] [data-send='wa']").isEnabled());
      check("network: no order yet", sql("SELECT COUNT(*) FROM orders") === "0");
      await page.click("[data-place-error] [data-place-order]");
      await page.waitForSelector("[data-confirmation]");
      check("network: retry used same key", keys.length === 2 && keys[0] === keys[1], keys);
      check("network: one order", sql("SELECT COUNT(*) FROM orders") === "1");
      await ctx.close();
    }

    /* 6. Order saved but the answer is lost (timeout after commit): retry returns the SAME order. */
    {
      resetDb();
      const { ctx, page } = await newPage(browser);
      let n = 0;
      await page.route("**/api/orders.php", async (route) => {
        n++;
        if (n === 1) { await route.fetch(); return route.abort("timedout"); } // reaches the server, answer lost
        return route.continue();
      });
      await toReview(page);
      await page.click("[data-place-order]");
      await page.waitForSelector("[data-place-error]:not([hidden])");
      check("lost answer: order exists on server", sql("SELECT COUNT(*) FROM orders") === "1");
      const savedRef = sql("SELECT reference FROM orders");
      const [resp] = await Promise.all([page.waitForResponse((r) => r.url().endsWith("/api/orders.php")), page.click("[data-place-error] [data-place-order]")]);
      check("lost answer: retry is a replay (200)", resp.status() === 200, resp.status());
      await page.waitForSelector("[data-confirmation]");
      check("lost answer: same reference shown", (await page.textContent("[data-conf-ref]")).trim() === savedRef);
      check("lost answer: still one order", sql("SELECT COUNT(*) FROM orders") === "1");
      await ctx.close();
    }

    /* 7. Server answers mapped back to the form. */
    for (const [label, status, body, expect] of [
      ["422 field error", 422, { ok: false, error: "validation_failed", errors: { address: "too_short" } }, "field"],
      ["409 prices changed", 409, { ok: false, error: "prices_changed", prices: {} }, "reload"],
      ["503 ordering off", 503, { ok: false, error: "orders_unavailable" }, "unavailable"],
      ["429 rate limited", 429, { ok: false, error: "rate_limited" }, "rate"],
      ["500 server error", 500, { ok: false, error: "server_error", log_id: "x" }, "server"]
    ]) {
      const { ctx, page } = await newPage(browser);
      await page.route("**/api/orders.php", (route) => route.fulfill({ status, contentType: "application/json", body: JSON.stringify(body) }));
      await toReview(page);
      await page.click("[data-place-order]");
      if (expect === "field") {
        await page.waitForSelector("[data-co-form]");
        check(label + ": back on details with address error", await page.locator('[data-field="address"].has-error').count() === 1);
        check(label + ": cart kept", JSON.parse(await page.evaluate(() => localStorage.getItem("tj_cart_v1"))).items.length === 1);
      } else {
        await page.waitForSelector("[data-place-error]:not([hidden])");
        const t = await page.textContent("[data-place-error]");
        if (expect === "reload") check(label + ": reload button", await page.locator("[data-place-error] [data-reload]").count() === 1);
        if (expect === "unavailable") check(label + ": fallback offered, no retry", t.includes("can't order online") && await page.locator("[data-place-error] [data-send]").count() === 2 && await page.locator("[data-place-error] [data-place-order]").count() === 0);
        if (expect === "rate") check(label + ": wait message + fallback", t.includes("wait a few minutes") && await page.locator("[data-place-error] [data-send]").count() === 2);
        if (expect === "server") check(label + ": retry + fallback", await page.locator("[data-place-error] [data-place-order]").count() === 1 && await page.locator("[data-place-error] [data-send]").count() === 2);
        check(label + ": cart kept", JSON.parse(await page.evaluate(() => localStorage.getItem("tj_cart_v1"))).items.length === 1);
        check(label + ": no confirmation", await page.locator("[data-confirmation]").count() === 0);
      }
      await ctx.close();
    }

    /* 8. Honeypot filled by a bot: refused by the server, fallback offered. */
    {
      resetDb();
      const { ctx, page } = await newPage(browser);
      await page.goto(BASE + "/checkout");
      await page.waitForSelector("[data-co-form]");
      await page.evaluate(() => { const i = document.querySelector('input[name="website"]'); i.value = "http://spam.example"; i.dispatchEvent(new Event("input", { bubbles: true })); });
      await fillDetails(page);
      await page.check("[data-co-confirm]");
      await sleep(1100);
      await page.click("[data-place-order]");
      await page.waitForSelector("[data-place-error]:not([hidden])");
      check("honeypot: no order", sql("SELECT COUNT(*) FROM orders") === "0");
      check("honeypot field hidden from people", !(await page.locator('input[name="website"]').count()) || !(await page.isVisible('input[name="website"]').catch(() => false)));
      await ctx.close();
    }

    /* 9. Phone layout. */
    {
      resetDb();
      const { ctx, page } = await newPage(browser, { device: "iPhone 13" });
      await toReview(page, { name: "Chiamaka" });
      await page.click("[data-place-order]");
      await page.waitForSelector("[data-confirmation]");
      check("mobile: single-word name accepted and saved", sql("SELECT customer_name FROM orders") === "Chiamaka");
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
      check("mobile: no sideways scrolling on confirmation", overflow <= 0, overflow);
      await page.screenshot({ path: path.join(process.env.SHOTS || "/tmp", "phase3-confirmation-mobile.png"), fullPage: true });
      await ctx.close();
    }

    /* 10a. Switch OFF (ordersApi false): #staff-test does nothing for anyone, and an old token is forgotten. */
    {
      resetDb();
      const { ctx, page } = await newPage(browser, { online: false });
      let dialogs = 0;
      page.on("dialog", (d) => { dialogs++; d.accept(STAFF_TOKEN); });
      await page.goto(BASE + "/checkout#staff-test");
      await page.waitForSelector("[data-co-form]");
      await sleep(300);
      check("switch off: page has ordersApi false", await page.evaluate(() => window.TJ_CONFIG.ordersApi === false));
      check("switch off: no staff prompt", dialogs === 0);
      check("switch off: no staff banner", await page.locator(".tj-staff-banner").count() === 0);
      check("switch off: not online", await page.evaluate(() => window.TJCheckout.online === false && window.TJCheckout.staff === false));
      await page.evaluate((t) => sessionStorage.setItem("tj_staff_test_token", t), STAFF_TOKEN);
      await page.goto(BASE + "/checkout");
      await page.waitForSelector("[data-co-form]");
      check("switch off: a stored token is ignored", await page.locator(".tj-staff-banner").count() === 0 && await page.evaluate(() => window.TJCheckout.staff === false));
      check("switch off: a stored token is removed", await page.evaluate(() => sessionStorage.getItem("tj_staff_test_token") === null));
      await fillDetails(page);
      check("switch off: WhatsApp/email only, no Place order", await page.locator("[data-place-order]").count() === 0 && await page.locator('[data-send="wa"]').count() === 1);
      check("switch off: no order saved", sql("SELECT COUNT(*) FROM orders") === "0");
      await ctx.close();
    }

    /* 10b. Switch "staff", no token: customers see WhatsApp/email only. */
    {
      const { ctx, page } = await newPage(browser, { online: "staff" });
      let dialogs = 0;
      page.on("dialog", (d) => { dialogs++; d.dismiss(); });
      await page.goto(BASE + "/checkout");
      await page.waitForSelector("[data-co-form]");
      check("staff switch: no prompt without #staff-test", dialogs === 0);
      await fillDetails(page);
      check("staff switch: customers still WhatsApp/email only", await page.locator("[data-place-order]").count() === 0 && await page.locator('[data-send="wa"]').count() === 1);
      await ctx.close();
    }

    /* 10b2. Switch true (live): #staff-test does nothing, and a stored token is forgotten. */
    {
      const { ctx, page } = await newPage(browser, { online: true });
      let dialogs = 0;
      page.on("dialog", (d) => { dialogs++; d.accept(STAFF_TOKEN); });
      await page.goto(BASE + "/checkout#staff-test");
      await page.waitForSelector("[data-co-form]");
      await sleep(300);
      check("live switch: no staff prompt", dialogs === 0);
      check("live switch: no staff banner", await page.locator(".tj-staff-banner").count() === 0 && await page.evaluate(() => window.TJCheckout.staff === false));
      await page.evaluate((t) => sessionStorage.setItem("tj_staff_test_token", t), STAFF_TOKEN);
      await page.goto(BASE + "/checkout");
      await page.waitForSelector("[data-co-form]");
      check("live switch: a stored token is ignored and removed", await page.locator(".tj-staff-banner").count() === 0 && await page.evaluate(() => sessionStorage.getItem("tj_staff_test_token") === null));
      await ctx.close();
    }

    /* 10c. Staff test mode with ordersApi "staff": needs the token; saved as a test order. */
    {
      resetDb();
      const { ctx, page } = await newPage(browser, { online: "staff" });
      page.on("dialog", (d) => d.accept(STAFF_TOKEN));
      await page.goto(BASE + "/checkout#staff-test");
      await page.waitForSelector(".tj-staff-banner");
      check("staff: banner shown", (await page.textContent(".tj-staff-banner")).includes("Staff test mode"));
      await fillDetails(page);
      await page.check("[data-co-confirm]");
      await page.waitForSelector('[data-place-order="later"]:not([hidden])', { state: "attached" }); await page.click('[data-place-later-wrap]:not([hidden]) [data-place-order="later"]');
      await page.waitForSelector("[data-confirmation]");
      check("staff: confirmation marked as test", (await page.textContent("[data-confirmation]")).includes("STAFF TEST ORDER"));
      check("staff: saved with is_test=1", sql("SELECT is_test FROM orders") === "1");
      await page.click("[data-staff-off]").catch(() => {});
      await ctx.close();
      const { ctx: c2, page: p2 } = await newPage(browser, { online: "staff" });
      await p2.goto(BASE + "/checkout");
      await p2.waitForSelector("[data-co-form]");
      check("staff: mode does not leak to a new session", await p2.locator(".tj-staff-banner").count() === 0);
      await c2.close();
    }

    /* 11. Staff test order paid with the Paystack stand-in (test mode): cancel, then pay; the order is marked
       paid only after the server confirms with "Paystack"; a forged return or a wrong amount never counts. */
    {
      resetDb();
      const fake = async (p) => JSON.parse(await (await fetch(FAKE_PAYSTACK + p)).text());
      const { ctx, page } = await newPage(browser, { online: "staff" });
      page.on("dialog", (d) => d.accept(STAFF_TOKEN));
      await page.goto(BASE + "/checkout#staff-test");
      await page.waitForSelector(".tj-staff-banner");
      await fillDetails(page);
      await page.waitForFunction(() => (document.querySelector("[data-place-pay]") || {}).textContent.includes("take you to Paystack"), null, { timeout: 5000 }).catch(() => {});
      check("pay: review says online payment is possible", (await page.textContent("[data-place-pay]")).includes("take you to Paystack"));
      check("pay: WhatsApp/email are secondary buttons", await page.locator("[data-fallback] .tj-btn-alt").count() === 2 && await page.locator("[data-fallback] .btn-red").count() === 0);
      check("pay: main button pays in one step", (await page.textContent('[data-place-order="main"]')).trim() === "Pay ₦400,000 now");
      check("pay: pay-later option shown", await page.locator('[data-place-order="later"]').isVisible());
      await page.check("[data-co-confirm]");
      await sleep(1100);
      const [resp] = await Promise.all([page.waitForResponse((r) => r.url().endsWith("/api/orders.php")), page.click('[data-place-order="later"]')]);
      check("pay: order 201 says payment available", resp.status() === 201 && (await resp.json()).payment_available === true);
      await page.waitForSelector("[data-confirmation]");
      const ref = (await page.textContent("[data-conf-ref]")).trim();
      check("pay: Pay button with the server amount", (await page.textContent("[data-pay]")).trim() === "Pay ₦400,000 now");
      check("pay: test mode is labelled", (await page.textContent("[data-confirmation]")).includes("Paystack test mode: no real money"));
      check("pay: still says not a receipt", (await page.textContent("[data-confirmation]")).includes("It is not a payment receipt."));

      // a) Open the payment page and cancel.
      await Promise.all([page.waitForURL(FAKE_PAYSTACK + "/pay/**"), page.click("[data-pay]")]);
      check("pay: fake Paystack page shows the saved amount", (await page.textContent("[data-fake-amount]")).trim() === "₦400,000");
      await Promise.all([page.waitForURL(BASE + "/checkout/**"), page.click("[data-fake-cancel]")]);
      await page.waitForSelector("[data-pay-msg]:not([hidden])");
      check("pay: cancelled → not paid message", (await page.textContent("[data-pay-msg]")).includes("We have not got your payment yet"));
      check("pay: return address cleaned", !page.url().includes("reference="), page.url());
      check("pay: cancelled → DB unpaid", sql(`SELECT hamper_payment_status FROM orders WHERE reference='${ref}'`) === "unpaid");

      // b) A forged return address proves nothing.
      await page.goto(BASE + "/checkout/?trxref=" + ref + "-FFFFFF&reference=" + ref + "-FFFFFF");
      await page.waitForSelector("[data-pay-msg]:not([hidden])");
      check("pay: forged return → not paid", (await page.textContent("[data-confirmation] h2")).trim() === "Order received" && sql(`SELECT hamper_payment_status FROM orders WHERE reference='${ref}'`) === "unpaid");

      // c) Pay for real (on the stand-in): webhook + return both arrive; paid once.
      await Promise.all([page.waitForURL(FAKE_PAYSTACK + "/pay/**"), page.click("[data-pay]")]);
      const payRef = decodeURIComponent(page.url().split("/pay/")[1]);
      await Promise.all([page.waitForURL(BASE + "/checkout/**"), page.click("[data-fake-pay]")]);
      await page.waitForSelector("[data-paid-notice]");
      const text = await page.textContent("[data-confirmation]");
      check("pay: heading Payment received", (await page.textContent("[data-confirmation] h2")).trim() === "Payment received");
      check("pay: paid wording", text.includes("Paid.") && text.includes("₦400,000") && text.includes("Delivery is extra"));
      check("pay: no Pay button once paid", await page.locator("[data-pay]").count() === 0);
      const st = await fake("/_state");
      check("pay: webhook accepted by the server", st[payRef] && st[payRef].webhook_status === 200, st[payRef] && st[payRef].webhook_status);
      check("pay: server verified with Paystack", st[payRef] && st[payRef].verify_calls >= 1);
      check("pay: DB paid", sql(`SELECT hamper_payment_status FROM orders WHERE reference='${ref}'`) === "paid");
      check("pay: attempts recorded", sql(`SELECT GROUP_CONCAT(status ORDER BY id) FROM payments`) === "abandoned,success", sql("SELECT GROUP_CONCAT(status ORDER BY id) FROM payments"));
      check("pay: received once", sql("SELECT COUNT(*) FROM order_events WHERE event_type='payment_received'") === "1");
      let mails = [];
      for (let i = 0; i < 40 && mails.length < 4; i++) { await sleep(250); mails = mailsFor(ref); }
      check("pay: four emails (order x2, payment x2)", mails.length === 4, mails.length);
      check("pay: customer receipt email", mails.some((m) => m.includes(`Subject: [TEST] Payment received: ${ref}`) && /X-Envelope-To: ngozi@example\.com/.test(m)));
      check("pay: team paid email", mails.some((m) => m.includes(`Subject: =?utf-8?Q?[TEST]_Paid_online:_${ref}_(=E2=82=A6400,000)?=`)));
      await page.reload();
      await page.waitForSelector("[data-paid-notice]");
      check("pay: refresh keeps paid", (await page.textContent("[data-confirmation] h2")).trim() === "Payment received");
      await ctx.close();
    }

    /* 11b. One-click "Pay now"; paying the wrong amount on the payment page never marks the order paid. */
    {
      resetDb();
      const { ctx, page } = await newPage(browser, { online: "staff" });
      page.on("dialog", (d) => d.accept(STAFF_TOKEN));
      await page.goto(BASE + "/checkout#staff-test");
      await page.waitForSelector(".tj-staff-banner");
      await fillDetails(page);
      await page.check("[data-co-confirm]");
      await sleep(1100);
      await page.waitForFunction(() => /Pay ₦/.test(document.querySelector('[data-place-order="main"]').textContent), null, { timeout: 5000 });
      // One click: the order is saved, then the browser goes straight to the payment page.
      await Promise.all([page.waitForURL(FAKE_PAYSTACK + "/pay/**"), page.click('[data-place-order="main"]')]);
      check("one click: order saved before paying", sql("SELECT COUNT(*) FROM orders") === "1");
      await Promise.all([page.waitForURL(BASE + "/checkout/**"), page.click("[data-fake-pay-wrong]")]);
      await page.waitForSelector("[data-pay-msg]:not([hidden])");
      check("wrong amount: not paid on screen", (await page.textContent("[data-confirmation] h2")).trim() === "Order received");
      check("wrong amount: DB unpaid + flagged", sql("SELECT hamper_payment_status FROM orders") === "unpaid" && sql("SELECT status FROM payments") === "amount_mismatch");
      check("wrong amount: needs attention", sql("SELECT COUNT(*) FROM payments_needing_attention") === "1");
      await ctx.close();
    }
  } catch (e) {
    check("test run", false, String(e && e.stack || e));
  } finally {
    await browser.close();
  }
  console.log(`\nOnline ordering end-to-end: ${passed} passed, ${failed} failed`);
  process.exit(failed ? 1 : 0);
})();
