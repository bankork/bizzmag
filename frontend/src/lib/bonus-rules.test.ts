import { describe, expect, it } from "vitest";
import { describeFormula, describeMinimums, describeTiers, describeUnmet, emptyDefinition, formatBasisValue, lastFinishedPeriodStart } from "./bonus-rules";

describe("bonus rules in plain words", () => {
  it("describes the PRD examples", () => {
    expect(describeFormula(emptyDefinition())).toBe("5% of monthly allocated contribution");
    expect(describeFormula({ ...emptyDefinition(), basis: "count", formula: { type: "threshold", threshold: 60, amount_kobo: 1_000_000 } })).toBe(
      "₦10,000.00 a month once monthly number of services reaches 60 services",
    );
    expect(describeTiers([{ from: 0, rate_bp: 0 }, { from: 30_000_000, rate_bp: 300 }, { from: 50_000_000, rate_bp: 500 }])).toBe(
      "0% up to ₦300,000.00, 3% from ₦300,000.00 to ₦500,000.00, 5% above ₦500,000.00",
    );
    expect(describeFormula({ ...emptyDefinition(), period: "weekly", basis: "count", formula: { type: "per_service", amount_kobo: 50_000 } })).toBe("₦500.00 for each service a week");
  });

  it("says why someone did not qualify", () => {
    expect(describeUnmet([{ measure: "service_count", required: 40, actual: 38 }])).toBe("38 services, the minimum is 40");
    expect(describeUnmet([])).toBe("Nothing earned under this rule");
    expect(describeMinimums({ ...emptyDefinition(), minimums: { service_count: 40, allocated_kobo: 25_000_000 } })).toBe("Only with at least 40 services and at least ₦250,000.00 allocated.");
    expect(describeMinimums(emptyDefinition())).toBeNull();
  });

  it("shows a count as services and money in naira", () => {
    expect(formatBasisValue("count", 1)).toBe("1 service");
    expect(formatBasisValue("allocated", 40_000_000)).toBe("₦400,000.00");
  });

  it("finds the latest finished week and month", () => {
    expect(lastFinishedPeriodStart("monthly", "2026-12-02")).toBe("2026-11-01");
    expect(lastFinishedPeriodStart("monthly", "2026-01-15")).toBe("2025-12-01");
    expect(lastFinishedPeriodStart("weekly", "2026-12-02")).toBe("2026-11-23");
    expect(lastFinishedPeriodStart("weekly", "2026-11-30")).toBe("2026-11-23");
  });
});
