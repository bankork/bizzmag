"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useState } from "react";
import { ArrowLeft, Check, Receipt, ReceiptText, UserRound } from "lucide-react";
import { cn } from "cn";
import { ConfirmDialog } from "@/components/admin/confirm-dialog";
import { FormField } from "@/components/shared/form-field";
import { BillPanel } from "@/components/billing/bill-panel";
import { PaymentsPanel } from "@/components/payments/payments-panel";
import { useRefundStep } from "@/components/payments/refund-step";
import { CustomerSearch } from "@/components/visits/customer-search";
import { ItemPicker } from "@/components/visits/item-picker";
import { PeopleOnWork } from "@/components/visits/people-on-work";
import { ReasonDialog } from "@/components/visits/reason-dialog";
import { ServiceStateBadge } from "@/components/visits/service-state-badge";
import { StaffPicker } from "@/components/visits/staff-picker";
import { VisitHistory } from "@/components/visits/visit-history";
import { initials, UnderlineTab, UnderlineTabs } from "@/components/shared/kit";
import { useNow } from "@/components/visits/visit-board";
import { CorrectDialog, RecordWorkDialog, SplitDialog } from "@/components/visits/work-actions";
import { StaffNote } from "@/components/visits/staff-note";
import { Alert } from "@/components/ui/alert";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { Textarea } from "@/components/ui/textarea";
import { ApiError } from "@/lib/api/errors";
import type { Customer, Order, OrderItem } from "@/lib/api/types";
import { useCustomerProfile } from "@/lib/api/customers";
import { useOrder, useVisitMutation, visitRequests, workRequests } from "@/lib/api/visits";
import { useAuth } from "@/lib/auth/auth-provider";
import { formatDateTime, parseNaira } from "@/lib/format";
import { formatKobo } from "@/lib/money";
import { acceptsWork, isOnVisit, timeOpen, type VisitChoice } from "@/lib/visits";
import { useArea, useAreaLinks } from "@/lib/area-links";

/**
 * One visit for the desk and supervisors (SRS §8.3): items with prices,
 * who is assigned, what has been recorded and by whom, and the actions each
 * person's permissions allow. The server decides every rule; refusals are
 * shown as they come back.
 */
export function VisitDetail() {
  const links = useAreaLinks();
  const params = useSearchParams();
  const id = Number(params.get("id")) || null;
  const order = useOrder(id);
  const now = useNow();
  const auth = useAuth();

  if (id === null) {
    return <Alert variant="destructive">No visit was chosen.</Alert>;
  }

  if (order.isPending) {
    return <Skeleton className="h-96 w-full" />;
  }

  if (order.isError) {
    return <Alert variant="destructive">{order.error.message}</Alert>;
  }

  const visit = order.data;
  const seesMoney = auth.can("payment.record") || auth.can("order.view_all");

  return (
    <div className="flex flex-col gap-5">
      <Link href={links.visits} className="inline-flex items-center gap-1 self-start text-[13px] font-semibold text-primary hover:text-accent-foreground">
        <ArrowLeft className="size-4" aria-hidden />
        Visits
      </Link>
      <VisitHeader visit={visit} now={now} />
      {visit.status === "cancelled" ? <Alert variant="info">Cancelled: {visit.cancel_reason}</Alert> : null}
      <StaffNote note={visit.staff_note} />
      <div className="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_420px]">
        <ItemsAndHistory visit={visit} />
        <aside aria-label="Bill and payments" className="flex min-w-0 flex-col gap-4">
          {visit.status !== "cancelled" && auth.can("invoice.view") ? <BillPanel orderId={visit.id} /> : null}
          {seesMoney ? <PaymentsPanel orderId={visit.id} /> : null}
          {visit.customer_id && auth.can("customer.view") ? <CustomerCard customerId={visit.customer_id} /> : null}
        </aside>
      </div>
    </div>
  );
}

