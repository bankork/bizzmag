import { fireEvent, screen, waitFor, within } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { resetCsrfStateForTests } from "@/lib/api/client";
import type { AmendmentPreview, Invoice, Order } from "@/lib/api/types";
import { makeMe, renderWithAuth } from "@/test/render";
import { CorrectBillDialog } from "./correct-bill-dialog";

vi.mock("next/navigation", () => ({
  useRouter: () => ({ replace: vi.fn(), push: vi.fn() }),
  usePathname: () => "/desk/invoice/",
  useSearchParams: () => new URLSearchParams("id=7"),
}));

const SUPERVISOR = makeMe({ permissions: ["order.view_all", "invoice.view", "invoice.amend", "refund.issue", "execution.correct", "document.share"] });

const INVOICE = {
  id: 7, number: "INV-2026-00007", number_printed: "INV-2026-00007", status: "finalised", order: { id: 5, reference: "V-261130-004", customer_name: "Funke" },
  business_day: "2026-11-30", finalised_at: null, total_kobo: 3_000_000, void: null, current_revision_no: 1, revisions: [], exception: null, paid_kobo: 3_000_000, balance_kobo: 0,
} as Invoice;

const item = (id: number, name: string) => ({ id, type: "service", name, quantity: 1, status: "requested", origin: "order", request_note: null, decision_reason: null, cancel_reason: null, requested_by: 1, assigned: [], assigned_to_me: false, work: null, history: [] });

const ORDER = { id: 5, reference: "V-261130-004", status: "finalised", items: [item(11, "Knotless braids"), item(12, "Pedicure")] } as unknown as Order;

const PREVIEW: AmendmentPreview = {
  invoice_id: 7, current: { revision_no: 1, total_kobo: 3_000_000 },
  proposed: { revision_no: 2, lines: [], tax: { enabled: false, name: "", rate_bp: 0, mode: "exclusive" }, subtotal_kobo: 2_000_000, line_discount_total_kobo: 0, invoice_discount_kobo: 0, discount_total_kobo: 0, tax_kobo: 0, net_total_kobo: 2_000_000, total_kobo: 2_000_000 },
  paid_kobo: 3_000_000, refund_required_kobo: 1_000_000, balance_after_kobo: 0,
};

function respond(status: number, body: unknown) {
  return new Response(JSON.stringify(body), { status, headers: { "Content-Type": "application/json" } });
}

describe("CorrectBillDialog", () => {
  beforeEach(() => {
    resetCsrfStateForTests();
    document.cookie = "XSRF-TOKEN=token";
  });

  afterEach(() => {
    vi.unstubAllGlobals();
  });

  it("checks the new bill first, then saves it with the shown total and the refund it needs", async () => {
    const fetchMock = vi.fn(async (url: string, init?: RequestInit) => {
      if (String(url).includes("/amendments/preview")) {
        return respond(200, { success: true, data: PREVIEW });
      }

      if (String(url).includes("/amendments")) {
        return respond(201, { success: true, data: INVOICE });
      }

      return respond(200, { success: true, data: String(url).includes("/catalogue/") ? [] : init?.method === "POST" ? null : ORDER });
    });
    vi.stubGlobal("fetch", fetchMock);
    renderWithAuth(<CorrectBillDialog invoice={INVOICE} />, SUPERVISOR);

    fireEvent.click(screen.getByRole("button", { name: "Correct bill" }));
    const dialog = await screen.findByRole("dialog");
    fireEvent.click(await within(dialog).findByLabelText("Pedicure", { selector: "input[type=checkbox]" }));
    fireEvent.change(within(dialog).getByLabelText("Reason"), { target: { value: "Pedicure not done" } });
    fireEvent.click(within(dialog).getByRole("button", { name: "Check the new bill" }));

    expect(await within(dialog).findByTestId("corrected-total")).toHaveProperty("textContent", "₦20,000.00");
    expect(within(dialog).getByText(/₦10,000.00 is refunded with this correction/)).toBeTruthy();
    fireEvent.click(within(dialog).getByRole("button", { name: "Save and refund ₦10,000.00" }));

    await waitFor(() => expect(fetchMock.mock.calls.filter(([url]) => /amendments$/.test(String(url)))).toHaveLength(1));
    const [, init] = fetchMock.mock.calls.find(([url]) => /amendments$/.test(String(url))) ?? [];
    expect(JSON.parse(String(init?.body))).toEqual({ reason: "Pedicure not done", remove: [12], refund: { amount_kobo: 1_000_000, method: "cash" }, displayed_total_kobo: 2_000_000 });
    expect((init?.headers as Record<string, string>)["Idempotency-Key"]).toBeTruthy();
  });

  it("needs a reason before working anything out", async () => {
    const fetchMock = vi.fn(async (url: string) => respond(200, { success: true, data: String(url).includes("/catalogue/") ? [] : ORDER }));
    vi.stubGlobal("fetch", fetchMock);
    renderWithAuth(<CorrectBillDialog invoice={INVOICE} />, SUPERVISOR);

    fireEvent.click(screen.getByRole("button", { name: "Correct bill" }));
    const dialog = await screen.findByRole("dialog");
    fireEvent.click(await within(dialog).findByRole("button", { name: "Check the new bill" }));

    expect(await within(dialog).findByText("Say why the bill is being corrected.")).toBeTruthy();
    expect(fetchMock.mock.calls.filter(([url]) => String(url).includes("amendments"))).toHaveLength(0);
  });
});
