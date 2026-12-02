import { fireEvent, screen, within } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { resetCsrfStateForTests } from "@/lib/api/client";
import type { Closing } from "@/lib/api/types";
import { makeMe, renderWithAuth } from "@/test/render";
import { ClosingsReview } from "./closings-review";

const SUPERVISOR = makeMe({ permissions: ["closing.approve", "closing.submit"] });
const OWNER = makeMe({ permissions: [...SUPERVISOR.permissions, "closing.reopen"] });

const SUBMITTED: Closing = {
  id: 7, business_day: "2026-11-30", status: "submitted", status_label: "Submitted", version: 4, person: { id: 3, name: "Kemi Adeyemi" }, frozen: true,
  lines: [{ method: "cash", label: "Cash", expected_kobo: 5_000_000, declared_kobo: 4_800_000, discrepancy_kobo: -200_000 }],
  expected_kobo: 5_000_000, discrepancy_kobo: -200_000, submission_no: 1, submitted_at: "2026-11-30T19:00:00Z", approved_by: null, approved_at: null,
  opening_float_kobo: null, declared_cash_kobo: 4_800_000, declared_pos_kobo: 0, transfers_confirmed: true, note: "Gave change twice",
  transfers: [], event_count: 3, submissions: [{ submission_no: 1, lines: [] }], history: [],
};

function respond(status: number, body: unknown) {
  return new Response(JSON.stringify(body), { status, headers: { "Content-Type": "application/json" } });
}

function fetchFor(closing: Closing) {
  return vi.fn(async (url: string, init?: RequestInit) => {
    if (init?.method === "POST") {
      return respond(200, { success: true, data: { ...closing, status: "approved" } });
    }

    return respond(200, { success: true, data: String(url).includes(`closings/${closing.id}`) ? closing : [closing] });
  });
}

describe("ClosingsReview", () => {
  beforeEach(() => {
    resetCsrfStateForTests();
    document.cookie = "XSRF-TOKEN=token";
  });

  afterEach(() => vi.unstubAllGlobals());

  it("lists closings waiting with their difference and approves one with a key", async () => {
    const fetchMock = fetchFor(SUBMITTED);
    vi.stubGlobal("fetch", fetchMock);
    renderWithAuth(<ClosingsReview />, SUPERVISOR);

    const list = await screen.findByRole("list", { name: "Closings" });
    expect(list.textContent).toContain("Kemi Adeyemi");
    expect(list.textContent).toContain("-₦2,000.00 short");
    expect(String(fetchMock.mock.calls[0][0])).toContain("filter%5Bstatus%5D=submitted");

    fireEvent.click(within(list).getByRole("button", { name: "Open" }));
    expect((await screen.findByTestId("closing-detail")).textContent).toContain("Note: Gave change twice");
    fireEvent.click(screen.getByRole("button", { name: "Approve" }));
    fireEvent.click(within(await screen.findByRole("dialog")).getByRole("button", { name: "Approve" }));

    await screen.findByText(/Kemi Adeyemi/);
    const post = fetchMock.mock.calls.find(([, init]) => init?.method === "POST");
    expect(String(post?.[0])).toContain("closings/7/approve");
    expect((post?.[1]?.headers as Record<string, string>)["Idempotency-Key"]).toBeTruthy();
  });

  it("offers reopening an approved closing only to the owner", async () => {
    const approved = { ...SUBMITTED, status: "approved" as const, approved_by: "Ngozi" };
    vi.stubGlobal("fetch", fetchFor(approved));
    const { unmount } = renderWithAuth(<ClosingsReview />, SUPERVISOR);
    fireEvent.click(await screen.findByRole("button", { name: "Open" }));
    await screen.findByTestId("closing-detail");
    expect(screen.queryByRole("button", { name: "Reopen" })).toBeNull();
    unmount();

    renderWithAuth(<ClosingsReview />, OWNER);
    fireEvent.click(await screen.findByRole("button", { name: "Open" }));
    expect(await screen.findByRole("button", { name: "Reopen" })).toBeTruthy();
  });
});
