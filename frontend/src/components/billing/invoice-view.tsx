"use client";

import { Segmented, SegmentedButton } from "@/components/shared/kit";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useState } from "react";
import { ArrowLeft } from "lucide-react";
import { CorrectBillDialog } from "@/components/billing/correct-bill-dialog";
import { DocumentActions } from "@/components/payments/document-actions";
import { ReasonDialog } from "@/components/visits/reason-dialog";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { useInvoice } from "@/lib/api/billing";
import { useIdempotencyKey } from "@/lib/api/idempotency";
import { paymentRequests, useMoneyMutation } from "@/lib/api/payments";
import type { Invoice } from "@/lib/api/types";
import { useAuth } from "@/lib/auth/auth-provider";
import { formatBasisPoints, formatDateTime } from "@/lib/format";
import { formatKobo } from "@/lib/money";
import { useAreaLinks } from "@/lib/area-links";

/**
 * One issued invoice, read-only (FR-INV-004, FR-INV-006): the lines,
 * discounts, the tax as it was when billed, the total, what has been paid
 * and the balance. An exception, when there was one, is shown with its
 * reason (R9). Every revision can be opened and printed; corrections and
 * voids are offered to the people allowed to make them (FR-INV-007,
 * FR-INV-015).
 */
export function InvoiceView() {
  const links = useAreaLinks();
  const params = useSearchParams();
  const id = Number(params.get("id")) || null;
  const invoice = useInvoice(id);
  const auth = useAuth();
  const [shown, setShown] = useState<number | null>(null);

  if (id === null) {
    return <Alert variant="destructive">No invoice was chosen.</Alert>;
  }

  if (invoice.isPending) {
    return <Skeleton className="h-96 w-full" />;
  }

  if (invoice.isError) {
    return <Alert variant="destructive">{invoice.error.message}</Alert>;
  }

  const data = invoice.data;
  const revisionNo = shown ?? data.current_revision_no;
  const revision = data.revisions.find((candidate) => candidate.revision_no === revisionNo) ?? data.revisions[data.revisions.length - 1];
  const voided = data.status === "voided";
  const current = revision?.revision_no === data.current_revision_no;

  return (
    <div className="space-y-4">
      <Link href={links.invoices} className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
        <ArrowLeft className="size-4" aria-hidden />
        Invoices
      </Link>
      <div className="flex flex-col gap-3 rounded-xl border bg-card p-4 sm:flex-row sm:items-start sm:justify-between">
        <div className="space-y-1">
          <div className="flex flex-wrap items-center gap-2">
            <h2 className="text-xl font-semibold tabular-nums">{data.number_printed}</h2>
            <Badge variant={voided ? "warning" : "muted"}>{voided ? "Voided" : data.current_revision_no > 1 ? `Corrected, revision ${data.current_revision_no}` : "Issued"}</Badge>
          </div>
          <p className="text-sm text-muted-foreground">
            {data.order.customer_name} ·{" "}
            <Link href={links.visit(data.order.id)} className="underline-offset-4 hover:underline">
              visit {data.order.reference}
            </Link>{" "}
            · {formatDateTime(data.finalised_at)} by {revision?.created_by}
          </p>
        </div>
        <div className="flex flex-wrap items-start gap-2">
          <DocumentActions type="invoice" id={data.id} number={data.number_printed} printOnly={voided} />
          {!voided && auth.can("invoice.amend") ? <CorrectBillDialog invoice={data} /> : null}
          {!voided && data.paid_kobo === 0 && auth.can("invoice.void") ? <VoidDialog invoice={data} /> : null}
        </div>
      </div>

      {voided && data.void ? (
        <Alert variant="warning">
          Voided by {data.void.by} on {formatDateTime(data.void.at)}: &ldquo;{data.void.reason}&rdquo;. The number stays on record; the visit was reopened and gets a new number when billed again.
        </Alert>
      ) : null}

      {data.revisions.length > 1 ? (
        <div className="flex flex-wrap items-center gap-3">
          <span className="text-[13px] font-semibold text-muted-foreground">Revisions</span>
          <Segmented label="Revisions">
            {data.revisions.map((candidate) => (
              <SegmentedButton key={candidate.revision_no} active={candidate.revision_no === revisionNo} onClick={() => setShown(candidate.revision_no)}>
                {candidate.revision_no === 1 ? "Original" : `R${candidate.revision_no}`}
              </SegmentedButton>
            ))}
          </Segmented>
        </div>
      ) : null}

      {data.exception ? (
        <Alert variant="warning">
          Billed with an exception by {data.exception.by}: &ldquo;{data.exception.reason}&rdquo;. Not sorted out at the time:{" "}
          {data.exception.discrepancies.map((item) => item.item_name ?? item.code).join(", ")}.
        </Alert>
      ) : null}

      {revision ? (
        <Card>
          <CardHeader className="space-y-1">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <CardTitle>{current ? "Invoice" : `Revision ${revision.revision_no}, no longer current`}</CardTitle>
              {!current ? <DocumentActions type="invoice" id={data.id} number={revision.number_printed} revision={revision.revision_no} printOnly /> : null}
            </div>
            {revision.revision_no > 1 ? (
              <p className="text-sm text-muted-foreground">
                Corrected by {revision.created_by}, {formatDateTime(revision.created_at)}: {revision.reason}
              </p>
            ) : null}
          </CardHeader>
          <CardContent className="overflow-x-auto">
            <table className="w-full text-sm" aria-label="Invoice lines">
              <thead>
                <tr className="border-b text-left text-xs text-muted-foreground">
                  <th className="py-2 pr-2 font-medium">Item</th>
                  <th className="py-2 pr-2 text-right font-medium">Qty</th>
                  <th className="py-2 pr-2 text-right font-medium">Price</th>
                  <th className="py-2 pr-2 text-right font-medium">Discount</th>
                  <th className="py-2 text-right font-medium">Amount</th>
                </tr>
              </thead>
              <tbody className="tabular-nums">
                {revision.lines.map((line) => (
                  <tr key={line.order_item_id} className="border-b align-top">
                    <td className="py-2 pr-2">
                      {line.description}
                      {line.original_price_kobo !== null ? <span className="block text-xs text-muted-foreground">Catalogue price {formatKobo(line.original_price_kobo)}</span> : null}
                    </td>
                    <td className="py-2 pr-2 text-right">{line.quantity}</td>
                    <td className="py-2 pr-2 text-right">{formatKobo(line.unit_price_kobo)}</td>
                    <td className="py-2 pr-2 text-right">{line.line_discount_kobo > 0 ? `-${formatKobo(line.line_discount_kobo)}` : ""}</td>
                    <td className="py-2 text-right">{formatKobo(line.line_value_kobo - line.line_discount_kobo)}</td>
                  </tr>
                ))}
              </tbody>
              <tfoot className="tabular-nums">
                <Total label="Subtotal" value={formatKobo(revision.subtotal_kobo - revision.line_discount_kobo)} />
                {revision.invoice_discount_kobo > 0 ? (
                  <Total label={`Discount on the bill${revision.invoice_discount?.kind === "percent" ? ` (${formatBasisPoints(revision.invoice_discount.value)})` : ""}`} value={`-${formatKobo(revision.invoice_discount_kobo)}`} />
                ) : null}
                {revision.tax.enabled ? (
                  <Total label={`${revision.tax.name} ${formatBasisPoints(revision.tax.rate_bp)}${revision.tax.mode === "inclusive" ? " (included in prices)" : ""}`} value={formatKobo(revision.tax_kobo)} />
                ) : null}
                <Total label="Total" value={formatKobo(revision.total_kobo)} strong />
                {current ? (
                  <>
                    <Total label="Paid so far" value={formatKobo(data.paid_kobo)} />
                    <Total label="Balance" value={formatKobo(data.balance_kobo)} strong />
                  </>
                ) : null}
              </tfoot>
            </table>
          </CardContent>
        </Card>
      ) : null}
    </div>
  );
}

function Total({ label, value, strong = false }: { label: string; value: string; strong?: boolean }) {
  return (
    <tr className={strong ? "font-semibold" : undefined}>
      <th scope="row" className="pt-1.5 text-left font-[inherit]" colSpan={4}>
        {label}
      </th>
      <td className="pt-1.5 text-right">{value}</td>
    </tr>
  );
}

/**
 * Voids a bill with nothing paid on it (FR-INV-015). The number is kept,
 * the visit reopens, and billing it again gives a new number.
 */
function VoidDialog({ invoice }: { invoice: Invoice }) {
  const voidBill = useMoneyMutation(paymentRequests.voidInvoice);
  const { key, reset } = useIdempotencyKey();

  return (
    <ReasonDialog
      trigger="Void bill"
      triggerVariant="destructive"
      triggerSize="default"
      title={`Void ${invoice.number}`}
      description="For a bill that should not have been issued, with nothing paid on it. The number stays on record as voided, staff credit for it is withdrawn, and the visit reopens for changes."
      confirmLabel="Void bill"
      destructive
      onConfirm={async (reason) => {
        await voidBill.mutateAsync({ invoiceId: invoice.id, reason, key });
        reset();
      }}
    />
  );
}