/** The services on the visit, and (for supervisors) every step taken on it, as tabs. */
function ItemsAndHistory({ visit }: { visit: Order }) {
  const auth = useAuth();
  const [tab, setTab] = useState<"items" | "history">("items");
  const showHistory = auth.can("order.view_all");

  return (
    <section aria-label="Services and products" className="min-w-0 rounded-[18px] border bg-card">
      <div className="flex items-center justify-between gap-3 px-5">
        <UnderlineTabs label="Visit">
          <UnderlineTab active={tab === "items"} onClick={() => setTab("items")}>
            Services and products
          </UnderlineTab>
          {showHistory ? (
            <UnderlineTab active={tab === "history"} onClick={() => setTab("history")}>
              History
            </UnderlineTab>
          ) : null}
        </UnderlineTabs>
        {tab === "items" && visit.subtotal_kobo !== undefined ? <span className="font-heading text-lg font-extrabold tabular-nums">{formatKobo(visit.subtotal_kobo)}</span> : null}
      </div>
      {tab === "items" ? (
        <div className="flex flex-col gap-3 p-5">
          <ul className="flex flex-col gap-2.5" aria-label="Items">
            {visit.items.map((item) => (
              <li key={item.id} className="rounded-[14px] border">
                <ItemRow item={item} open={visit.status === "open"} />
              </li>
            ))}
          </ul>
          {visit.subtotal_kobo !== undefined && visit.status === "open" ? <p className="text-xs text-muted-foreground">Prices before discounts and tax. The bill shows what the customer pays.</p> : null}
        </div>
      ) : (
        <div className="p-5">
          <VisitHistory orderId={visit.id} embedded />
        </div>
      )}
    </section>
  );
}

/** Who the customer is, in a line or two: visits so far and what they owe on other bills. */
function CustomerCard({ customerId }: { customerId: number }) {
  const profile = useCustomerProfile(customerId);
  const area = useArea();
  const auth = useAuth();
  const base = area === "admin" || !auth.can("order.create") ? "/admin/customers/" : "/desk/customers/";
  const data = profile.data;

  if (!data) {
    return null;
  }

  const visits = data.figures?.visits;
  const favourite = data.usually_books[0]?.name;
  const owes = data.figures?.owes_kobo ?? 0;

  return (
    <section aria-label="Customer" className="flex flex-col gap-2 rounded-[18px] bg-plum px-5 py-[18px] text-[#ede3f2]">
      <p className="text-xs font-semibold text-gold">Customer</p>
      <Link href={`${base}edit/?id=${customerId}`} className="font-bold text-white hover:underline">
        {data.customer.name}
        {visits !== undefined ? ` · ${visits} ${visits === 1 ? "visit" : "visits"}` : ""}
      </Link>
      <p className="text-[13px] text-[#cdbfd6]">
        {favourite ? `Usually books ${favourite.toLowerCase()}. ` : ""}
        {data.figures ? (owes > 0 ? `Owes ${formatKobo(owes)} on ${data.figures.owing_bills} ${data.figures.owing_bills === 1 ? "bill" : "bills"}.` : "Owes nothing on older bills.") : ""}
      </p>
    </section>
  );
}

/**
 * The visit's invoice, receipts and customer, at the top of the page
 * (navigation review N5), each shown only to those who can open it.
 */
function VisitLinks({ visit }: { visit: Order }) {
  const auth = useAuth();
  const links = useAreaLinks();
  const area = useArea();
  const customerBase = area === "admin" || !auth.can("order.create") ? "/admin/customers/" : "/desk/customers/";
  const items: { href: string; label: string; icon: typeof Receipt }[] = [];

  if (visit.status !== "cancelled" && auth.can("invoice.view")) {
    items.push(visit.invoice ? { href: links.invoice(visit.invoice.id), label: `Invoice ${visit.invoice.number}`, icon: Receipt } : { href: "#bill", label: "Bill", icon: Receipt });
  }

  if (auth.can("payment.record") || auth.can("order.view_all")) {
    items.push({ href: "#payments", label: "Payments and receipts", icon: ReceiptText });
  }

  if (visit.customer_id && auth.can("customer.view")) {
    items.push({ href: `${customerBase}edit/?id=${visit.customer_id}`, label: "Customer", icon: UserRound });
  }

  if (items.length === 0) {
    return null;
  }

  return (
    <nav aria-label="On this visit" className="flex flex-wrap gap-2 pt-1.5">
      {items.map((item) => {
        const className = "inline-flex h-8 items-center gap-1.5 rounded-[9px] bg-[#f6f2f9] px-3 text-[13px] font-semibold text-accent-foreground hover:bg-muted";
        const content = (
          <>
            <item.icon className="size-4" aria-hidden />
            {item.label}
          </>
        );

        // A jump within the page keeps the address (and its ?id=) as it is.
        return item.href.startsWith("#") ? (
          <a key={item.href} href={item.href} className={className}>
            {content}
          </a>
        ) : (
          <Link key={item.href} href={item.href} className={className}>
            {content}
          </Link>
        );
      })}
    </nav>
  );
}

