"use client";

import { useRef, useState } from "react";
import { Paperclip } from "lucide-react";
import { ConfirmDialog } from "@/components/admin/confirm-dialog";
import { DocumentActions } from "@/components/payments/document-actions";
import { RecordPaymentDialog } from "@/components/payments/record-payment-dialog";
import { METHOD_IN_SENTENCE, METHOD_LABELS } from "@/components/payments/refund-step";
import { FormField } from "@/components/shared/form-field";
import { ReasonDialog } from "@/components/visits/reason-dialog";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent, CardHeader, CardTitle } from "@/components/ui/card";
import { Input } from "@/components/ui/input";
import { NativeSelect } from "@/components/ui/native-select";
import { Skeleton } from "@/components/ui/skeleton";
import { Textarea } from "@/components/ui/textarea";
import { ApiError } from "@/lib/api/errors";
import { useIdempotencyKey } from "@/lib/api/idempotency";
import { fetchPaymentProof, paymentRequests, PROOF_TYPES, proofProblem, uploadPaymentProof, useMoneyMutation, useVisitPayments } from "@/lib/api/payments";
import type { Payment, PaymentMethod, PaymentStatus, VisitPayments } from "@/lib/api/types";
import { useAuth } from "@/lib/auth/auth-provider";
import { formatDateTime, parseNaira } from "@/lib/format";
import { formatKobo } from "@/lib/money";

export const STATUS_LABELS: Record<PaymentStatus, string> = { unpaid: "Unpaid", partially_paid: "Part paid", paid: "Paid" };

/**
 * The money on a visit (SRS §8.3, FR-PAY-012): total, paid and balance as
 * separate figures, every payment with its receipt, and refunds. Reversing
 * and refunding are shown only to people allowed to do them (FR-REF-002);
 * the server checks again.
 */
export function PaymentsPanel({ orderId }: { orderId: number }) {
  const auth = useAuth();
  const money = useVisitPayments(orderId);

  if (money.isPending) {
    return <Skeleton className="h-48 w-full" />;
  }

  if (money.isError) {
    return <Alert variant="destructive">{money.error.message}</Alert>;
  }

  const data = money.data;
  const cancelled = data.order_status === "cancelled";

  return (
    <Card id="payments" className="scroll-mt-28">
      <CardHeader className="flex flex-row items-center justify-between gap-2">
        <CardTitle>Payments</CardTitle>
        <Badge variant={data.payment_status === "paid" ? "success" : data.payment_status === "partially_paid" ? "warning" : "muted"}>{STATUS_LABELS[data.payment_status]}</Badge>
      </CardHeader>
      <CardContent className="space-y-4">
        <dl className="grid grid-cols-3 gap-2 text-center" aria-label="Money on this visit">
          <Figure label={data.order_status === "open" ? "Bill so far" : "Total"} value={data.total_kobo} />
          <Figure label="Paid" value={data.paid_kobo} testId="paid" />
          <Figure label="Balance" value={data.balance_kobo} strong testId="balance" />
        </dl>
        <div className="flex flex-wrap gap-2">
          {!cancelled && auth.can("payment.record") ? <RecordPaymentDialog money={data} /> : null}
          {data.paid_kobo > 0 && auth.can("refund.issue") ? <RefundDialog money={data} /> : null}
        </div>
        {data.payments.length > 0 ? (
          <ul className="divide-y rounded-lg border text-sm" aria-label="Payments received">
            {data.payments.map((payment) => (
              <li key={payment.id}>
                <PaymentRow payment={payment} money={data} />
              </li>
            ))}
          </ul>
        ) : (
          <p className="text-sm text-muted-foreground">Nothing paid yet.</p>
        )}
        {data.refunds.length > 0 ? (
          <div className="space-y-1.5">
            <h3 className="text-sm font-medium">Refunds</h3>
            <ul className="divide-y rounded-lg border text-sm" aria-label="Refunds">
              {data.refunds.map((refund) => (
                <li key={refund.id} className="flex flex-wrap items-center justify-between gap-2 p-2">
                  <span>
                    <span className="font-medium tabular-nums">-{formatKobo(refund.amount_kobo)}</span> by {METHOD_IN_SENTENCE[refund.method]}
                    <span className="block text-xs text-muted-foreground">
                      {refund.reason}. {refund.by}, {formatDateTime(refund.at)}
                    </span>
                  </span>
                </li>
              ))}
            </ul>
          </div>
        ) : null}
        {data.deliveries.length > 0 ? (
          <p className="text-xs text-muted-foreground">
            Last email: {data.deliveries[0].recipient},{" "}
            {data.deliveries[0].status === "sent" ? "sent" : data.deliveries[0].status === "failed" ? `not sent (${data.deliveries[0].error ?? "refused"})` : "waiting to go out"}.
          </p>
        ) : null}
      </CardContent>
    </Card>
  );
}

