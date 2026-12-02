import { fireEvent, screen, waitFor, within } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { resetCsrfStateForTests } from "@/lib/api/client";
import type { Closing, MyClosing } from "@/lib/api/types";
import { makeMe, renderWithAuth } from "@/test/render";
import { EndOfDay } from "./end-of-day";

vi.mock("next/navigation", () => ({
  useRouter: () => ({ replace: vi.fn(), push: vi.fn() }),
  usePathname: () => "/desk/closing/",
  useSearchParams: () => new URLSearchParams(""),
}));

const CASHIER = makeMe({ permissions: ["closing.submit", "payment.record"] });

const LINES = [
  { method: "cash" as const, label: "Cash", expected_kobo: 5_000_000, declared_kobo: 0, discrepancy_kobo: -5_000_000 },
  { method: "pos" as const, label: "POS", expected_kobo: 3_000_000, declared_kobo: 0, discrepancy_kobo: -3_000_000 },
  { method: "transfer" as const, label: "Bank transfer", expected_kobo: 2_000_000, declared_kobo: 0, discrepancy_kobo: -2_000_000 },
];

function closing(overrides: Partial<Closing> = {}): Closing {
  return {
    id: 4, business_day: "2026-11-30", status: "draft", status_label: "Draft", version: 3, person: { id: 3, name: "Kemi Adeyemi" }, frozen: false,
    lines: LINES, expected_kobo: 10_000_000, discrepancy_kobo: null, submission_no: 0, submitted_at: null, approved_by: null, approved_at: null,
    opening_float_kobo: null, declared_cash_kobo: null, declared_pos_kobo: null, transfers_confirmed: false, note: null,
    transfers: [{ payment_id: 9, order_id: 5, reference: "V-261203-014", customer_name: "Funke", amount_kobo: 2_000_000, external_reference: "GTB FUNKE", status: "unverified", reversed: false }],
    event_count: 4, submissions: [], history: [],
    ...overrides,
  };
}

function respond(status: number, body: unknown) {
  return new Response(JSON.stringify(body), { status, headers: { "Content-Type": "application/json" } });
}

function fetchWith(mine: MyClosing, posts: Response[] = []) {
  return vi.fn(async (_url: string, init?: RequestInit) => {
    if ((init?.method ?? "GET") !== "GET") {
      return posts.shift() ?? respond(500, { success: false, code: "SERVER_ERROR", message: "Unexpected" });
    }

    return respond(200, { success: true, data: mine });
  });
}

describe("EndOfDay", () => {
  beforeEach(() => {
    resetCsrfStateForTests();
    document.cookie = "XSRF-TOKEN=token";
  });

  afterEach(() => vi.unstubAllGlobals());

  it("says there is nothing to close when no money was taken", async () => {
    vi.stubGlobal("fetch", fetchWith({ business_day: "2026-11-30", closing: null, earlier_drafts: ["2026-11-28"] }));
    renderWithAuth(<EndOfDay />, CASHIER);

    expect(await screen.findByText(/nothing to close/)).toBeTruthy();
    expect(screen.getByRole("link", { name: /28 Nov 2026/ }).getAttribute("href")).toContain("day=2026-11-28");
  });

  it("shows the cash difference as the count is typed, float taken off", async () => {
    vi.stubGlobal("fetch", fetchWith({ business_day: "2026-11-30", closing: closing(), earlier_drafts: [] }));
    renderWithAuth(<EndOfDay />, CASHIER);

    expect((await screen.findByTestId("expected-cash")).textContent).toBe("₦50,000.00");
    fireEvent.change(screen.getByLabelText(/Opening float/), { target: { value: "5,000" } });
    fireEvent.change(screen.getByLabelText(/Cash counted/), { target: { value: "53,000" } });

    expect(screen.getByTestId("cash-difference").textContent).toContain("-₦2,000.00 short");
    expect(screen.getByLabelText(/Note \(needed/)).toBeTruthy();
  });

  it("submits the declaration with the loaded version and one key, and asks for a note when the server needs one", async () => {
    const fetchMock = fetchWith({ business_day: "2026-11-30", closing: closing(), earlier_drafts: [] }, [
      respond(422, { success: false, code: "DISCREPANCY_NOTE_REQUIRED", message: "Your figures differ from what the system expected. Add a note that explains the difference." }),
    ]);
    vi.stubGlobal("fetch", fetchMock);
    renderWithAuth(<EndOfDay />, CASHIER);

    fireEvent.change(await screen.findByLabelText(/Cash counted/), { target: { value: "48,000" } });
    fireEvent.change(screen.getByLabelText(/POS slip total/), { target: { value: "30,000" } });
    fireEvent.click(screen.getByRole("checkbox"));
    fireEvent.click(screen.getByRole("button", { name: "Submit end of day" }));
    const dialog = await screen.findByRole("dialog");
    fireEvent.click(within(dialog).getByRole("button", { name: "Submit" }));

    expect(await within(dialog).findByText(/Add a note/)).toBeTruthy();
    const [url, init] = fetchMock.mock.calls.find(([, options]) => options?.method === "POST") ?? [];
    expect(String(url)).toContain("closings/4/submit");
    expect(JSON.parse(String(init?.body))).toEqual({ version: 3, opening_float_kobo: null, declared_cash_kobo: 4_800_000, declared_pos_kobo: 3_000_000, transfers_confirmed: true, note: null });
    expect((init?.headers as Record<string, string>)["Idempotency-Key"]).toBeTruthy();
    await waitFor(() => expect(screen.getByText(/Say what happened/)).toBeTruthy());
  });

  it("is read-only once submitted, with the frozen figures and a returned reason when sent back", async () => {
    vi.stubGlobal("fetch", fetchWith({ business_day: "2026-11-30", closing: closing({ status: "submitted", status_label: "Submitted", frozen: true, note: "Short", lines: [{ ...LINES[0], declared_kobo: 4_800_000, discrepancy_kobo: -200_000 }] }), earlier_drafts: [] }));
    renderWithAuth(<EndOfDay />, CASHIER);

    expect(await screen.findByText(/You cannot record more money/)).toBeTruthy();
    expect(screen.getByRole("table", { name: "Your end of day" }).textContent).toContain("-₦2,000.00 short");
    expect(screen.queryByRole("button", { name: "Submit end of day" })).toBeNull();
  });

  it("tells the person why a closing came back", async () => {
    vi.stubGlobal("fetch", fetchWith({ business_day: "2026-11-30", closing: closing({ history: [{ kind: "returned", label: "Returned", by: "Ngozi", at: "2026-11-30T20:40:00+01:00", reason: "Count the drawer again", sod_exempt: false }] }), earlier_drafts: [] }));
    renderWithAuth(<EndOfDay />, CASHIER);

    expect(await screen.findByText("Returned to you: Count the drawer again. Correct your figures and submit again.")).toBeTruthy();
  });
});