function VisitHeader({ visit, now }: { visit: Order; now: Date }) {
  const auth = useAuth();
  const isOpen = visit.status === "open";
  const cancel = useVisitMutation(visitRequests.cancelVisit);
  const services = visit.items.filter((item) => acceptsWork(item));
  const recorded = services.filter((item) => item.work).length;
  const billed = visit.status === "finalised";
  const payment = visit.payment;
  const paid = billed && payment?.balance_kobo === 0;
  const status = isOpen
    ? { label: "Open", className: "bg-info-soft text-info" }
    : visit.status === "cancelled"
      ? { label: "Cancelled", className: "bg-danger-soft text-[#a1202a]" }
      : { label: visit.invoice ? `Billed, ${visit.invoice.number}` : "Billed", className: "bg-success-soft text-success" };
  const steps = [
    { label: "Opened", note: `${formatDateTime(visit.opened_at)}`, done: true },
    { label: "Work recorded", note: services.length === 0 ? "No services" : `${recorded} of ${services.length} ${services.length === 1 ? "service" : "services"}`, done: services.length > 0 && recorded === services.length },
    { label: "Billed", note: billed ? (visit.invoice?.number ?? "Billed") : visit.status === "cancelled" ? "Cancelled" : "Not yet", done: billed },
    { label: "Paid", note: payment ? (paid ? "Settled" : payment.balance_kobo ? `${formatKobo(payment.balance_kobo)} to pay` : `${formatKobo(payment.paid_kobo)} so far`) : "", done: paid },
  ];
  const current = steps.findIndex((step) => !step.done);

  return (
    <section aria-label="Visit" className="flex flex-col gap-[22px] rounded-[20px] border bg-card px-6 py-[22px]">
      <div className="flex flex-col gap-4 sm:flex-row sm:items-start">
        <span aria-hidden className="flex size-[60px] shrink-0 items-center justify-center rounded-[18px] bg-[#f3eef7] font-heading text-[22px] font-extrabold text-primary">
          {initials(visit.customer_name)}
        </span>
        <div className="min-w-0 flex-1 space-y-1">
          <div className="flex flex-wrap items-center gap-2.5">
            <h1 className="font-heading text-[26px] leading-tight font-extrabold tracking-tight">{visit.customer_name}</h1>
            <span className={cn("rounded-full px-2.5 py-0.5 text-xs font-semibold", status.className)}>{status.label}</span>
          </div>
          <p className="text-[13px] text-muted-foreground">
            <span className="tabular-nums">{visit.reference}</span> · opened {formatDateTime(visit.opened_at)} by {visit.opened_by}
            {isOpen ? ` · open ${timeOpen(visit.opened_at, now)}` : ""}
            {visit.phone_display ? <span className="tabular-nums"> · {visit.phone_display}</span> : null}
          </p>
          <VisitLinks visit={visit} />
        </div>
        {isOpen ? (
          <div className="flex flex-wrap gap-2">
            {auth.can("order.item.add") ? <AddItemDialog orderId={visit.id} /> : null}
            {visit.is_guest && auth.can("customer.associate") ? <LinkCustomerDialog orderId={visit.id} /> : null}
            {auth.can("order.cancel") ? (
              <ReasonDialog
                trigger="Cancel visit"
                triggerVariant="destructive"
                triggerSize="default"
                title="Cancel this visit"
                description="For a customer who left. Every item is removed, and any recorded work is cancelled with the same reason."
                confirmLabel="Cancel visit"
                destructive
                onConfirm={(reason) => cancel.mutateAsync({ orderId: visit.id, reason })}
              />
            ) : null}
          </div>
        ) : null}
      </div>
      {visit.status !== "cancelled" ? (
        <ol aria-label="Progress" className="grid grid-cols-2 gap-2 sm:grid-cols-4">
          {steps.map((step, index) => (
            <li key={step.label} aria-current={index === current ? "step" : undefined} className="flex flex-col gap-2">
              <span className={cn("h-1 rounded-full", step.done ? "bg-success" : index === current ? "bg-gold" : "bg-[#efe8f4]")} />
              <span className="flex items-start gap-2">
                <span className={cn("flex size-5 shrink-0 items-center justify-center rounded-full text-[11px] font-bold", step.done ? "bg-success text-white" : index === current ? "bg-gold-soft text-gold-text" : "bg-[#f1ecf4] text-muted-foreground")}>
                  {step.done ? <Check className="size-3" aria-hidden /> : index + 1}
                </span>
                <span className="min-w-0">
                  <span className="block text-[13px] font-semibold">{step.label}</span>
                  <span className="block truncate text-xs text-muted-foreground">{step.note}</span>
                </span>
              </span>
            </li>
          ))}
        </ol>
      ) : null}
    </section>
  );
}

