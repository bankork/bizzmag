import { fireEvent, screen, within } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { resetCsrfStateForTests } from "@/lib/api/client";
import type { BonusLine, BonusRule, BonusRun, BonusRunBrief } from "@/lib/api/types";
import { makeMe, renderWithAuth } from "@/test/render";
import { BonusCalculations, finishedPeriods } from "./bonus-calculations";

const OWNER = makeMe({ permissions: ["bonus.configure", "bonus.calculate", "bonus.approve", "bonus.pay"] });
const SUPERVISOR = makeMe({ permissions: ["bonus.calculate"] });

const DEFINITION = { period: "monthly" as const, basis: "allocated" as const, formula: { type: "percentage" as const, rate_bp: 500 }, filters: { category_ids: [], employee_ids: [], role_ids: [] }, minimums: { service_count: null, allocated_kobo: null } };
const RULE: BonusRule = { id: 4, name: "Stylists 5%", is_active: true, version_no: 1, definition: DEFINITION, updated_at: "2026-11-01T08:00:00Z" };
const PERIOD = { start: "2026-11-01", end: "2026-11-30", label: "November 2026" };

const LINE: BonusLine = {
  id: 31, run_id: 9, rule: { id: 4, name: "Stylists 5%" }, version_no: 1, basis: "allocated", employee: { id: 5, name: "Chiamaka Eze" }, period: PERIOD,
  basis_value: 40_000_000, formula_kobo: 2_000_000, adjustments_kobo: -10_000, payable_kobo: 1_990_000, carry_forward_kobo: 0, status: "calculated", status_label: "Calculated",
  inputs_changed: false, calculated_by_id: 2, calculated_at: "2026-12-02T08:45:00Z", approved_by: null, approved_at: null, approval_sod_exempt: false,
  voided_by: null, voided_at: null, void_reason: null, paid_at: null, payment: null,
};

const RUN: BonusRun = {
  id: 9, rule: { id: 4, name: "Stylists 5%", is_active: true }, version_no: 1, definition: DEFINITION, period: PERIOD, calculated_by: "Ngozi Okafor", calculated_by_id: 2,
  calculated_at: "2026-12-02T08:45:00Z", replaced: false, lines: [LINE], voided: [],
  not_qualified: [{ employee_id: 6, name: "Precious Okon", basis: 0, unmet_minimums: [{ measure: "service_count", required: 40, actual: 12 }] }],
  totals: { payable_kobo: 1_990_000, calculated: 1, approved: 0, paid: 0, inputs_changed: 0 },
};

const BRIEF: BonusRunBrief = { id: 9, rule: { id: 4, name: "Stylists 5%" }, period: PERIOD, calculated_by: "Ngozi Okafor", calculated_at: RUN.calculated_at, lines: 1, payable_kobo: 1_990_000, calculated: 1, approved: 0, paid: 0, inputs_changed: 0, not_qualified: 1 };

function respond(status: number, body: unknown) {
  return new Response(JSON.stringify(body), { status, headers: { "Content-Type": "application/json" } });
}

function api(run: BonusRun = RUN) {
  return vi.fn(async (url: string, init?: RequestInit) => {
    const path = String(url);

    if (init?.method === "POST") {
      return path.includes("/calculate") ? respond(201, { success: true, data: run }) : respond(200, { success: true, data: { ...run, totals: { ...run.totals, calculated: 0, approved: 1 } } });
    }

    if (path.includes("bonus-runs/9")) {
      return respond(200, { success: true, data: run });
    }

    if (path.includes("bonus-runs")) {
      return respond(200, { success: true, data: [BRIEF] });
    }

    return respond(200, { success: true, data: [RULE] });
  });
}

describe("BonusCalculations", () => {
  beforeEach(() => {
    resetCsrfStateForTests();
    document.cookie = "XSRF-TOKEN=token";
  });

  afterEach(() => vi.unstubAllGlobals());

  it("offers only finished periods, newest first", () => {
    expect(finishedPeriods("monthly", "2026-12-02", 3).map((period) => period.label)).toEqual(["November 2026", "October 2026", "September 2026"]);
    expect(finishedPeriods("weekly", "2026-12-02", 2).map((period) => period.start)).toEqual(["2026-11-23", "2026-11-16"]);
  });

  it("calculates last month with a key and shows the bonuses with who did not qualify", async () => {
    const fetchMock = api();
    vi.stubGlobal("fetch", fetchMock);
    renderWithAuth(<BonusCalculations />, OWNER);

    fireEvent.click(await screen.findByRole("button", { name: "Calculate" }));

    const run = await screen.findByTestId("bonus-run");
    const post = fetchMock.mock.calls.find(([, init]) => init?.method === "POST");
    expect(String(post?.[0])).toContain("bonus-rules/4/calculate");
    expect((post?.[1]?.headers as Record<string, string>)["Idempotency-Key"]).toBeTruthy();
    expect(run.textContent).toContain("Chiamaka Eze");
    expect(run.textContent).toContain("₦19,900.00");
    expect(within(run).getByRole("table", { name: "Bonus per person" }).textContent).toContain("-₦100.00");
    expect(run.textContent).toContain("Precious Okon: 12 services, the minimum is 40");

    fireEvent.click(within(run).getByRole("button", { name: "Approve all 1" }));
    fireEvent.click(within(await screen.findByRole("dialog")).getByRole("button", { name: "Approve all" }));
    await screen.findByTestId("bonus-run");
    expect(fetchMock.mock.calls.some(([url, init]) => init?.method === "POST" && String(url).includes("bonus-runs/9/approve"))).toBe(true);
  });

  it("asks to calculate again when the work changed, and hides approving from someone who may only calculate", async () => {
    const changed = { ...RUN, lines: [{ ...LINE, inputs_changed: true }], totals: { ...RUN.totals, inputs_changed: 1 } };
    vi.stubGlobal("fetch", api(changed));
    renderWithAuth(<BonusCalculations />, SUPERVISOR);

    fireEvent.click(await screen.findByRole("button", { name: /Open November 2026/ }));
    const run = await screen.findByTestId("bonus-run");

    expect(run.textContent).toContain("changed after this was calculated");
    expect(within(run).getByRole("button", { name: "Calculate again" })).toBeTruthy();
    expect(within(run).queryByRole("button", { name: /Approve/ })).toBeNull();
    expect(within(run).queryByRole("button", { name: "Record payment" })).toBeNull();
  });

  it("records a payout with the date, method and reference", async () => {
    const approved = { ...RUN, lines: [{ ...LINE, status: "approved" as const }], totals: { ...RUN.totals, calculated: 0, approved: 1 } };
    const fetchMock = api(approved);
    vi.stubGlobal("fetch", fetchMock);
    renderWithAuth(<BonusCalculations />, OWNER);

    fireEvent.click(await screen.findByRole("button", { name: /Open November 2026/ }));
    fireEvent.click(await screen.findByRole("button", { name: "Record payment" }));
    const dialog = await screen.findByRole("dialog");
    fireEvent.change(within(dialog).getByLabelText("Reference (optional)"), { target: { value: "GTB 004122" } });
    fireEvent.click(within(dialog).getByRole("button", { name: "Record ₦19,900.00" }));

    await vi.waitFor(() => expect(fetchMock.mock.calls.some(([url, init]) => init?.method === "POST" && String(url).includes("bonus-calculations/31/pay"))).toBe(true));
    const pay = fetchMock.mock.calls.find(([url]) => String(url).includes("/pay"));
    expect(JSON.parse(String(pay?.[1]?.body))).toMatchObject({ method: "transfer", reference: "GTB 004122" });
  });
});
