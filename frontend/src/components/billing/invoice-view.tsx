"use client";

import { Segmented, SegmentedButton } from "@/components/shared/kit";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useState } from "react";
import { ArrowLeft, ChevronRight, Scissors, UserRound } from "lucide-react";
import { cn } from "cn";
import { RecordPaymentDialog } from "@/components/payments/record-payment-dialog";
import { CorrectBillDialog } from "@/components/billing/correct-bill-dialog";
import { DocumentActions } from "@/components/payments/document-actions";
import { ReasonDialog } from "@/components/visits/reason-dialog";
import { Alert } from "@/components/ui/alert";
import { Skeleton } from "@/components/ui/skeleton";
import { useInvoice } from "@/lib/api/billing";
import { useIdempotencyKey } from "@/lib/api/idempotency";
import { paymentRequests, useMoneyMutation, useVisitPayments } from "@/lib/api/payments";
import type { Invoice } from "@/lib/api/types";
import { useAuth } from "@/lib/auth/auth-provider";
import { formatBasisPoints, formatDateTime } from "@/lib/format";
import { formatKobo } from "@/lib/money";
import { useAreaLinks } from "@/lib/area-links";

/**
 * One issued invoice, read-only (FR-INV-004, FR-INV-006), as the bizzmag
 * design shows it: the printed page with its lines, discounts, the tax as
 * it was when billed and the total, and beside it the balance, the
 * payments and the visit and customer it belongs to. An exception is shown
 * with its reason (R9). Every revision can be opened and printed;
 * corrections and voids are offered to the people allowed to make them
 * (FR-INV-007, FR-INV-015).
 */
