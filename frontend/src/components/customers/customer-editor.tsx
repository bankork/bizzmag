"use client";

import { LocalImage } from "@/components/shared/local-image";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useEffect, useRef, useState, type ReactNode } from "react";
import { ArrowLeft, Camera, Copy, Download, FileText, Mail, MoreHorizontal, Pencil, Phone, Plus, Receipt, Scissors, Trash2, Wallet } from "lucide-react";
import { cn } from "cn";
import { ConfirmDialog } from "@/components/admin/confirm-dialog";
import { CustomerAvatar } from "@/components/customers/customer-avatar";
import { avatarTone, downloadText, lastVisitLabel, TAGS, tagOf } from "@/components/customers/customer-format";
import { CustomerFormFields, customerFieldErrors, type CustomerErrors, type CustomerValues } from "@/components/customers/customer-form-fields";
import { DuplicatePrompt, duplicateMatches } from "@/components/customers/duplicate-prompt";
import { Pager } from "@/components/shared/data-table";
import { describedBy, FormField } from "@/components/shared/form-field";
import { EmptyState, FigureCard, initials, UnderlineTab, UnderlineTabs } from "@/components/shared/kit";
import { useToast } from "@/components/shared/toast";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogTitle } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { Textarea } from "@/components/ui/textarea";
import { anonymiseCustomer, removeCustomerPhoto, setCustomerPhoto, updateCustomer, useCustomer, useCustomerMutation, useCustomerProfile, type CustomerInput } from "@/lib/api/customers";
import { ApiError } from "@/lib/api/errors";
import type { Customer, CustomerBill, CustomerProfile, DuplicateMatch } from "@/lib/api/types";
import { pictureProblem, PICTURE_TYPES, useFilePreview, usePicture } from "@/lib/api/pictures";
import { useCustomerVisits } from "@/lib/api/visits";
import { useAreaLinks } from "@/lib/area-links";
import { useAuth } from "@/lib/auth/auth-provider";
import { formatBusinessDay, formatDateTime } from "@/lib/format";
import { formatKobo } from "@/lib/money";

type Tab = "overview" | "visits" | "bills" | "notes" | "activity";

const NOTES_LIMIT = 1000;

const QUICK_NOTES = ["Prefers mornings", "Likes a natural look", "Brings own hair", "Prefers a quiet chair", "Pays by transfer"];

const METHODS: Record<string, string> = { cash: "Cash", pos: "POS", transfer: "Transfer" };

const BILL_STATUS: Record<CustomerBill["status"], { label: string; className: string }> = {
  paid: { label: "Paid", className: "bg-success-soft text-success" },
  partially_paid: { label: "Part paid", className: "bg-warning-soft text-[#8f5300]" },
  unpaid: { label: "Unpaid", className: "bg-danger-soft text-[#a1202a]" },
  voided: { label: "Voided", className: "bg-[#f1eff2] text-[#5a4e60]" },
};

export function CustomerEditor({ basePath }: { basePath: string }) {
  const params = useSearchParams();
  const id = Number(params.get("id"));
  const valid = Number.isInteger(id) && id > 0;
  const customer = useCustomer(valid ? id : null);

  if (!valid || customer.isError) {
    return (
      <Alert variant="destructive">
        This customer was not found.{" "}
        <Link href={basePath} className="underline">
          Back to customers
        </Link>
      </Alert>
    );
  }

  if (!customer.data) {
    return <Skeleton className="h-64 w-full rounded-[20px]" />;
  }

  return <Profile key={`${customer.data.id}-${customer.data.version}`} customer={customer.data} basePath={basePath} />;
}

/**
 * A customer's page (FR-CUS-010, the bizzmag design): who they are, what
 * they spend and owe, their visits, bills and payments, preferences, and
 * the changes to their record.
 */
