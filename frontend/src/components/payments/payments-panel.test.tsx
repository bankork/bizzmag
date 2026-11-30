import { fireEvent, screen, waitFor, within } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { resetCsrfStateForTests } from "@/lib/api/client";
import type { Payment, VisitPayments } from "@/lib/api/types";
import { makeMe, renderWithAuth } from "@/test/render";
import { PaymentsPanel } from "./payments-panel";

const CASHIER = makeMe({ permissions: ["order.view_all", "payment.record", "document.share"] });
const SUPERVISOR = makeMe({ permissions: [...CASHIER.permissions, "payment.reverse", "refund.issue"] });

const PAYMENT: Payment = {
  id: 7, method: "cash", method_label: "Cash", amount_kobo: 1_000_000, external_reference: null, recorded_at: "2026-11-30T10:00:00+01:00",
  recorded_by: { id: 3, name: "Kemi Adeyemi" }, business_day: "2026-11-30", receipt: { id: 9, number: "RCT-2026-00031", part_payment: true },
  reversal: null, transfer_status: null, verification: null,
};

function money(overrides: Partial<VisitPayments> = {}): VisitPayments {
  return {
    order_id: 5, order_status: "finalised", total_kobo: 3_000_000, paid_kobo: 1_000_000, balance_kobo: 2_000_000, payment_status: "partially_paid",
    payments: [PAYMENT], refunds: [], deliveries: [], customer: { name: "Funke", email: "funke@example.com", whatsapp: null },
    ...overrides,
  };
}

function respond(status: number, body: unknown) {
  return new Response(JSON.stringify(body), { status, headers: { "Content-Type": "application/json" } });
}

function fetchWith(data: VisitPayments, posts: Response[] = []) {
  return vi.fn(async (_url: string, init?: RequestInit) => {
    if ((init?.method ?? "GET") === "POST") {
      return posts.shift() ?? respond(500, { success: false, code: "SERVER_ERROR", message: "Unexpected" });
    }

    return respond(200, { success: true, data });
  });
}

function postsTo(fetchMock: ReturnType<typeof fetchWith>, path: string) {
  return fetchMock.mock.calls.filter(([url, init]) => String(url).includes(path) && init?.method === "POST");
}

describe("PaymentsPanel", () => {
  beforeEach(() => {
    resetCsrfStateForTests();
    document.cookie = "XSRF-TOKEN=token";
  });

  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it("shows total, paid and balance as three figures, with no refund or reverse for a cashier", async () => {
    vi.stubGlobal("fetch", fetchWith(money()));
    renderWithAuth(<PaymentsPanel orderId={5} />, CASHIER);

    expect(await screen.findByTestId("balance")).toHaveProperty("textContent", "₦20,000.00");
    expect(screen.getByTestId("paid")).toHaveProperty("textContent", "₦10,000.00");
    expect(screen.getByText("Part paid")).toBeTruthy();
    expect(screen.getByText(/Receipt RCT-2026-00031 \(part payment\)/)).toBeTruthy();
    expect(screen.queryByRole("button", { name: "Give refund" })).toBeNull();
    expect(screen.queryByRole("button", { name: "Reverse" })).toBeNull();
  });

  it("offers reversing and refunds to a supervisor", async () => {
    vi.stubGlobal("fetch", fetchWith(money()));
    renderWithAuth(<PaymentsPanel orderId={5} />, SUPERVISOR);

    expect(await screen.findByRole("button", { name: "Give refund" })).toBeTruthy();
    expect(screen.getByRole("button", { name: "Reverse" })).toBeTruthy();
  });

  it("records the balance with one key, works out the change for cash, and shows the receipt", async () => {
    const recorded = { ...PAYMENT, id: 8, amount_kobo: 2_000_000, receipt: { id: 10, number: "RCT-2026-00032", part_payment: false } };
    const fetchMock = fetchWith(money(), [respond(201, { success: true, data: { ...money({ paid_kobo: 3_000_000, balance_kobo: 0, payment_status: "paid" }), recorded } })]);
    vi.stubGlobal("fetch", fetchMock);
    renderWithAuth(<PaymentsPanel orderId={5} />, CASHIER);

    fireEvent.click(await screen.findByRole("button", { name: "Record payment" }));
    const dialog = await screen.findByRole("dialog");
    expect((within(dialog).getByLabelText("Amount (₦)") as HTMLInputElement).value).toBe("20,000");

    fireEvent.change(within(dialog).getByLabelText(/Cash given/), { target: { value: "25,000" } });
    expect(within(dialog).getByTestId("change-due").textContent).toContain("₦5,000.00");

    fireEvent.click(within(dialog).getByRole("button", { name: "Record ₦20,000.00" }));

    expect(await within(dialog).findByText("Payment recorded")).toBeTruthy();
    expect(within(dialog).getByText(/Receipt RCT-2026-00032/)).toBeTruthy();
    expect(within(dialog).getByRole("button", { name: /WhatsApp/ })).toBeTruthy();

    const [[, init]] = postsTo(fetchMock, "/orders/5/payments");
    expect(JSON.parse(String(init?.body))).toEqual({ method: "cash", amount_kobo: 2_000_000, external_reference: null });
    expect((init?.headers as Record<string, string>)["Idempotency-Key"]).toBeTruthy();
  });

  it("does not send more than the balance", async () => {
    const fetchMock = fetchWith(money());
    vi.stubGlobal("fetch", fetchMock);
    renderWithAuth(<PaymentsPanel orderId={5} />, CASHIER);

    fireEvent.click(await screen.findByRole("button", { name: "Record payment" }));
    const dialog = await screen.findByRole("dialog");
    fireEvent.change(within(dialog).getByLabelText("Amount (₦)"), { target: { value: "25,000" } });
    fireEvent.click(within(dialog).getByRole("button", { name: "Record ₦25,000.00" }));

    expect(await within(dialog).findByText(/more than the balance of ₦20,000.00/)).toBeTruthy();
    expect(postsTo(fetchMock, "/payments")).toHaveLength(0);
  });

  it("asks for the transfer reference and keeps the same key on a retry", async () => {
    const fetchMock = fetchWith(money(), [respond(503, { success: false, code: "SERVER_ERROR", message: "Try again." }), respond(201, { success: true, data: money({ balance_kobo: 0 }) })]);
    vi.stubGlobal("fetch", fetchMock);
    renderWithAuth(<PaymentsPanel orderId={5} />, CASHIER);

    fireEvent.click(await screen.findByRole("button", { name: "Record payment" }));
    const dialog = await screen.findByRole("dialog");
    fireEvent.click(within(dialog).getByLabelText("Bank transfer"));
    fireEvent.change(within(dialog).getByLabelText("Sender name or bank reference"), { target: { value: "FUNKE A. GTB" } });
    fireEvent.click(within(dialog).getByRole("button", { name: "Record ₦20,000.00" }));
    await within(dialog).findByText("Try again.");
    fireEvent.click(within(dialog).getByRole("button", { name: "Record ₦20,000.00" }));

    await waitFor(() => expect(postsTo(fetchMock, "/payments")).toHaveLength(2));
    const keys = postsTo(fetchMock, "/payments").map(([, init]) => (init?.headers as Record<string, string>)["Idempotency-Key"]);
    expect(keys[0]).toBe(keys[1]);
    expect(JSON.parse(String(postsTo(fetchMock, "/payments")[0][1]?.body))).toMatchObject({ method: "transfer", external_reference: "FUNKE A. GTB" });
  });
});
