"use client";

import Link from "next/link";
import { useState } from "react";
import { ArrowLeftRight } from "lucide-react";
import { DataTable, Pager, usePaging, type Column } from "@/components/shared/data-table";
import { UnderlineTab, UnderlineTabs } from "@/components/shared/kit";
import { ConfirmDialog } from "@/components/admin/confirm-dialog";
import { TransferBadge } from "@/components/payments/payments-panel";
import { ReasonDialog } from "@/components/visits/reason-dialog";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { useIdempotencyKey } from "@/lib/api/idempotency";
import { paymentRequests, useMoneyMutation, useTransfers } from "@/lib/api/payments";
import type { Transfer, TransferStatus } from "@/lib/api/types";
import { formatDateTime } from "@/lib/format";
import { formatKobo } from "@/lib/money";
import { useAreaLinks } from "@/lib/area-links";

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
  const links = useAreaLinks();
  const [status, setStatus] = useState<TransferStatus>("unverified");
  const paging = usePaging();
  const transfers = useTransfers(status, paging.query);
  const columns: Column<Transfer>[] = [
    {
      key: "amount",
      header: "Amount",
      cell: (transfer) => (
        <span className="block">
          <span className="block font-bold tabular-nums">{formatKobo(transfer.amount_kobo)}</span>
          <span className="block text-xs font-normal text-muted-foreground">{transfer.external_reference ?? "No reference"}</span>
        </span>
      ),
    },
    {
      key: "visit",
      header: "Customer and visit",
      cell: (transfer) => (
        <span className="block">
          <span className="block font-semibold">{transfer.order.customer_name}</span>
          <Link href={links.visit(transfer.order.id)} className="text-xs font-semibold text-primary hover:underline">
            visit {transfer.order.reference}
          </Link>
        </span>
      ),
    },
    {
      key: "taken",
      header: "Taken",
      hideBelow: "md",
      cell: (transfer) => (
        <span className="block text-[13px]">
          {transfer.recorded_by.name}
          <span className="block text-xs text-muted-foreground">
            {formatDateTime(transfer.recorded_at)}
            {transfer.receipt ? `, receipt ${transfer.receipt.number}` : ""}
          </span>
          {transfer.verification?.reason ? <span className="block text-xs text-muted-foreground">Note: {transfer.verification.reason}</span> : null}
        </span>
      ),
    },
    {
      key: "status",
      header: "Status",
      cell: (transfer) => (
        <span className="flex flex-wrap gap-1.5">
          {transfer.transfer_status ? <TransferBadge status={transfer.transfer_status} /> : null}
          {transfer.transfer_status === "unverified" && transfer.days_waiting >= 2 ? <Badge variant="warning">{transfer.days_waiting} days</Badge> : null}
        </span>
      ),
    },
    { key: "actions", header: <span className="sr-only">Actions</span>, align: "right", cell: (transfer) => <TransferActions transfer={transfer} /> },
  ];

  return (
    <div className="flex flex-col gap-5">
      <p className="text-muted-foreground">Check each one against the bank app or statement. Ones waiting two days or more are marked.</p>
      <UnderlineTabs label="Show">
        {FILTERS.map((filter) => (
          <UnderlineTab
            key={filter.value}
            active={filter.value === status}
            count={filter.value === status ? transfers.data?.pagination?.total : undefined}
            onClick={() => {
              setStatus(filter.value);
              paging.reset();
            }}
          >
            {filter.label}
          </UnderlineTab>
        ))}
      </UnderlineTabs>
      {transfers.isError ? <Alert variant="destructive">{transfers.error.message}</Alert> : null}
      <DataTable
        label="Transfers"
        columns={columns}
        rows={transfers.data?.items}
        rowKey={(transfer) => transfer.id}
        loading={transfers.isPending || transfers.isPlaceholderData}
        empty={{ icon: ArrowLeftRight, title: status === "unverified" ? "No transfers waiting" : "None here", body: status === "unverified" ? "Every transfer has been checked." : undefined }}
        footer={<Pager pagination={transfers.data?.pagination} onPage={paging.onPage} onPageSize={paging.onPageSize} noun="transfer" />}
      />
    </div>
  );
}

function TransferActions({ transfer }: { transfer: Transfer }) {
  const verify = useMoneyMutation(paymentRequests.verify);
  const reject = useMoneyMutation(paymentRequests.reject);
  const { key, reset } = useIdempotencyKey();
  const waiting = transfer.transfer_status === "unverified";

  return (
    <div className="relative z-10 flex flex-wrap justify-end gap-2">
        {waiting ? (
          <ConfirmDialog
            trigger="Confirm"
            triggerSize="sm"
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
            triggerSize="sm"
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
  );
}