export function InvoiceView() {
  const links = useAreaLinks();
  const params = useSearchParams();
  const id = Number(params.get("id")) || null;
  const invoice = useInvoice(id);
  const auth = useAuth();
  const [shown, setShown] = useState<number | null>(null);
  const money = useVisitPayments(invoice.data?.order.id ?? 0, Boolean(invoice.data) && (auth.can("payment.record") || auth.can("order.view_all")));

  if (id === null) {
    return <Alert variant="destructive">No invoice was chosen.</Alert>;
  }

  if (invoice.isPending) {
    return <Skeleton className="h-96 w-full rounded-[18px]" />;
  }

  if (invoice.isError) {
    return <Alert variant="destructive">{invoice.error.message}</Alert>;
  }

  const data = invoice.data;
  const revisionNo = shown ?? data.current_revision_no;
  const revision = data.revisions.find((candidate) => candidate.revision_no === revisionNo) ?? data.revisions[data.revisions.length - 1];
  const first = data.revisions[0];
  const voided = data.status === "voided";
  const current = revision?.revision_no === data.current_revision_no;
  const settled = !voided && data.balance_kobo === 0;
  const status = voided
    ? { label: "Voided", className: "bg-[#f1eff2] text-[#5a4e60]" }
    : settled
      ? { label: "Paid", className: "bg-success-soft text-success" }
      : data.paid_kobo > 0
        ? { label: "Part paid", className: "bg-warning-soft text-[#8f5300]" }
        : { label: "Unpaid", className: "bg-danger-soft text-[#a1202a]" };
  const issued = data.finalised_at ? new Intl.DateTimeFormat("en-NG", { day: "numeric", month: "long", year: "numeric", hour: "2-digit", minute: "2-digit", hour12: false, timeZone: "Africa/Lagos" }).format(new Date(data.finalised_at)) : "";
  const billedDay = data.business_day ? new Intl.DateTimeFormat("en-NG", { day: "numeric", month: "long", year: "numeric", timeZone: "UTC" }).format(new Date(`${(first?.business_day ?? data.business_day)}T00:00:00Z`)) : "";
  const percentPaid = data.total_kobo > 0 ? Math.min(100, Math.round((data.paid_kobo / data.total_kobo) * 100)) : 0;
  const payments = money.data?.payments ?? [];
  const refunds = money.data?.refunds ?? [];

  return (
    <div className="flex flex-col gap-5">
      <Link href={links.invoices} className="inline-flex items-center gap-1 self-start text-[13px] font-semibold text-primary hover:underline">
        <ArrowLeft className="size-4" aria-hidden />
        Invoices
      </Link>

      <div className="flex flex-wrap items-end justify-between gap-3.5">
        <div className="min-w-0">
          <div className="flex flex-wrap items-center gap-2.5">
            <h1 className="font-heading text-[28px] font-extrabold tracking-[-0.02em] tabular-nums">{data.number_printed}</h1>
            <span className={cn("rounded-full px-2.5 py-0.5 text-xs font-semibold", status.className)}>{status.label}</span>
            {data.current_revision_no > 1 && !voided ? <span className="rounded-full bg-info-soft px-2.5 py-0.5 text-xs font-semibold text-info">Corrected, revision {data.current_revision_no}</span> : null}
          </div>
          <p className="mt-1 text-[13px] text-muted-foreground">
            Issued {issued}
            {first ? ` by ${first.created_by}` : ""}
            {!voided ? ` · ${settled ? "Settled" : `${formatKobo(data.balance_kobo)} still to pay`}` : ""}
          </p>
        </div>
        <div className="flex flex-wrap items-start gap-2.5">
          <DocumentActions type="invoice" id={data.id} number={data.number_printed} printOnly={voided} customerEmail={money.data?.customer.email ?? null} />
          {!voided && money.data && auth.can("payment.record") ? <RecordPaymentDialog money={money.data} /> : null}
          {!voided && auth.can("invoice.amend") ? <CorrectBillDialog invoice={data} /> : null}
          {!voided && data.paid_kobo === 0 && auth.can("invoice.void") ? <VoidDialog invoice={data} /> : null}
        </div>
      </div>

      {voided && data.void ? (
        <Alert variant="warning">
          Voided by {data.void.by} on {formatDateTime(data.void.at)}: &ldquo;{data.void.reason}&rdquo;. The number stays on record; the visit was reopened and gets a new number when billed again.
        </Alert>
      ) : null}

      {data.exception ? (
        <Alert variant="warning">
          Billed with an exception by {data.exception.by}: &ldquo;{data.exception.reason}&rdquo;. Not sorted out at the time: {data.exception.discrepancies.map((item) => item.item_name ?? item.code).join(", ")}.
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
          {!current && revision ? <DocumentActions type="invoice" id={data.id} number={revision.number_printed} revision={revision.revision_no} printOnly /> : null}
        </div>
      ) : null}

      <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_340px]">
        {revision ? (
          <article aria-label="Invoice" className="relative flex flex-col gap-8 overflow-hidden rounded-md border bg-card px-6 py-8 shadow-[0_18px_40px_-28px_rgba(30,14,38,0.35)] sm:px-[52px] sm:py-12">
            {settled && current ? (
              <span aria-hidden className="pointer-events-none absolute top-[200px] right-12 rotate-[-12deg] rounded-xl border-4 border-success px-[22px] py-2 font-heading text-[34px] font-extrabold tracking-[0.08em] text-success opacity-60">
                PAID
              </span>
            ) : null}
            <div className="flex flex-wrap items-start justify-between gap-6">
              <div className="flex items-center gap-3.5">
                <span aria-hidden className="flex size-[52px] items-center justify-center rounded-[14px] bg-plum font-heading text-2xl font-extrabold text-gold">
                  {(data.salon?.name ?? "b").slice(0, 1).toUpperCase()}
                </span>
                <div>
                  <p className="font-heading text-lg font-extrabold">{data.salon?.name ?? auth.me?.business.name}</p>
                  <p className="text-xs text-muted-foreground">{[data.salon?.address, data.salon?.phone].filter(Boolean).join(" · ")}</p>
                </div>
              </div>
              <div className="text-right">
                <p className="text-xs font-bold tracking-[0.08em] text-gold-text uppercase">Invoice</p>
                <p className="font-heading text-xl font-extrabold tabular-nums">{revision.number_printed}</p>
              </div>
            </div>

            <div className="grid gap-4 border-y border-[#efe8f4] py-[18px] text-[13px] sm:grid-cols-3">
              <div>
                <p className="text-xs text-muted-foreground">Billed to</p>
                <p className="font-bold">{data.order.customer_name}</p>
                {data.customer?.phone_display ? <p className="text-[#3d3342] tabular-nums">{data.customer.phone_display}</p> : null}
              </div>
              <div>
                <p className="text-xs text-muted-foreground">Date</p>
                <p className="font-bold">{billedDay}</p>
                <p className="text-[#3d3342]">Visit {data.order.reference}</p>
              </div>
              <div>
                <p className="text-xs text-muted-foreground">Served by</p>
                <p className="font-bold">{data.served_by && data.served_by.length > 0 ? data.served_by.join(", ") : "Not recorded"}</p>
                {first ? <p className="text-[#3d3342]">Billed by {first.created_by}</p> : null}
              </div>
            </div>

            {revision.revision_no > 1 ? (
              <p className="-mt-4 text-[13px] text-muted-foreground">
                {current ? "Corrected" : `Revision ${revision.revision_no}, no longer current. Corrected`} by {revision.created_by}, {formatDateTime(revision.created_at)}: {revision.reason}
              </p>
            ) : !current ? (
              <p className="-mt-4 text-[13px] text-muted-foreground">The original bill, no longer current.</p>
            ) : null}

            <div className="overflow-x-auto">
              <table className="w-full min-w-[480px] text-sm" aria-label="Invoice lines">
                <thead>
                  <tr className="border-b-2 border-[#1c1520] text-left text-xs font-bold text-[#3d3342]">
                    <th scope="col" className="pb-2.5">
                      Item
                    </th>
                    <th scope="col" className="w-[60px] pb-2.5 text-right">
                      Qty
                    </th>
                    <th scope="col" className="w-[110px] pb-2.5 text-right">
                      Price
                    </th>
                    <th scope="col" className="w-[120px] pb-2.5 text-right">
                      Amount
                    </th>
                  </tr>
                </thead>
                <tbody className="tabular-nums">
                  {revision.lines.map((line) => (
                    <tr key={line.order_item_id} className="border-b border-[#f0ebf3] align-top">
                      <td className="py-3.5 pr-2">
                        <span className="block font-semibold">{line.description}</span>
                        {line.original_price_kobo !== null ? <span className="block text-xs text-muted-foreground">Catalogue price {formatKobo(line.original_price_kobo)}</span> : null}
                        {line.line_discount_kobo > 0 ? <span className="block text-xs text-muted-foreground">Discount -{formatKobo(line.line_discount_kobo)}</span> : null}
                      </td>
                      <td className="py-3.5 pr-2 text-right">{line.quantity}</td>
                      <td className="py-3.5 pr-2 text-right">{formatKobo(line.unit_price_kobo)}</td>
                      <td className="py-3.5 text-right font-semibold">{formatKobo(line.line_value_kobo - line.line_discount_kobo)}</td>
                    </tr>
                  ))}
                </tbody>
                <tfoot className="tabular-nums">
                  <tr aria-hidden>
                    <td colSpan={4} className="h-3" />
                  </tr>
                  <Total label="Subtotal" value={formatKobo(revision.subtotal_kobo - revision.line_discount_kobo)} />
                  {revision.invoice_discount_kobo > 0 ? (
                    <Total label={`Discount on the bill${revision.invoice_discount?.kind === "percent" ? ` (${formatBasisPoints(revision.invoice_discount.value)})` : ""}`} value={`-${formatKobo(revision.invoice_discount_kobo)}`} />
                  ) : null}
                  {revision.tax.enabled ? (
                    <Total label={`${revision.tax.name} ${formatBasisPoints(revision.tax.rate_bp)}${revision.tax.mode === "inclusive" ? " (included in prices)" : ""}`} value={formatKobo(revision.tax_kobo)} />
                  ) : (
                    <Total label={revision.tax.name || "VAT"} value="Not charged" muted />
                  )}
                  <Total label="Total" value={formatKobo(revision.total_kobo)} strong />
                  {current && !voided ? (
                    <>
                      <Total label="Paid" value={formatKobo(data.paid_kobo)} tone="paid" />
                      <Total label="Balance due" value={formatKobo(data.balance_kobo)} tone="due" />
                    </>
                  ) : null}
                </tfoot>
              </table>
            </div>

            <p className="text-xs text-muted-foreground">Thank you for visiting. Please keep this invoice. Payments are recorded against its number.</p>
          </article>
        ) : null}

        <aside aria-label="Invoice summary" className="flex flex-col gap-4">
          {!voided ? (
            <section className="flex flex-col gap-2.5 rounded-[18px] bg-[#2a1433] p-5 text-white">
              <p className="text-[13px] font-semibold text-[#e8d9a8]">Balance due</p>
              <p className="font-heading text-[34px] font-extrabold tracking-[-0.02em] tabular-nums">{formatKobo(data.balance_kobo)}</p>
              <span className="h-2 overflow-hidden rounded bg-white/12" role="presentation">
                <span className="block h-full rounded bg-gold" style={{ width: `${percentPaid}%` }} />
              </span>
              <p className="text-[13px] text-[#cdbfd6] tabular-nums">
                {formatKobo(data.paid_kobo)} of {formatKobo(data.total_kobo)} paid · {percentPaid}%
              </p>
            </section>
          ) : null}

          {money.data ? (
            <section aria-label="Payments" className="flex flex-col gap-3.5 rounded-[18px] border bg-card p-5">
              <h2 className="font-heading text-base font-bold">Payments</h2>
              {payments.length === 0 && refunds.length === 0 ? <p className="text-sm text-muted-foreground">Nothing paid yet.</p> : null}
              <ol className="flex flex-col gap-3.5 border-l-2 border-[#efe8f4] pl-[18px]">
                {payments.map((payment) => (
                  <li key={payment.id} className="relative">
                    <span aria-hidden className={cn("absolute top-1.5 -left-[25px] size-3 rounded-full border-2 bg-card", payment.reversal ? "border-[#a1202a]" : "border-success")} />
                    <p className="flex flex-wrap items-center gap-2 font-semibold">
                      <span>{payment.method_label}</span>
                      <span className={cn("tabular-nums", payment.reversal ? "text-muted-foreground line-through" : "text-success")}>{formatKobo(payment.amount_kobo)}</span>
                      {payment.reversal ? <span className="text-xs font-semibold text-[#a1202a]">Reversed</span> : null}
                    </p>
                    <p className="text-xs text-muted-foreground">
                      {payment.recorded_by.name} · {formatDateTime(payment.recorded_at)}
                      {payment.receipt ? ` · Receipt ${payment.receipt.number}` : ""}
                      {payment.proof ? " · Proof kept" : ""}
                    </p>
                  </li>
                ))}
                {refunds.map((refund) => (
                  <li key={`refund-${refund.id}`} className="relative">
                    <span aria-hidden className="absolute top-1.5 -left-[25px] size-3 rounded-full border-2 border-[#a1202a] bg-card" />
                    <p className="flex flex-wrap items-center gap-2 font-semibold">
                      <span>Refund, {refund.method_label}</span>
                      <span className="text-[#a1202a] tabular-nums">-{formatKobo(refund.amount_kobo)}</span>
                    </p>
                    <p className="text-xs text-muted-foreground">
                      {refund.reason} · {refund.by} · {formatDateTime(refund.at)}
                    </p>
                  </li>
                ))}
              </ol>
            </section>
          ) : null}

          <section aria-label="Linked" className="flex flex-col gap-2.5 rounded-[18px] border bg-card p-5">
            <h2 className="font-heading text-base font-bold">Linked</h2>
            <Link href={links.visit(data.order.id)} className="flex items-center gap-3 rounded-xl border p-3 hover:bg-[#fbf8fd]">
              <span className="flex size-9 items-center justify-center rounded-[10px] bg-[#f3eef7] text-primary">
                <Scissors className="size-4" aria-hidden />
              </span>
              <span className="min-w-0 flex-1">
                <span className="block font-semibold">Visit {data.order.reference}</span>
                <span className="block text-xs text-muted-foreground">Services, who did them, history</span>
              </span>
              <ChevronRight className="size-4 text-muted-foreground" aria-hidden />
            </Link>
            {data.customer && auth.can("customer.view") ? (
              <Link href={`/${links.invoices.startsWith("/admin") ? "admin" : "desk"}/customers/edit/?id=${data.customer.id}`} className="flex items-center gap-3 rounded-xl border p-3 hover:bg-[#fbf8fd]">
                <span className="flex size-9 items-center justify-center rounded-[10px] bg-gold-soft text-gold-text">
                  <UserRound className="size-4" aria-hidden />
                </span>
                <span className="min-w-0 flex-1">
                  <span className="block font-semibold">{data.order.customer_name}</span>
                  <span className="block text-xs text-muted-foreground">
                    Customer profile, {data.customer.visits} {data.customer.visits === 1 ? "visit" : "visits"}
                  </span>
                </span>
                <ChevronRight className="size-4 text-muted-foreground" aria-hidden />
              </Link>
            ) : null}
          </section>
        </aside>
      </div>
    </div>
  );
}

function Total({ label, value, strong = false, muted = false, tone }: { label: string; value: string; strong?: boolean; muted?: boolean; tone?: "paid" | "due" }) {
  if (tone === "due") {
    return (
      <tr className="font-bold">
        <th scope="row" colSpan={3} className="rounded-l-lg bg-[#faf6ec] py-2.5 pl-3 text-left">
          {label}
        </th>
        <td className="rounded-r-lg bg-[#faf6ec] py-2.5 pr-3 text-right text-[#7a5a12]">{value}</td>
      </tr>
    );
  }

  return (
    <tr className={cn(strong && "font-heading text-xl font-extrabold", tone === "paid" && "text-success")}>
      <th scope="row" colSpan={3} className={cn("py-1.5 text-right font-[inherit]", !strong && !tone && "text-muted-foreground", strong && "border-t border-[#efe8f4] pt-3")}>
        {label}
      </th>
      <td className={cn("py-1.5 text-right", muted && "text-muted-foreground", strong && "border-t border-[#efe8f4] pt-3")}>{value}</td>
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
