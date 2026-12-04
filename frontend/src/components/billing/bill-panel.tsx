"use client";

import Link from "next/link";
import { useState } from "react";
import { ConfirmDialog } from "@/components/admin/confirm-dialog";
import { DiscountDialog } from "@/components/billing/discount-dialog";
import { DocumentActions } from "@/components/payments/document-actions";
import { useRefundStep } from "@/components/payments/refund-step";
import { ReasonDialog } from "@/components/visits/reason-dialog";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { billRequests, useBill, useBillMutation } from "@/lib/api/billing";
import { ApiError } from "@/lib/api/errors";
import { useIdempotencyKey } from "@/lib/api/idempotency";
import type { BillPreview, Breakdown, Finding } from "@/lib/api/types";
import { useAuth } from "@/lib/auth/auth-provider";
import { formatBasisPoints } from "@/lib/format";
import { formatKobo } from "@/lib/money";
import { useAreaLinks } from "@/lib/area-links";

/**
 * The bill on the visit page (SRS §8.3): what stops it, the draft worked
 * out by the server, discounts and their approvals, and finalisation. The
 * screen shows amounts; it never works them out (BR-016).
 */
export function BillPanel({ orderId }: { orderId: number }) {
  const bill = useBill(orderId);

  if (bill.isPending) {
    return <Skeleton className="h-64 w-full" />;
  }

  if (bill.isError) {
    return <Alert variant="destructive">{bill.error.message}</Alert>;
  }

  const data = bill.data;

  if (data.status !== "open") {
    return <BilledSummary bill={data} />;
  }

  return (
    <Card id="bill" className="scroll-mt-28">
      <CardHeader className="flex flex-row items-center justify-between gap-2">
        <CardTitle>Bill</CardTitle>
        <Badge variant="outline">Draft, no number yet</Badge>
      </CardHeader>
      <CardContent className="space-y-4">
        <Findings findings={data.findings} />
        {data.breakdown ? <DraftTable bill={data} breakdown={data.breakdown} /> : null}
        {data.problems?.map((problem) => (
          <Alert key={`${problem.discount_id}-${problem.order_item_id}`} variant="warning">
            {problem.message} Change or remove it before finalising.
          </Alert>
        ))}
        <Discounts bill={data} />
        <FinaliseControls bill={data} />
      </CardContent>
    </Card>
  );
}

function BilledSummary({ bill }: { bill: BillPreview }) {
  const links = useAreaLinks();
  const informational = bill.findings.filter((finding) => !finding.blocking);

  return (
    <Card id="bill" className="scroll-mt-28">
      <CardHeader>
        <CardTitle>Bill</CardTitle>
      </CardHeader>
      <CardContent className="space-y-3">
        {bill.invoice ? (
          <div className="flex flex-col gap-3 rounded-[14px] border bg-[#faf8fc] p-4">
            <div className="flex items-start justify-between gap-3">
              <div className="min-w-0">
                <p className="text-xs text-muted-foreground">Billed on invoice</p>
                <p className="font-heading text-lg font-extrabold tabular-nums">{bill.invoice.number}</p>
              </div>
              <Link href={links.invoice(bill.invoice.id)} className="inline-flex h-10 shrink-0 items-center gap-1.5 rounded-xl bg-primary px-4 text-sm font-semibold whitespace-nowrap text-primary-foreground hover:bg-primary/90">
                Open invoice
              </Link>
            </div>
            <DocumentActions type="invoice" id={bill.invoice.id} number={bill.invoice.number} />
          </div>
        ) : (
          <p className="text-sm text-muted-foreground">This visit was not billed.</p>
        )}
        <Findings findings={informational} />
      </CardContent>
    </Card>
  );
}