function Profile({ customer, basePath }: { customer: Customer; basePath: string }) {
  const auth = useAuth();
  const links = useAreaLinks();
  const profile = useCustomerProfile(customer.id);
  const data = profile.data;
  const figures = data?.figures ?? null;
  const [tab, setTab] = useState<Tab>("overview");
  const [editing, setEditing] = useState(false);
  const [removing, setRemoving] = useState(false);
  const [photoOpen, setPhotoOpen] = useState(false);
  const canManage = auth.can("customer.manage") && !customer.is_removed;
  const canVisits = auth.can("order.view_all");
  const owingBills = (data?.bills ?? []).filter((bill) => bill.balance_kobo > 0);
  const oldestOwing = owingBills.length > 0 ? owingBills[owingBills.length - 1] : null;
  const tag = TAGS[tagOf({ is_removed: customer.is_removed, visits: figures?.visits, owes_kobo: figures?.owes_kobo })];
  const since = customer.created_at ? new Intl.DateTimeFormat("en-NG", { month: "long", year: "numeric", timeZone: "Africa/Lagos" }).format(new Date(customer.created_at)) : null;
  const meta = [since ? `Customer since ${since}` : null, data?.added_by ? `Added by ${data.added_by}` : null, figures ? (figures.last_visit_at ? `Last visit ${lastVisitLabel(figures.last_visit_at).toLowerCase()}` : "No visits yet") : null].filter(Boolean);
  const tabs: { key: Tab; label: string; count?: number; show: boolean }[] = [
    { key: "overview", label: "Overview", show: true },
    { key: "visits", label: "Visits", count: figures?.visits, show: canVisits },
    { key: "bills", label: "Bills and payments", count: figures?.owing_bills || undefined, show: data?.bills !== null },
    { key: "notes", label: "Notes", show: true },
    { key: "activity", label: "Activity", show: true },
  ];

  return (
    <div className="flex flex-col gap-5">
      <Link href={basePath} className="inline-flex items-center gap-1 self-start text-[13px] font-semibold text-primary hover:underline">
        <ArrowLeft className="size-4" aria-hidden />
        All customers
      </Link>

      {customer.is_removed ? (
        <div role="status" className="flex items-start gap-3 rounded-[14px] border border-[#ddd7e0] bg-[#f1eff2] px-4 py-3.5 text-[#3d3342]">
          <Trash2 className="mt-0.5 size-4 shrink-0" aria-hidden />
          <p>
            <strong>Personal data removed{customer.removed_at ? ` ${formatDateTime(customer.removed_at)}` : ""}.</strong> Visits, bills and payments stay for the books, under &quot;Removed customer&quot;.
          </p>
        </div>
      ) : null}

      <section aria-label="Profile" className="rounded-[20px] border bg-card">
        <div className="relative h-[88px] overflow-hidden rounded-t-[20px] bg-[#2a1433]">
          <span aria-hidden className="absolute -top-24 right-10 size-[260px] rounded-full border border-gold/30" />
          <span aria-hidden className="absolute -top-32 right-40 size-[260px] rounded-full border border-gold/20" />
        </div>
        <div className="flex flex-col gap-3.5 px-6 pb-[22px]">
          <div className="relative z-10 -mt-[46px] size-[92px]">
            <CustomerAvatar customer={customer} className="size-[92px] rounded-[26px] border-4 border-card font-heading text-[32px] font-extrabold" />
            {canManage ? (
              <button type="button" onClick={() => setPhotoOpen(true)} aria-label="Change photo" title="Change photo" className="absolute -right-1.5 -bottom-1.5 flex size-9 items-center justify-center rounded-full border-[3px] border-card bg-primary text-primary-foreground hover:bg-[#4a2270]">
                <Camera className="size-4" aria-hidden />
              </button>
            ) : null}
          </div>
          <div className="flex flex-wrap items-end justify-between gap-4">
            <div className="min-w-0">
              <div className="flex flex-wrap items-center gap-2.5">
                <h1 className="font-heading text-[28px] font-extrabold tracking-[-0.02em]">{customer.name}</h1>
                {figures || customer.is_removed ? <span className={cn("rounded-full px-2.5 py-0.5 text-xs font-semibold", tag.className)}>{tag.label}</span> : null}
              </div>
              <p className="mt-1 text-[13px] text-muted-foreground">{meta.join(" · ")}</p>
            </div>
            <div className="flex flex-wrap items-center gap-2.5">
              {canManage ? (
                <Button type="button" variant="outline" onClick={() => setEditing(true)}>
                  <Pencil aria-hidden />
                  Edit
                </Button>
              ) : null}
              {oldestOwing && auth.can("payment.record") ? (
                <Link href={links.visit(oldestOwing.order_id)} className="inline-flex h-11 items-center gap-2 rounded-xl border border-input bg-card px-3.5 text-sm font-semibold text-[#3f1c60] hover:bg-muted">
                  <Wallet className="size-4" aria-hidden />
                  Take payment
                </Link>
              ) : null}
              {auth.can("order.create") && !customer.is_removed ? (
                <Link href={`/desk/visits/new/?customer=${customer.id}`} className="inline-flex h-11 items-center gap-2 rounded-xl bg-primary px-[18px] text-sm font-semibold text-primary-foreground hover:bg-primary/90">
                  <Plus className="size-4" aria-hidden />
                  Start a visit
                </Link>
              ) : null}
              <MoreMenu customer={customer} data={data} canRemove={auth.isOwner && !customer.is_removed} onRemove={() => setRemoving(true)} />
            </div>
          </div>
        </div>
      </section>

      {profile.isError ? <Alert variant="destructive">{profile.error.message}</Alert> : null}

      {figures ? (
        <ul aria-label="Customer figures" className="grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-4">
          <FigureCard icon={Scissors} label="Visits" value={figures.visits} note={figures.first_visit_at ? `Since ${new Intl.DateTimeFormat("en-NG", { month: "long", year: "numeric", timeZone: "Africa/Lagos" }).format(new Date(figures.first_visit_at))}` : "None yet"} />
          <FigureCard icon={Receipt} label="Lifetime spend" value={formatKobo(figures.spent_kobo)} note="Billed, after discounts and refunds" />
          <FigureCard icon={FileText} label="Average bill" value={formatKobo(figures.average_bill_kobo)} note={`Over ${figures.bills} ${figures.bills === 1 ? "bill" : "bills"}`} />
          <FigureCard
            icon={Wallet}
            label="Balance owed"
            value={formatKobo(figures.owes_kobo)}
            note={figures.owes_kobo > 0 && figures.oldest_owed_day ? `On ${figures.owing_bills} ${figures.owing_bills === 1 ? "bill" : "bills"}, oldest from ${formatBusinessDay(figures.oldest_owed_day)}` : "All bills are settled"}
            dark
          />
        </ul>
      ) : profile.isPending ? (
        <Skeleton className="h-[120px] rounded-[18px]" />
      ) : null}

      <UnderlineTabs label="Customer">
        {tabs
          .filter((candidate) => candidate.show)
          .map((candidate) => (
            <UnderlineTab key={candidate.key} active={tab === candidate.key} count={candidate.count} onClick={() => setTab(candidate.key)}>
              {candidate.label}
            </UnderlineTab>
          ))}
      </UnderlineTabs>

      {tab === "overview" ? <Overview customer={customer} data={data} loading={profile.isPending} canVisits={canVisits} canManage={canManage} onEdit={() => setEditing(true)} onNotes={() => setTab("notes")} onVisits={() => setTab("visits")} onRemove={auth.isOwner && !customer.is_removed ? () => setRemoving(true) : null} /> : null}
      {tab === "visits" && canVisits ? <VisitsTable customerId={customer.id} /> : null}
      {tab === "bills" && data?.bills ? <Bills bills={data.bills} payments={data.payments ?? []} /> : null}
      {tab === "notes" ? <Notes customer={customer} data={data} canManage={canManage} /> : null}
      {tab === "activity" ? <Activity data={data} loading={profile.isPending} /> : null}

      {canManage ? <EditDrawer customer={customer} basePath={basePath} open={editing} onOpenChange={setEditing} /> : null}
      {canManage ? <PhotoDialog customer={customer} open={photoOpen} onOpenChange={setPhotoOpen} /> : null}
      {auth.isOwner && !customer.is_removed ? <RemoveDialog customer={customer} open={removing} onOpenChange={setRemoving} /> : null}
    </div>
  );
}

