"use client";

import { useCallback, useState } from "react";
import { FormField } from "@/components/shared/form-field";
import { Alert } from "@/components/ui/alert";
import { NativeSelect } from "@/components/ui/native-select";
import { ApiError } from "@/lib/api/errors";
import { newIdempotencyKey } from "@/lib/api/idempotency";
import type { PaymentMethod, RefundChoice } from "@/lib/api/types";
import { useAuth } from "@/lib/auth/auth-provider";
import { formatKobo } from "@/lib/money";

export const METHOD_LABELS: Record<PaymentMethod, string> = { cash: "Cash", pos: "POS", transfer: "Bank transfer" };

/** How a method reads mid-sentence: "by cash", "by POS", "by bank transfer". */
export const METHOD_IN_SENTENCE: Record<PaymentMethod, string> = { cash: "cash", pos: "POS", transfer: "bank transfer" };

/**
 * A change on an open visit that would bring the bill below what the
 * customer has paid needs a refund of the difference in the same step
 * (FR-PAY-015). The first press tries the change; if the server answers
 * REFUND_REQUIRED, this shows the amount and asks how the money goes back,
 * inside the same dialog, and the next press sends both together with one
 * idempotency key. Without refund.issue the person is told to ask a
 * supervisor.
 */
export function useRefundStep() {
  const auth = useAuth();
  const [required, setRequired] = useState<number | null>(null);
  const [method, setMethod] = useState<PaymentMethod>("cash");
  const [key, setKey] = useState(newIdempotencyKey);
  const canRefund = auth.can("refund.issue");

  const reset = useCallback(() => {
    setRequired(null);
    setMethod("cash");
    setKey(newIdempotencyKey());
  }, []);

  /** Runs the change, adding the refund once one is known to be needed. */
  async function attempt<T>(request: (refund: RefundChoice | undefined, key: string) => Promise<T>): Promise<T> {
    if (required !== null) {
      if (!canRefund) {
        throw new ApiError({ status: 403, code: "FORBIDDEN", message: "Only a supervisor or the owner can give the refund this change needs." });
      }

      const result = await request({ amount_kobo: required, method }, key);
      reset();

      return result;
    }

    try {
      return await request(undefined, key);
    } catch (error) {
      if (error instanceof ApiError && error.code === "REFUND_REQUIRED") {
        const amount = Number(error.data.refund_kobo ?? 0);
        setRequired(amount);

        throw new ApiError({
          status: 409,
          code: "REFUND_REQUIRED",
          message: canRefund
            ? `This brings the bill below what the customer has paid. Choose how the ${formatKobo(amount)} refund is given, then confirm again.`
            : `This brings the bill below what the customer has paid, so ${formatKobo(amount)} has to be refunded. Ask a supervisor or the owner to make this change.`,
        });
      }

      throw error;
    }
  }

  const section =
    required !== null && canRefund ? (
      <div className="space-y-2 rounded-lg border p-3">
        <Alert variant="warning">Refund of {formatKobo(required)} given with this change.</Alert>
        <FormField id="refund-method" label="How the money goes back">
          <NativeSelect id="refund-method" value={method} onChange={(event) => setMethod(event.target.value as PaymentMethod)}>
            {(Object.keys(METHOD_LABELS) as PaymentMethod[]).map((option) => (
              <option key={option} value={option}>
                {METHOD_LABELS[option]}
              </option>
            ))}
          </NativeSelect>
        </FormField>
      </div>
    ) : null;

  return { attempt, section, reset, refundKobo: required };
}
