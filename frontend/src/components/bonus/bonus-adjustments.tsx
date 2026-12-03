"use client";

import { useState } from "react";
import { Scale } from "lucide-react";
import { DataTable, Pager, usePaging, type Column } from "@/components/shared/data-table";
import { Pill } from "@/components/shared/kit";
import { BonusStatusBadge, SignedAmount } from "@/components/bonus/bonus-figures";
import { BonusTabs } from "@/components/bonus/bonus-tabs";
import { Alert } from "@/components/ui/alert";
import { useBonusAdjustments } from "@/lib/api/bonuses";
import type { BonusAdjustment, BonusAdjustmentState } from "@/lib/api/types";
import { formatDateTime } from "@/lib/format";

const STATES: Record<BonusAdjustmentState, string> = {
  waiting: "Waiting for the next calculation",
  included: "In a bonus not paid yet",
  used: "Used",
};

/**
 * Admin › Bonuses › Adjustments (FR-BON-020): every difference found after
 * a bonus was approved or paid, where it came from and where it was used.
 * Adjustments of a switched-off rule or a person who left stay listed; they
 * are never deducted from anything outside the bonus module.
 */
export function BonusAdjustments() {
  const [state, setState] = useState<BonusAdjustmentState | "">("");
  const paging = usePaging();
  const adjustments = useBonusAdjustments(state || undefined, paging.query);
  const columns: Column<BonusAdjustment>[] = [
    {
      key: "person",
      header: "Person and rule",
      cell: (adjustment) => (
        <span className="block">
          <span className="block font-semibold">{adjustment.employee.name}</span>
          <span className="block text-xs text-muted-foreground">
            {adjustment.rule.name}
            {adjustment.rule.is_active ? "" : " (switched off)"}
          </span>
        </span>
      ),
    },
    {
      key: "why",
      header: "Why",
      cell: (adjustment) => (
        <span className="block max-w-md text-[13px]">
          {adjustment.kind === "carry_forward" ? "Carried forward" : "Correction"} from {adjustment.origin_period.label}
          <span className="block text-xs text-muted-foreground">{adjustment.reason}</span>
        </span>
      ),
    },
    {
      key: "where",
      header: "Where it stands",
      hideBelow: "md",
      cell: (adjustment) => (
        <span className="flex flex-wrap items-center gap-1.5 text-[13px]">
          {STATES[adjustment.state]}
          {adjustment.used_in ? (
            <>
              , in {adjustment.used_in.period.label} <BonusStatusBadge status={adjustment.used_in.status} />
            </>
          ) : null}
        </span>
      ),
    },
    { key: "recorded", header: "Recorded", hideBelow: "lg", cell: (adjustment) => <span className="text-xs text-muted-foreground">{formatDateTime(adjustment.created_at)}</span> },
    {
      key: "amount",
      header: "Amount",
      align: "right",
      cell: (adjustment) => (
        <span className="font-bold">
          <SignedAmount kobo={adjustment.amount_kobo} />
        </span>
      ),
    },
  ];

  return (
    <div>
      <BonusTabs />
      <div className="flex flex-col gap-4">
        <div role="group" aria-label="Show" className="flex flex-wrap gap-1.5">
          <Pill
            active={state === ""}
            onClick={() => {
              setState("");
              paging.reset();
            }}
          >
            All adjustments
          </Pill>
          {(Object.keys(STATES) as BonusAdjustmentState[]).map((key) => (
            <Pill
              key={key}
              active={state === key}
              onClick={() => {
                setState(key);
                paging.reset();
              }}
            >
              {STATES[key]}
            </Pill>
          ))}
        </div>
        {adjustments.isError ? <Alert variant="destructive">{adjustments.error.message}</Alert> : null}
        <DataTable
          label="Adjustments"
          columns={columns}
          rows={adjustments.data?.items}
          rowKey={(adjustment) => adjustment.id}
          loading={adjustments.isPending || adjustments.isPlaceholderData}
          empty={{ icon: Scale, title: "No adjustments", body: "Differences found after a bonus was approved or paid show here." }}
          footer={<Pager pagination={adjustments.data?.pagination} onPage={paging.onPage} onPageSize={paging.onPageSize} noun="adjustment" />}
        />
      </div>
    </div>
  );
}