function MoreMenu({ customer, data, canRemove, onRemove }: { customer: Customer; data: CustomerProfile | undefined; canRemove: boolean; onRemove: () => void }) {
  const [open, setOpen] = useState(false);
  const box = useRef<HTMLDivElement>(null);
  const toast = useToast();

  useEffect(() => {
    if (!open) {
      return;
    }

    const close = (event: MouseEvent | KeyboardEvent) => {
      if (event instanceof KeyboardEvent ? event.key === "Escape" : !box.current?.contains(event.target as Node)) {
        setOpen(false);
      }
    };
    document.addEventListener("mousedown", close);
    document.addEventListener("keydown", close);

    return () => {
      document.removeEventListener("mousedown", close);
      document.removeEventListener("keydown", close);
    };
  }, [open]);

  const exportHistory = () => {
    const rows = (data?.bills ?? []).map((bill) => [bill.billed_day, bill.number, bill.reference, `"${bill.items.join(", ").replace(/"/g, '""')}"`, formatKobo(bill.total_kobo), formatKobo(bill.paid_kobo), formatKobo(bill.balance_kobo), BILL_STATUS[bill.status].label]);
    const csv = [["Day", "Bill", "Visit", "Services", "Total", "Paid", "Owed", "Status"], ...rows].map((row) => row.join(",")).join("\n");
    downloadText(`${customer.name.replace(/[^A-Za-z0-9]+/g, "-").toLowerCase()}-history.csv`, csv);
    setOpen(false);
    toast("History downloaded");
  };

  return (
    <div ref={box} className="relative">
      <button type="button" aria-label="More actions" aria-expanded={open} aria-haspopup="menu" onClick={() => setOpen(!open)} className="flex size-11 items-center justify-center rounded-xl border border-input bg-card text-[#3f1c60] hover:bg-muted">
        <MoreHorizontal className="size-[18px]" aria-hidden />
      </button>
      {open ? (
        <div role="menu" className="absolute top-12 right-0 z-20 flex w-[230px] flex-col rounded-[14px] border bg-card p-1.5 shadow-[0_18px_40px_-16px_rgba(30,14,38,0.35)]">
          <button type="button" role="menuitem" disabled={!data?.bills} onClick={exportHistory} className="flex items-center gap-2.5 rounded-[9px] p-2.5 text-left text-sm hover:bg-[#f6f2f9] disabled:opacity-50">
            <Download className="size-4 text-muted-foreground" aria-hidden />
            Download history
          </button>
          {canRemove ? (
            <>
              <div className="my-1 h-px bg-[#f0ebf3]" />
              <button
                type="button"
                role="menuitem"
                onClick={() => {
                  setOpen(false);
                  onRemove();
                }}
                className="flex items-center gap-2.5 rounded-[9px] p-2.5 text-left text-sm text-[#a1202a] hover:bg-danger-soft"
              >
                <Trash2 className="size-4" aria-hidden />
                Remove personal data
              </button>
            </>
          ) : null}
        </div>
      ) : null}
    </div>
  );
}

function Panel({ title, action, className, children }: { title: string; action?: ReactNode; className?: string; children: ReactNode }) {
  return (
    <section aria-label={title} className={cn("flex flex-col gap-3.5 rounded-[18px] border bg-card p-5", className)}>
      <div className="flex items-center justify-between gap-2">
        <h2 className="font-heading text-[17px] font-bold">{title}</h2>
        {action}
      </div>
      {children}
    </section>
  );
}

function LinkButton({ onClick, children, className }: { onClick: () => void; children: ReactNode; className?: string }) {
  return (
    <button type="button" onClick={onClick} className={cn("text-[13px] font-semibold text-primary hover:underline", className)}>
      {children}
    </button>
  );
}

