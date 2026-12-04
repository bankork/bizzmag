import { fireEvent, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { resetCsrfStateForTests } from "@/lib/api/client";
import type { Dashboard as DashboardData } from "@/lib/api/types";
import { makeMe, renderWithAuth } from "@/test/render";
import { Dashboard } from "./dashboard";

const OWNER = makeMe({ permissions: ["dashboard.view", "report.financial"] });
const ZERO = { received_kobo: 0, reversed_kobo: 0, refunded_kobo: 0, collected_kobo: 0, payments: 0 };

const DATA: DashboardData = {
  period: { from: "2026-12-01", to: "2026-12-01", preset: "today" },
  today: "2026-12-01",
  figures: { billed_kobo: 6_000_000, invoices: 2, collected_kobo: 4_300_000, outstanding_kobo: 2_700_000, outstanding_invoices: 2 },
  by_method: { cash: { ...ZERO, received_kobo: 1_000_000, reversed_kobo: 1_000_000 }, pos: { ...ZERO, received_kobo: 3_000_000, collected_kobo: 3_000_000 }, transfer: ZERO },
  outstanding_by_age: [{ age: "0-7", balance_kobo: 2_700_000, invoices: 2 }, { age: "8-30", balance_kobo: 0, invoices: 0 }, { age: "31-60", balance_kobo: 0, invoices: 0 }, { age: "61+", balance_kobo: 0, invoices: 0 }],
  activity: { open_visits: { total: 3, today: 3, yesterday: 0, older: 0 }, performed: 5, top_services: [{ name: "Knotless braids", count: 2 }], waiting: 1 },
  discounts_and_tax: { invoices: 2, subtotal_kobo: 6_000_000, line_discount_kobo: 0, bill_discount_kobo: 0, discount_kobo: 0, invoices_with_discount: 0, tax_kobo: 0, total_kobo: 6_000_000 },
  closings: { by_status: { draft: 1, submitted: 1, approved: 0 }, discrepancy_kobo: -200_000, with_discrepancy: [{ id: 3, business_day: "2026-12-01", person: "Kemi Adeyemi", status: "submitted", discrepancy_kobo: -200_000 }], overdue_drafts: [] },
  transfers: { alert_days: 2, unverified: 0, unverified_kobo: 0, oldest: [], rejected: 1, rejected_kobo: 500_000 },
  attention: {
    count: 1,
    items: [{ code: "CLS", label: "End of day does not match", high_priority: false, subject_type: "closing_discrepancy", subject_id: 3, order: null, item_name: null, detail: "Short by ₦2,000.00 on Tue 1 Dec. Short", by: "Kemi Adeyemi", at: "2026-12-01T19:00:00Z", review: null, closing_id: 3 }],
  },
  recent_activity: [],
  staff: { people: 2, allocated_kobo: 4_000_000, services: 5, top: [{ employee_id: 1, name: "Chiamaka Eze", services: 3, allocated_kobo: 2_500_000, collected_kobo: 2_000_000 }] },
  bonuses: { calculated: { count: 3, kobo: 450_000 }, approved: { count: 0, kobo: 0 }, paid: { count: 1, kobo: 100_000 }, adjustments_waiting: { count: 0, kobo: 0 } },
};

describe("Dashboard", () => {
  beforeEach(() => {
    resetCsrfStateForTests();
    document.cookie = "XSRF-TOKEN=token";
  });

  afterEach(() => vi.unstubAllGlobals());

  it("shows billed, collected and outstanding apart, what is in the review queue, and asks again for another period", async () => {
    const fetchMock = vi.fn<(url: string) => Promise<Response>>(async () => new Response(JSON.stringify({ success: true, data: DATA }), { status: 200, headers: { "Content-Type": "application/json" } }));
    vi.stubGlobal("fetch", fetchMock);
    renderWithAuth(<Dashboard />, OWNER);

    expect((await screen.findByTestId("billed")).textContent).toBe("₦60,000.00");
    expect(screen.getByTestId("collected").textContent).toBe("₦43,000.00");
    expect(screen.getByTestId("outstanding").textContent).toBe("₦27,000.00");
    expect(screen.getByRole("list", { name: "Review queue" }).textContent).toContain("End of day does not match");
    expect(screen.getByRole("list", { name: "Closings that do not match" }).textContent).toContain("-₦2,000.00");

    fireEvent.click(screen.getByRole("button", { name: "This week" }));
    await vi.waitFor(() => expect(fetchMock.mock.calls.some(([url]) => String(url).includes("period=week"))).toBe(true));
  });
});
