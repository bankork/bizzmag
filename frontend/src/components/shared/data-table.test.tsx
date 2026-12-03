import { fireEvent, render, screen } from "@testing-library/react";
import { describe, expect, it, vi } from "vitest";
import { Pager, pageNumbers } from "./data-table";

describe("pageNumbers", () => {
  it("shows the first, the last and the pages around the current one, with gaps", () => {
    expect(pageNumbers(1, 1)).toEqual([1]);
    expect(pageNumbers(1, 5)).toEqual([1, 2, null, 5]);
    expect(pageNumbers(6, 20)).toEqual([1, null, 5, 6, 7, null, 20]);
    expect(pageNumbers(3, 5)).toEqual([1, 2, 3, 4, 5]);
    expect(pageNumbers(20, 20)).toEqual([1, null, 19, 20]);
  });
});

describe("Pager", () => {
  it("says which records are shown and moves between pages", () => {
    const onPage = vi.fn();
    const onPageSize = vi.fn();
    render(<Pager pagination={{ page: 2, per_page: 25, total: 1234, last_page: 50 }} onPage={onPage} onPageSize={onPageSize} noun="bill" />);

    expect(screen.getByRole("navigation", { name: "Pages" }).textContent).toContain("Showing 26 to 50 of 1,234 bills");
    expect(screen.getByRole("button", { name: "Page 2" }).getAttribute("aria-current")).toBe("page");

    fireEvent.click(screen.getByRole("button", { name: "Next page" }));
    fireEvent.click(screen.getByRole("button", { name: "Page 50" }));
    fireEvent.change(screen.getByLabelText("Rows per page"), { target: { value: "100" } });
    expect(onPage.mock.calls).toEqual([[3], [50]]);
    expect(onPageSize).toHaveBeenCalledWith(100);
  });

  it("only counts when everything fits on one page", () => {
    render(<Pager pagination={{ page: 1, per_page: 25, total: 3, last_page: 1 }} onPage={() => undefined} noun="closing" />);

    expect(screen.queryByRole("navigation", { name: "Pages" })).toBeNull();
    expect(screen.getByText("3 closings")).toBeTruthy();
  });
});