function Overview({
  customer,
  data,
  loading,
  canVisits,
  canManage,
  onEdit,
  onNotes,
  onVisits,
  onRemove,
}: {
  customer: Customer;
  data: CustomerProfile | undefined;
  loading: boolean;
  canVisits: boolean;
  canManage: boolean;
  onEdit: () => void;
  onNotes: () => void;
  onVisits: () => void;
  onRemove: (() => void) | null;
}) {
  const toast = useToast();
  const favourites = data?.usually_books ?? [];
  const most = Math.max(1, ...favourites.map((favourite) => favourite.count));

  return (
    <div className="grid gap-4 lg:grid-cols-[minmax(0,1.7fr)_minmax(280px,1fr)]">
      <div className="flex min-w-0 flex-col gap-4">
        {canVisits ? <RecentVisits customerId={customer.id} total={data?.figures?.visits} onAll={onVisits} /> : null}
        <div className="grid gap-4 md:grid-cols-2">
          <Panel title="Usually books">
            {loading ? <Skeleton className="h-24" /> : null}
            {data && favourites.length === 0 ? <p className="text-sm text-muted-foreground">Nothing booked yet.</p> : null}
            {favourites.map((favourite) => (
              <div key={favourite.name} className="flex flex-col gap-1.5">
                <div className="flex justify-between gap-2 text-[13px]">
                  <span className="font-semibold">{favourite.name}</span>
                  <span className="text-muted-foreground">{favourite.count === 1 ? "Once" : `${favourite.count} times`}</span>
                </div>
                <span className="h-1.5 overflow-hidden rounded-[3px] bg-[#f1ecf4]">
                  <span className="block h-full rounded-[3px] bg-primary" style={{ width: `${(favourite.count / most) * 100}%` }} />
                </span>
              </div>
            ))}
          </Panel>
          <Panel title="Usually served by">
            {loading ? <Skeleton className="h-24" /> : null}
            {data && data.served_by.length === 0 ? <p className="text-sm text-muted-foreground">No work recorded yet.</p> : null}
            {data?.served_by.map((person) => (
              <div key={person.employee_id} className="flex items-center gap-3">
                <span aria-hidden className={cn("flex size-9 shrink-0 items-center justify-center rounded-full text-xs font-bold", avatarTone(person.employee_id))}>
                  {initials(person.name)}
                </span>
                <span className="min-w-0 flex-1">
                  <span className="block text-[13px] font-semibold">{person.name}</span>
                  <span className="block text-xs text-muted-foreground">{person.job_title ?? "Salon work"}</span>
                </span>
                <span className="text-[13px] font-bold text-primary">{person.count}</span>
              </div>
            ))}
          </Panel>
        </div>
      </div>

      <div className="flex min-w-0 flex-col gap-4">
        {!customer.is_removed ? (
          <Panel title="Contact" action={canManage ? <LinkButton onClick={onEdit}>Edit</LinkButton> : null}>
            <dl className="flex flex-col gap-3">
              <ContactRow icon={Phone} label="Phone" value={customer.phone_display !== undefined ? customer.phone_display || "None" : customer.has_phone ? "On file" : "None"}>
                {customer.phone_display ? (
                  <button
                    type="button"
                    aria-label="Copy phone"
                    onClick={async () => {
                      await navigator.clipboard?.writeText(customer.phone_display ?? "");
                      toast("Phone number copied");
                    }}
                    className="flex size-[34px] items-center justify-center rounded-[9px] text-muted-foreground hover:bg-[#f3eef7] hover:text-primary"
                  >
                    <Copy className="size-4" aria-hidden />
                  </button>
                ) : null}
              </ContactRow>
              <ContactRow icon={Mail} label="Email" value={customer.email !== undefined ? customer.email || "None" : customer.has_email ? "On file" : "None"} />
            </dl>
          </Panel>
        ) : null}
        <section aria-label="Notes" className="flex flex-col gap-2.5 rounded-[18px] border border-[#efe0bc] bg-[#faf6ec] p-5">
          <div className="flex items-center justify-between gap-2">
            <h2 className="font-heading text-[17px] font-bold">Notes</h2>
            <LinkButton onClick={onNotes} className="text-[#7a5a12]">
              Open notes
            </LinkButton>
          </div>
          <p className="whitespace-pre-line text-[#3d3342]">{customer.notes || "No notes yet."}</p>
          <p className="text-xs text-[#6e5a2a]">Preferences only. No health or payment details.</p>
        </section>
        {onRemove ? (
          <section aria-label="Remove personal data" className="flex flex-col gap-2.5 rounded-[18px] border border-[#f5c9cc] bg-card p-5">
            <h2 className="font-heading text-[17px] font-bold text-[#a1202a]">Remove personal data</h2>
            <p className="text-[13px] text-[#3d3342]">Wipes name, phone, email and notes. Visits and bills stay for the books. Owner only.</p>
            <button type="button" onClick={onRemove} className="h-10 self-start rounded-xl border border-[#e8a9ae] bg-card px-3.5 text-sm font-semibold text-[#a1202a] hover:bg-danger-soft">
              Remove personal data
            </button>
          </section>
        ) : null}
      </div>
    </div>
  );
}

function ContactRow({ icon: Icon, label, value, children }: { icon: typeof Phone; label: string; value: string; children?: ReactNode }) {
  return (
    <div className="flex items-center gap-3">
      <span className="flex size-9 shrink-0 items-center justify-center rounded-[10px] bg-[#f3eef7] text-primary">
        <Icon className="size-4" aria-hidden />
      </span>
      <div className="min-w-0 flex-1">
        <dt className="text-xs text-muted-foreground">{label}</dt>
        <dd className="truncate font-semibold tabular-nums">{value}</dd>
      </div>
      {children}
    </div>
  );
}

const VISIT_STATUS = {
  open: { label: "Open", className: "bg-info-soft text-info" },
  finalised: { label: "Billed", className: "bg-success-soft text-success" },
  cancelled: { label: "Cancelled", className: "bg-[#f1eff2] text-[#5a4e60]" },
} as const;

