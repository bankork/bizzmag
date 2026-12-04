"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useState } from "react";
import { Check, ChevronLeft, Clock, LoaderCircle, Package, Plus, Scissors, Users } from "lucide-react";
import { cn } from "cn";
import { ConfirmDialog } from "@/components/admin/confirm-dialog";
import { peopleOn, useRecordWork, type RecordOutcome } from "@/components/staff/record-work";
import { FormField } from "@/components/shared/form-field";
import { ItemPicker } from "@/components/visits/item-picker";
import { ReasonDialog } from "@/components/visits/reason-dialog";
import { StaffPicker } from "@/components/visits/staff-picker";
import { useNow } from "@/components/visits/visit-board";
import { StaffNote } from "@/components/visits/staff-note";
import { Alert } from "@/components/ui/alert";
import { Dialog, DialogDescription, DialogTitle, DialogTrigger, SheetContent } from "@/components/ui/dialog";
import { Skeleton } from "@/components/ui/skeleton";
import { Textarea } from "@/components/ui/textarea";
import { ApiError } from "@/lib/api/errors";
import type { Execution, Order, OrderItem } from "@/lib/api/types";
import { useOrder, useVisitMutation, visitRequests, workRequests } from "@/lib/api/visits";
import { useAuth } from "@/lib/auth/auth-provider";
import { formatBasisPoints, formatDateTime } from "@/lib/format";
import { isOnVisit, timeOpen, type VisitChoice } from "@/lib/visits";

const CHIP = {
  gold: "bg-[#faf1da] text-[#7a5a12]",
  green: "bg-success-soft text-success",
  plum: "bg-[#f3eef7] text-primary",
  red: "bg-danger-soft text-[#a1202a]",
  grey: "bg-[#f6f3f8] text-[#5a4e60]",
};

/**
 * Staff › one visit, on a phone (UI-010, the bizzmag design). Every service
 * is open on the page: tap "I did this" to record it, or join a colleague
 * who recorded it first. Products need nothing. An extra service the
 * customer asks for goes to a supervisor from the sheet at the bottom.
 */
