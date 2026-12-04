import { expect, test, type Browser, type Page } from "@playwright/test";
import { API, closePeople, personOnOwnDevice, signInAndWait } from "./support";

/**
 * Phase 5 journeys (milestone M5): the complete chain from visit to
 * payment, receipt and history, with each person on their own device.
 */

const BROWSER_HEADERS = { Accept: "application/json", Origin: "http://127.0.0.1:3100", Referer: "http://127.0.0.1:3100/" };

async function person(browser: Browser, identifier: string, phone = false): Promise<Page> {
  return personOnOwnDevice(browser, identifier, phone);
}

test.afterEach(closePeople);

/** The owner tests leave VAT as they like; these journeys use prices without tax. */
test.beforeAll(async ({ browser }) => {
  const owner = await person(browser, "adunni@adunni.test");
  const csrf = (await owner.context().cookies()).find((cookie) => cookie.name === "XSRF-TOKEN")?.value ?? "";
  const headers = { ...BROWSER_HEADERS, "X-XSRF-TOKEN": decodeURIComponent(csrf), "Content-Type": "application/json" };
  const tax = (await (await owner.request.get(`${API}/settings/tax`, { headers })).json()).data;

  if (tax.enabled) {
    expect((await owner.request.patch(`${API}/settings/tax`, { headers, data: { version: tax.version, enabled: false, name: tax.name, rate_bp: tax.rate_bp, mode: tax.mode } })).ok()).toBe(true);
  }

  await closePeople();
});

async function openGuestVisit(desk: Page, guest: string, services: string[]): Promise<string> {
  await desk.goto("/desk/visits/new/");
  await desk.getByRole("button", { name: "Walk-in guest" }).click();
  await desk.getByLabel("Guest name").fill(guest);

  for (const service of services) {
    const [base, size] = service.split(", ");
    await desk.getByLabel("Find a service or product").fill(base);

    if (size) {
      await desk.getByRole("radiogroup", { name: `Size of ${base}` }).getByRole("radio", { name: size }).click();
    }

    await desk.getByRole("button", { name: `Add ${service}`, exact: true }).click();
  }

  await desk.getByRole("button", { name: "Open visit" }).click();
  await desk.getByRole("link", { name: "Go to the visit" }).click();
  await expect(desk.getByRole("heading", { name: guest })).toBeVisible();

  return new URL(desk.url()).searchParams.get("id") ?? "";
}

/** The card for one service on the staff visit page; every card is open on the page. */
async function openOnPhone(phone: Page, visitId: string, service: string) {
  await phone.goto(`/staff/visit/?id=${visitId}`);

  return phone.getByRole("region", { name: new RegExp(service) });
}

async function recordOnPhone(phone: Page, visitId: string, service: string) {
  const card = await openOnPhone(phone, visitId, service);
  await card.getByRole("button", { name: "I did this" }).click();
  await expect(card.getByText("Recorded under your name. The desk sees it now.")).toBeVisible();
}

async function recordPayment(desk: Page, amount: string | null, method: "Cash" | "POS" | "Bank transfer", reference?: string) {
  await desk.getByRole("button", { name: "Record payment" }).click();
  const dialog = desk.getByRole("dialog");

  if (method !== "Cash") {
    await dialog.getByText(method, { exact: true }).click();
  }

  if (amount !== null) {
    await dialog.getByLabel("Amount (₦)").fill(amount);
  }

  if (reference) {
    await dialog.getByLabel(method === "POS" ? "POS slip number" : "Sender name or bank reference").fill(reference);
  }

  await dialog.getByRole("button", { name: /^Record ₦/ }).click();
  await expect(dialog.getByText("Payment recorded")).toBeVisible();

  return dialog;
}

