"use client";

import Link from "next/link";
import { useState } from "react";
import { cn } from "cn";
import { Pager, usePaging } from "@/components/shared/data-table";
import { StatCard, StatGrid, UnderlineTab, UnderlineTabs } from "@/components/shared/kit";
import { useToast } from "@/components/shared/toast";
import { ReasonDialog } from "@/components/visits/reason-dialog";
import { Alert } from "@/components/ui/alert";
import { Skeleton } from "@/components/ui/skeleton";
import { ApiError } from "@/lib/api/errors";
import { newIdempotencyKey, useIdempotencyKey } from "@/lib/api/idempotency";
import { paymentRequests, useMoneyMutation, useTransfers } from "@/lib/api/payments";
import type { Transfer, TransferStatus } from "@/lib/api/types";
import { useAreaLinks } from "@/lib/area-links";
import { formatDateTime } from "@/lib/format";
import { formatKobo } from "@/lib/money";

const TABS: { value: TransferStatus; label: string }[] = [
  { value: "unverified", label: "To check" },
  { value: "verified", label: "Received" },
  { value: "rejected", label: "Not received" },
];

/**
 * Admin › Bank transfers (FR-PAY-013, §14.17, the bizzmag design): the
 * desk records a transfer when the customer shows the alert; check the
 * bank app, then confirm each one here, or several at once. A transfer
 * counts towards the bill as soon as it is recorded; "Not received"
 * reverses it, the bill owes again and it goes to the Review queue.
 */
