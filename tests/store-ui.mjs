import puppeteer from "puppeteer-core";
import fs from "fs";
const D = (process.env.STORE_TEST_DIR || process.cwd()) + "/";
const B = "http://localhost:10053";
const ck = JSON.parse(fs.readFileSync(D + "cookies.json"));
const browser = await puppeteer.launch({ executablePath: "/Applications/Google Chrome.app/Contents/MacOS/Google Chrome", headless: "new", args: ["--window-size=1440,1000"] });
let pass = 0, fail = 0;
const ok = (c, w) => { c ? pass++ : fail++; console.log((c ? "  ok   " : "  FAIL ") + w); };
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
async function as(who, fn) {
  const ctx = await browser.createBrowserContext(); const page = await ctx.newPage();
  await page.setViewport({ width: 1400, height: 1000 });
  const errors = [];
  page.on("pageerror", (e) => errors.push(e.message));
  page.on("console", (m) => m.type() === "error" && /cp-ld|store|aikellogg-cert/i.test(m.text() + JSON.stringify(m.location())) && errors.push(m.text()));
  page.on("dialog", (d) => d.accept());
  if (who) { const c = ck[who]; await page.setCookie({ name: c.logged_in[0], value: c.logged_in[1], domain: "localhost", path: "/" }, { name: c.auth[0], value: c.auth[1], domain: "localhost", path: "/wp-admin" }); }
  try { await fn(page); } catch (e) { ok(false, (who || "visitor") + " threw: " + e.message); }
  ok(!errors.length, (who || "visitor") + ": no script errors " + errors.join(" | "));
  await ctx.close();
}
const go = (p, u) => p.goto(B + u, { waitUntil: "networkidle0", timeout: 120000 });

console.log("admin: settings tab");
let pageUrl = "";
await as("admin", async (p) => {
  await go(p, "/wp-admin/options-general.php?page=cp-ld-settings&tab=store");
  ok(await p.$eval(".nav-tab-active", (n) => n.textContent.trim()) === "Certificate store", "Certificate store tab is open");
  ok(await p.$eval("#cp-ld-store-enabled", (n) => n.checked), "store switch is on");
  await p.screenshot({ path: D + "settings.png", fullPage: true });
  // the email switch greys out its choices
  await p.click('label[for="cp-ld-store-email"]');
  ok(await p.$eval(".cp-ld-store-who", (n) => n.disabled), "email off: recipients disabled");
  await p.click('label[for="cp-ld-store-email"]');
  ok(await p.$eval(".cp-ld-store-who", (n) => !n.disabled), "email on: recipients enabled");
  // the big switch hides the rest
  await p.click('label[for="cp-ld-store-enabled"]');
  ok(await p.$eval(".cp-ld-store-more", (n) => n.hidden), "store off: options hidden");
  await p.click('label[for="cp-ld-store-enabled"]');
  // create the learners' page
  const btn = await p.$('button[form="cp-ld-store-page-form"]');
  if (btn) { await Promise.all([p.waitForNavigation({ waitUntil: "networkidle0" }), btn.click()]); }
  ok((await p.$eval(".notice-success", (n) => n.textContent).catch(() => "")).includes("My Certificates page is ready"), "page created, message shown");
  pageUrl = await p.$$eval(".cp-ld-store-stat a", (a) => (a.find((x) => x.textContent.trim() === "View") || {}).href || "");
  ok(!!pageUrl, "View link to the page: " + pageUrl);
  // save keeps settings
  await Promise.all([p.waitForNavigation({ waitUntil: "networkidle0" }), p.click(".cp-ld-store-submit button")]);
  ok((await p.$eval(".notice-success", (n) => n.textContent)).includes("Settings saved"), "Save: Settings saved");
  await p.screenshot({ path: D + "settings-after.png", fullPage: true });
});

console.log("learner: My Certificates");
await as("learner", async (p) => {
  await go(p, new URL(pageUrl).pathname);
  const cards = await p.$$(".cp-ld-my__card");
  ok(cards.length === 1, "one certificate card (" + cards.length + ")");
  ok(await p.$eval(".cp-ld-my__title", (n) => n.textContent).then((t) => t.includes("Fire Safety")), "its title");
  ok(!(await p.$(".cp-ld-my__share")), "no Share switch until it has a picture");
  const href = await p.$eval(".cp-ld-my__btn--primary", (a) => a.href);
  const r = await p.evaluate(async (u) => { const x = await fetch(u); return [x.status, x.headers.get("content-type")]; }, href);
  ok(r[0] === 200 && r[1] === "application/pdf", "Download PDF works for the learner");
  await p.screenshot({ path: D + "learner-before.png", fullPage: true });
});

