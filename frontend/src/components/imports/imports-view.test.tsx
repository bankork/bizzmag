import { fireEvent, screen, within } from "@testing-library/react";
import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { resetCsrfStateForTests } from "@/lib/api/client";
import type { ImportBatch, ImportRow } from "@/lib/api/types";
import { makeMe, renderWithAuth } from "@/test/render";
import { ImportsView } from "./imports-view";

const OWNER = makeMe({ permissions: ["import.run"] });

const BATCH: ImportBatch = {
  id: 12, type: "customers", type_label: "Customers", file_name: "customers.csv", status: "checked", total_rows: 3, valid_rows: 2, invalid_rows: 0, duplicate_rows: 1,
  created_count: 0, skipped_count: 0, create_duplicates: null, checked_by: "Adunni", checked_at: "2026-12-01T09:00:00Z", finished_by: null, finished_at: null,
};

const ROWS: ImportRow[] = [{ row_no: 3, outcome: "duplicate", errors: {}, values: { name: "Chi Obi" }, duplicate_of: "Row 2 of this file", created_id: null }];

function respond(body: unknown, status = 200) {
  return new Response(JSON.stringify(body), { status, headers: { "Content-Type": "application/json" } });
}

describe("ImportsView", () => {
  beforeEach(() => {
    resetCsrfStateForTests();
    document.cookie = "XSRF-TOKEN=token";
  });

  afterEach(() => vi.unstubAllGlobals());

  it("checks a file, shows the duplicates, and imports with the owner's duplicate choice", async () => {
    const fetchMock = vi.fn(async (url: string, init?: RequestInit) => {
      if (String(url).endsWith("/imports") && init?.method === "POST") {
        return respond({ success: true, data: BATCH }, 201);
      }

      if (String(url).includes("/commit")) {
        return respond({ success: true, data: { ...BATCH, status: "imported", created_count: 3 } });
      }

      return respond({ success: true, data: String(url).includes("/rows") ? ROWS : [] });
    });
    vi.stubGlobal("fetch", fetchMock);
    renderWithAuth(<ImportsView />, OWNER);

    fireEvent.click(await screen.findByLabelText(/Customers/));
    fireEvent.change(screen.getByLabelText(/File/), { target: { files: [new File(["name\nAda\n"], "customers.csv", { type: "text/csv" })] } });
    fireEvent.click(screen.getByRole("button", { name: "Check file" }));

    expect((await screen.findByRole("list", { name: "Rows to look at" })).textContent).toContain("Same as Row 2 of this file.");
    const upload = fetchMock.mock.calls.find(([, init]) => init?.method === "POST");
    expect(upload?.[1]?.body).toBeInstanceOf(FormData);

    fireEvent.click(screen.getByLabelText(/Create them anyway/));
    fireEvent.click(screen.getByRole("button", { name: "Import 3 rows" }));
    fireEvent.click(within(await screen.findByRole("dialog")).getByRole("button", { name: "Import" }));

    expect(await screen.findByText(/3 created/)).toBeTruthy();
    const commit = fetchMock.mock.calls.find(([url]) => String(url).includes("/commit"));
    expect(JSON.parse(String(commit?.[1]?.body))).toEqual({ create_duplicates: true });
  });

  it("does not offer Import while rows have errors", async () => {
    vi.stubGlobal("fetch", vi.fn(async (url: string, init?: RequestInit) => respond({ success: true, data: init?.method === "POST" ? { ...BATCH, invalid_rows: 1 } : String(url).includes("/rows") ? [{ ...ROWS[0], outcome: "invalid", errors: { phone: ["Enter a valid phone number."] } }] : [] }, init?.method === "POST" ? 201 : 200)));
    renderWithAuth(<ImportsView />, OWNER);

    fireEvent.change(await screen.findByLabelText(/File/), { target: { files: [new File(["x"], "prices.csv", { type: "text/csv" })] } });
    fireEvent.click(screen.getByRole("button", { name: "Check file" }));

    expect(await screen.findByText(/phone: Enter a valid phone number./)).toBeTruthy();
    expect(screen.queryByRole("button", { name: /^Import/ })).toBeNull();
    expect(screen.getByRole("button", { name: "Discard" })).toBeTruthy();
  });
});