function Findings({ findings }: { findings: Finding[] }) {
  const auth = useAuth();
  const decide = useBillMutation(billRequests.decideCancelledWork);

  if (findings.length === 0) {
    return null;
  }

  return (
    <div className="space-y-2">
      <h3 className="text-sm font-medium">Things to check</h3>
      <ul className="space-y-1.5" aria-label="Things to check">
        {findings.map((finding, index) => (
          <li key={`${finding.code}-${finding.order_item_id ?? index}`} className="flex flex-wrap items-center gap-2 text-sm">
            <Badge variant={finding.blocking || finding.high_priority ? "warning" : "muted"}>{finding.blocking ? "Stops the bill" : finding.high_priority ? "High priority" : "For information"}</Badge>
            <span>
              {finding.item_name ? <span className="font-medium">{finding.item_name}: </span> : null}
              {finding.label}
            </span>
            {finding.code === "R4" && finding.order_item_id !== null && auth.can("execution.correct") ? (
              <span className="flex gap-2">
                <ReasonDialog
                  trigger="Put back on the bill"
                  title={`Put ${finding.item_name ?? "the service"} back on the bill`}
                  description="The work was done, so the service is charged again."
                  confirmLabel="Put back"
                  onConfirm={(reason) => decide.mutateAsync({ itemId: finding.order_item_id ?? 0, decision: "reinstate", reason })}
                />
                <ReasonDialog
                  trigger="Keep it removed"
                  title={`Keep ${finding.item_name ?? "the service"} off the bill`}
                  description="The work stays on record, without a charge or staff credit."
                  confirmLabel="Keep removed"
                  onConfirm={(reason) => decide.mutateAsync({ itemId: finding.order_item_id ?? 0, decision: "confirm_cancellation", reason })}
                />
              </span>
            ) : null}
          </li>
        ))}
      </ul>
    </div>
  );
}

function DraftTable({ bill, breakdown }: { bill: BillPreview; breakdown: Breakdown }) {
  const auth = useAuth();
  const canDiscount = auth.can("discount.apply");
  const invoiceDiscount = bill.discounts?.find((discount) => discount.order_item_id === null);

  if (breakdown.lines.length === 0) {
    return <p className="text-sm text-muted-foreground">Nothing on this visit can be charged yet.</p>;
  }

  return (
    <div className="overflow-x-auto">
      <table className="w-full text-sm" aria-label="Draft bill">
        <thead>
          <tr className="border-b text-left text-xs text-muted-foreground">
            <th className="py-2 pr-2 font-medium">Item</th>
            <th className="py-2 pr-2 text-right font-medium">Price</th>
            <th className="py-2 pr-2 text-right font-medium">Discount</th>
            <th className="py-2 text-right font-medium">Amount</th>
          </tr>
        </thead>
        <tbody>
          {breakdown.lines.map((line) => (
            <tr key={line.order_item_id} className="border-b align-top">
              <td className="py-2 pr-2">
                {line.description}
                {line.quantity > 1 ? <span className="text-muted-foreground"> × {line.quantity}</span> : null}
                {canDiscount ? (
                  <div className="mt-1">
                    <DiscountDialog bill={bill} lines={breakdown.lines} defaultLine={line.order_item_id} />
                  </div>
                ) : null}
              </td>
              <td className="py-2 pr-2 text-right tabular-nums">{formatKobo(line.line_value_kobo)}</td>
              <td className="py-2 pr-2 text-right tabular-nums">{line.line_discount_kobo > 0 ? `-${formatKobo(line.line_discount_kobo)}` : ""}</td>
              <td className="py-2 text-right tabular-nums">{formatKobo(line.line_value_kobo - line.line_discount_kobo)}</td>
            </tr>
          ))}
        </tbody>
        <tfoot className="tabular-nums">
          <Row label="Subtotal" value={formatKobo(breakdown.subtotal_kobo - breakdown.line_discount_total_kobo)} />
          {breakdown.invoice_discount_kobo > 0 ? (
            <Row label={`Discount on the bill${invoiceDiscount?.kind === "percent" ? ` (${formatBasisPoints(invoiceDiscount.value)})` : ""}`} value={`-${formatKobo(breakdown.invoice_discount_kobo)}`} />
          ) : null}
          {breakdown.tax.enabled ? (
            <Row label={`${breakdown.tax.name} ${formatBasisPoints(breakdown.tax.rate_bp)}${breakdown.tax.mode === "inclusive" ? " (included in prices)" : ""}`} value={formatKobo(breakdown.tax_kobo)} />
          ) : null}
          <tr>
            <th scope="row" className="pt-3 text-left text-base font-semibold" colSpan={3}>
              Total
            </th>
            <td className="pt-3 text-right text-base font-semibold" data-testid="bill-total">
              {formatKobo(breakdown.total_kobo)}
            </td>
          </tr>
          <Row label="Paid so far" value={formatKobo(bill.paid_kobo ?? 0)} muted />
          <Row label="Balance" value={formatKobo(bill.balance_kobo ?? breakdown.total_kobo)} muted />
        </tfoot>
      </table>
      {canDiscount ? (
        <div className="mt-2">
          <DiscountDialog bill={bill} lines={breakdown.lines} />
        </div>
      ) : null}
    </div>
  );
}