export function TransfersList() {
  const toast = useToast();
  const [status, setStatus] = useState<TransferStatus>("unverified");
  const [selected, setSelected] = useState<Transfer[]>([]);
  const [bulkBusy, setBulkBusy] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);
  const paging = usePaging();
  const transfers = useTransfers(status, paging.query);
  const verify = useMoneyMutation(paymentRequests.verify);
  const rows = transfers.data?.items;
  const counts = transfers.data?.counts;
  const summary = transfers.data?.summary;
  const waiting = status === "unverified";
  const isSelected = (transfer: Transfer) => selected.some((other) => other.id === transfer.id);

  async function receiveSelected() {
    setBulkBusy(true);
    setFailure(null);

    try {
      for (const transfer of selected) {
        await verify.mutateAsync({ paymentId: transfer.id, key: newIdempotencyKey() });
      }

      toast(`${selected.length} marked received`);
      setSelected([]);
    } catch (error) {
      setFailure(error instanceof ApiError ? error.message : "Something went wrong. Please try again.");
    } finally {
      setBulkBusy(false);
    }
  }

  return (
    <div className="flex flex-col gap-[22px]">
      <StatGrid label="Figures">
        <StatCard label="To check" value={summary ? formatKobo(summary.waiting_kobo) : "-"} note={counts ? `${counts.unverified} ${counts.unverified === 1 ? "transfer" : "transfers"}` : " "} featured />
        <StatCard
          label="Oldest"
          value={summary?.oldest ? daysSince(summary.oldest.recorded_at) : "None"}
          note={summary?.oldest ? `${summary.oldest.customer_name}, ${formatKobo(summary.oldest.amount_kobo)}` : "Nothing waiting"}
        />
        <StatCard label="Received this week" value={summary ? formatKobo(summary.received_week_kobo) : "-"} note={summary ? `${summary.received_week} ${summary.received_week === 1 ? "transfer" : "transfers"}` : " "} />
        <StatCard label="Not received" value={counts?.rejected ?? "-"} note="Back to owing" />
      </StatGrid>

      <section aria-label="Transfer list" className="overflow-hidden rounded-[18px] border bg-card">
        <div className="px-5">
          <UnderlineTabs label="Show">
            {TABS.map((tab) => (
              <UnderlineTab
                key={tab.value}
                active={tab.value === status}
                count={counts?.[tab.value]}
                onClick={() => {
                  setStatus(tab.value);
                  setSelected([]);
                  paging.reset();
                }}
              >
                {tab.label}
              </UnderlineTab>
            ))}
          </UnderlineTabs>
        </div>

        {selected.length > 0 ? (
          <div className="mx-5 mt-3.5 flex items-center gap-2.5 rounded-xl bg-sidebar px-3.5 py-2.5 text-white">
            <strong className="tabular-nums">
              {selected.length} selected · {formatKobo(selected.reduce((sum, transfer) => sum + transfer.amount_kobo, 0))}
            </strong>
            <span className="flex-1" />
            <button type="button" onClick={receiveSelected} disabled={bulkBusy} className="h-[34px] rounded-[9px] bg-gold px-3 text-[13px] font-bold text-[#1e0e26] disabled:opacity-70">
              {bulkBusy ? "Saving..." : "All received"}
            </button>
            <button type="button" onClick={() => setSelected([])} className="h-[34px] rounded-[9px] px-3 text-[13px] font-bold text-[#f5e3b3]">
              Clear
            </button>
          </div>
        ) : null}
        {failure ? (
          <Alert variant="destructive" className="mx-5 mt-3.5">
            {failure}
          </Alert>
        ) : null}
        {transfers.isError ? (
          <Alert variant="destructive" className="m-5">
            {transfers.error.message}
          </Alert>
        ) : null}

        <div className="overflow-x-auto">
          <table className={cn("w-full min-w-[1040px] border-collapse text-sm", transfers.isPlaceholderData && "opacity-60")} aria-label="Transfers" aria-busy={transfers.isFetching}>
            <thead>
              <tr className="bg-[#faf8fc] text-left text-xs font-semibold text-muted-foreground">
                <th scope="col" className="w-12 py-3 pl-5">
                  <span className="sr-only">Select</span>
                </th>
                <th scope="col" className="p-3">
                  Customer
                </th>
                <th scope="col" className="w-[150px] p-3">
                  Visit
                </th>
                <th scope="col" className="w-[130px] p-3 text-right">
                  Amount
                </th>
                <th scope="col" className="p-3">
                  From the alert
                </th>
                <th scope="col" className="w-[150px] p-3">
                  Recorded by
                </th>
                <th scope="col" className="w-[110px] p-3">
                  {waiting ? "Waiting" : "Decided"}
                </th>
                <th scope="col" className="w-[230px] py-3 pr-5 pl-3">
                  <span className="sr-only">Actions</span>
                </th>
              </tr>
            </thead>
            <tbody>
              {transfers.isPending
                ? Array.from({ length: 5 }, (_, index) => (
                    <tr key={index} className="border-t border-[#f3eff6]">
                      <td colSpan={8} className="px-5 py-3.5">
                        <Skeleton className="h-5" />
                      </td>
                    </tr>
                  ))
                : rows?.map((transfer) => (
                    <TransferRow
                      key={transfer.id}
                      transfer={transfer}
                      checked={isSelected(transfer)}
                      onToggle={() => setSelected(isSelected(transfer) ? selected.filter((other) => other.id !== transfer.id) : [...selected, transfer])}
                    />
                  ))}
            </tbody>
          </table>
        </div>

        {rows?.length === 0 ? <p className="p-10 text-center text-muted-foreground">{waiting ? "Every transfer has been checked." : "Nothing here."}</p> : null}

        <div className="border-t px-5 py-3.5">
          <Pager pagination={transfers.data?.pagination} onPage={paging.onPage} onPageSize={paging.onPageSize} noun="transfer" />
        </div>
        <p className="border-t px-5 py-3.5 text-[13px] text-muted-foreground">Not received puts the bill back to owing and lists it in the Review queue, so the desk can follow up with the customer.</p>
      </section>
    </div>
  );
}