console.log("admin: Certificate Store (pictures made in the browser)");
await as("admin", async (p) => {
  await go(p, "/wp-admin/admin.php?page=cp-ld-certificate-store");
  ok((await p.$$("tbody tr")).length >= 1, "rows listed");
  await p.waitForFunction(() => !document.querySelector("[data-cp-ld-make]"), { timeout: 60000 });
  ok(!!(await p.$("button.cp-ld-store-pic img")), "picture made and shown");
  await p.screenshot({ path: D + "store.png" });
  await p.click("button.cp-ld-store-pic");
  await sleep(400);
  ok(await p.$eval("#cp-ld-store-viewer", (d) => d.open), "viewer opens");
  await p.screenshot({ path: D + "store-viewer.png" });
  await p.keyboard.press("Escape");
  await p.click(".cp-ld-store-email");
  await p.waitForSelector(".cp-ld-mail-people input");
  const people = await p.$$eval(".cp-ld-mail-people label", (l) => l.map((x) => x.innerText.replace(/\n/g, " ")));
  ok(people.some((x) => x.includes("(the learner)")) && people.some((x) => x.includes("(group leader)")) && people.some((x) => x.includes("(you)")), "recipients: " + people.join(" ; "));
  await p.type(".cp-ld-mail-note textarea", "Well done!");
  await p.screenshot({ path: D + "store-email.png" });
  await p.click('#cp-ld-store-mail [type=submit]');
  await p.waitForFunction(() => /Sent|Not sent/.test(document.querySelector(".cp-ld-mail-status").textContent), { timeout: 30000 });
  ok((await p.$eval(".cp-ld-mail-status", (n) => n.textContent)) === "Sent.", "email sent");
  // filters
  await go(p, "/wp-admin/admin.php?page=cp-ld-certificate-store&s=nobody-matches-this");
  ok(!!(await p.$(".cp-ld-store-empty")), "search with no match: empty state");
  // CSV
  const csvUrl = await go(p, "/wp-admin/admin.php?page=cp-ld-certificate-store").then(() => p.$$eval(".page-title-action", (a) => (a.find((x) => x.textContent.includes("CSV")) || {}).href));
  const csv = await p.evaluate(async (u) => (await fetch(u)).text(), csvUrl);
  ok(csv.includes("Store Learner") && csv.split("\n")[0].includes("Certificate ID"), "CSV download");
});

console.log("learner: share");
let verify = "";
await as("learner", async (p) => {
  await go(p, new URL(pageUrl).pathname);
  ok(!!(await p.$(".cp-ld-my__pic img")), "card shows the picture");
  await p.click(".cp-ld-my__switch");
  await p.waitForFunction(() => !document.querySelector(".cp-ld-my__copy").hidden, { timeout: 15000 });
  ok(true, "shared: Copy link appears");
  verify = await p.$eval(".cp-ld-my__copy", (b) => b.dataset.link);
  await p.click(".cp-ld-my__pic");
  await sleep(400);
  ok(await p.$eval(".cp-ld-my__viewer", (d) => d.open), "picture opens large");
  await p.screenshot({ path: D + "learner-viewer.png" });
  await p.keyboard.press("Escape");
  await p.screenshot({ path: D + "learner.png", fullPage: true });
});

console.log("visitor: verification page");
await as(null, async (p) => {
  await p.goto(verify, { waitUntil: "networkidle0" });
  ok(!!(await p.$(".vc-picture img")), "shared certificate's picture on the verify page");
  ok(await p.$eval(".vc-picture img", (i) => i.naturalWidth > 300), "picture loads for a visitor");
  await p.screenshot({ path: D + "verify.png", fullPage: true });
});

console.log("learner: stop sharing");
await as("learner", async (p) => {
  await go(p, new URL(pageUrl).pathname);
  await p.click(".cp-ld-my__switch");
  await p.waitForFunction(() => document.querySelector(".cp-ld-my__copy").hidden, { timeout: 15000 });
  ok(true, "private again");
});
await as(null, async (p) => {
  await p.goto(verify, { waitUntil: "networkidle0" });
  ok(!(await p.$(".vc-picture")), "verify page: no picture once private");
});

console.log("group leader");
await as("leader", async (p) => {
  await go(p, new URL(pageUrl).pathname);
  const tabs = await p.$$eval("[role=tab]", (t) => t.map((x) => x.innerText.replace(/\s+/g, " ")));
  ok(tabs.length === 2, "tabs: " + tabs.join(" | "));
  await p.click("[role=tab]:nth-child(2)");
  ok(await p.$eval("[role=tabpanel]:last-of-type", (n) => !n.hidden).catch(() => false) || (await p.$$eval("[role=tabpanel]", (n) => !n[1].hidden)), "My learners tab shows");
  await p.type(".cp-ld-my__search input", "zzz");
  ok(await p.$$eval("[role=tabpanel]", (n) => [...n[1].querySelectorAll(".cp-ld-my__card")].every((c) => c.hidden)), "search hides non-matching");
  await p.click(".cp-ld-my__search input", { clickCount: 3 });
  await p.type(".cp-ld-my__search input", "store learner");
  ok(await p.$$eval("[role=tabpanel]", (n) => [...n[1].querySelectorAll(".cp-ld-my__card")].some((c) => !c.hidden)), "search finds the learner");
  await p.screenshot({ path: D + "leader.png", fullPage: true });
});

console.log("another learner: saved by opening it");
await as("other", async (p) => {
  await go(p, new URL(pageUrl).pathname);
  const link = await p.$eval(".cp-ld-my__card--waiting a", (a) => a.href).catch(() => "");
  ok(link.includes("cert-nonce"), "Open certificate link");
  await p.screenshot({ path: D + "other-before.png", fullPage: true });
  const r = await p.evaluate(async (u) => { const x = await fetch(u, { credentials: "same-origin" }); const b = await x.arrayBuffer(); return [x.status, new TextDecoder().decode(b.slice(0, 5))]; }, link);
  ok(r[1] === "%PDF-", "certificate opens as a PDF");
  await go(p, new URL(pageUrl).pathname);
  ok(!(await p.$(".cp-ld-my__card--waiting")) && (await p.$$(".cp-ld-my__card")).length === 1, "now saved in the store");
  // can't open someone else's
  const theirs = await p.evaluate(async () => (await fetch("/?cp_ld_cert=3&f=pdf")).status);
  ok(theirs === 404, "another learner's certificate: 404");
});

await browser.close();
console.log(`\n${pass} passed, ${fail} failed`);