function Row({ label, value, muted = false }: { label: string; value: string; muted?: boolean }) {
  return (
    <tr className={muted ? "text-muted-foreground" : undefined}>
      <th scope="row" className="pt-1.5 text-left font-normal" colSpan={3}>
        {label}
      </th>
      <td className="pt-1.5 text-right">{value}</td>
    </tr>
  );
}

function Discounts({ bill }: { bill: BillPreview }) {
  const auth = useAuth();
  const remove = useBillMutation(billRequests.removeDiscount);
  const withdraw = useBillMutation(billRequests.withdrawDiscount);
  const approve = useBillMutation(billRequests.approveDiscount);
  const reject = useBillMutation(billRequests.rejectDiscount);
  const approval = useRefundStep();
  const active = bill.discounts ?? [];
  const pending = bill.pending_discounts ?? [];

  if (active.length === 0 && pending.length === 0) {
    return null;
  }

  return (
    <div className="space-y-2">
      <h3 className="text-sm font-medium">Discounts</h3>
      <ul className="divide-y rounded-lg border text-sm" aria-label="Discounts">
        {active.map((discount) => (
          <li key={discount.id} className="flex flex-wrap items-center justify-between gap-2 p-2">
            <span>
              <span className="font-medium">{discount.item_name ?? "Whole bill"}</span>: {discount.kind === "percent" ? formatBasisPoints(discount.value) : formatKobo(discount.value)}
              {discount.amount_kobo !== null && discount.kind === "percent" ? <span className="text-muted-foreground tabular-nums"> ({formatKobo(discount.amount_kobo)})</span> : null}
              <span className="block text-xs text-muted-foreground">
                {discount.reason}. Given by {discount.applied_by}
                {discount.approved_by ? `, approved by ${discount.approved_by}` : ""}
              </span>
            </span>
            {auth.can("discount.apply") ? (
              <ReasonDialog trigger="Remove" triggerVariant="ghost" title="Remove this discount" description="The discount comes off the bill. It stays on record." confirmLabel="Remove" onConfirm={(reason) => remove.mutateAsync({ discountId: discount.id, reason })} />
            ) : null}
          </li>
        ))}
        {pending.map((discount) => (
          <li key={discount.id} className="flex flex-wrap items-center justify-between gap-2 p-2">
            <span>
              <Badge variant="warning">Waiting for approval</Badge> <span className="font-medium">{discount.item_name ?? "Whole bill"}</span>: {discount.kind === "percent" ? formatBasisPoints(discount.value) : formatKobo(discount.value)}
              <span className="block text-xs text-muted-foreground">
                {discount.reason}. Asked for by {discount.applied_by}. Not on the bill until approved.
              </span>
            </span>
            <span className="flex gap-2">
              {discount.mine ? (
                <ConfirmDialog trigger="Withdraw" title="Withdraw this request" description="The discount will not be given." confirmLabel="Withdraw" onConfirm={async () => void (await withdraw.mutateAsync({ requestId: discount.approval_request_id }))} />
              ) : null}
              {!discount.mine && auth.can("discount.approve") ? (
                <>
                  <ConfirmDialog
                    trigger="Approve"
                    title="Approve this discount?"
                    description="It counts on the bill at once, and the person who asked is told."
                    confirmLabel={approval.refundKobo !== null ? `Approve and refund ${formatKobo(approval.refundKobo)}` : "Approve"}
                    onConfirm={async () => void (await approval.attempt((refund, key) => approve.mutateAsync({ requestId: discount.approval_request_id, refund, key })))}
                  >
                    {approval.section}
                  </ConfirmDialog>
                  <ReasonDialog trigger="Reject" title="Reject this discount" description="The bill stays as it is. The person who asked is told." confirmLabel="Reject" destructive onConfirm={(reason) => reject.mutateAsync({ requestId: discount.approval_request_id, reason })} />
                </>
              ) : null}
            </span>
          </li>
        ))}
      </ul>
    </div>
  );
}