function ItemRow({ item, open }: { item: OrderItem; open: boolean }) {
  const auth = useAuth();
  const live = open && isOnVisit(item);
  const myEmployeeId = auth.me?.user.employee_profile?.is_active ? auth.me.user.employee_profile.id : null;
  const cancelItem = useVisitMutation(visitRequests.cancelItem);
  const approve = useVisitMutation(visitRequests.approve);
  const reject = useVisitMutation(visitRequests.reject);
  const dispute = useVisitMutation(workRequests.dispute);
  const dismiss = useVisitMutation(workRequests.dismissDispute);
  const cancelWork = useVisitMutation(workRequests.cancel);
  const removal = useRefundStep();
  const work = item.work;
  const canRemove = work ? auth.can("execution.correct") : auth.can("order.item.cancel_unexecuted");

  return (
    <div className="space-y-2.5 p-3.5">
      <div className="flex flex-wrap items-start justify-between gap-2">
        <div className="min-w-0 space-y-0.5">
          <p className="font-semibold">
            {item.name}
            {item.quantity > 1 ? <span className="text-muted-foreground"> × {item.quantity}</span> : null}
          </p>
          {item.assigned.length > 0 ? <p className="text-xs text-muted-foreground">Assigned: {item.assigned.map((person) => person.name).join(", ")}</p> : null}
          {item.origin === "additional_request" ? <p className="text-xs text-muted-foreground">Extra service asked for by staff{item.request_note ? `: ${item.request_note}` : ""}</p> : null}
          {item.cancel_reason && item.status === "cancelled" ? <p className="text-xs text-muted-foreground">Removed: {item.cancel_reason}</p> : null}
          {item.decision_reason && item.status === "rejected" ? <p className="text-xs text-muted-foreground">Not approved: {item.decision_reason}</p> : null}
        </div>
        <div className="flex items-center gap-2">
          <ServiceStateBadge item={item} />
          {item.line_value_kobo !== undefined ? (
            <span className="text-right text-sm font-semibold tabular-nums">
              {formatKobo(item.line_value_kobo)}
              {item.override_price_kobo !== null && item.override_price_kobo !== undefined && item.unit_price_kobo !== undefined ? (
                <span className="block text-xs text-muted-foreground">
                  was {formatKobo(item.unit_price_kobo)} each: {item.override_reason}
                </span>
              ) : null}
            </span>
          ) : null}
        </div>
      </div>

      {work ? (
        <div className="rounded-xl bg-[#faf8fc] p-2.5">
          <PeopleOnWork work={work} />
        </div>
      ) : null}

      {item.history.length > 0 ? (
        <details className="text-xs text-muted-foreground">
          <summary className="cursor-pointer">Earlier records ({item.history.length})</summary>
          <ul className="mt-1 space-y-1">
            {item.history.map((old) => (
              <li key={old.id} className="rounded border border-dashed p-2">
                <span className="font-medium">{old.status === "superseded" ? "Replaced" : "Cancelled"}</span>
                {old.resolution_reason ? `: ${old.resolution_reason}` : ""}
                <PeopleOnWork work={old} compact />
              </li>
            ))}
          </ul>
        </details>
      ) : null}

      {open ? (
        // Every action on a line is a small button, as in the design kit.
        <div className="flex flex-wrap gap-2 [&_[data-slot=button]]:h-9 [&_[data-slot=button]]:rounded-[10px] [&_[data-slot=button]]:px-3.5 [&_[data-slot=button]]:text-[13px]">
          {item.status === "pending_approval" && auth.can("additional.decide") ? (
            <>
              <ConfirmDialog trigger="Approve" title={`Approve ${item.name}?`} description="It becomes part of the bill at the catalogue price." confirmLabel="Approve" onConfirm={async () => void (await approve.mutateAsync({ itemId: item.id }))} />
              <ReasonDialog trigger="Reject" title={`Reject ${item.name}`} description="It will not be charged. The person who asked is told." confirmLabel="Reject" destructive onConfirm={(reason) => reject.mutateAsync({ itemId: item.id, reason })} />
            </>
          ) : null}
          {live && acceptsWork(item) && !work && auth.can("execution.submit") ? <RecordWorkDialog item={item} myEmployeeId={myEmployeeId} /> : null}
          {live && item.type === "service" && auth.can("order.assign") ? <AssignDialog item={item} /> : null}
          {live && auth.can("order.item.price_override") ? <PriceDialog item={item} /> : null}
          {work?.status === "confirmed" && auth.can("allocation.override") ? <SplitDialog work={work} /> : null}
          {work && auth.can("execution.correct") ? <CorrectDialog work={work} /> : null}
          {work?.status === "confirmed" && auth.can("execution.correct") ? (
            <ReasonDialog trigger="Dispute" title="Dispute this record" description="The record stays, marked disputed, until a different supervisor resolves it." confirmLabel="Dispute" onConfirm={(reason) => dispute.mutateAsync({ executionId: work.id, reason })} />
          ) : null}
          {work?.status === "disputed" && auth.can("execution.correct") ? (
            <ReasonDialog trigger="Dismiss dispute" title="Dismiss the dispute" description="The record stands as it is. Everyone on it, and the person who disputed it, is told." confirmLabel="Dismiss dispute" onConfirm={(reason) => dismiss.mutateAsync({ executionId: work.id, reason })} />
          ) : null}
          {work && auth.can("execution.correct") ? (
            <ReasonDialog trigger="Cancel record" title="Cancel this record" description="The record stays on file as cancelled, and the service waits to be recorded again." confirmLabel="Cancel record" destructive onConfirm={(reason) => cancelWork.mutateAsync({ executionId: work.id, reason })} />
          ) : null}
          {live && canRemove ? (
            <ReasonDialog
              trigger="Remove"
              triggerVariant="destructive"
              title={`Remove ${item.name}`}
              description={work ? "This service has been recorded, so its record is cancelled too." : "Nobody has recorded this yet. It comes off the visit and is not charged."}
              confirmLabel={removal.refundKobo !== null ? `Remove and refund ${formatKobo(removal.refundKobo)}` : "Remove"}
              destructive
              onConfirm={(reason) => removal.attempt((refund, key) => cancelItem.mutateAsync({ itemId: item.id, reason, refund, key }))}
            >
              {removal.section}
            </ReasonDialog>
          ) : null}
        </div>
      ) : null}
    </div>
  );
}

