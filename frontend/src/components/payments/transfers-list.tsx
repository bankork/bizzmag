"use client";

import Link from "next/link";
import { useState } from "react";
import { ConfirmDialog } from "@/components/admin/confirm-dialog";
import { TransferBadge } from "@/components/payments/payments-panel";
import { ReasonDialog } from "@/components/visits/reason-dialog";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import { useIdempotencyKey } from "@/lib/api/idempotency";
import { paymentRequests, useMoneyMutation, useTransfers } from "@/lib/api/payments";
import type { Transfer, TransferStatus } from "@/lib/api/types";
import { formatDateTime } from "@/lib/format";
import { formatKobo } from "@/lib/money";

const FILTERS: { value: TransferStatus; label: string }[] = [
  { value: "unverified", label: "Waiting" },
  { value: "verified", label: "Confirmed" },
  { value: "rejected", label: "Not received" },
];

/**
 * Bank transfers to check against the salon's account, oldest first
 * (FR-PAY-013, §14.17). A transfer counts towards the bill as soon as it is
 * recorded; "Not received" reverses it and the balance comes back.
 */
export function TransfersList() {
  const [status, setStatus] = useState<TransferStatus>("unverified");
  const transfers = useTransfers(status);

  return (
    <div className="space-y-4">
      <p className="text-sm text-muted-foreground">Check each one against the bank app or statement. Ones waiting two days or more are marked.</p>
      <div className="flex flex-wrap gap-2" role="group" aria-label="Show">
        {FILTERS.map((filter) => (
          <Button key={filter.value} type="button" size="sm" variant={filter.value === status ? "default" : "outline"} aria-pressed={filter.value === status} onClick={() => setStatus(filter.value)}>
            {filter.label}
          </Button>
        ))}
      </div>
      {transfers.isPending ? <Skeleton className="h-40 w-full" /> : null}
      {transfers.isError ? <Alert variant="destructive">{transfers.error.message}</Alert> : null}
      {transfers.data && transfers.data.length === 0 ? <p className="text-sm text-muted-foreground">{status === "unverified" ? "No transfers waiting. Every transfer has been checked." : "None."}</p> : null}
      {transfers.data && transfers.data.length > 0 ? (
        <ul className="divide-y rounded-xl border bg-card" aria-label="Transfers">
          {transfers.data.map((transfer) => (
            <li key={transfer.id}>
              <TransferRow transfer={transfer} />
            </li>
          ))}
        </ul>
      ) : null}
    </div>
  );
}

function TransferRow({ transfer }: { transfer: Transfer }) {
  const verify = useMoneyMutation(paymentRequests.verify);
  const reject = useMoneyMutation(paymentRequests.reject);
  const { key, reset } = useIdempotencyKey();
  const waiting = transfer.transfer_status === "unverified";

  return (
    <div className="flex flex-col gap-2 p-3 sm:flex-row sm:items-center sm:justify-between">
      <div className="min-w-0 space-y-0.5 text-sm">
        <p>
          <span className="font-semibold tabular-nums">{formatKobo(transfer.amount_kobo)}</span>
          {transfer.external_reference ? <span className="text-muted-foreground">, {transfer.external_reference}</span> : null}
        </p>
        <p className="text-xs text-muted-foreground">
          {transfer.order.customer_name},{" "}
          <Link href={`/desk/visit/?id=${transfer.order.id}`} className="underline-offset-4 hover:underline">
            visit {transfer.order.reference}
          </Link>
          . Taken by {transfer.recorded_by.name}, {formatDateTime(transfer.recorded_at)}
          {transfer.receipt ? `. Receipt ${transfer.receipt.number}` : ""}
        </p>
        {transfer.verification?.reason ? <p className="text-xs text-muted-foreground">Note: {transfer.verification.reason}</p> : null}
      </div>
      <div className="flex shrink-0 flex-wrap items-center gap-2 sm:flex-nowrap">
        {waiting && transfer.days_waiting >= 2 ? <Badge variant="warning">Waiting {transfer.days_waiting} days</Badge> : null}
        {transfer.transfer_status ? <TransferBadge status={transfer.transfer_status} /> : null}
        {waiting ? (
          <ConfirmDialog
            trigger="Confirm"
            title={`Confirm ${formatKobo(transfer.amount_kobo)} arrived`}
            description="Only when you can see it in the salon's account."
            confirmLabel="It arrived"
            onConfirm={async () => {
              await verify.mutateAsync({ paymentId: transfer.id, key });
              reset();
            }}
          />
        ) : null}
        {transfer.transfer_status !== "rejected" ? (
          <ReasonDialog
            trigger="Not received"
            triggerSize="default"
            title={`${formatKobo(transfer.amount_kobo)} not received`}
            description="The payment is reversed automatically and the visit owes the money again. The desk sees it on the visit."
            confirmLabel="Mark not received"
            destructive
            onConfirm={async (reason) => {
              await reject.mutateAsync({ paymentId: transfer.id, reason, key });
              reset();
            }}
          />
        ) : null}
      </div>
    </div>
  );
}
