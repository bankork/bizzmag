"use client";

import Link from "next/link";
import { ConfirmDialog } from "@/components/admin/confirm-dialog";
import { ReasonDialog } from "@/components/visits/reason-dialog";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Skeleton } from "@/components/ui/skeleton";
import { billRequests, useBillMutation } from "@/lib/api/billing";
import type { DiscountApproval, ExtraServiceApproval } from "@/lib/api/types";
import { useApprovals, useVisitMutation, visitRequests } from "@/lib/api/visits";
import { formatBasisPoints, formatDateTime } from "@/lib/format";
import { formatKobo } from "@/lib/money";

/**
 * Admin › Approvals (FR-ADD-009): extra services staff asked for and
 * discounts above someone's limit, oldest first. Each person sees only what
 * they may decide. Nobody can approve their own request; the owner may,
 * and it is flagged in the change log (BR-040).
 */
export function ApprovalsQueue() {
  const approvals = useApprovals();

  if (approvals.isPending) {
    return <Skeleton className="h-48 w-full" />;
  }

  if (approvals.isError) {
    return <Alert variant="destructive">{approvals.error.message}</Alert>;
  }

  if (approvals.data.length === 0) {
    return <p className="rounded-xl border bg-card p-6 text-center text-sm text-muted-foreground">Nothing waiting for approval.</p>;
  }

  return (
    <ul className="divide-y rounded-xl border bg-card" aria-label="Waiting for approval">
      {approvals.data.map((request) =>
        request.type === "discount" ? (
          <li key={`discount-${request.approval_request_id}`} className="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
            <DiscountRequest request={request} />
          </li>
        ) : (
          <li key={`extra-${request.order_item_id}`} className="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
            <ExtraServiceRequest request={request} />
          </li>
        ),
      )}
    </ul>
  );
}

function Visit({ order, by, at }: { order: { id: number; reference: string; customer_name: string }; by: string | null; at: string | null }) {
  return (
    <p className="text-sm text-muted-foreground">
      <Link href={`/desk/visit/?id=${order.id}`} className="underline-offset-4 hover:underline">
        {order.customer_name}, {order.reference}
      </Link>{" "}
      · asked by {by ?? "staff"}, {formatDateTime(at)}
    </p>
  );
}

function ExtraServiceRequest({ request }: { request: ExtraServiceApproval }) {
  const approve = useVisitMutation(visitRequests.approve);
  const reject = useVisitMutation(visitRequests.reject);

  return (
    <>
      <div className="min-w-0 space-y-0.5">
        <p className="font-medium">
          <Badge variant="muted" className="mr-2">
            Extra service
          </Badge>
          {request.name}
          {request.quantity > 1 ? ` × ${request.quantity}` : ""}
          {request.line_value_kobo !== undefined ? <span className="ml-2 font-normal text-muted-foreground tabular-nums">{formatKobo(request.line_value_kobo)}</span> : null}
        </p>
        <Visit order={request.order} by={request.requested_by.name} at={request.requested_at} />
        {request.note ? <p className="text-sm">&ldquo;{request.note}&rdquo;</p> : null}
      </div>
      <div className="flex gap-2">
        <ConfirmDialog trigger="Approve" title={`Approve ${request.name}?`} description="It becomes part of the bill at the catalogue price, and the person who asked is told." confirmLabel="Approve" onConfirm={async () => void (await approve.mutateAsync({ itemId: request.order_item_id }))} />
        <ReasonDialog trigger="Reject" triggerSize="default" title={`Reject ${request.name}`} description="It will not be charged. The person who asked is told." confirmLabel="Reject" destructive onConfirm={(reason) => reject.mutateAsync({ itemId: request.order_item_id, reason })} />
      </div>
    </>
  );
}

function DiscountRequest({ request }: { request: DiscountApproval }) {
  const approve = useBillMutation(billRequests.approveDiscount);
  const reject = useBillMutation(billRequests.rejectDiscount);
  const size = request.kind === "percent" ? formatBasisPoints(request.value) : formatKobo(request.value);

  return (
    <>
      <div className="min-w-0 space-y-0.5">
        <p className="font-medium">
          <Badge variant="warning" className="mr-2">
            Discount
          </Badge>
          {request.name}: {size}
          <span className="ml-2 font-normal text-muted-foreground tabular-nums">({formatKobo(request.amount_kobo)})</span>
        </p>
        <p className="text-sm tabular-nums">
          Bill {formatKobo(request.total_now_kobo)} now, {formatKobo(request.total_after_kobo)} if approved
        </p>
        <Visit order={request.order} by={request.requested_by.name} at={request.requested_at} />
        <p className="text-sm">&ldquo;{request.note}&rdquo;</p>
      </div>
      <div className="flex gap-2">
        <ConfirmDialog trigger="Approve" title={`Approve ${size} off?`} description="It counts on the bill at once, and the person who asked is told." confirmLabel="Approve" onConfirm={async () => void (await approve.mutateAsync({ requestId: request.approval_request_id }))} />
        <ReasonDialog trigger="Reject" triggerSize="default" title="Reject this discount" description="The bill stays as it is. The person who asked is told." confirmLabel="Reject" destructive onConfirm={(reason) => reject.mutateAsync({ requestId: request.approval_request_id, reason })} />
      </div>
    </>
  );
}