function AssignDialog({ item }: { item: OrderItem }) {
  const [people, setPeople] = useState<number[]>(item.assigned.map((person) => person.employee_id));
  const assign = useVisitMutation(visitRequests.assign);

  return (
    <ConfirmDialog trigger="Assign" title={`Who will do ${item.name}?`} description="Assigned staff see it first on their phones and are told. Anyone can still record it." confirmLabel="Save" onConfirm={async () => void (await assign.mutateAsync({ itemId: item.id, employeeIds: people }))}>
      <StaffPicker legend="Assigned staff" selected={people} onChange={setPeople} />
    </ConfirmDialog>
  );
}

function PriceDialog({ item }: { item: OrderItem }) {
  const [price, setPrice] = useState("");
  const [reason, setReason] = useState("");
  const override = useVisitMutation(visitRequests.overridePrice);
  const refundStep = useRefundStep();

  return (
    <ConfirmDialog
      trigger="Change price"
      title={`Change the price of ${item.name}`}
      description={`The catalogue price${item.unit_price_kobo !== undefined ? ` (${formatKobo(item.unit_price_kobo)})` : ""} stays on record next to the new one.`}
      confirmLabel={refundStep.refundKobo !== null ? `Change price and refund ${formatKobo(refundStep.refundKobo)}` : "Change price"}
      onConfirm={async () => {
        const kobo = parseNaira(price);

        if (kobo === null) {
          throw new ApiError({ status: 422, code: "VALIDATION_FAILED", message: "Enter the new price in naira, for example 35,000." });
        }

        await refundStep.attempt((refund, key) => override.mutateAsync({ itemId: item.id, priceKobo: kobo, reason, refund, key })).catch((error: unknown) => {
          throw error instanceof ApiError ? new ApiError({ status: error.status, code: error.code, message: Object.values(error.fields)[0]?.[0] ?? error.message }) : error;
        });
      }}
    >
      <FormField id={`price-${item.id}`} label="New price each (₦)">
        <Input id={`price-${item.id}`} inputMode="decimal" value={price} onChange={(event) => setPrice(event.target.value)} />
      </FormField>
      <FormField id={`price-reason-${item.id}`} label="Reason">
        <Textarea id={`price-reason-${item.id}`} rows={2} value={reason} onChange={(event) => setReason(event.target.value)} />
      </FormField>
      {refundStep.section}
    </ConfirmDialog>
  );
}

