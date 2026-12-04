"use client";

import Link from "next/link";
import { Badge } from "@/components/ui/badge";
import type { Closing, ClosingLine, ClosingStatus, ClosingTransfer } from "@/lib/api/types";
import { formatDateTime } from "@/lib/format";
import { formatKobo } from "@/lib/money";
import { cn } from "cn";

export const CLOSING_STATUS: Record<ClosingStatus, { label: string; variant: "muted" | "warning" | "success" }> = {
  draft: { label: "Draft", variant: "muted" },
  submitted: { label: "Waiting for approval", variant: "warning" },
  approved: { label: "Approved", variant: "success" },
};

export function ClosingStatusBadge({ status }: { status: ClosingStatus }) {
  return <Badge variant={CLOSING_STATUS[status].variant}>{CLOSING_STATUS[status].label}</Badge>;
}

/** "+₦500.00 over", "-₦2,000.00 short" or "Matches". */
export function Difference({ kobo }: { kobo: number }) {
  if (kobo === 0) {
    return <span className="font-semibold text-success">Matches</span>;
  }

  return (
    <span className={cn("font-semibold tabular-nums", kobo < 0 ? "text-[#a1202a]" : "text-warning")}>
      {kobo > 0 ? "+" : ""}
      {formatKobo(kobo)} {kobo < 0 ? "short" : "over"}
    </span>
  );
}

/**
 * Expected against declared per method (FR-CASH-004 to 007). Expected comes
 * from the person's own payments, reversals and refunds of the day.
 */
export function ClosingLinesTable({ lines, caption }: { lines: ClosingLine[]; caption: string }) {
  const total = (key: "expected_kobo" | "declared_kobo" | "discrepancy_kobo") => lines.reduce((sum, line) => sum + line[key], 0);

  return (
    <div className="overflow-x-auto">
      <table className="w-full min-w-[480px] text-sm" aria-label={caption}>
        <thead>
          <tr className="bg-[#faf8fc] text-left text-xs font-semibold text-muted-foreground">
            <th className="px-3.5 py-2.5 font-semibold">Method</th>
            <th className="px-3.5 py-2.5 text-right font-semibold">Recorded</th>
            <th className="px-3.5 py-2.5 text-right font-semibold">Counted</th>
            <th className="px-3.5 py-2.5 text-right font-semibold">Difference</th>
          </tr>
        </thead>
        <tbody>
          {lines.map((line) => (
            <tr key={line.method} className="border-t border-[#f3eff6]">
              <td className="px-3.5 py-3 font-semibold">{line.label}</td>
              <td className="px-3.5 py-3 text-right tabular-nums">{formatKobo(line.expected_kobo)}</td>
              <td className="px-3.5 py-3 text-right tabular-nums">{formatKobo(line.declared_kobo)}</td>
              <td className="px-3.5 py-3 text-right">
                <Difference kobo={line.discrepancy_kobo} />
              </td>
            </tr>
          ))}
        </tbody>
        {lines.length > 1 ? (
          <tfoot>
            <tr className="border-t border-[#ece6f0] bg-[#faf8fc] font-extrabold">
              <td className="px-3.5 py-3">Total</td>
              <td className="px-3.5 py-3 text-right tabular-nums">{formatKobo(total("expected_kobo"))}</td>
              <td className="px-3.5 py-3 text-right tabular-nums">{formatKobo(total("declared_kobo"))}</td>
              <td className="px-3.5 py-3 text-right">
                <Difference kobo={total("discrepancy_kobo")} />
              </td>
            </tr>
          </tfoot>
        ) : null}
      </table>
    </div>
  );
}

const TRANSFER_LABEL: Record<ClosingTransfer["status"], string> = {
  unverified: "Not checked yet",
  verified: "Confirmed",
  rejected: "Not received",
  reversed: "Reversed",
};

export function ClosingTransfers({ transfers }: { transfers: ClosingTransfer[] }) {
  if (transfers.length === 0) {
    return <p className="text-sm text-muted-foreground">No bank transfers today.</p>;
  }

  return (
    <ul className="divide-y rounded-lg border" aria-label="Transfers today">
      {transfers.map((transfer) => (
        <li key={transfer.payment_id} className="flex flex-wrap items-center justify-between gap-2 p-2 text-sm">
          <span>
            <span className="font-medium tabular-nums">{formatKobo(transfer.amount_kobo)}</span>
            {transfer.external_reference ? <span className="text-muted-foreground">, {transfer.external_reference}</span> : null}
            <span className="block text-xs text-muted-foreground">
              {transfer.customer_name},{" "}
              <Link href={`/desk/visit/?id=${transfer.order_id}`} className="underline-offset-4 hover:underline">
                {transfer.reference}
              </Link>
            </span>
          </span>
          <Badge variant={transfer.status === "verified" ? "success" : transfer.status === "unverified" ? "muted" : "warning"}>{TRANSFER_LABEL[transfer.status]}</Badge>
        </li>
      ))}
    </ul>
  );
}

export function ClosingHistory({ closing }: { closing: Closing }) {
  if (closing.history.length === 0) {
    return null;
  }

  return (
    <ol className="space-y-1 text-sm" aria-label="End of day history">
      {closing.history.map((step, index) => (
        <li key={`${step.kind}-${index}`}>
          <span className="font-medium">{step.label}</span> by {step.by}, {formatDateTime(step.at)}
          {step.sod_exempt ? " (owner, own closing)" : ""}
          {step.reason ? <span className="text-muted-foreground">: {step.reason}</span> : null}
        </li>
      ))}
    </ol>
  );
}