test("M5: part payment, bill, balance by POS, receipt on WhatsApp and by email, and the history shows every step", async ({ page, browser }) => {
  test.setTimeout(120_000);
  await signInAndWait(page, "kemi@adunni.test");
  const visitId = await openGuestVisit(page, "Aisha", ["Cornrows with extensions", "Gel polish (hands)"]);

  // ₦10,000 before the work is finished: a part payment.
  let dialog = await recordPayment(page, "10,000", "Cash");
  await expect(dialog).toContainText("RCT-");
  await dialog.getByRole("button", { name: "Done" }).click();
  await expect(page.getByTestId("balance")).toHaveText("₦15,000.00");
  await expect(page.getByRole("list", { name: "Payments received" })).toContainText("(part payment)");

  // Two braiders on their own phones share the cornrows; a nail technician does the gel.
  const chiamaka = await person(browser, "chiamaka@adunni.test", true);
  const blessing = await person(browser, "blessing@adunni.test", true);
  const zainab = await person(browser, "zainab@adunni.test", true);
  await recordOnPhone(chiamaka, visitId, "Cornrows");
  await openOnPhone(blessing, visitId, "Cornrows");
  await blessing.getByRole("button", { name: "I helped, join" }).click();
  await expect(blessing.getByText("You joined. The credit is split by the service rule.")).toBeVisible();
  await recordOnPhone(zainab, visitId, "Gel polish");

  await page.reload();
  await page.getByRole("button", { name: "Finalise bill, ₦25,000.00" }).click();
  await expect(page.getByRole("link", { name: "Open invoice" })).toBeVisible();
  await expect(page.getByTestId("paid")).toHaveText("₦10,000.00");

  // The balance by POS; the amount is filled in with the balance.
  dialog = await recordPayment(page, null, "POS", "MONIEPOINT RRN 401122334455");
  await expect(page.getByTestId("balance")).toHaveText("₦0.00");

  // WhatsApp: a link to the receipt that opens without signing in. The
  // wa.me page itself is stubbed, so the test never leaves this machine.
  await page.context().route(/wa\.me/, (route) => route.fulfill({ status: 200, contentType: "text/html", body: "<p>WhatsApp</p>" }));
  const [whatsapp] = await Promise.all([page.waitForEvent("popup"), dialog.getByRole("button", { name: "WhatsApp" }).click()]);
  await whatsapp.waitForURL(/wa\.me/);
  const message = decodeURIComponent(new URL(whatsapp.url()).searchParams.get("text") ?? "");
  expect(message).toMatch(/^Receipt RCT-\d{4}-\d{5} from Adunni Hair & Beauty Studio: http/);
  const shareUrl = message.slice(message.indexOf("http"));
  const shared = await browser.newContext();
  const pdf = await shared.request.get(shareUrl);
  expect(pdf.headers()["content-type"]).toBe("application/pdf");
  expect((await pdf.body()).subarray(0, 4).toString()).toBe("%PDF");
  await shared.close();
  await whatsapp.close();

  // Email: sent through the configured mailer and recorded.
  await dialog.getByRole("button", { name: "Email" }).click();
  const email = page.getByRole("dialog", { name: /^Email RCT-/ });
  await email.getByLabel("Email address").fill("aisha@example.com");
  await email.getByRole("button", { name: "Send" }).click();
  await expect(email.getByText("Sent to aisha@example.com.")).toBeVisible();
  await email.getByRole("button", { name: "Done" }).click();
  await page.keyboard.press("Escape");

  await expect(page.getByText("Paid", { exact: true }).first()).toBeVisible();

  // A supervisor reads the visit's history.
  const ngozi = await person(browser, "ngozi@adunni.test");
  await ngozi.goto(`/desk/visit/?id=${visitId}`);
  await ngozi.getByRole("button", { name: "History", exact: true }).click();
  const history = ngozi.getByRole("list", { name: "Visit history" });
  for (const step of ["Visit opened", "Payment received: ₦10,000.00 by cash", "Work recorded", "Joined recorded work", "Bill finalised", "Payment received: ₦15,000.00 by POS", "Share link made", "Document emailed"]) {
    await expect(history).toContainText(step);
  }
});

test("a cashier has no refund or reverse, and the API refuses her too", async ({ page, browser }) => {
  test.setTimeout(90_000);
  await signInAndWait(page, "kemi@adunni.test");
  const visitId = await openGuestVisit(page, "Halima", ["Wash and blow-dry"]);
  await (await recordPayment(page, "6,000", "Cash")).getByRole("button", { name: "Done" }).click();

  await expect(page.getByRole("button", { name: "Give refund" })).toHaveCount(0);
  await expect(page.getByRole("button", { name: "Reverse" })).toHaveCount(0);

  const csrf = (await page.context().cookies()).find((cookie) => cookie.name === "XSRF-TOKEN")?.value ?? "";
  const refused = await page.request.post(`${API}/orders/${visitId}/refunds`, {
    headers: { ...BROWSER_HEADERS, "X-XSRF-TOKEN": decodeURIComponent(csrf), "Content-Type": "application/json", "Idempotency-Key": `e2e-${Date.now()}` },
    data: { amount_kobo: 600_000, method: "cash", reason: "Taking it back" },
  });
  expect(refused.status()).toBe(403);

  const ngozi = await person(browser, "ngozi@adunni.test");
  await ngozi.goto(`/desk/visit/?id=${visitId}`);
  await expect(ngozi.getByRole("button", { name: "Give refund" })).toBeVisible();
});

