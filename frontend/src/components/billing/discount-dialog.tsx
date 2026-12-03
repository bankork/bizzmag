"use client";

import { useState } from "react";
import { useRefundStep } from "@/components/payments/refund-step";
import { ConfirmDialog } from "@/components/admin/confirm-dialog";
import { FormField } from "@/components/shared/form-field";
import { Input } from "@/components/ui/input";
import { NativeSelect } from "@/components/ui/native-select";
import { Textarea } from "@/components/ui/textarea";
import { billRequests, useBillMutation } from "@/lib/api/billing";
import { ApiError } from "@/lib/api/errors";
import type { BillLine, BillPreview, DiscountKind } from "@/lib/api/types";
import { formatBasisPoints, parseNaira, parsePercent } from "@/lib/format";
import { formatKobo } from "@/lib/money";

/** "10% and ₦5,000 per bill", "30%", or null for no limit. */
export function capText(cap: BillPreview["my_discount_cap"]): string | null {
  if (!cap || (cap.percent_bp === null && cap.per_invoice_kobo === null)) {
    return null;
  }

  const parts = [cap.percent_bp !== null ? formatBasisPoints(cap.percent_bp) : null, cap.per_invoice_kobo !== null ? `${formatKobo(cap.per_invoice_kobo).replace(/\.00$/, "")} per bill` : null];

  return parts.filter(Boolean).join(" and ");
}

/**
 * Give a discount on one line or the whole bill (FR-DIS-001 to 005). Within
 * the person's limit it applies at once; above it, it goes to Approvals and
 * the bill stays as it is until someone approves it (FR-ADD-008).
 */
export function DiscountDialog({ bill, lines, defaultLine = null }: { bill: BillPreview; lines: BillLine[]; defaultLine?: number | null }) {
  const [scope, setScope] = useState<string>(defaultLine === null ? "bill" : String(defaultLine));
  const [kind, setKind] = useState<DiscountKind>("percent");
  const [value, setValue] = useState("");
  const [reason, setReason] = useState("");
  const apply = useBillMutation(billRequests.discount);
  const refundStep = useRefundStep();
  const limit = capText(bill.my_discount_cap);
  const id = `discount-${bill.order_id}-${defaultLine ?? "bill"}`;

  return (
    <ConfirmDialog
      trigger={defaultLine === null ? "Discount on the bill" : "Discount"}
      triggerSize="sm"
      title="Give a discount"
      description={limit ? `Your limit is ${limit}. Above it, a supervisor approves it before it counts.` : "There is no limit on your discounts."}
      confirmLabel={refundStep.refundKobo !== null ? `Give discount and refund ${formatKobo(refundStep.refundKobo)}` : "Give discount"}
      onConfirm={async () => {
        const amount = kind === "percent" ? parsePercent(value) : parseNaira(value);

        if (amount === null || amount === 0) {
          throw new ApiError({ status: 422, code: "VALIDATION_FAILED", message: kind === "percent" ? "Enter a percentage, for example 10." : "Enter an amount in naira, for example 2,000." });
        }

        await refundStep.attempt((refund, key) => apply.mutateAsync({ orderId: bill.order_id, orderItemId: scope === "bill" ? null : Number(scope), kind, value: amount, reason, refund, key })).catch((error: unknown) => {
          throw error instanceof ApiError ? new ApiError({ status: error.status, code: error.code, message: Object.values(error.fields)[0]?.[0] ?? error.message }) : error;
        });
        setValue("");
        setReason("");
      }}
    >
      <FormField id={`${id}-scope`} label="On">
        <NativeSelect id={`${id}-scope`} value={scope} onChange={(event) => setScope(event.target.value)}>
          <option value="bill">The whole bill</option>
          {lines.map((line) => (
            <option key={line.order_item_id} value={line.order_item_id}>
              {line.description}
            </option>
          ))}
        </NativeSelect>
      </FormField>
      <fieldset className="space-y-2">
        <legend className="text-sm font-medium">Type</legend>
        <div className="flex gap-4 text-sm">
          {(["percent", "fixed"] as const).map((option) => (
            <label key={option} className="flex items-center gap-2">
              <input type="radio" name={`${id}-kind`} checked={kind === option} onChange={() => setKind(option)} />
              {option === "percent" ? "Percentage" : "Amount in naira"}
            </label>
          ))}
        </div>
      </fieldset>
      <FormField id={`${id}-value`} label={kind === "percent" ? "Percentage (%)" : "Amount (₦)"}>
        <Input id={`${id}-value`} inputMode="decimal" value={value} onChange={(event) => setValue(event.target.value)} />
      </FormField>
      <FormField id={`${id}-reason`} label="Reason">
        <Textarea id={`${id}-reason`} rows={2} value={reason} onChange={(event) => setReason(event.target.value)} />
      </FormField>
      {refundStep.section}
    </ConfirmDialog>
  );
}