function Figure({ label, value, strong = false, testId }: { label: string; value: number; strong?: boolean; testId?: string }) {
  return (
    <div className="rounded-lg border p-2">
      <dt className="text-xs text-muted-foreground">{label}</dt>
      <dd className={`tabular-nums ${strong ? "text-lg font-semibold" : "font-medium"}`} data-testid={testId}>
        {formatKobo(value)}
      </dd>
    </div>
  );
}

function PaymentRow({ payment, money }: { payment: Payment; money: VisitPayments }) {
  const auth = useAuth();
  const reverse = useMoneyMutation(paymentRequests.reverse);
  const { key, reset } = useIdempotencyKey();
  const reversed = payment.reversal !== null;

  return (
    <div className="space-y-2 p-2">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <span>
          <span className={`font-medium tabular-nums ${reversed ? "line-through text-muted-foreground" : ""}`}>{formatKobo(payment.amount_kobo)}</span> by {METHOD_IN_SENTENCE[payment.method]}
          {payment.external_reference ? <span className="text-muted-foreground">, {payment.external_reference}</span> : null}
          <span className="block text-xs text-muted-foreground">
            {payment.recorded_by.name}, {formatDateTime(payment.recorded_at)}
            {payment.receipt ? `. Receipt ${payment.receipt.number}${payment.receipt.part_payment ? " (part payment)" : ""}` : ""}
          </span>
        </span>
        <span className="flex flex-wrap items-center gap-1.5">
          {payment.transfer_status ? <TransferBadge status={payment.transfer_status} /> : null}
          {reversed ? <Badge variant="muted">Reversed</Badge> : null}
          {!reversed && auth.can("payment.reverse") ? (
            <ReasonDialog
              trigger="Reverse"
              triggerVariant="ghost"
              title={`Reverse ${formatKobo(payment.amount_kobo)}`}
              description="For a payment entered by mistake. The payment and its receipt stay on record, marked Reversed, and the balance goes back up."
              confirmLabel="Reverse payment"
              destructive
              onConfirm={async (reason) => {
                await reverse.mutateAsync({ paymentId: payment.id, reason, key });
                reset();
              }}
            />
          ) : null}
        </span>
      </div>
      {payment.reversal ? (
        <p className="text-xs text-muted-foreground">
          Reversed by {payment.reversal.by}: {payment.reversal.reason}
        </p>
      ) : null}
      <ProofControls payment={payment} />
      {payment.receipt ? <DocumentActions type="receipt" id={payment.receipt.id} number={payment.receipt.number} customerEmail={money.customer.email} /> : null}
    </div>
  );
}

export function TransferBadge({ status }: { status: NonNullable<Payment["transfer_status"]> }) {
  return <Badge variant={status === "verified" ? "success" : status === "rejected" ? "muted" : "warning"}>{status === "verified" ? "Transfer confirmed" : status === "rejected" ? "Not received" : "Unverified"}</Badge>;
}

/**
 * Money given back, in full or in part, with the method used (FR-REF-001).
 * Never more than what was paid. Does not change staff credit (FR-REF-009).
 */