function AddItemDialog({ orderId }: { orderId: number }) {
  const [choice, setChoice] = useState<VisitChoice | null>(null);
  const [quantity, setQuantity] = useState(1);
  const add = useVisitMutation(visitRequests.addItem);

  return (
    <ConfirmDialog
      trigger="Add item"
      title="Add to this visit"
      description="At the catalogue price."
      confirmLabel={choice ? `Add ${choice.name}` : "Add"}
      onConfirm={async () => {
        if (!choice) {
          throw new ApiError({ status: 422, code: "VALIDATION_FAILED", message: "Choose a service or product." });
        }

        await add.mutateAsync({ orderId, item: { catalogue_item_id: choice.id, ...(quantity > 1 ? { quantity } : {}) } });
        setChoice(null);
        setQuantity(1);
      }}
    >
      {choice ? (
        <div className="flex items-end justify-between gap-2 rounded-lg border p-3">
          <p className="font-medium">{choice.name}</p>
          {choice.quantityAllowed ? (
            <FormField id="add-quantity" label="Quantity">
              <Input id="add-quantity" type="number" min={1} max={99} className="w-20" value={quantity} onChange={(event) => setQuantity(Math.max(1, Math.min(99, Number(event.target.value) || 1)))} />
            </FormField>
          ) : null}
        </div>
      ) : (
        <ItemPicker onPick={setChoice} />
      )}
    </ConfirmDialog>
  );
}

function LinkCustomerDialog({ orderId }: { orderId: number }) {
  const [customer, setCustomer] = useState<Customer | null>(null);
  const link = useVisitMutation(visitRequests.linkCustomer);

  return (
    <ConfirmDialog
      trigger="Link to customer"
      title="Link this guest visit to a customer"
      description="The visit moves to the customer's history. This is recorded."
      confirmLabel={customer ? `Link to ${customer.name}` : "Link"}
      onConfirm={async () => {
        if (!customer) {
          throw new ApiError({ status: 422, code: "VALIDATION_FAILED", message: "Choose a customer." });
        }

        await link.mutateAsync({ orderId, customerId: customer.id });
      }}
    >
      {customer ? <p className="rounded-lg border p-3 font-medium">{customer.name}</p> : <CustomerSearch onPick={setCustomer} />}
    </ConfirmDialog>
  );
}

