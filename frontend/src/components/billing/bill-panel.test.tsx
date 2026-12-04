import { fireEvent, screen, waitFor, within } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { resetCsrfStateForTests } from "@/lib/api/client";
import type { BillPreview } from "@/lib/api/types";
import { makeMe, renderWithAuth } from "@/test/render";
import { BillPanel } from "./bill-panel";
import { capText } from "./discount-dialog";

vi.mock("next/navigation", () => ({
  useRouter: () => ({ replace: vi.fn(), push: vi.fn() }),
  usePathname: () => "/desk/visit/",
  useSearchParams: () => new URLSearchParams("id=5"),
}));

const CASHIER = makeMe({ permissions: ["order.view_all", "invoice.view", "invoice.finalise", "discount.apply", "reconciliation.view", "document.share"] });
const SUPERVISOR = makeMe({ permissions: [...CASHIER.permissions, "invoice.finalise_with_exception", "discount.approve", "execution.correct"] });

const LINE = {
  order_item_id: 11, key: 11, type: "service" as const, description: "Knotless braids, Medium", quantity: 1, unit_price_kobo: 2_000_000, line_value_kobo: 2_000_000,
  line_discount_kobo: 0, invoice_discount_share_kobo: 0, discounted_kobo: 2_000_000, net_kobo: 2_000_000, tax_kobo: 0, line_total_kobo: 2_000_000, taxable: true,
};

function bill(overrides: Partial<BillPreview> = {}): BillPreview {
  return {
    order_id: 5, status: "open", findings: [], invoice: null, can_finalise: true, nothing_to_bill: false, blocking: [],
    breakdown: { lines: [LINE], tax: { enabled: false, name: "", rate_bp: 0, mode: "exclusive" }, subtotal_kobo: 2_000_000, line_discount_total_kobo: 0, invoice_discount_kobo: 0, discount_total_kobo: 0, tax_kobo: 0, net_total_kobo: 2_000_000, total_kobo: 2_000_000 },
    problems: [], discounts: [], pending_discounts: [], paid_kobo: 0, balance_kobo: 2_000_000, my_discount_cap: { percent_bp: 1000, per_invoice_kobo: 500_000 },
    ...overrides,
  };
}

const R1 = { code: "R1" as const, blocking: true, high_priority: false, label: "Not recorded by anyone yet", order_item_id: 11, execution_id: null, item_name: "Wash" };

function respond(status: number, body: unknown) {
  return new Response(JSON.stringify(body), { status, headers: { "Content-Type": "application/json" } });
}

function fetchWith(preview: BillPreview, posts: Response[] = []) {
  return vi.fn(async (url: string, init?: RequestInit) => {
    if ((init?.method ?? "GET") === "POST") {
      return posts.shift() ?? respond(500, { success: false, code: "SERVER_ERROR", message: "Unexpected" });
    }

    return respond(200, { success: true, data: preview });
  });
}

function postsTo(fetchMock: ReturnType<typeof fetchWith>, path: string) {
  return fetchMock.mock.calls.filter(([url, init]) => String(url).includes(path) && init?.method === "POST");
}