function TransferRow({ transfer, checked, onToggle }: { transfer: Transfer; checked: boolean; onToggle: () => void }) {
  const links = useAreaLinks();
  const toast = useToast();
  const verify = useMoneyMutation(paymentRequests.verify);
  const reject = useMoneyMutation(paymentRequests.reject);
  const { key, reset } = useIdempotencyKey();
  const [failure, setFailure] = useState<string | null>(null);
  const waiting = transfer.transfer_status === "unverified";
  const days = transfer.days_waiting;

  async function received() {
    setFailure(null);

    try {
      await verify.mutateAsync({ paymentId: transfer.id, key });
      reset();
      toast(`${formatKobo(transfer.amount_kobo)} from ${transfer.order.customer_name} marked received`);
    } catch (error) {
      setFailure(error instanceof ApiError ? error.message : "Something went wrong. Please try again.");
    }
  }

  return (
    <tr className={cn("border-t border-[#f3eff6] align-middle hover:bg-[#fbf8fd]", checked && "bg-[#faf6fd]")}>
      <td className="py-3.5 pl-5">
        {waiting ? <input type="checkbox" aria-label={`Select ${formatKobo(transfer.amount_kobo)} from ${transfer.order.customer_name}`} checked={checked} onChange={onToggle} className="size-[18px] accent-primary" /> : null}
      </td>
      <td className="px-3 py-3.5 font-semibold">{transfer.order.customer_name}</td>
      <td className="px-3 py-3.5">
        <Link href={links.visit(transfer.order.id)} className="font-semibold text-primary tabular-nums hover:underline">
          {transfer.order.reference}
        </Link>
        {transfer.receipt ? <span className="block text-xs text-muted-foreground">Receipt {transfer.receipt.number}</span> : null}
      </td>
      <td className="px-3 py-3.5 text-right font-extrabold tabular-nums">{formatKobo(transfer.amount_kobo)}</td>
      <td className="px-3 py-3.5">
        <span className="block text-[13px]">{transfer.external_reference ?? "No reference given"}</span>
        <span className="block font-mono text-xs text-muted-foreground">{formatDateTime(transfer.recorded_at)}</span>
        {transfer.verification?.reason ? <span className="block text-xs text-muted-foreground">Note: {transfer.verification.reason}</span> : null}
      </td>
      <td className="px-3 py-3.5 text-[13px]">{transfer.recorded_by.name}</td>
      <td className="px-3 py-3.5">
        {waiting ? (
          <span className={cn("rounded-full px-2.5 py-0.5 text-xs font-bold whitespace-nowrap", days >= 3 ? "bg-danger-soft text-[#a1202a]" : days >= 1 ? "bg-warning-soft text-warning" : "bg-[#f3eef7] text-primary")}>
            {days === 0 ? "Today" : `${days} ${days === 1 ? "day" : "days"}`}
          </span>
        ) : (
          <span className="text-[13px] text-muted-foreground">{transfer.verification ? `${transfer.verification.by.split(/\s+/)[0]}` : ""}</span>
        )}
      </td>
      <td className="py-3.5 pr-5 pl-3">
        <div className="flex flex-wrap items-center justify-end gap-1.5">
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
                toast("Marked not received. The bill owes again");
              }}
            />
          ) : (
            <span className="rounded-full bg-danger-soft px-2.5 py-0.5 text-xs font-bold text-[#a1202a]">Not received</span>
          )}
          {waiting ? (
            <button type="button" onClick={received} disabled={verify.isPending} className="h-9 rounded-[10px] bg-primary px-3 text-[13px] font-semibold text-primary-foreground disabled:opacity-70">
              Received
            </button>
          ) : transfer.transfer_status === "verified" ? (
            <span className="rounded-full bg-success-soft px-2.5 py-0.5 text-xs font-bold text-success">Received</span>
          ) : null}
        </div>
        {failure ? <p className="mt-1 text-right text-xs text-[#a1202a]">{failure}</p> : null}
      </td>
    </tr>
  );
}

function daysSince(iso: string): string {
  const days = Math.max(0, Math.floor((Date.now() - new Date(iso).getTime()) / 86_400_000));

  return days === 0 ? "Today" : `${days} ${days === 1 ? "day" : "days"}`;
}