test("a correction below what was paid asks for the refund, and the original revision stays", async ({ page, browser }) => {
  test.setTimeout(120_000);
  await signInAndWait(page, "kemi@adunni.test");
  const visitId = await openGuestVisit(page, "Damilola", ["Silk press", "Edge control"]);
  const funmilayo = await person(browser, "funmilayo@adunni.test", true);
  await recordOnPhone(funmilayo, visitId, "Silk press");
  await page.reload();
  await page.getByRole("button", { name: "Finalise bill, ₦23,000.00" }).click();
  await expect(page.getByRole("link", { name: "Open invoice" })).toBeVisible();
  await (await recordPayment(page, null, "Cash")).getByRole("button", { name: "Done" }).click();

  const owner = await person(browser, "adunni@adunni.test");
  await owner.goto(`/desk/visit/?id=${visitId}`);
  await owner.getByRole("link", { name: "Open invoice" }).click();
  await owner.getByRole("button", { name: "Correct bill" }).click();
  const dialog = owner.getByRole("dialog");
  await dialog.getByRole("checkbox", { name: "Edge control" }).check();
  await dialog.getByLabel("Reason").fill("Edge control returned unopened");
  await dialog.getByRole("button", { name: "Check the new bill" }).click();
  await expect(dialog.getByTestId("corrected-total")).toHaveText("₦18,000.00");
  await expect(dialog).toContainText("₦5,000.00 is refunded with this correction");
  await dialog.getByRole("button", { name: "Save and refund ₦5,000.00" }).click();

  await expect(owner.getByRole("heading", { name: /^INV-\d{4}-\d{5}-R2$/ })).toBeVisible();
  await expect(owner.getByRole("table", { name: "Invoice lines" })).toContainText("Total₦18,000.00");
  await owner.getByRole("button", { name: "Original" }).click();
  await expect(owner.getByRole("table", { name: "Invoice lines" })).toContainText("Total₦23,000.00");

  await owner.goto(`/desk/visit/?id=${visitId}`);
  await expect(owner.getByRole("list", { name: "Refunds" })).toContainText("-₦5,000.00 by cash");
  await expect(owner.getByTestId("balance")).toHaveText("₦0.00");
});

test("the owner rejects a transfer that never arrived and the visit owes the money again", async ({ page, browser }) => {
  test.setTimeout(90_000);
  await signInAndWait(page, "kemi@adunni.test");
  const visitId = await openGuestVisit(page, "Temitope", ["Gele tying"]);
  await (await recordPayment(page, null, "Bank transfer", "TRF/TEMITOPE/GTB")).getByRole("button", { name: "Done" }).click();
  await expect(page.getByRole("list", { name: "Payments received" })).toContainText("Unverified");

  const owner = await person(browser, "adunni@adunni.test");
  await owner.goto("/admin/transfers/");
  const row = owner.getByRole("table", { name: "Transfers" }).getByRole("row").filter({ hasText: "TRF/TEMITOPE/GTB" });
  await row.getByRole("button", { name: "Not received" }).click();
  const dialog = owner.getByRole("dialog");
  await dialog.getByLabel("Reason").fill("Not in the GTBank account");
  await dialog.getByRole("button", { name: "Mark not received" }).click();
  await expect(owner.getByText("TRF/TEMITOPE/GTB")).toHaveCount(0);

  await page.goto(`/desk/visit/?id=${visitId}`);
  await expect(page.getByTestId("balance")).toHaveText("₦8,000.00");
  await expect(page.getByRole("list", { name: "Payments received" })).toContainText("Not received");
  await expect(page.getByRole("list", { name: "Payments received" })).toContainText("Transfer not received");
});
