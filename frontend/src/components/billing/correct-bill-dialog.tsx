"use client";

import { useState } from "react";
import { METHOD_LABELS } from "@/components/payments/refund-step";
import { FormField } from "@/components/shared/form-field";
import { ItemPicker } from "@/components/visits/item-picker";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Dialog, DialogClose, DialogContent, DialogDescription, DialogFooter, DialogTitle, DialogTrigger } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { NativeSelect } from "@/components/ui/native-select";
import { Skeleton } from "@/components/ui/skeleton";
import { Textarea } from "@/components/ui/textarea";
import { ApiError } from "@/lib/api/errors";
import { useIdempotencyKey } from "@/lib/api/idempotency";
import { paymentRequests, useMoneyMutation } from "@/lib/api/payments";
import type { AmendmentChanges, AmendmentPreview, DiscountKind, Invoice, OrderItem, PaymentMethod } from "@/lib/api/types";
import { useOrder } from "@/lib/api/visits";
import { useAuth } from "@/lib/auth/auth-provider";
import { parseNaira, parsePercent } from "@/lib/format";
import { formatKobo } from "@/lib/money";
import type { VisitChoice } from "@/lib/visits";

type DiscountChange = { scope: string; kind: DiscountKind | "none"; value: string };

/**
 * Corrects a final bill with a new revision (FR-INV-007): remove, put
 * back or add items, approve extra services asked for after the bill,
 * change prices and discounts. "Check the new bill" shows the old and new
 * totals side by side without saving anything; saving sends the total that
 * was shown, so a bill changed meanwhile is refused (TOTAL_CHANGED). When
 * the new total is below what was paid, the refund of the difference is
 * saved with it (FR-INV-013). Revision 1 is never changed.
 */
