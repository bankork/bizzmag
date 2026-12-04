"use client";

import { useState } from "react";
import { DocumentActions } from "@/components/payments/document-actions";
import { METHOD_IN_SENTENCE, METHOD_LABELS } from "@/components/payments/refund-step";
import { FormField, describedBy } from "@/components/shared/form-field";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle, DialogTrigger } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { ApiError } from "@/lib/api/errors";
import { useIdempotencyKey } from "@/lib/api/idempotency";
import { paymentRequests, PROOF_TYPES, proofProblem, uploadPaymentProof, useMoneyMutation } from "@/lib/api/payments";
import type { Payment, PaymentMethod, VisitPayments } from "@/lib/api/types";
import { parseNaira } from "@/lib/format";
import { formatKobo } from "@/lib/money";

const REFERENCE_LABELS: Record<PaymentMethod, { label: string; hint: string }> = {
  cash: { label: "Note (optional)", hint: "Anything worth knowing later." },
  pos: { label: "POS slip number", hint: "The RRN or reference printed on the terminal slip." },
  transfer: { label: "Sender name or bank reference", hint: "As it appears on the alert. The owner checks it against the bank account." },
};

/**
 * Takes a payment at the desk (FR-PAY-001 to 010): method, amount (the
 * balance to start with) and a reference. For cash, "Cash given" works out
 * the change to hand back; only the amount due is recorded (FR-PAY-008).
 * One idempotency key per dialog, so a retry never records twice. After
 * saving, the receipt is ready to print or share.
 */