function RecentVisits({ customerId, total, onAll }: { customerId: number; total: number | undefined; onAll: () => void }) {
  const visits = useCustomerVisits(customerId, true, 1);
  const links = useAreaLinks();
  const recent = visits.data?.items.slice(0, 4) ?? [];

  return (
    <section aria-label="Recent visits" className="overflow-hidden rounded-[18px] border bg-card">
      <div className="flex items-center justify-between gap-2 px-5 py-[18px]">
        <h2 className="font-heading text-[17px] font-bold">Recent visits</h2>
        {total ? <LinkButton onClick={onAll}>{total === 1 ? "The visit" : `All ${total} visits`}</LinkButton> : null}
      </div>
      {visits.isPending ? <Skeleton className="mx-5 mb-5 h-40" /> : null}
      {visits.data && recent.length === 0 ? <p className="px-5 pb-5 text-sm text-muted-foreground">No visits yet.</p> : null}
      {recent.map((visit) => {
        const date = new Date(visit.opened_at);
        const status = VISIT_STATUS[visit.status];

        return (
          <Link key={visit.id} href={links.visit(visit.id)} className="flex items-center gap-3.5 border-t border-[#f3eff6] px-5 py-3.5 hover:bg-[#fbf8fd]">
            <span className="flex w-[52px] shrink-0 flex-col items-center rounded-xl bg-[#faf8fc] py-1.5">
              <span className="text-[11px] font-bold text-gold-text uppercase">{new Intl.DateTimeFormat("en-NG", { month: "short", timeZone: "Africa/Lagos" }).format(date)}</span>
              <span className="font-heading text-lg font-extrabold">{new Intl.DateTimeFormat("en-NG", { day: "numeric", timeZone: "Africa/Lagos" }).format(date)}</span>
            </span>
            <span className="min-w-0 flex-1">
              <span className="block truncate font-semibold">{visit.items.join(", ") || "No services"}</span>
              <span className="block truncate text-xs text-muted-foreground">
                <span className="tabular-nums">{visit.reference}</span>
                {visit.done_by && visit.done_by.length > 0 ? ` · ${visit.done_by.join(", ")}` : ""}
              </span>
            </span>
            <span className={cn("hidden rounded-full px-2.5 py-0.5 text-xs font-semibold sm:inline", status.className)}>{status.label}</span>
            <span className="w-[100px] text-right font-bold tabular-nums">{formatKobo(visit.subtotal_kobo)}</span>
          </Link>
        );
      })}
    </section>
  );
}

function VisitsTable({ customerId }: { customerId: number }) {
  const [page, setPage] = useState(1);
  const visits = useCustomerVisits(customerId, true, page);
  const links = useAreaLinks();

  return (
    <section aria-label="Visits" className="overflow-hidden rounded-[18px] border bg-card">
      {visits.isError ? <Alert variant="destructive">{visits.error.message}</Alert> : null}
      {visits.data && visits.data.items.length === 0 ? (
        <div className="p-5">
          <EmptyState icon={Scissors} title="No visits yet">
            Visits show here from the first one.
          </EmptyState>
        </div>
      ) : (
        <div className="overflow-x-auto">
          <table aria-label="Visits" className="w-full min-w-[760px] text-sm">
            <thead>
              <tr className="bg-[#faf8fc] text-left text-xs font-semibold text-muted-foreground">
                <th scope="col" className="py-3 pr-3 pl-5">
                  Reference
                </th>
                <th scope="col" className="p-3">
                  Date
                </th>
                <th scope="col" className="p-3">
                  Services
                </th>
                <th scope="col" className="p-3">
                  Done by
                </th>
                <th scope="col" className="p-3">
                  Status
                </th>
                <th scope="col" className="py-3 pr-5 pl-3 text-right">
                  Amount
                </th>
              </tr>
            </thead>
            <tbody>
              {!visits.data
                ? Array.from({ length: 5 }, (_, index) => (
                    <tr key={index} className="border-t border-[#f3eff6]">
                      <td colSpan={6} className="px-5 py-3">
                        <Skeleton className="h-8" />
                      </td>
                    </tr>
                  ))
                : visits.data.items.map((visit) => (
                    <tr key={visit.id} className="border-t border-[#f3eff6] hover:bg-[#fbf8fd]">
                      <td className="py-3.5 pr-3 pl-5">
                        <Link href={links.visit(visit.id)} className="font-semibold text-primary tabular-nums hover:underline">
                          {visit.reference}
                        </Link>
                      </td>
                      <td className="p-3 whitespace-nowrap">{formatDateTime(visit.opened_at)}</td>
                      <td className="p-3">{visit.items.join(", ") || "No services"}</td>
                      <td className="p-3 text-[#3d3342]">{visit.done_by && visit.done_by.length > 0 ? visit.done_by.join(", ") : "Not recorded"}</td>
                      <td className="p-3">
                        <span className={cn("rounded-full px-2.5 py-0.5 text-xs font-semibold", VISIT_STATUS[visit.status].className)}>{VISIT_STATUS[visit.status].label}</span>
                      </td>
                      <td className="py-3.5 pr-5 pl-3 text-right font-bold tabular-nums">{formatKobo(visit.subtotal_kobo)}</td>
                    </tr>
                  ))}
            </tbody>
          </table>
        </div>
      )}
      <div className="border-t px-5 py-3.5">
        <Pager pagination={visits.data?.pagination} onPage={setPage} noun="visit" />
      </div>
    </section>
  );
}