describe("BillPanel", () => {
  beforeEach(() => {
    resetCsrfStateForTests();
    document.cookie = "XSRF-TOKEN=token";
  });

  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it("shows the server's total and finalises with the shown total and one key", async () => {
    const fetchMock = fetchWith(bill(), [respond(201, { success: true, data: { id: 1, number: "INV-2026-00001" } })]);
    vi.stubGlobal("fetch", fetchMock);
    renderWithAuth(<BillPanel orderId={5} />, CASHIER);

    expect(await screen.findByTestId("bill-total")).toHaveProperty("textContent", "₦20,000.00");
    fireEvent.click(screen.getByRole("button", { name: "Finalise bill, ₦20,000.00" }));

    await waitFor(() => expect(postsTo(fetchMock, "/finalise")).toHaveLength(1));
    const [[, init]] = postsTo(fetchMock, "/finalise");
    expect(JSON.parse(String(init?.body))).toEqual({ displayed_total_kobo: 2_000_000 });
    expect((init?.headers as Record<string, string>)["Idempotency-Key"]).toBeTruthy();
  });

  it("explains a changed total instead of finalising", async () => {
    const fetchMock = fetchWith(bill(), [respond(409, { success: false, code: "TOTAL_CHANGED", message: "The total changed.", data: { breakdown: { total_kobo: 1_800_000 } } })]);
    vi.stubGlobal("fetch", fetchMock);
    renderWithAuth(<BillPanel orderId={5} />, CASHIER);

    fireEvent.click(await screen.findByRole("button", { name: "Finalise bill, ₦20,000.00" }));

    expect(await screen.findByText(/the total is now ₦18,000.00/)).toBeTruthy();
  });

  it("stops a cashier while something blocks the bill, and offers a supervisor the exception", async () => {
    vi.stubGlobal("fetch", fetchWith(bill({ findings: [R1], blocking: [R1], can_finalise: false })));
    const cashier = renderWithAuth(<BillPanel orderId={5} />, CASHIER);

    expect(await screen.findByText("Stops the bill")).toBeTruthy();
    expect((screen.getByRole("button", { name: /^Finalise bill/ }) as HTMLButtonElement).disabled).toBe(true);
    expect(screen.queryByRole("button", { name: "Finalise with exception" })).toBeNull();
    expect(screen.getByText(/or ask a supervisor/)).toBeTruthy();
    cashier.unmount();

    renderWithAuth(<BillPanel orderId={5} />, SUPERVISOR);
    expect(await screen.findByRole("button", { name: "Finalise with exception" })).toBeTruthy();
  });

  it("sends a finalisation with an exception and its reason", async () => {
    const fetchMock = fetchWith(bill({ findings: [R1], blocking: [R1], can_finalise: false }), [respond(201, { success: true, data: { id: 1 } })]);
    vi.stubGlobal("fetch", fetchMock);
    renderWithAuth(<BillPanel orderId={5} />, SUPERVISOR);

    fireEvent.click(await screen.findByRole("button", { name: "Finalise with exception" }));
    const dialog = await screen.findByRole("dialog");
    fireEvent.change(within(dialog).getByLabelText("Reason"), { target: { value: "Wash done, not recorded" } });
    fireEvent.click(within(dialog).getByRole("button", { name: "Finalise, ₦20,000.00" }));

    await waitFor(() => expect(postsTo(fetchMock, "/finalise")).toHaveLength(1));
    expect(JSON.parse(String(postsTo(fetchMock, "/finalise")[0][1]?.body))).toEqual({ displayed_total_kobo: 2_000_000, with_exception: true, reason: "Wash done, not recorded" });
  });

  it("gives a discount in basis points and says what the limit is", async () => {
    const fetchMock = fetchWith(bill(), [respond(201, { success: true, data: bill() })]);
    vi.stubGlobal("fetch", fetchMock);
    renderWithAuth(<BillPanel orderId={5} />, CASHIER);

    fireEvent.click(await screen.findByRole("button", { name: "Discount on the bill" }));
    const dialog = await screen.findByRole("dialog");
    expect(within(dialog).getByText(/Your limit is 10% and ₦5,000.00 per bill/)).toBeTruthy();
    fireEvent.change(within(dialog).getByLabelText("Percentage (%)"), { target: { value: "12.5" } });
    fireEvent.change(within(dialog).getByLabelText("Reason"), { target: { value: "Bridal party" } });
    fireEvent.click(within(dialog).getByRole("button", { name: "Give discount" }));

    await waitFor(() => expect(postsTo(fetchMock, "/discounts")).toHaveLength(1));
    expect(JSON.parse(String(postsTo(fetchMock, "/discounts")[0][1]?.body))).toEqual({ order_item_id: null, kind: "percent", value: 1250, reason: "Bridal party" });
  });

  it("asks how a needed refund goes back and sends it with the discount under one key", async () => {
    const refundRequired = respond(409, { success: false, code: "REFUND_REQUIRED", message: "Refund needed.", data: { refund_kobo: 200_000, total_kobo: 1_800_000, paid_kobo: 2_000_000 } });
    const fetchMock = fetchWith(bill({ paid_kobo: 2_000_000, balance_kobo: 0 }), [refundRequired, respond(201, { success: true, data: bill() })]);
    vi.stubGlobal("fetch", fetchMock);
    renderWithAuth(<BillPanel orderId={5} />, makeMe({ permissions: [...SUPERVISOR.permissions, "refund.issue"] }));

    fireEvent.click(await screen.findByRole("button", { name: "Discount on the bill" }));
    const dialog = await screen.findByRole("dialog");
    fireEvent.change(within(dialog).getByLabelText("Percentage (%)"), { target: { value: "10" } });
    fireEvent.change(within(dialog).getByLabelText("Reason"), { target: { value: "Birthday" } });
    fireEvent.click(within(dialog).getByRole("button", { name: "Give discount" }));

    expect(await within(dialog).findByText(/Choose how the ₦2,000.00 refund is given/)).toBeTruthy();
    fireEvent.change(within(dialog).getByLabelText("How the money goes back"), { target: { value: "pos" } });
    fireEvent.click(within(dialog).getByRole("button", { name: "Give discount and refund ₦2,000.00" }));

    await waitFor(() => expect(postsTo(fetchMock, "/discounts")).toHaveLength(2));
    const [, second] = postsTo(fetchMock, "/discounts");
    expect(JSON.parse(String(second[1]?.body))).toMatchObject({ refund: { amount_kobo: 200_000, method: "pos" } });
    expect((second[1]?.headers as Record<string, string>)["Idempotency-Key"]).toBeTruthy();
  });

  it("tells someone without refund rights to ask a supervisor", async () => {
    const refundRequired = respond(409, { success: false, code: "REFUND_REQUIRED", message: "Refund needed.", data: { refund_kobo: 200_000 } });
    vi.stubGlobal("fetch", fetchWith(bill(), [refundRequired]));
    renderWithAuth(<BillPanel orderId={5} />, CASHIER);

    fireEvent.click(await screen.findByRole("button", { name: "Discount on the bill" }));
    const dialog = await screen.findByRole("dialog");
    fireEvent.change(within(dialog).getByLabelText("Percentage (%)"), { target: { value: "10" } });
    fireEvent.change(within(dialog).getByLabelText("Reason"), { target: { value: "Birthday" } });
    fireEvent.click(within(dialog).getByRole("button", { name: "Give discount" }));

    expect(await within(dialog).findByText(/Ask a supervisor or the owner/)).toBeTruthy();
    expect(within(dialog).queryByLabelText("How the money goes back")).toBeNull();
  });

  it("shows a billed visit's invoice instead of the draft", async () => {
    vi.stubGlobal("fetch", fetchWith({ order_id: 5, status: "finalised", findings: [], invoice: { id: 7, number: "INV-2026-00007" } }));
    renderWithAuth(<BillPanel orderId={5} />, CASHIER);

    expect(await screen.findByText("INV-2026-00007")).toBeTruthy();
    expect(screen.getByRole("link", { name: "Open invoice" }).getAttribute("href")).toMatch(/^\/desk\/invoice\/?\?id=7$/);
    expect(screen.queryByRole("button", { name: /^Finalise/ })).toBeNull();
  });
});

describe("capText", () => {
  it("describes caps in plain words", () => {
    expect(capText({ percent_bp: 1000, per_invoice_kobo: 500_000 })).toBe("10% and ₦5,000.00 per bill");
    expect(capText({ percent_bp: 3000, per_invoice_kobo: null })).toBe("30%");
    expect(capText({ percent_bp: null, per_invoice_kobo: null })).toBeNull();
  });
});
