import { describe, expect, it } from "vitest";
import { areasFor, navFor, navGroupsFor } from "./areas";

const EMPLOYEE = ["order.view_open", "execution.submit", "execution.join", "execution.dispute", "additional.request", "report.own"];
const CASHIER = ["order.create", "order.view_open", "payment.record", "report.own"];

describe("areas and navigation by permission", () => {
  it("gives an employee only the staff area", () => {
    expect(areasFor(EMPLOYEE).map((area) => area.key)).toEqual(["staff"]);
  });

  it("gives a cashier the staff and desk areas but not admin", () => {
    expect(areasFor(CASHIER).map((area) => area.key)).toEqual(["staff", "desk"]);
  });

  it("shows admin links only for the permissions held", () => {
    expect(navFor("admin", ["settings.manage"]).map((item) => item.label)).toEqual(["Dashboard", "Settings"]);
    expect(navFor("admin", ["user.manage", "role.manage", "settings.manage"]).map((item) => item.label)).toEqual(["Dashboard", "Staff", "Roles", "Settings"]);
    expect(navFor("admin", EMPLOYEE)).toEqual([]);
  });

  it("shows the catalogue to the owner and customers to the desk", () => {
    expect(navFor("admin", ["catalogue.manage", "customer.view"]).map((item) => item.label)).toEqual(["Dashboard", "Catalogue", "Customers"]);
    expect(navFor("desk", [...CASHIER, "customer.view"]).map((item) => item.label)).toEqual(["New visit", "Visits", "Customers"]);
    expect(navFor("desk", CASHIER).map((item) => item.label)).toEqual(["New visit", "Visits"]);
  });

  it("gives staff their own work and supervisors the approvals queue", () => {
    expect(navFor("staff", EMPLOYEE).map((item) => item.label)).toEqual(["Today", "My work", "My performance"]);
    expect(navFor("staff", CASHIER).map((item) => item.label)).toEqual(["Today", "My performance"]);
    expect(navFor("admin", ["report.team", "bonus.calculate"]).map((item) => item.label)).toEqual(["Performance", "Bonuses"]);
    expect(navFor("admin", ["additional.decide"]).map((item) => item.label)).toEqual(["Approvals"]);
    expect(areasFor(["additional.decide"]).map((area) => area.key)).toEqual(["admin"]);
  });

  it("groups the Admin menu under four headings, with visits and invoices under Money", () => {
    const owner = ["dashboard.view", "additional.decide", "order.view_all", "invoice.view", "closing.approve", "report.team", "user.manage", "catalogue.manage", "audit.view"];

    expect(navGroupsFor("admin", owner).map((group) => [group.title, group.items.map((item) => item.label)])).toEqual([
      ["Overview", ["Dashboard", "Approvals", "Review queue"]],
      ["Money", ["Visits", "Invoices", "Closings"]],
      ["Team", ["Performance", "Staff"]],
      ["Salon", ["Catalogue", "Audit"]],
    ]);
  });

  it("keeps New visit out of the desk list, as the gold button above it", () => {
    expect(navGroupsFor("desk", [...CASHIER, "invoice.view"]).flatMap((group) => group.items.map((item) => item.label))).toEqual(["Visits", "Invoices"]);
    expect(areasFor(["invoice.view"]).map((area) => area.key)).toEqual([]);
  });
});