function Bills({ bills, payments }: { bills: CustomerBill[]; payments: NonNullable<CustomerProfile["payments"]> }) {
  const links = useAreaLinks();

  return (
    <div className="grid gap-4 lg:grid-cols-[minmax(0,1.7fr)_minmax(280px,1fr)]">
      <section aria-label="Bills" className="overflow-hidden rounded-[18px] border bg-card">
        <div className="px-5 py-[18px]">
          <h2 className="font-heading text-[17px] font-bold">Bills</h2>
          <p className="text-[13px] text-muted-foreground">Each bill keeps its own payments. Pay the oldest first.</p>
        </div>
        {bills.length === 0 ? <p className="px-5 pb-5 text-sm text-muted-foreground">No bills yet.</p> : null}
        {bills.map((bill) => {
          const status = BILL_STATUS[bill.status];

          return (
            <div key={bill.invoice_id} className="flex flex-wrap items-center gap-3.5 border-t border-[#f3eff6] px-5 py-3.5">
              <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[#f3eef7] text-primary">
                <Receipt className="size-[18px]" aria-hidden />
              </span>
              <div className="min-w-0 flex-1">
                <Link href={links.invoice(bill.invoice_id)} className="font-semibold tabular-nums hover:text-primary">
                  {bill.number}
                </Link>
                <p className="truncate text-xs text-muted-foreground">
                  {formatBusinessDay(bill.billed_day)} · {bill.items.join(", ") || bill.reference}
                </p>
              </div>
              <div className="text-right">
                <p className="font-bold tabular-nums">{formatKobo(bill.total_kobo)}</p>
                <p className="text-xs text-muted-foreground tabular-nums">Paid {formatKobo(bill.paid_kobo)}</p>
              </div>
              <span className={cn("rounded-full px-2.5 py-0.5 text-xs font-semibold", status.className)}>{status.label}</span>
              {bill.balance_kobo > 0 ? (
                <Link href={links.visit(bill.order_id)} className="inline-flex h-9 items-center rounded-[10px] bg-primary px-3 text-[13px] font-semibold text-primary-foreground hover:bg-primary/90">
                  Pay {formatKobo(bill.balance_kobo)}
                </Link>
              ) : (
                <Link href={links.invoice(bill.invoice_id)} className="inline-flex h-9 items-center px-3 text-[13px] font-semibold text-primary hover:underline">
                  Open
                </Link>
              )}
            </div>
          );
        })}
      </section>

      <Panel title="Payments">
        {payments.length === 0 ? <p className="text-sm text-muted-foreground">No payments yet.</p> : null}
        <ol aria-label="Payments" className="flex flex-col gap-4 border-l-2 border-[#efe8f4] pl-[18px]">
          {payments.map((payment, index) => (
            <li key={`${payment.kind}-${payment.at}-${index}`} className="relative">
              <span aria-hidden className={cn("absolute top-1.5 -left-[25px] size-3 rounded-full border-2 bg-card", payment.kind === "refund" || payment.reversed ? "border-[#a1202a]" : "border-success")} />
              <p className="flex flex-wrap items-center gap-2 font-semibold">
                <span>{payment.kind === "refund" ? "Refund" : payment.reversed ? "Payment reversed" : `${METHODS[payment.method] ?? payment.method} payment`}</span>
                <span className={cn("tabular-nums", payment.kind === "refund" || payment.reversed ? "text-[#a1202a] line-through decoration-1" : "text-success")}>
                  {payment.kind === "refund" ? "-" : ""}
                  {formatKobo(payment.amount_kobo)}
                </span>
              </p>
              <p className="text-xs text-muted-foreground">
                {payment.reference} · {payment.by} · {formatDateTime(payment.at)}
              </p>
            </li>
          ))}
        </ol>
      </Panel>
    </div>
  );
}

function Notes({ customer, data, canManage }: { customer: Customer; data: CustomerProfile | undefined; canManage: boolean }) {
  const toast = useToast();
  const [draft, setDraft] = useState(customer.notes ?? "");
  const [failure, setFailure] = useState<string | null>(null);
  const save = useCustomerMutation((notes: string | null) => updateCustomer(customer.id, customer.version, { notes }));
  const changes = (data?.activity ?? []).filter((entry) => entry.fields.includes("notes") || entry.action === "customer.created");
  const has = (phrase: string) => draft.split("\n").some((line) => line.trim() === phrase);

  return (
    <div className="grid gap-4 lg:grid-cols-[minmax(0,1.7fr)_minmax(280px,1fr)]">
      <section aria-labelledby="notes-title" className="flex flex-col gap-3 rounded-[18px] border bg-card p-5">
        <h2 id="notes-title" className="font-heading text-[17px] font-bold">
          Preferences and notes
        </h2>
        {failure ? <Alert variant="destructive">{failure}</Alert> : null}
        <label htmlFor="customer-notes" className="text-[13px] font-semibold">
          Notes the desk and staff can see
        </label>
        <Textarea id="customer-notes" rows={5} value={draft} maxLength={NOTES_LIMIT} disabled={!canManage} onChange={(event) => setDraft(event.target.value)} aria-describedby="customer-notes-hint" />
        <p id="customer-notes-hint" className="text-xs text-muted-foreground">
          Preferences only, for example a favourite style. No health or payment details. {draft.length.toLocaleString("en-NG")} of {NOTES_LIMIT.toLocaleString("en-NG")} characters.
        </p>
        {canManage ? (
          <>
            <p className="text-[13px] font-semibold">Quick notes</p>
            <div className="flex flex-wrap gap-2">
              {QUICK_NOTES.map((phrase) => (
                <button
                  key={phrase}
                  type="button"
                  aria-pressed={has(phrase)}
                  onClick={() => setDraft((current) => (has(phrase) ? current.split("\n").filter((line) => line.trim() !== phrase).join("\n") : [current.trim(), phrase].filter(Boolean).join("\n")))}
                  className={cn("h-[34px] rounded-full border px-3 text-[13px] font-semibold", has(phrase) ? "border-primary bg-[#f3eef7] text-primary" : "border-input bg-card text-[#3d3342] hover:bg-muted")}
                >
                  {phrase}
                </button>
              ))}
            </div>
            <div className="flex justify-end gap-2.5">
              <Button type="button" variant="outline" disabled={draft === (customer.notes ?? "")} onClick={() => setDraft(customer.notes ?? "")}>
                Undo changes
              </Button>
              <Button
                type="button"
                disabled={save.isPending || draft === (customer.notes ?? "")}
                onClick={async () => {
                  setFailure(null);

                  try {
                    await save.mutateAsync(draft.trim() || null);
                    toast("Notes saved");
                  } catch (error) {
                    setFailure(error instanceof ApiError && error.code === "STALE" ? "Someone else changed this customer. Reload the page, then try again." : error instanceof ApiError ? error.message : "Something went wrong. Please try again.");
                  }
                }}
              >
                {save.isPending ? "Saving..." : "Save notes"}
              </Button>
            </div>
          </>
        ) : null}
      </section>
      <Panel title="Changes">
        {changes.length === 0 ? <p className="text-sm text-muted-foreground">No changes to the notes yet.</p> : null}
        {changes.map((entry, index) => (
          <div key={`${entry.at}-${index}`} className="rounded-xl bg-[#faf8fc] p-3">
            <p className="text-[13px]">{entry.action === "customer.created" ? "Customer added" : "Notes changed"}</p>
            <p className="text-xs text-muted-foreground">
              {entry.by ?? "System"} · {formatDateTime(entry.at)}
            </p>
          </div>
        ))}
      </Panel>
    </div>
  );
}

const FIELD_NAMES: Record<string, string> = { name: "name", phone_e164: "phone", phone: "phone", email: "email", notes: "notes" };

function Activity({ data, loading }: { data: CustomerProfile | undefined; loading: boolean }) {
  if (loading) {
    return <Skeleton className="h-64 rounded-[18px]" />;
  }

  const entries = data?.activity ?? [];

  return (
    <section aria-label="Activity" className="rounded-[18px] border bg-card p-6">
      {entries.length === 0 ? <p className="text-sm text-muted-foreground">Nothing recorded yet.</p> : null}
      <ol className="flex flex-col gap-5 border-l-2 border-[#efe8f4] pl-[22px]">
        {entries.map((entry, index) => (
          <li key={`${entry.at}-${index}`} className="relative">
            <span aria-hidden className="absolute top-1 -left-[30px] size-3 rounded-full border-2 border-primary bg-card" />
            <p className="font-semibold">{entry.action === "customer.created" ? "Customer added" : entry.action === "customer.anonymised" ? "Personal data removed" : "Details changed"}</p>
            {entry.action === "customer.updated" && entry.fields.length > 0 ? <p className="text-[13px] text-muted-foreground">Changed {entry.fields.map((field) => FIELD_NAMES[field] ?? field).join(", ")}</p> : null}
            <p className="text-xs text-[#7a6e80]">
              {entry.by ?? "System"} · {formatDateTime(entry.at)}
            </p>
          </li>
        ))}
      </ol>
    </section>
  );
}

function EditDrawer({ customer, basePath, open, onOpenChange }: { customer: Customer; basePath: string; open: boolean; onOpenChange: (open: boolean) => void }) {
  const auth = useAuth();
  const toast = useToast();
  const showContact = auth.can("customer.view_contact");
  const [values, setValues] = useState<CustomerValues>({ name: customer.name, phone: customer.phone_display ?? "", email: customer.email ?? "", notes: customer.notes ?? "" });
  const [errors, setErrors] = useState<CustomerErrors>({});
  const [failure, setFailure] = useState<string | null>(null);
  const [duplicate, setDuplicate] = useState<{ message: string; matches: DuplicateMatch[] } | null>(null);
  const save = useCustomerMutation((body: CustomerInput) => updateCustomer(customer.id, customer.version, body));

  async function submit(confirmDuplicate: boolean) {
    setFailure(null);

    if (values.name.trim() === "") {
      setErrors({ name: "Enter the customer's name." });

      return;
    }

    setErrors({});

    try {
      await save.mutateAsync({
        name: values.name.trim(),
        notes: values.notes.trim() || null,
        ...(showContact ? { phone: values.phone.trim() || null, email: values.email.trim() || null } : {}),
        confirm_duplicate: confirmDuplicate,
      });
      onOpenChange(false);
      toast("Customer saved");
    } catch (error) {
      const matches = duplicateMatches(error);

      if (matches !== null && error instanceof ApiError) {
        setDuplicate({ message: error.message, matches });
      } else if (error instanceof ApiError && error.code === "STALE") {
        setFailure("Someone else changed this customer while you were editing. Reload the page to see their change, then try again.");
      } else if (error instanceof ApiError && Object.keys(error.fields).length > 0) {
        setErrors(customerFieldErrors(error.fields));
      } else {
        setFailure(error instanceof ApiError ? error.message : "Something went wrong. Please try again.");
      }
    }
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent
        className="top-0 right-0 left-auto flex h-dvh max-h-dvh w-full max-w-[460px] translate-x-0 translate-y-0 flex-col gap-0 rounded-none rounded-l-[20px] p-0 data-[ending-style]:translate-x-full data-[ending-style]:scale-100 data-[starting-style]:translate-x-full data-[starting-style]:scale-100"
        closeClassName="top-5 right-4"
      >
        <form
          noValidate
          className="flex h-full flex-col"
          onSubmit={(event) => {
            event.preventDefault();
            void submit(false);
          }}
        >
          <div className="border-b p-[22px] pr-14">
            <DialogTitle className="font-heading text-xl font-extrabold">Edit customer</DialogTitle>
            <DialogDescription className="text-[13px] text-muted-foreground">Changes are kept in the activity log.</DialogDescription>
          </div>
          <div className="flex flex-1 flex-col gap-4 overflow-y-auto p-[22px]">
            {failure ? <Alert variant="destructive">{failure}</Alert> : null}
            <CustomerFormFields
              values={values}
              errors={errors}
              showContact={showContact}
              onChange={(next) => {
                setValues(next);

                if (next.phone !== values.phone) {
                  setDuplicate(null);
                }
              }}
            />
            {duplicate ? <DuplicatePrompt {...duplicate} basePath={basePath} confirmLabel="Save anyway" busy={save.isPending} onConfirm={() => void submit(true)} /> : null}
          </div>
          <div className="grid grid-cols-2 gap-2.5 border-t p-[22px] pt-4">
            <Button type="button" variant="outline" className="h-[46px]" onClick={() => onOpenChange(false)}>
              Cancel
            </Button>
            <Button type="submit" className="h-[46px]" disabled={save.isPending || duplicate !== null}>
              {save.isPending ? "Saving..." : "Save changes"}
            </Button>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  );
}

function RemoveDialog({ customer, open, onOpenChange }: { customer: Customer; open: boolean; onOpenChange: (open: boolean) => void }) {
  const [typed, setTyped] = useState("");
  const remove = useCustomerMutation(() => anonymiseCustomer(customer.id));

  return (
    <ConfirmDialog
      open={open}
      onOpenChange={onOpenChange}
      title={`Remove ${customer.name}'s personal data?`}
      description='Only when the customer asks. Their name, phone, email and notes are deleted for good. Visits and payments stay on record as "Removed customer". This cannot be undone. Type REMOVE to confirm.'
      confirmLabel="Remove for good"
      destructive
      onConfirm={async () => {
        if (typed !== "REMOVE") {
          throw new ApiError({ status: 422, code: "VALIDATION_FAILED", message: "Type REMOVE to confirm." });
        }

        await remove.mutateAsync(undefined);
      }}
    >
      <FormField id="remove-confirm" label="Type REMOVE">
        <Input id="remove-confirm" autoComplete="off" value={typed} onChange={(event) => setTyped(event.target.value)} aria-describedby={describedBy("remove-confirm")} />
      </FormField>
    </ConfirmDialog>
  );
}

/**
 * Profile photo (the bizzmag design): add, replace or remove the customer's
 * photo. A new one needs the customer's agreement, ticked here.
 */
function PhotoDialog({ customer, open, onOpenChange }: { customer: Customer; open: boolean; onOpenChange: (open: boolean) => void }) {
  const toast = useToast();
  const current = usePicture(customer.photo_url);
  const [file, setFile] = useState<File | null>(null);
  const [cleared, setCleared] = useState(false);
  const [problem, setProblem] = useState<string | null>(null);
  const [consent, setConsent] = useState(false);
  const preview = useFilePreview(file);
  const shown = file ? preview : cleared ? null : current;
  const changed = file !== null || (cleared && Boolean(customer.photo_url));
  const save = useCustomerMutation(async () => (file ? setCustomerPhoto(customer.id, file) : removeCustomerPhoto(customer.id)));
  const canSave = changed && (file === null || consent) && !save.isPending;

  function reset(next: boolean) {
    onOpenChange(next);

    if (next) {
      setFile(null);
      setCleared(false);
      setProblem(null);
      setConsent(false);
      save.reset();
    }
  }

  return (
    <Dialog open={open} onOpenChange={reset}>
      <DialogContent className="max-w-[460px]">
        <DialogTitle className="font-heading text-xl font-extrabold">Profile photo</DialogTitle>
        <DialogDescription>Helps the desk and staff greet {customer.name} by sight. Only staff who can see customers see it.</DialogDescription>
        <div className="mt-2 flex flex-col gap-4">
          <div className="flex flex-wrap items-center gap-5">
            <span className="flex size-[120px] shrink-0 items-center justify-center overflow-hidden rounded-full border-[3px] border-dashed border-[#d9cde2] bg-[#f3eef7] text-primary">
              {shown ? <LocalImage src={shown} alt={file ? "New photo preview" : `Photo of ${customer.name}`} className="size-full object-cover" /> : <Camera className="size-9" aria-hidden />}
            </span>
            <div className="flex min-w-0 flex-1 flex-col items-start gap-2">
              <input
                id="photo-file"
                type="file"
                accept={PICTURE_TYPES}
                capture="user"
                className="peer sr-only"
                onChange={(event) => {
                  const next = event.target.files?.[0] ?? null;
                  event.target.value = "";

                  if (!next) {
                    return;
                  }

                  const issue = pictureProblem(next);
                  setProblem(issue);

                  if (!issue) {
                    setFile(next);
                    setConsent(false);
                  }
                }}
              />
              <label htmlFor="photo-file" className="inline-flex h-11 cursor-pointer items-center gap-2 rounded-xl bg-primary px-4 font-semibold text-primary-foreground hover:bg-[#4a2270] peer-focus-visible:ring-2 peer-focus-visible:ring-ring peer-focus-visible:ring-offset-2">
                <Camera className="size-4" aria-hidden />
                Upload or take a photo
              </label>
              <p className="text-xs text-muted-foreground">JPG, PNG or WebP, up to 5 MB. A square, well-lit face works best.</p>
              {shown ? (
                <button
                  type="button"
                  className="text-[13px] font-semibold text-[#a1202a] hover:underline"
                  onClick={() => {
                    setFile(null);
                    setCleared(true);
                    setProblem(null);
                  }}
                >
                  Remove photo
                </button>
              ) : null}
            </div>
          </div>
          {problem ? (
            <p role="alert" className="rounded-[10px] bg-[#fdecec] px-3 py-2.5 text-[13px] text-[#8e1b23]">
              {problem}
            </p>
          ) : null}
          {save.error ? <Alert variant="destructive">{save.error instanceof ApiError ? (Object.values(save.error.fields)[0]?.[0] ?? save.error.message) : "The photo could not be saved. Please try again."}</Alert> : null}
          {file ? (
            <label className="flex items-start gap-2.5 rounded-xl bg-[#faf6ec] p-3 text-[13px] text-[#3d3342]">
              <input type="checkbox" checked={consent} onChange={(event) => setConsent(event.target.checked)} className="mt-px size-[18px] shrink-0 accent-primary" />
              The customer agreed to have this photo on their profile. It is deleted if their personal data is removed.
            </label>
          ) : null}
          <div className="flex justify-end gap-2.5">
            <Button type="button" variant="outline" className="h-11 rounded-xl px-4" onClick={() => reset(false)}>
              Cancel
            </Button>
            <Button
              type="button"
              className="h-11 rounded-xl px-[18px]"
              disabled={!canSave}
              onClick={async () => {
                await save.mutateAsync(undefined);
                onOpenChange(false);
                toast(file ? "Photo saved and logged" : "Photo removed");
              }}
            >
              {save.isPending ? "Saving..." : "Save photo"}
            </Button>
          </div>
        </div>
      </DialogContent>
    </Dialog>
  );
}