function RefundDialog({ money }: { money: VisitPayments }) {
  const [amount, setAmount] = useState("");
  const [method, setMethod] = useState<PaymentMethod>("cash");
  const [reason, setReason] = useState("");
  const refund = useMoneyMutation(paymentRequests.refund);
  const { key, reset } = useIdempotencyKey();

  return (
    <ConfirmDialog
      trigger="Give refund"
      title="Give a refund"
      description={`Up to ${formatKobo(money.paid_kobo)}, what the customer has paid. Staff credit does not change; correct the bill for that.`}
      confirmLabel="Give refund"
      onConfirm={async () => {
        const kobo = parseNaira(amount);

        if (kobo === null || kobo <= 0) {
          throw new ApiError({ status: 422, code: "VALIDATION_FAILED", message: "Enter the amount in naira, for example 5,000." });
        }

        if (reason.trim().length < 3) {
          throw new ApiError({ status: 422, code: "VALIDATION_FAILED", message: "Say why the money is given back." });
        }

        await refund.mutateAsync({ orderId: money.order_id, amountKobo: kobo, method, reason: reason.trim(), key });
        reset();
        setAmount("");
        setReason("");
      }}
    >
      <FormField id="refund-amount" label="Amount (₦)" hint={`At most ${formatKobo(money.paid_kobo)}`}>
        <Input id="refund-amount" inputMode="decimal" value={amount} onChange={(event) => setAmount(event.target.value)} />
      </FormField>
      <FormField id="refund-how" label="How the money goes back">
        <NativeSelect id="refund-how" value={method} onChange={(event) => setMethod(event.target.value as PaymentMethod)}>
          {(Object.keys(METHOD_LABELS) as PaymentMethod[]).map((option) => (
            <option key={option} value={option}>
              {METHOD_LABELS[option]}
            </option>
          ))}
        </NativeSelect>
      </FormField>
      <FormField id="refund-reason" label="Reason">
        <Textarea id="refund-reason" rows={2} value={reason} onChange={(event) => setReason(event.target.value)} />
      </FormField>
    </ConfirmDialog>
  );
}

/** Open the payment's proof, or add one when it has none (optional evidence, kept once). */
function ProofControls({ payment }: { payment: Payment }) {
  const auth = useAuth();
  const input = useRef<HTMLInputElement>(null);
  const [failure, setFailure] = useState<string | null>(null);
  const [opening, setOpening] = useState(false);
  const attach = useMoneyMutation((file: File) => uploadPaymentProof(payment.id, file));

  if (!payment.proof && !auth.can("payment.record")) {
    return null;
  }

  async function open() {
    setOpening(true);
    setFailure(null);
    const tab = window.open("", "_blank");

    try {
      const url = URL.createObjectURL(await fetchPaymentProof(payment.id));

      if (tab) {
        tab.location.href = url;
      }
    } catch (error) {
      tab?.close();
      setFailure(error instanceof ApiError ? error.message : "The proof could not be opened.");
    } finally {
      setOpening(false);
    }
  }

  return (
    <div className="flex flex-wrap items-center gap-2 text-xs">
      {payment.proof ? (
        <button type="button" onClick={() => void open()} disabled={opening} className="inline-flex h-8 items-center gap-1.5 rounded-[9px] bg-[#f3eef7] px-2.5 font-semibold text-primary hover:bg-muted">
          <Paperclip className="size-3.5" aria-hidden />
          {opening ? "Opening..." : `Proof: ${payment.proof.name}`}
        </button>
      ) : (
        <>
          <input
            ref={input}
            type="file"
            accept={PROOF_TYPES}
            className="sr-only"
            id={`proof-${payment.id}`}
            onChange={async (event) => {
              const file = event.target.files?.[0];
              event.target.value = "";
              setFailure(null);

              if (!file) {
                return;
              }

              const problem = proofProblem(file);

              if (problem) {
                setFailure(problem);

                return;
              }

              try {
                await attach.mutateAsync(file);
              } catch (error) {
                setFailure(error instanceof ApiError ? (error.fieldMessage("proof") ?? error.message) : "The proof could not be uploaded.");
              }
            }}
          />
          <label htmlFor={`proof-${payment.id}`} className="inline-flex h-8 cursor-pointer items-center gap-1.5 rounded-[9px] border border-dashed border-[#d9cde2] px-2.5 font-semibold text-[#3f1c60] hover:bg-muted">
            <Paperclip className="size-3.5" aria-hidden />
            {attach.isPending ? "Uploading..." : "Add proof of payment"}
          </label>
        </>
      )}
      {failure ? <span className="text-destructive">{failure}</span> : null}
    </div>
  );
}