export function CorrectBillDialog({ invoice }: { invoice: Invoice }) {
  const auth = useAuth();
  const [open, setOpen] = useState(false);
  const order = useOrder(open ? invoice.order.id : null);
  const [remove, setRemove] = useState<number[]>([]);
  const [reinstate, setReinstate] = useState<number[]>([]);
  const [approve, setApprove] = useState<number[]>([]);
  const [prices, setPrices] = useState<Record<number, string>>({});
  const [added, setAdded] = useState<{ choice: VisitChoice; quantity: number }[]>([]);
  const [picking, setPicking] = useState(false);
  const [discount, setDiscount] = useState<DiscountChange>({ scope: "", kind: "percent", value: "" });
  const [reason, setReason] = useState("");
  const [method, setMethod] = useState<PaymentMethod>("cash");
  const [preview, setPreview] = useState<AmendmentPreview | null>(null);
  const [failure, setFailure] = useState<string | null>(null);
  const [checking, setChecking] = useState(false);
  const amend = useMoneyMutation(paymentRequests.amend);
  const { key, reset } = useIdempotencyKey();

  function start(next: boolean) {
    setOpen(next);

    if (next) {
      setRemove([]);
      setReinstate([]);
      setApprove([]);
      setPrices({});
      setAdded([]);
      setPicking(false);
      setDiscount({ scope: "", kind: "percent", value: "" });
      setReason("");
      setMethod("cash");
      setPreview(null);
      setFailure(null);
      reset();
    }
  }

  function changes(): AmendmentChanges {
    const priceChanges = Object.entries(prices)
      .filter(([, value]) => value.trim() !== "")
      .map(([itemId, value]) => {
        const kobo = parseNaira(value);

        if (kobo === null) {
          throw new ApiError({ status: 422, code: "VALIDATION_FAILED", message: `"${value}" is not a price in naira.` });
        }

        return { order_item_id: Number(itemId), price_kobo: kobo };
      });
    const discounts: AmendmentChanges["discounts"] = [];

    if (discount.scope !== "") {
      const value = discount.kind === "none" ? null : discount.kind === "percent" ? parsePercent(discount.value) : parseNaira(discount.value);

      if (discount.kind !== "none" && (value === null || value === 0)) {
        throw new ApiError({ status: 422, code: "VALIDATION_FAILED", message: discount.kind === "percent" ? "Enter the discount as a percentage, for example 10." : "Enter the discount in naira, for example 2,000." });
      }

      discounts.push({ order_item_id: discount.scope === "bill" ? null : Number(discount.scope), kind: discount.kind, value });
    }

    return {
      reason: reason.trim(),
      ...(remove.length > 0 ? { remove } : {}),
      ...(reinstate.length > 0 ? { reinstate } : {}),
      ...(approve.length > 0 ? { approve } : {}),
      ...(added.length > 0 ? { add: added.map((entry) => ({ catalogue_item_id: entry.choice.id, quantity: entry.quantity })) } : {}),
      ...(priceChanges.length > 0 ? { prices: priceChanges } : {}),
      ...(discounts.length > 0 ? { discounts } : {}),
    };
  }

  async function check() {
    setFailure(null);
    setPreview(null);

    if (reason.trim().length < 3) {
      setFailure("Say why the bill is being corrected.");

      return;
    }

    setChecking(true);

    try {
      setPreview(await paymentRequests.previewAmendment({ orderId: invoice.order.id, changes: changes() }));
    } catch (error) {
      setFailure(error instanceof ApiError ? (Object.values(error.fields)[0]?.[0] ?? error.message) : "The new bill could not be worked out. Please try again.");
    } finally {
      setChecking(false);
    }
  }

  async function save() {
    if (!preview) {
      return;
    }

    setFailure(null);
    const refund = preview.refund_required_kobo > 0 ? { amount_kobo: preview.refund_required_kobo, method } : undefined;

    try {
      await amend.mutateAsync({ orderId: invoice.order.id, changes: { ...changes(), ...(refund ? { refund } : {}) }, displayedTotal: preview.proposed.total_kobo, key });
      setOpen(false);
    } catch (error) {
      reset();
      setPreview(null);
      setFailure(error instanceof ApiError && error.code === "TOTAL_CHANGED" ? "The bill changed while you were working. Check the new bill again." : error instanceof ApiError ? error.message : "The correction could not be saved. Please try again.");
    }
  }

  /** Any edit clears the preview, so what is saved is always what was checked. */
  function edit(change: () => void) {
    setPreview(null);
    change();
  }

  function toggle(list: number[], setList: (next: number[]) => void, id: number) {
    setPreview(null);
    setList(list.includes(id) ? list.filter((value) => value !== id) : [...list, id]);
  }

  const items = order.data?.items ?? [];
  const billable = items.filter((item) => item.status === "requested" || item.status === "approved");
  const removed = items.filter((item) => item.status === "cancelled");
  const waiting = items.filter((item) => item.status === "pending_approval");
  const needsRefund = (preview?.refund_required_kobo ?? 0) > 0;

  return (
    <Dialog open={open} onOpenChange={start}>
      <DialogTrigger render={<Button type="button" variant="outline" />}>Correct bill</DialogTrigger>
      <DialogContent className="max-w-2xl">
        <DialogTitle>Correct {invoice.number_printed}</DialogTitle>
        <DialogDescription>This makes revision {invoice.current_revision_no + 1}. The current revision stays exactly as it is. Staff credit follows the new bill.</DialogDescription>
        {order.isPending ? <Skeleton className="mt-4 h-40 w-full" /> : null}
        {order.data ? (
          <div className="mt-4 space-y-4 text-sm">
            <Section title="Remove">
              {billable.map((item) => (
                <Check key={item.id} label={label(item)} checked={remove.includes(item.id)} onChange={() => toggle(remove, setRemove, item.id)} note={item.work ? "Recorded work on it is cancelled too." : undefined} />
              ))}
            </Section>
            {removed.length > 0 ? (
              <Section title="Put back on the bill">
                {removed.map((item) => (
                  <Check key={item.id} label={label(item)} checked={reinstate.includes(item.id)} onChange={() => toggle(reinstate, setReinstate, item.id)} />
                ))}
              </Section>
            ) : null}
            {waiting.length > 0 ? (
              <Section title="Approve extra services asked for after the bill">
                {waiting.map((item) => (
                  <Check key={item.id} label={label(item)} checked={approve.includes(item.id)} onChange={() => toggle(approve, setApprove, item.id)} note={item.request_note ?? undefined} />
                ))}
              </Section>
            ) : null}
            <Section title="Change a price">
              {billable.map((item) => (
                <div key={item.id} className="flex items-center justify-between gap-2">
                  <span>{label(item)}</span>
                  <Input
                    id={`price-${item.id}`}
                    aria-label={`New price for ${label(item)}`}
                    className="w-32"
                    inputMode="decimal"
                    placeholder="New price ₦"
                    value={prices[item.id] ?? ""}
                    onChange={(event) => {
                      setPreview(null);
                      setPrices({ ...prices, [item.id]: event.target.value });
                    }}
                  />
                </div>
              ))}
            </Section>
            <Section title="Discount">
              <div className="grid gap-2 sm:grid-cols-3">
                <NativeSelect aria-label="Discount on" value={discount.scope} onChange={(event) => edit(() => setDiscount({ ...discount, scope: event.target.value }))}>
                  <option value="">No change</option>
                  <option value="bill">The whole bill</option>
                  {billable.map((item) => (
                    <option key={item.id} value={item.id}>
                      {item.name}
                    </option>
                  ))}
                </NativeSelect>
                <NativeSelect aria-label="Discount type" value={discount.kind} disabled={discount.scope === ""} onChange={(event) => edit(() => setDiscount({ ...discount, kind: event.target.value as DiscountChange["kind"] }))}>
                  <option value="percent">Percentage</option>
                  <option value="fixed">Amount in naira</option>
                  <option value="none">Remove the discount</option>
                </NativeSelect>
                <Input aria-label="Discount value" inputMode="decimal" placeholder={discount.kind === "percent" ? "%" : "₦"} disabled={discount.scope === "" || discount.kind === "none"} value={discount.value} onChange={(event) => edit(() => setDiscount({ ...discount, value: event.target.value }))} />
              </div>
              <p className="text-xs text-muted-foreground">Within your own limit; there is no approval step on a billed visit.</p>
            </Section>
            <Section title="Add">
              {added.map((entry, index) => (
                <div key={`${entry.choice.id}-${index}`} className="flex items-center justify-between gap-2 rounded-lg border p-2">
                  <span>
                    {entry.choice.name}
                    {entry.quantity > 1 ? ` × ${entry.quantity}` : ""}
                  </span>
                  <Button type="button" variant="ghost" size="sm" onClick={() => edit(() => setAdded(added.filter((_, position) => position !== index)))}>
                    Take off
                  </Button>
                </div>
              ))}
              {picking ? (
                <ItemPicker
                  label="Find a service or product to add"
                  onPick={(choice) =>
                    edit(() => {
                      setAdded([...added, { choice, quantity: 1 }]);
                      setPicking(false);
                    })
                  }
                />
              ) : (
                <Button type="button" variant="outline" size="sm" onClick={() => setPicking(true)}>
                  Add a service or product
                </Button>
              )}
            </Section>
            <FormField id="correction-reason" label="Reason">
              <Textarea id="correction-reason" rows={2} maxLength={500} value={reason} onChange={(event) => edit(() => setReason(event.target.value))} />
            </FormField>
            {preview ? (
              <div className="space-y-2 rounded-lg border p-3" aria-label="New bill">
                <div className="grid grid-cols-2 gap-2 text-center">
                  <div>
                    <p className="text-xs text-muted-foreground">Now (revision {preview.current.revision_no})</p>
                    <p className="font-medium tabular-nums">{formatKobo(preview.current.total_kobo)}</p>
                  </div>
                  <div>
                    <p className="text-xs text-muted-foreground">New (revision {preview.proposed.revision_no})</p>
                    <p className="text-lg font-semibold tabular-nums" data-testid="corrected-total">
                      {formatKobo(preview.proposed.total_kobo)}
                    </p>
                  </div>
                </div>
                <ul className="divide-y text-xs">
                  {preview.proposed.lines.map((line) => (
                    <li key={line.order_item_id} className="flex justify-between py-1">
                      <span>
                        {line.description}
                        {line.quantity > 1 ? ` × ${line.quantity}` : ""}
                      </span>
                      <span className="tabular-nums">{formatKobo(line.line_value_kobo - line.line_discount_kobo)}</span>
                    </li>
                  ))}
                </ul>
                <p className="text-xs text-muted-foreground">
                  Paid so far {formatKobo(preview.paid_kobo)}. Balance after {formatKobo(preview.balance_after_kobo)}.
                </p>
                {needsRefund && auth.can("refund.issue") ? (
                  <div className="space-y-2">
                    <Alert variant="warning">The new bill is below what was paid, so {formatKobo(preview.refund_required_kobo)} is refunded with this correction.</Alert>
                    <FormField id="correction-refund" label="How the money goes back">
                      <NativeSelect id="correction-refund" value={method} onChange={(event) => setMethod(event.target.value as PaymentMethod)}>
                        {(Object.keys(METHOD_LABELS) as PaymentMethod[]).map((option) => (
                          <option key={option} value={option}>
                            {METHOD_LABELS[option]}
                          </option>
                        ))}
                      </NativeSelect>
                    </FormField>
                  </div>
                ) : null}
                {needsRefund && !auth.can("refund.issue") ? <Alert variant="destructive">The new bill is below what was paid. Only someone who can give refunds can save this correction.</Alert> : null}
              </div>
            ) : null}
            {failure ? <Alert variant="destructive">{failure}</Alert> : null}
          </div>
        ) : null}
        <DialogFooter>
          <DialogClose render={<Button type="button" variant="outline" />}>Back</DialogClose>
          {preview ? (
            <Button type="button" disabled={amend.isPending || (needsRefund && !auth.can("refund.issue"))} onClick={() => void save()}>
              {amend.isPending ? "Saving..." : needsRefund ? `Save and refund ${formatKobo(preview.refund_required_kobo)}` : `Save correction, ${formatKobo(preview.proposed.total_kobo)}`}
            </Button>
          ) : (
            <Button type="button" disabled={checking || !order.data} onClick={() => void check()}>
              {checking ? "Working it out..." : "Check the new bill"}
            </Button>
          )}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

function label(item: OrderItem): string {
  return `${item.name}${item.quantity > 1 ? ` × ${item.quantity}` : ""}`;
}

function Section({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <fieldset className="space-y-2">
      <legend className="mb-1 font-medium">{title}</legend>
      {children}
    </fieldset>
  );
}

function Check({ label: text, checked, onChange, note }: { label: string; checked: boolean; onChange: () => void; note?: string }) {
  return (
    <label className="flex items-start gap-2">
      <input type="checkbox" className="mt-1" checked={checked} onChange={onChange} />
      <span>
        {text}
        {note ? <span className="block text-xs text-muted-foreground">{note}</span> : null}
      </span>
    </label>
  );
}