/**
 * Finalise sends the total the screen shows. If someone changed the bill
 * meanwhile the server refuses with TOTAL_CHANGED, and the new total is shown
 * for the person to check (FR-INV-005). One key per press, so a retry on a
 * weak connection finalises once.
 */
function FinaliseControls({ bill }: { bill: BillPreview }) {
  const auth = useAuth();
  const finalise = useBillMutation(billRequests.finalise);
  const { key, reset } = useIdempotencyKey();
  const [message, setMessage] = useState<string | null>(null);
  const total = bill.breakdown?.total_kobo ?? 0;
  const blocking = bill.blocking ?? [];
  const canFinalise = auth.can("invoice.finalise");
  const canOverride = auth.can("invoice.finalise_with_exception");

  async function run(exceptionReason?: string) {
    setMessage(null);

    try {
      await finalise.mutateAsync({ orderId: bill.order_id, displayedTotal: total, exceptionReason, key });
    } catch (error) {
      reset();

      if (error instanceof ApiError && error.code === "TOTAL_CHANGED") {
        const changed = (error.data.breakdown as { total_kobo?: number } | undefined)?.total_kobo;
        setMessage(`The bill changed while you were looking at it${changed !== undefined ? `: the total is now ${formatKobo(changed)}` : ""}. Check it and finalise again.`);

        return;
      }

      const text = error instanceof ApiError ? error.message : "Something went wrong. Please try again.";
      setMessage(text);

      if (exceptionReason !== undefined) {
        throw error;
      }
    }
  }

  if (!canFinalise && !canOverride) {
    return null;
  }

  return (
    <div className="space-y-2 border-t pt-4">
      {message ? <Alert variant="warning">{message}</Alert> : null}
      {blocking.length > 0 ? (
        <p className="text-sm text-muted-foreground">
          {canOverride ? "Sort out the items marked “Stops the bill”, or finalise with an exception and say why." : "Sort out the items marked “Stops the bill” first, or ask a supervisor."}
        </p>
      ) : null}
      {bill.nothing_to_bill ? <p className="text-sm text-muted-foreground">Nothing on this visit can be charged. Cancel the visit instead.</p> : null}
      <div className="flex flex-wrap gap-2">
        {canFinalise ? (
          <Button type="button" disabled={!bill.can_finalise || finalise.isPending} onClick={() => void run()}>
            {finalise.isPending ? "Finalising..." : `Finalise bill, ${formatKobo(total)}`}
          </Button>
        ) : null}
        {canOverride && blocking.length > 0 && !bill.nothing_to_bill ? (
          <ReasonDialog
            trigger="Finalise with exception"
            triggerVariant="secondary"
            triggerSize="default"
            title="Finalise with an exception"
            description={`The bill is issued although ${blocking.length === 1 ? "one thing is" : `${blocking.length} things are`} not sorted out. Services nobody recorded are still charged; extra services waiting for approval are left off. This is recorded and shown to the owner.`}
            confirmLabel={`Finalise, ${formatKobo(total)}`}
            onConfirm={(reason) => run(reason)}
          />
        ) : null}
      </div>
    </div>
  );
}