export function RecordPaymentDialog({ money }: { money: VisitPayments }) {
  const [open, setOpen] = useState(false);
  const [method, setMethod] = useState<PaymentMethod>("cash");
  const [amount, setAmount] = useState("");
  const [given, setGiven] = useState("");
  const [reference, setReference] = useState("");
  const [failure, setFailure] = useState<string | null>(null);
  const [recorded, setRecorded] = useState<Payment | null>(null);
  const [proof, setProof] = useState<File | null>(null);
  const [proofFailure, setProofFailure] = useState<string | null>(null);
  const attach = useMoneyMutation(({ paymentId, file }: { paymentId: number; file: File }) => uploadPaymentProof(paymentId, file));
  const { key, reset } = useIdempotencyKey();
  const record = useMoneyMutation(paymentRequests.record);
  const partPayment = money.order_status === "open";

  const amountKobo = parseNaira(amount);
  const givenKobo = given.trim() === "" ? null : parseNaira(given);
  const change = amountKobo !== null && givenKobo !== null ? givenKobo - amountKobo : null;

  function start(next: boolean) {
    setOpen(next);

    if (next) {
      setMethod("cash");
      setAmount(formatNaira(money.balance_kobo));
      setGiven("");
      setReference("");
      setFailure(null);
      setRecorded(null);
      setProof(null);
      setProofFailure(null);
      reset();
    }
  }

  async function save() {
    setFailure(null);

    if (amountKobo === null || amountKobo <= 0) {
      setFailure("Enter the amount in naira, for example 20,000.");

      return;
    }

    if (amountKobo > money.balance_kobo) {
      setFailure(`That is more than the balance of ${formatKobo(money.balance_kobo)}. Give the change back instead of recording it.`);

      return;
    }

    if (proof && proofProblem(proof)) {
      setFailure(proofProblem(proof));

      return;
    }

    try {
      const result = await record.mutateAsync({ orderId: money.order_id, method, amountKobo, reference: reference.trim() === "" ? null : reference.trim(), key });
      setRecorded(result.recorded ?? null);
      reset();

      // The payment is saved first; a proof that fails to upload can be added from the payment later.
      if (proof && result.recorded) {
        try {
          await attach.mutateAsync({ paymentId: result.recorded.id, file: proof });
        } catch (error) {
          setProofFailure(error instanceof ApiError ? (error.fieldMessage("proof") ?? error.message) : "The proof could not be uploaded.");
        }
      }
    } catch (error) {
      setFailure(error instanceof ApiError ? (error.fieldMessage("amount_kobo") ?? error.message) : "The payment could not be saved. Please try again.");
    }
  }

  return (
    <Dialog open={open} onOpenChange={start}>
      {/* The dialog stays mounted after the balance reaches ₦0, so the receipt step can still be shown. */}
      {money.balance_kobo > 0 ? <DialogTrigger render={<Button type="button" />}>Record payment</DialogTrigger> : null}
      <DialogContent>
        {recorded?.receipt ? (
          <>
            <DialogTitle>Payment recorded</DialogTitle>
            <DialogDescription>
              {formatKobo(recorded.amount_kobo)} by {METHOD_IN_SENTENCE[recorded.method]}. Receipt {recorded.receipt.number}.
            </DialogDescription>
            <div className="mt-4 space-y-3">
              {proof && !proofFailure ? <Alert variant="success">Proof of payment kept: {proof.name}.</Alert> : null}
              {proofFailure ? <Alert variant="warning">The payment is saved, but the proof was not: {proofFailure} Add it from the payment in the list.</Alert> : null}
              {recorded.method === "transfer" ? <Alert variant="info">The transfer counts now and shows as Unverified until the owner confirms it arrived.</Alert> : null}
              <DocumentActions type="receipt" id={recorded.receipt.id} number={recorded.receipt.number} customerEmail={money.customer.email} />
            </div>
            <DialogFooter>
              <DialogClose render={<Button type="button" />}>Done</DialogClose>
            </DialogFooter>
          </>
        ) : (
          <>
            <DialogTitle>Record payment</DialogTitle>
            <DialogDescription>
              Balance {formatKobo(money.balance_kobo)}.{partPayment ? " The visit is not billed yet, so this is a part payment; it counts towards the bill automatically." : ""}
            </DialogDescription>
            <div className="mt-4 space-y-3">
              <fieldset className="space-y-2">
                <legend className="text-sm font-medium">Paid by</legend>
                <div className="grid grid-cols-3 gap-2">
                  {(Object.keys(METHOD_LABELS) as PaymentMethod[]).map((option) => (
                    <label key={option} className="flex cursor-pointer items-center justify-center gap-2 rounded-lg border p-2 text-sm has-[:checked]:border-primary has-[:checked]:bg-primary/5">
                      <input type="radio" name="payment-method" className="sr-only" checked={method === option} onChange={() => setMethod(option)} />
                      {METHOD_LABELS[option]}
                    </label>
                  ))}
                </div>
              </fieldset>
              <FormField id="payment-amount" label="Amount (₦)">
                <Input id="payment-amount" inputMode="decimal" value={amount} onChange={(event) => setAmount(event.target.value)} />
              </FormField>
              {method === "cash" ? (
                <FormField id="payment-given" label="Cash given (₦, optional)" hint="To work out the change. Only the amount above is recorded.">
                  <Input id="payment-given" inputMode="decimal" value={given} aria-describedby={describedBy("payment-given", "hint")} onChange={(event) => setGiven(event.target.value)} />
                </FormField>
              ) : null}
              {change !== null && change >= 0 ? (
                <p className="rounded-lg bg-muted p-2 text-sm" data-testid="change-due">
                  Change to give back: <span className="font-semibold tabular-nums">{formatKobo(change)}</span>
                </p>
              ) : null}
              {change !== null && change < 0 ? <p className="text-sm text-destructive">The cash given is less than the amount.</p> : null}
              <FormField id="payment-reference" label={REFERENCE_LABELS[method].label} hint={REFERENCE_LABELS[method].hint}>
                <Input id="payment-reference" maxLength={100} value={reference} aria-describedby={describedBy("payment-reference", "hint")} onChange={(event) => setReference(event.target.value)} />
              </FormField>
              <FormField id="payment-proof" label="Proof of payment (optional)" hint="A photo of the POS slip or a transfer screenshot. JPG, PNG or PDF, up to 5 MB.">
                <Input
                  id="payment-proof"
                  type="file"
                  accept={PROOF_TYPES}
                  aria-describedby={describedBy("payment-proof", "hint")}
                  className="h-auto py-2 file:mr-3 file:rounded-lg file:border-0 file:bg-[#f3eef7] file:px-3 file:py-1.5 file:text-sm file:font-semibold file:text-primary"
                  onChange={(event) => setProof(event.target.files?.[0] ?? null)}
                />
              </FormField>
              {failure ? <Alert variant="destructive">{failure}</Alert> : null}
            </div>
            <DialogFooter>
              <DialogClose render={<Button type="button" variant="outline" />}>Back</DialogClose>
              <Button type="button" disabled={record.isPending || attach.isPending} onClick={() => void save()}>
                {record.isPending || attach.isPending ? "Saving..." : `Record ${amountKobo !== null && amountKobo > 0 ? formatKobo(amountKobo) : "payment"}`}
              </Button>
            </DialogFooter>
          </>
        )}
      </DialogContent>
    </Dialog>
  );
}

/** ₦20,000 shown as "20,000"; kobo kept only when there are some. */
export function formatNaira(kobo: number): string {
  return formatKobo(kobo).replace("₦", "").replace(/\.00$/, "");
}
