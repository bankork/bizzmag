"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { ArrowLeft } from "lucide-react";
import { InvoicePdfButton } from "@/components/billing/invoice-pdf-button";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { useInvoice } from "@/lib/api/billing";
import { formatBasisPoints, formatDateTime } from "@/lib/format";
import { formatKobo } from "@/lib/money";

/**
 * One issued invoice, read-only (FR-INV-004, FR-INV-006): the lines,
 * discounts, the tax as it was when billed, the total, what has been paid
 * and the balance. An exception, when there was one, is shown with its
 * reason (R9).
 */
export function InvoiceView() {
  const params = useSearchParams();
  const id = Number(params.get("id")) || null;
  const invoice = useInvoice(id);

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
  const revision = data.revisions.find((candidate) => candidate.revision_no === data.current_revision_no) ?? data.revisions[data.revisions.length - 1];

  return (
    <div className="space-y-4">
      <Link href="/desk/invoices/" className="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground">
        <ArrowLeft className="size-4" aria-hidden />
        Invoices
      </Link>
      <div className="flex flex-col gap-3 rounded-xl border bg-card p-4 sm:flex-row sm:items-start sm:justify-between">
        <div className="space-y-1">
          <div className="flex flex-wrap items-center gap-2">
            <h2 className="text-xl font-semibold tabular-nums">{data.number}</h2>
            <Badge variant="muted">{data.status === "voided" ? "Voided" : "Issued"}</Badge>
          </div>
          <p className="text-sm text-muted-foreground">
            {data.order.customer_name} ·{" "}
            <Link href={`/desk/visit/?id=${data.order.id}`} className="underline-offset-4 hover:underline">
              visit {data.order.reference}
            </Link>{" "}
            · {formatDateTime(data.finalised_at)} by {revision?.created_by}
          </p>
        </div>
        <InvoicePdfButton invoiceId={data.id} number={data.number} />
      </div>

      {data.exception ? (
        <Alert variant="warning">
          Billed with an exception by {data.exception.by}: &ldquo;{data.exception.reason}&rdquo;. Not sorted out at the time:{" "}
          {data.exception.discrepancies.map((item) => item.item_name ?? item.code).join(", ")}.
        </Alert>
      ) : null}

      {revision ? (
        <Card>
          <CardHeader>
            <CardTitle>Invoice</CardTitle>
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
                <Total label="Paid so far" value={formatKobo(data.paid_kobo)} />
                <Total label="Balance" value={formatKobo(data.balance_kobo)} strong />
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