export function StaffVisit() {
  const params = useSearchParams();
  const id = Number(params.get("id")) || null;
  const order = useOrder(id);
  const now = useNow();

  if (id === null) {
    return (
      <Frame>
        <Alert variant="destructive">No visit was chosen.</Alert>
      </Frame>
    );
  }

  if (order.isPending) {
    return (
      <>
        <header className="flex items-center gap-2 border-b bg-card px-3 pt-5 pb-3">
          <BackLink />
          <Skeleton className="h-10 flex-1" />
        </header>
        <div className="flex flex-col gap-3.5 px-4 pt-4">
          <Skeleton className="h-44 rounded-[20px]" />
          <Skeleton className="h-32 rounded-[20px]" />
        </div>
      </>
    );
  }

  if (order.isError) {
    return (
      <Frame>
        <Alert variant="destructive">{order.error instanceof ApiError && order.error.code === "NOT_FOUND" ? "This visit is closed or no longer exists." : order.error.message}</Alert>
      </Frame>
    );
  }

  const visit = order.data;
  const billed = visit.status === "finalised";
  // After the bill, a removed service can still have forgotten work recorded
  // on it within the late window; it never changes the invoice (§14.12).
  const services = visit.items.filter((item) => item.type === "service" && item.status !== "rejected" && item.status !== "pending_approval" && (billed || item.status !== "cancelled"));
  const waiting = visit.items.filter((item) => item.type === "service" && item.status === "pending_approval");
  const products = visit.items.filter((item) => item.type === "product" && isOnVisit(item));
  const left = services.filter((item) => item.work === null).length;
  const head = services.some((item) => item.assigned_to_me && item.work === null)
    ? { label: "Waiting for you", className: CHIP.gold }
    : left > 0
      ? { label: `${left} left`, className: CHIP.gold }
      : { label: "All recorded", className: CHIP.green };

  return (
    <>
      <header className="sticky top-0 z-20 flex items-center gap-2 border-b bg-card px-3 pt-[max(1.25rem,env(safe-area-inset-top))] pb-3">
        <BackLink />
        <div className="min-w-0 flex-1">
          <p className="truncate text-xs text-muted-foreground tabular-nums">
            {visit.reference} · {billed ? "billed" : `open ${timeOpen(visit.opened_at, now)}`}
          </p>
          <h1 className="truncate font-heading text-lg font-extrabold">{visit.customer_name}</h1>
        </div>
        <span className={cn("shrink-0 rounded-full px-2.5 py-1 text-xs font-bold", head.className)}>{head.label}</span>
      </header>

      <div className="flex flex-col gap-3.5 px-4 pt-4">
        {billed ? (
          <Alert variant="info">
            This visit is already billed. You can still record work you forgot{visit.late_window_ends_at ? ` until ${formatDateTime(visit.late_window_ends_at)}` : ""}. To add someone to work already recorded, ask a supervisor.
          </Alert>
        ) : null}

        <StaffNote note={visit.staff_note} />

        <h2 className="mx-0.5 mt-1 text-xs font-bold tracking-[0.08em] text-muted-foreground uppercase">Services</h2>
        <ul className="flex flex-col gap-3.5" aria-label="Services">
          {services.map((item) => (
            <li key={item.id}>
              <ServiceCard item={item} billed={billed} />
            </li>
          ))}
        </ul>

        {products.map((item) => (
          <section key={item.id} className="flex items-center gap-3 rounded-[18px] border bg-card px-4 py-3.5">
            <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[#f3eef7] text-primary">
              <Package className="size-[18px]" aria-hidden />
            </span>
            <div className="min-w-0 flex-1">
              <p className="font-semibold">
                {item.name}
                {item.quantity > 1 ? ` x${item.quantity}` : ""}
              </p>
              <p className="text-xs text-muted-foreground">Product, from the store. Nothing to record.</p>
            </div>
          </section>
        ))}

        {waiting.map((item) => (
          <WaitingExtra key={item.id} item={item} />
        ))}

        {billed ? null : <RequestExtra visit={visit} />}
        <p className="text-center text-xs text-muted-foreground">Prices and phone numbers are not shown on staff screens.</p>
      </div>
    </>
  );
}

function Frame({ children }: { children: React.ReactNode }) {
  return (
    <div className="flex flex-col gap-3 px-4 pt-5">
      <BackLink />
      {children}
    </div>
  );
}

function BackLink() {
  return (
    <Link href="/staff/" aria-label="Back to Today" className="flex size-11 shrink-0 items-center justify-center rounded-[14px] text-[#3f1c60] hover:bg-muted">
      <ChevronLeft className="size-[22px]" aria-hidden />
    </Link>
  );
}

function ServiceCard({ item, billed }: { item: OrderItem; billed: boolean }) {
  const auth = useAuth();
  const work = useRecordWork();
  const [withOthers, setWithOthers] = useState(false);
  const [colleagues, setColleagues] = useState<number[]>([]);
  const [message, setMessage] = useState<{ tone: "success" | "info" | "destructive"; text: string } | null>(null);
  const dispute = useVisitMutation(workRequests.dispute);
  const recorded = item.work;
  const canRecord = work.canRecord(item, billed);
  const canJoin = work.canJoin(item, billed);
  const state = stateOf(item, auth.me?.user.id);
  const mine = recorded?.submitted_by.id === auth.me?.user.id;

  function show(outcome: RecordOutcome, success: string) {
    setMessage(outcome.ok ? { tone: "success", text: success } : { tone: outcome.tone, text: outcome.text });
  }

  return (
    <section
      aria-label={item.name}
      className={cn(
        "flex flex-col gap-3.5 rounded-[20px] bg-card p-4",
        state.tone === "gold" && canRecord ? "border-2 border-gold shadow-[0_12px_24px_-16px_rgba(122,90,18,0.5)]" : state.tone === "green" ? "border border-[#c3e3d1]" : "border",
      )}
    >
      <div className="flex items-start gap-3">
        <span className={cn("flex size-11 shrink-0 items-center justify-center rounded-[14px]", CHIP[state.tone === "grey" ? "plum" : state.tone])}>
          <Scissors className="size-5" aria-hidden />
        </span>
        <div className="min-w-0 flex-1">
          <p className="font-heading text-base font-bold">
            {item.name}
            {item.quantity > 1 ? ` x ${item.quantity}` : ""}
          </p>
          <p className="mt-0.5 text-[13px] text-muted-foreground">{subOf(item)}</p>
        </div>
        <span className={cn("shrink-0 rounded-full px-2.5 py-1 text-xs font-bold", CHIP[state.tone])}>{state.label}</span>
      </div>

      {recorded && recorded.contributors.length > 0 ? <People work={recorded} /> : null}

      {message ? (
        <p role="status" className={cn("flex items-center gap-2 rounded-[14px] px-3.5 py-2.5 text-[13px] font-medium", message.tone === "success" ? "bg-success-soft text-success" : message.tone === "info" ? "bg-warning-soft text-[#6e4000]" : "bg-danger-soft text-[#a1202a]")}>
          {message.tone === "success" ? <Check className="size-4 shrink-0" aria-hidden /> : null}
          {message.text}
        </p>
      ) : null}

      {canRecord ? (
        <>
          {withOthers ? <StaffPicker legend="Who worked with you?" selected={colleagues} onChange={setColleagues} hide={work.myEmployeeId ? [work.myEmployeeId] : []} /> : null}
          <button
            type="button"
            disabled={work.busy}
            onClick={async () => {
              setMessage(null);
              const outcome = await work.record(item, colleagues);
              show(outcome, "Recorded under your name. The desk sees it now.");

              if (outcome.ok) {
                setWithOthers(false);
                setColleagues([]);
              }
            }}
            className="flex h-14 items-center justify-center gap-2.5 rounded-2xl bg-primary text-[17px] font-bold text-primary-foreground shadow-[0_14px_28px_-14px_rgba(91,42,134,0.8)] transition-transform active:scale-[0.98] disabled:opacity-80"
          >
            {work.busy ? <LoaderCircle className="size-5 animate-spin" aria-hidden /> : null}
            {colleagues.length > 0 ? `We did this (${colleagues.length + 1} people)` : "I did this"}
          </button>
          {withOthers ? null : (
            <button type="button" onClick={() => setWithOthers(true)} className="flex h-11 items-center justify-center gap-2 rounded-[14px] border border-[#e4dcea] text-sm font-semibold text-[#3f1c60]">
              <Users className="size-4" aria-hidden />
              With colleagues
            </button>
          )}
        </>
      ) : null}

      {canJoin ? (
        <button
          type="button"
          disabled={work.busy}
          onClick={async () => {
            setMessage(null);
            show(await work.join(item), "You joined. The credit is split by the service rule.");
          }}
          className="flex h-[50px] items-center justify-center gap-2 rounded-[14px] bg-sidebar font-bold text-[#f5e3b3] transition-transform active:scale-[0.98] disabled:opacity-80"
        >
          <Plus className="size-4" aria-hidden />
          I helped, join
        </button>
      ) : null}

      {(!billed && recorded && mine && recorded.status === "confirmed") || (recorded?.status === "confirmed" && recorded.includes_me && auth.can("execution.dispute")) ? (
        <div className="grid grid-cols-2 gap-2 [&>*]:w-full">
          {!billed && recorded && mine && recorded.status === "confirmed" ? <ChangePeople work={recorded} myEmployeeId={work.myEmployeeId} /> : null}
          {recorded?.status === "confirmed" && recorded.includes_me && auth.can("execution.dispute") ? (
            <ReasonDialog
              trigger="Not right"
              triggerSize="default"
              title="Dispute this record"
              description="Say what is wrong, for example who really did it. A supervisor will look at it."
              confirmLabel="Send dispute"
              destructive
              onConfirm={async (reason) => {
                await dispute.mutateAsync({ executionId: recorded.id, reason });
                setMessage({ tone: "info", text: "Sent to a supervisor to check." });
              }}
            />
          ) : null}
        </div>
      ) : null}

      {!canRecord && !recorded && work.myEmployeeId === null ? <p className="text-sm text-muted-foreground">You are not set up to be credited for salon work.</p> : null}
    </section>
  );
}

function People({ work }: { work: Execution }) {
  return (
    <ul aria-label="People on this service" className="flex flex-wrap gap-1.5">
      {work.contributors.map((person) => (
        <li key={person.employee_id} className="inline-flex items-center gap-1.5 rounded-full border bg-[#faf8fc] py-1 pr-2.5 pl-1 text-xs font-semibold">
          <span className={cn("flex size-[22px] items-center justify-center rounded-full text-[10px] font-bold", person.is_primary ? "bg-gold text-[#1e0e26]" : "bg-primary text-white")}>
            {person.name
              .split(/\s+/)
              .slice(0, 2)
              .map((part) => part[0])
              .join("")
              .toUpperCase()}
          </span>
          {person.name.split(/\s+/)[0]} <span className="text-gold-text">{formatBasisPoints(person.share_bp)}</span>
        </li>
      ))}
    </ul>
  );
}

function WaitingExtra({ item }: { item: OrderItem }) {
  const auth = useAuth();
  const withdraw = useVisitMutation(visitRequests.withdraw);

  return (
    <section className="flex items-center gap-3 rounded-[18px] border border-[#f3deb6] bg-[#fff8ec] px-4 py-3.5">
      <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-warning-soft text-warning">
        <Clock className="size-[18px]" aria-hidden />
      </span>
      <div className="min-w-0 flex-1">
        <p className="font-semibold">{item.name}</p>
        <p className="text-xs text-[#6e4000]">Waiting for a supervisor. You will see the answer under the bell.</p>
      </div>
      {item.requested_by === auth.me?.user.id ? (
        <button type="button" onClick={() => withdraw.mutate({ itemId: item.id })} disabled={withdraw.isPending} className="h-9 shrink-0 rounded-[10px] px-2.5 text-[13px] font-semibold text-[#6e4000] hover:bg-warning-soft">
          Withdraw
        </button>
      ) : null}
    </section>
  );
}

function ChangePeople({ work, myEmployeeId }: { work: Execution; myEmployeeId: number | null }) {
  const primary = work.contributors.find((person) => person.is_primary)?.employee_id;
  const locked = [primary, myEmployeeId].filter((id): id is number => id !== null && id !== undefined);
  const [people, setPeople] = useState<number[]>(work.contributors.map((person) => person.employee_id));
  const edit = useVisitMutation(workRequests.editPeople);

  return (
    <ConfirmDialog
      trigger="Change people"
      triggerVariant="outline"
      title="Who worked on this?"
      description="Everyone added or taken off is told. You stay on it."
      confirmLabel="Save"
      onConfirm={async () => void (await edit.mutateAsync({ executionId: work.id, employeeIds: [...new Set([...locked, ...people])] }))}
    >
      <StaffPicker legend="People on this service" selected={people} onChange={setPeople} locked={locked} />
    </ConfirmDialog>
  );
}

function RequestExtra({ visit }: { visit: Order }) {
  const auth = useAuth();
  const [open, setOpen] = useState(false);
  const [choice, setChoice] = useState<VisitChoice | null>(null);
  const [note, setNote] = useState("");
  const [failure, setFailure] = useState<string | null>(null);
  const request = useVisitMutation(visitRequests.requestExtra);

  if (!auth.can("additional.request")) {
    return null;
  }

  async function send(event: React.FormEvent) {
    event.preventDefault();
    setFailure(null);

    if (!choice) {
      setFailure("Choose the service.");

      return;
    }

    try {
      await request.mutateAsync({ orderId: visit.id, itemId: choice.id, note: note.trim() || null });
      setChoice(null);
      setNote("");
      setOpen(false);
    } catch (error) {
      setFailure(error instanceof ApiError ? error.message : "Something went wrong. Please try again.");
    }
  }

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger className="flex h-[52px] items-center justify-center gap-2 rounded-2xl border-[1.5px] border-dashed border-[#c9b4da] font-bold text-primary transition-transform active:scale-[0.98]">
        <Plus className="size-[18px]" strokeWidth={2.2} aria-hidden />
        Ask for an extra service
      </DialogTrigger>
      <SheetContent>
        <form onSubmit={send} className="flex flex-col gap-3.5">
          <div>
            <DialogTitle className="pr-0 text-xl">Ask for an extra service</DialogTitle>
            <DialogDescription>The customer asked for more while you were working. A supervisor decides before it is added. You can record the work meanwhile.</DialogDescription>
          </div>
          {choice ? (
            <div className="flex items-center gap-3 rounded-[14px] border-2 border-primary bg-[#faf6fd] px-3.5 py-3">
              <span aria-hidden className="size-5 shrink-0 rounded-full border-[6px] border-primary bg-card" />
              <span className="flex-1 font-semibold">{choice.name}</span>
              <button type="button" onClick={() => setChoice(null)} className="text-[13px] font-semibold text-primary">
                Change
              </button>
            </div>
          ) : (
            <ItemPicker onPick={setChoice} onlyType="service" label="Which service?" />
          )}
          <FormField id="extra-note" label="Note (optional)">
            <Textarea id="extra-note" rows={2} maxLength={300} placeholder="She asked at the mirror" value={note} onChange={(event) => setNote(event.target.value)} />
          </FormField>
          {failure ? <Alert variant="destructive">{failure}</Alert> : null}
          <button type="submit" disabled={request.isPending} className="h-14 rounded-2xl bg-primary text-base font-bold text-primary-foreground disabled:opacity-80">
            {request.isPending ? "Sending..." : "Send to supervisor"}
          </button>
        </form>
      </SheetContent>
    </Dialog>
  );
}

function stateOf(item: OrderItem, meId: number | undefined): { label: string; tone: keyof typeof CHIP } {
  const work = item.work;

  if (!work) {
    return item.assigned_to_me ? { label: "For you", tone: "gold" } : { label: "Waiting", tone: "grey" };
  }

  if (work.status === "disputed") {
    return { label: "Disputed", tone: "red" };
  }

  if (work.includes_me) {
    return { label: work.submitted_by.id === meId ? "Recorded" : "You joined", tone: "green" };
  }

  return { label: `Done by ${work.submitted_by.name.split(/\s+/)[0]}`, tone: "plum" };
}

function subOf(item: OrderItem): string {
  const work = item.work;

  if (work?.status === "disputed") {
    return "Disputed. A supervisor will look.";
  }

  if (work) {
    const at = new Intl.DateTimeFormat("en-NG", { hour: "2-digit", minute: "2-digit", hour12: false, timeZone: "Africa/Lagos" }).format(new Date(work.submitted_at));

    return work.includes_me ? `Recorded at ${at}. Others can join if they helped.` : `Recorded by ${work.submitted_by.name} at ${at}`;
  }

  return peopleOn(item);
}
