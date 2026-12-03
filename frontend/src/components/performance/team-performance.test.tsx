import { fireEvent, screen } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { resetCsrfStateForTests } from "@/lib/api/client";
import type { TeamPerformance as Team } from "@/lib/api/types";
import { makeMe, renderWithAuth } from "@/test/render";
import { TeamPerformance } from "./team-performance";

const PERSON = { employee_id: 5, name: "Chiamaka Eze", services: 3, solo: 2, collaborative: 1, customers: 3, participated_kobo: 6_000_000, allocated_kobo: 4_000_000, collected_kobo: 3_000_000, provisional: { services: 1, value_kobo: 800_000, estimated_share_kobo: 800_000 } };

const TEAM: Team = {
  period: { from: "2026-11-01", to: "2026-11-30", preset: "month" },
  people: [PERSON],
  totals: { services: 3, allocated_kobo: 4_000_000, collected_kobo: 3_000_000, net_service_kobo: 4_500_000, without_work_kobo: 500_000, reconciles: true },
};

function respond(body: unknown) {
  return new Response(JSON.stringify(body), { status: 200, headers: { "Content-Type": "application/json" } });
}

describe("TeamPerformance", () => {
  beforeEach(() => resetCsrfStateForTests());
  afterEach(() => vi.unstubAllGlobals());

  it("shows each person against service revenue and opens their detail", async () => {
    vi.stubGlobal("fetch", vi.fn(async (url: string) => respond({ success: true, data: String(url).includes("team/5") ? { period: TEAM.period, person: { ...PERSON, by_service: [{ id: 1, name: "Knotless braids, Medium", services: 2, allocated_kobo: 3_000_000 }], by_category: [] } } : TEAM })));
    renderWithAuth(<TeamPerformance />, makeMe({ permissions: ["report.team"] }));

    const reconciliation = await screen.findByTestId("reconciliation");
    expect(reconciliation.textContent).toContain("Allocated to staff ₦40,000.00 of net service revenue ₦45,000.00");
    expect(reconciliation.textContent).toContain("₦5,000.00 is on services billed without recorded work");
    expect(reconciliation.textContent).toContain("add up to the revenue report");
    expect(screen.getByText("+1 not billed yet")).toBeTruthy();

    fireEvent.click(screen.getByRole("button", { name: "Open Chiamaka Eze" }));
    const detail = await screen.findByTestId("person-detail");
    expect(detail.textContent).toContain("Knotless braids, Medium");
    expect(detail.textContent).toContain("Not revenue, for information only");
  });
});
