"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useDeferredValue, useMemo, useState } from "react";
import { Check, ChevronLeft, ChevronRight, LayoutGrid, LoaderCircle, Package, Plus, Rows3, Scissors, Search, ShoppingBag } from "lucide-react";
import { cn } from "cn";
import { categoryTint, ItemThumb } from "@/components/catalogue/item-thumb";
import { AddCustomerDialog } from "@/components/customers/add-customer-dialog";
import { CustomerAvatar } from "@/components/customers/customer-avatar";
import { lastVisitLabel, TAGS, tagOf } from "@/components/customers/customer-format";
import { Alert } from "@/components/ui/alert";
import { Dialog, DialogContent, DialogDescription, DialogTitle } from "@/components/ui/dialog";
import { Skeleton } from "@/components/ui/skeleton";
import { useCatalogueItems, useCategories } from "@/lib/api/catalogue";
import { useCustomer, useCustomers } from "@/lib/api/customers";
import { ApiError } from "@/lib/api/errors";
import type { CatalogueItem, Customer, ItemType, Order, StaffMember } from "@/lib/api/types";
import { useStaffDirectory, useVisitMutation, visitRequests } from "@/lib/api/visits";
import { useAuth } from "@/lib/auth/auth-provider";
import { formatKobo } from "@/lib/money";

/** One size of a service or product that can go on a visit. */
type Option = { id: number; label: string; priceKobo?: number | null };

/** A service or product as the desk picks it: one card, with its sizes. */
type Entry = { id: number; name: string; type: ItemType; categoryId: number; category: string; tint: string; imageUrl: string | null; options: Option[]; quantityAllowed: boolean; search: string };

type Line = { key: number; entryId: number; option: Option; name: string; sub: string; type: ItemType; quantity: number; quantityAllowed: boolean; employeeIds: number[] };

type Mode = "customer" | "guest";

type TypeFilter = "all" | ItemType;

const MAX_QUANTITY = 99;

const PER_PAGE = [6, 9, 12, 24];

/**
 * Desk › New visit (FR-ORD-001 to 006, FR-CUS-003 to 005, the bizzmag
 * design): who it is for, what they want from the catalogue as cards or a
 * table, and the visit being built on the right. Prices come from the
 * catalogue; the server works out the totals.
 */
export function NewVisitForm() {
  const auth = useAuth();
  const params = useSearchParams();
  const presetId = Number(params.get("customer")) > 0 ? Number(params.get("customer")) : null;
  const [mode, setMode] = useState<Mode>("customer");
  const [picked, setPicked] = useState<Customer | null>(null);
  const [cleared, setCleared] = useState(false);
  const preset = useCustomer(presetId !== null && !cleared ? presetId : null);
  const customer = picked ?? (cleared || preset.data?.is_removed ? null : (preset.data ?? null));
  const [guest, setGuest] = useState({ name: "", phone: "" });
  const [lines, setLines] = useState<Line[]>([]);
  const [nextKey, setNextKey] = useState(1);
  const [note, setNote] = useState("");
  const [failure, setFailure] = useState<string | null>(null);
  const [opened, setOpened] = useState<Order | null>(null);
  const create = useVisitMutation(visitRequests.create);
  const staff = useStaffDirectory();

  const who = mode === "guest" ? (guest.name.trim() ? `${guest.name.trim()} (guest)` : "Walk-in guest") : (customer?.name ?? "");
  const hasWho = mode === "guest" || customer !== null;
  const step = !hasWho ? 0 : lines.length === 0 ? 1 : 2;

  function pickCustomer(next: Customer | null) {
    setPicked(next);
    setCleared(next === null);
  }

  function add(entry: Entry, option: Option, quantity: number) {
    const merges = entry.type === "product" || entry.quantityAllowed;
    const existing = merges ? lines.find((line) => line.option.id === option.id) : undefined;

    if (existing) {
      setLines((current) => current.map((line) => (line.key === existing.key ? { ...line, quantity: Math.min(MAX_QUANTITY, line.quantity + quantity) } : line)));

      return;
    }

    const sized = entry.options.length > 1;
    const sub = entry.type === "service" ? [sized ? option.label : null, entry.category].filter(Boolean).join(" · ") : [sized ? option.label : null, option.priceKobo != null ? `${formatKobo(option.priceKobo)} each` : null].filter(Boolean).join(" · ") || entry.category;
    setLines((current) => [...current, { key: nextKey, entryId: entry.id, option, name: entry.name, sub, type: entry.type, quantity, quantityAllowed: merges, employeeIds: [] }]);
    setNextKey((key) => key + 1);
  }

  function update(key: number, change: Partial<Line>) {
    setLines((current) => current.map((line) => (line.key === key ? { ...line, ...change } : line)));
  }

  function startAnother() {
    setOpened(null);
    setLines([]);
    setNote("");
    setGuest({ name: "", phone: "" });
    pickCustomer(null);
  }

  async function open() {
    setFailure(null);

    if (!hasWho || lines.length === 0) {
      return;
    }

    try {
      const visit = await create.mutateAsync({
        ...(mode === "customer" && customer ? { customer_id: customer.id } : { guest_name: guest.name.trim() || null, guest_phone: guest.phone.trim() || null }),
        staff_note: note.trim() || null,
        items: lines.map((line) => ({
          catalogue_item_id: line.option.id,
          ...(line.quantity > 1 ? { quantity: line.quantity } : {}),
          ...(line.employeeIds.length > 0 ? { employee_ids: line.employeeIds } : {}),
        })),
      });
      setOpened(visit);
    } catch (error) {
      setFailure(error instanceof ApiError ? (Object.values(error.fields)[0]?.[0] ?? error.message) : "Something went wrong. Please try again.");
    }
  }

  const services = lines.filter((line) => line.type === "service").length;
  const products = lines.filter((line) => line.type === "product").reduce((sum, line) => sum + line.quantity, 0);
  const priced = lines.every((line) => line.option.priceKobo != null);
  const total = lines.reduce((sum, line) => sum + (line.option.priceKobo ?? 0) * line.quantity, 0);
  const assigned = [...new Set(lines.flatMap((line) => line.employeeIds))].map((id) => firstName(staff.data?.find((person) => person.id === id)?.name ?? "")).filter(Boolean);

  return (
    <div className="flex flex-col gap-5">
      <div className="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
        <div className="flex items-center gap-2">
          <nav aria-label="Breadcrumb">
            <Link href="/desk/" className="inline-flex items-center gap-1.5 font-semibold text-primary hover:underline">
              <ChevronLeft className="size-4" aria-hidden />
              Visits
            </Link>
          </nav>
          <span aria-hidden className="text-[#b3a8ba]">
            /
          </span>
          <h1 className="font-bold">New visit</h1>
        </div>
        <ol aria-label="Progress" className="flex flex-wrap gap-2">
          {["Customer", "Services", "Review"].map((label, index) => (
            <li
              key={label}
              aria-current={index === step ? "step" : undefined}
              className={cn("flex h-[34px] items-center gap-2 rounded-full pr-3 pl-1.5 text-[13px] font-semibold", index < step ? "bg-success-soft text-[#145f3b]" : index === step ? "bg-[#1e0e26] text-white" : "bg-[#f3eef7] text-muted-foreground")}
            >
              <span className={cn("flex size-[22px] items-center justify-center rounded-full text-[11px] font-extrabold", index < step ? "bg-success text-white" : index === step ? "bg-gold text-[#1e0e26]" : "bg-card text-muted-foreground")}>
                {index < step ? <Check className="size-3" aria-label="Done" /> : index + 1}
              </span>
              {label}
            </li>
          ))}
        </ol>
      </div>

      <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_400px]">
        <div className="flex min-w-0 flex-col gap-[18px]">
          <WhoSection mode={mode} onMode={setMode} customer={customer} onCustomer={pickCustomer} guest={guest} onGuest={setGuest} loadingPreset={presetId !== null && !cleared && preset.isPending} />
          <CatalogueSection lines={lines} onAdd={add} />
        </div>

        <aside aria-labelledby="visit-title" className="flex min-w-0 flex-col gap-3.5 xl:sticky xl:top-24">
          <section className="overflow-hidden rounded-[20px] border bg-card">
            <div className="flex items-center justify-between gap-3 border-b border-[#f0ebf3] px-5 py-[18px]">
              <h2 id="visit-title" className="flex items-center gap-2.5 font-heading text-lg font-extrabold">
                <StepMark>3</StepMark>
                This visit
              </h2>
              <span className={cn("rounded-full px-2.5 py-[3px] text-xs font-bold", lines.length ? "bg-primary text-primary-foreground" : "bg-[#f3eef7] text-primary")}>
                {lines.length} {lines.length === 1 ? "line" : "lines"}
              </span>
            </div>
            <div className="flex items-center justify-between gap-2.5 border-b border-[#f3eff6] px-5 py-3.5">
              <span className="text-xs text-muted-foreground">For</span>
              <span className={cn("min-w-0 truncate font-bold", hasWho ? "text-foreground" : "text-[#8f5300]")}>{hasWho ? who : "Choose a customer"}</span>
            </div>

            {lines.length === 0 ? (
              <div className="flex flex-col items-center gap-2 px-5 py-9 text-center">
                <span className="flex size-[52px] items-center justify-center rounded-2xl bg-[#f3eef7] text-primary">
                  <ShoppingBag className="size-6" aria-hidden />
                </span>
                <p className="font-bold">Nothing added yet</p>
                <p className="text-[13px] text-muted-foreground">Pick services and products on the left.</p>
              </div>
            ) : (
              <ul aria-label="On this visit">
                {lines.map((line) => (
                  <LineRow key={line.key} line={line} staff={staff.data ?? []} canAssign={auth.can("order.assign")} onChange={(change) => update(line.key, change)} onRemove={() => setLines((current) => current.filter((other) => other.key !== line.key))} />
                ))}
              </ul>
            )}

            <div className="flex flex-col gap-1.5 border-t border-[#f3eff6] px-5 py-3.5">
              <label htmlFor="visit-note" className="text-xs font-semibold text-muted-foreground">
                Note for staff <span className="font-normal">(optional)</span>
              </label>
              <input id="visit-note" value={note} maxLength={300} onChange={(event) => setNote(event.target.value)} placeholder="Wants light tension at the edges" className="h-[42px] rounded-[10px] border border-input bg-card px-3 text-[13px] outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/30" />
            </div>

            <div className="flex flex-col gap-2.5 border-t border-[#f0ebf3] bg-[#fcfafd] px-5 pt-4 pb-5">
              <p className="text-[13px] text-muted-foreground">
                {services} {services === 1 ? "service" : "services"} · {products} {products === 1 ? "product" : "products"}
              </p>
              {priced ? (
                <div className="flex items-baseline justify-between gap-3">
                  <span className="font-semibold">Estimated total</span>
                  <span className="font-heading text-[26px] font-extrabold tabular-nums">{formatKobo(total)}</span>
                </div>
              ) : null}
              <p className="text-xs text-muted-foreground">Discounts and payments come later on the bill.</p>
              {!hasWho || lines.length === 0 ? (
                <p role="status" className="text-xs font-semibold text-[#8f5300]">
                  {!hasWho ? "Choose who the visit is for." : "Add at least one service or product."}
                </p>
              ) : null}
              {failure ? <Alert variant="destructive">{failure}</Alert> : null}
              <button
                type="button"
                onClick={open}
                disabled={!hasWho || lines.length === 0 || create.isPending}
                className={cn(
                  "flex h-[52px] items-center justify-center gap-2.5 rounded-[14px] text-base font-bold",
                  hasWho && lines.length > 0 ? "bg-primary text-primary-foreground shadow-[0_14px_28px_-16px_rgba(91,42,134,0.9)] hover:bg-[#4a2270]" : "cursor-not-allowed bg-[#e9e3ee] text-[#6f6475]",
                )}
              >
                {create.isPending ? <LoaderCircle className="size-[18px] animate-spin" aria-hidden /> : null}
                {create.isPending ? "Opening..." : "Open visit"}
              </button>
            </div>
          </section>
        </aside>
      </div>

      <Dialog open={opened !== null} onOpenChange={(next) => (next ? null : startAnother())}>
        <DialogContent className="max-w-[440px] text-center">
          <span className="mx-auto flex size-[72px] items-center justify-center rounded-full bg-success-soft text-success">
            <Check className="size-9" aria-hidden />
          </span>
          <DialogTitle className="font-heading text-[22px] font-extrabold">Visit {opened?.reference} is open</DialogTitle>
          <DialogDescription className="text-[#3d3342]">
            {who}, {services} {services === 1 ? "service" : "services"}
            {products ? ` and ${products} ${products === 1 ? "product" : "products"}` : ""}. {assigned.length > 0 ? `${joinNames(assigned)} can see it on their phone now.` : "Staff can pick it up from Today."}
          </DialogDescription>
          <div className="mt-2 grid grid-cols-2 gap-2.5">
            <button type="button" onClick={startAnother} className="h-[46px] rounded-xl border border-input bg-card font-semibold text-[#3f1c60] hover:bg-muted">
              Start another
            </button>
            <Link href={`/desk/visit/?id=${opened?.id ?? ""}`} className="flex h-[46px] items-center justify-center rounded-xl bg-primary font-semibold text-primary-foreground hover:bg-[#4a2270]">
              Go to the visit
            </Link>
          </div>
        </DialogContent>
      </Dialog>
    </div>
  );
}

function StepMark({ children }: { children: React.ReactNode }) {
  return <span className="flex size-7 shrink-0 items-center justify-center rounded-full bg-[#1e0e26] text-[13px] text-[#f5e3b3]">{children}</span>;
}

function firstName(name: string): string {
  return name.split(" ")[0] ?? name;
}

function joinNames(names: string[]): string {
  return names.length <= 1 ? names.join("") : `${names.slice(0, -1).join(", ")} and ${names[names.length - 1]}`;
}

function ModeButtons<T extends string>({ label, value, options, onChange }: { label: string; value: T; options: { value: T; label: React.ReactNode }[]; onChange: (value: T) => void }) {
  return (
    <div role="group" aria-label={label} className="inline-flex gap-0.5 rounded-xl bg-[#efe8f4] p-1">
      {options.map((option) => (
        <button
          key={option.value}
          type="button"
          aria-pressed={value === option.value}
          onClick={() => onChange(option.value)}
          className={cn("flex h-[34px] items-center gap-1.5 rounded-[9px] px-3 text-[13px] whitespace-nowrap", value === option.value ? "bg-card font-semibold text-[#3f1c60] shadow-[0_1px_2px_rgba(30,14,38,0.14)]" : "font-medium text-muted-foreground hover:text-foreground")}
        >
          {option.label}
        </button>
      ))}
    </div>
  );
}

/* Step 1: who it is for ---------------------------------------------------- */

function WhoSection({
  mode,
  onMode,
  customer,
  onCustomer,
  guest,
  onGuest,
  loadingPreset,
}: {
  mode: Mode;
  onMode: (mode: Mode) => void;
  customer: Customer | null;
  onCustomer: (customer: Customer | null) => void;
  guest: { name: string; phone: string };
  onGuest: (guest: { name: string; phone: string }) => void;
  loadingPreset: boolean;
}) {
  const auth = useAuth();

  return (
    <section aria-labelledby="who-title" className="flex flex-col gap-3.5 rounded-[20px] border bg-card px-[22px] py-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 id="who-title" className="flex items-center gap-2.5 font-heading text-lg font-extrabold">
          <StepMark>1</StepMark>
          Who is it for?
        </h2>
        <ModeButtons
          label="Customer type"
          value={mode}
          onChange={onMode}
          options={[
            { value: "customer", label: "Customer" },
            { value: "guest", label: "Walk-in guest" },
          ]}
        />
      </div>

      {mode === "guest" ? (
        <div className="flex flex-col gap-3">
          <div className={cn("grid gap-3", auth.can("customer.view_contact") && "sm:grid-cols-2")}>
            <div className="flex flex-col gap-1.5">
              <label htmlFor="guest-name" className="text-[13px] font-semibold">
                Guest name
              </label>
              <input id="guest-name" value={guest.name} maxLength={100} placeholder="First name is enough" onChange={(event) => onGuest({ ...guest, name: event.target.value })} className="h-[46px] rounded-xl border border-input bg-card px-3.5 outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/30" />
            </div>
            {auth.can("customer.view_contact") ? (
              <div className="flex flex-col gap-1.5">
                <label htmlFor="guest-phone" className="text-[13px] font-semibold">
                  Guest phone <span className="font-normal text-muted-foreground">(optional)</span>
                </label>
                <input id="guest-phone" type="tel" inputMode="tel" value={guest.phone} placeholder="0803 123 4567" onChange={(event) => onGuest({ ...guest, phone: event.target.value })} className="h-[46px] rounded-xl border border-input bg-card px-3.5 outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/30" />
              </div>
            ) : null}
          </div>
          <p className="text-xs text-muted-foreground">Guests are not saved as customers. Add them later from the visit if they come back.</p>
        </div>
      ) : customer ? (
        <ChosenCustomer customer={customer} onChange={() => onCustomer(null)} />
      ) : loadingPreset ? (
        <Skeleton className="h-20 rounded-2xl" />
      ) : (
        <FindCustomer onPick={onCustomer} />
      )}
    </section>
  );
}

function FindCustomer({ onPick }: { onPick: (customer: Customer) => void }) {
  const auth = useAuth();
  const [text, setText] = useState("");
  const query = useDeferredValue(text.trim());
  const money = auth.can("invoice.view");
  const customers = useCustomers({ q: query, page: 1, perPage: query ? 8 : 4, sort: money ? "recent" : "name" });
  const found = customers.data?.customers ?? [];
  const showContact = auth.can("customer.view_contact");

  return (
    <>
      <div className="relative">
        <Search className="pointer-events-none absolute top-1/2 left-3.5 size-[18px] -translate-y-1/2 text-muted-foreground" aria-hidden />
        <label htmlFor="visit-customer-search" className="sr-only">
          Find a customer
        </label>
        <input
          id="visit-customer-search"
          value={text}
          onChange={(event) => setText(event.target.value)}
          placeholder={showContact ? "Name, phone or last 4 digits" : "Name"}
          autoComplete="off"
          className="h-12 w-full rounded-[14px] border border-input bg-card pr-3.5 pl-[42px] text-[15px] outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/30"
        />
      </div>
      <div className="flex flex-col gap-1.5">
        <p className="text-xs font-semibold text-muted-foreground">{query ? `${found.length} found` : money ? "Recent customers" : "Customers"}</p>
        {customers.isPending ? (
          <Skeleton className="h-[60px] rounded-[14px]" />
        ) : found.length > 0 ? (
          <ul aria-label="Matching customers" className="grid grid-cols-[repeat(auto-fill,minmax(220px,1fr))] gap-2">
            {found.map((customer) => (
              <li key={customer.id}>
                <button type="button" onClick={() => onPick(customer)} className="flex w-full items-center gap-2.5 rounded-[14px] border bg-card px-3 py-2.5 text-left hover:border-[#d9cde2] hover:bg-[#fbf8fd]">
                  <CustomerAvatar customer={customer} className="size-9 rounded-full text-xs font-extrabold" />
                  <span className="min-w-0">
                    <span className="block truncate font-semibold">{customer.name}</span>
                    <span className="block truncate text-xs text-muted-foreground">{[showContact ? customer.phone_display || "No phone" : null, customer.visits !== undefined ? `${customer.visits} ${customer.visits === 1 ? "visit" : "visits"}` : null].filter(Boolean).join(" · ")}</span>
                  </span>
                </button>
              </li>
            ))}
          </ul>
        ) : (
          <div className="flex flex-wrap items-center gap-3 rounded-xl bg-[#faf8fc] p-3 text-[13px] text-muted-foreground">
            <p className="flex-1">Nobody matches. Add a new customer or use Walk-in guest.</p>
            {auth.can("customer.manage") ? <AddCustomerDialog basePath="/desk/customers/" onCreated={onPick} /> : null}
          </div>
        )}
      </div>
    </>
  );
}

function ChosenCustomer({ customer, onChange }: { customer: Customer; onChange: () => void }) {
  const auth = useAuth();
  const tag = tagOf(customer);
  const tags = [tag === "regular" ? { label: TAGS.regular.label, className: TAGS.regular.className } : null, (customer.owes_kobo ?? 0) > 0 ? { label: `Owes ${formatKobo(customer.owes_kobo ?? 0)}`, className: TAGS.owing.className } : null].filter((entry) => entry !== null);
  const facts = [auth.can("customer.view_contact") ? customer.phone_display || "No phone" : null, customer.visits !== undefined ? `${customer.visits} ${customer.visits === 1 ? "visit" : "visits"}` : null, customer.last_visit_at ? `last visit ${lastVisitLabel(customer.last_visit_at).toLowerCase()}` : null].filter(Boolean);

  return (
    <div className="flex items-center gap-3.5 rounded-2xl border border-[#e3d6ec] bg-[#faf6fd] p-3.5">
      <CustomerAvatar customer={customer} className="size-[52px] rounded-full text-[17px] font-extrabold" />
      <div className="min-w-0 flex-1">
        <div className="flex flex-wrap items-center gap-2">
          <p className="font-heading text-[17px] font-extrabold">{customer.name}</p>
          {tags.map((entry) => (
            <span key={entry.label} className={cn("rounded-full px-2 py-0.5 text-[11px] font-bold", entry.className)}>
              {entry.label}
            </span>
          ))}
        </div>
        {facts.length > 0 ? <p className="text-[13px] text-muted-foreground">{facts.join(" · ")}</p> : null}
        {customer.notes ? <p className="text-[13px] text-[#6e5214]">Note: {customer.notes}</p> : null}
      </div>
      <button type="button" onClick={onChange} className="h-[38px] shrink-0 rounded-[10px] border border-input bg-card px-3.5 font-semibold text-[#3f1c60] hover:bg-muted">
        Change
      </button>
    </div>
  );
}

/* Step 2: what they want --------------------------------------------------- */

/** The catalogue as cards: orderable items in the owner's category order. */
function useEntries(): { entries: Entry[]; categories: { id: number; name: string; type: ItemType; tint: string }[]; loading: boolean } {
  const items = useCatalogueItems();
  const categories = useCategories();

  return useMemo(() => {
    // Services first, then products, each in the owner's category order.
    const ordered = [...(categories.data ?? [])].filter((category) => category.is_active).sort((a, b) => Number(a.type === "product") - Number(b.type === "product") || a.sort_order - b.sort_order);
    const tints = new Map<number, string>();

    for (const type of ["service", "product"] as const) {
      ordered.filter((category) => category.type === type).forEach((category, index) => tints.set(category.id, categoryTint(index)));
    }

    const rank = new Map(ordered.map((category, index) => [category.id, index]));
    const names = new Map(ordered.map((category) => [category.id, category.name]));
    const entries: Entry[] = [];

    for (const item of (items.data ?? []) as CatalogueItem[]) {
      if (!rank.has(item.category_id)) {
        continue;
      }

      const sizes = item.has_variants ? (item.variants ?? []).filter((variant) => variant.orderable) : item.orderable ? [item] : [];

      if (sizes.length === 0) {
        continue;
      }

      const category = names.get(item.category_id) ?? "";
      const options = sizes.map((size) => ({ id: size.id, label: item.has_variants ? size.name : item.type === "product" ? "Each" : "One price", priceKobo: size.price_kobo }));
      entries.push({
        id: item.id,
        name: item.name,
        type: item.type,
        categoryId: item.category_id,
        category,
        tint: tints.get(item.category_id) ?? categoryTint(0),
        imageUrl: item.image_url ?? null,
        options,
        quantityAllowed: item.type === "product" || item.quantity_allowed,
        search: [item.name, category, ...options.map((option) => `${item.name}, ${option.label}`)].join(" | ").toLowerCase(),
      });
    }

    entries.sort((a, b) => (rank.get(a.categoryId) ?? 0) - (rank.get(b.categoryId) ?? 0));

    return { entries, categories: ordered.map((category) => ({ id: category.id, name: category.name, type: category.type, tint: tints.get(category.id) ?? categoryTint(0) })), loading: items.isPending || categories.isPending };
  }, [items.data, items.isPending, categories.data, categories.isPending]);
}

function CatalogueSection({ lines, onAdd }: { lines: Line[]; onAdd: (entry: Entry, option: Option, quantity: number) => void }) {
  const { entries, categories, loading } = useEntries();
  const [type, setType] = useState<TypeFilter>("all");
  const [categoryId, setCategoryId] = useState<number | null>(null);
  const [search, setSearch] = useState("");
  const [view, setView] = useState<"cards" | "table">("cards");
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(6);
  const [sizes, setSizes] = useState<Record<number, number>>({});
  const [quantities, setQuantities] = useState<Record<number, number>>({});

  const ofType = entries.filter((entry) => type === "all" || entry.type === type);
  const term = search.trim().toLowerCase();
  const list = ofType.filter((entry) => (categoryId === null || entry.categoryId === categoryId) && (term === "" || entry.search.includes(term)));
  const pages = Math.max(1, Math.ceil(list.length / perPage));
  const current = Math.min(page, pages);
  const shown = list.slice((current - 1) * perPage, current * perPage);
  const chips = categories.filter((category) => ofType.some((entry) => entry.categoryId === category.id));
  const inCart = (entry: Entry) => lines.filter((line) => line.entryId === entry.id).reduce((sum, line) => sum + line.quantity, 0);

  function card(entry: Entry) {
    const sizeIndex = Math.min(sizes[entry.id] ?? 0, entry.options.length - 1);
    const option = entry.options[sizeIndex];
    const quantity = entry.type === "product" ? (quantities[entry.id] ?? 1) : 1;

    return {
      option,
      quantity,
      added: inCart(entry),
      pickSize: (index: number) => setSizes((all) => ({ ...all, [entry.id]: index })),
      setQuantity: (next: number) => setQuantities((all) => ({ ...all, [entry.id]: Math.max(1, Math.min(MAX_QUANTITY, next)) })),
      add: () => {
        onAdd(entry, option, quantity);
        setQuantities((all) => ({ ...all, [entry.id]: 1 }));
      },
      addLabel: `Add ${entry.name}${entry.options.length > 1 ? `, ${option.label}` : ""}`,
    };
  }

  return (
    <section aria-labelledby="what-title" className="flex flex-col gap-3.5 rounded-[20px] border bg-card px-[22px] py-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h2 id="what-title" className="flex items-center gap-2.5 font-heading text-lg font-extrabold">
          <StepMark>2</StepMark>
          What do they want?
        </h2>
        <ModeButtons
          label="Show"
          value={type}
          onChange={(next) => {
            setType(next);
            setCategoryId(null);
            setPage(1);
          }}
          options={(
            [
              ["all", "All", LayoutGrid],
              ["service", "Services", Scissors],
              ["product", "Products", Package],
            ] as const
          ).map(([value, label, Icon]) => ({
            value,
            label: (
              <>
                <Icon className="size-4" aria-hidden />
                {label}
                <span className={cn("rounded-full px-1.5 text-[11px] font-bold", type === value ? "bg-[#efe6f7] text-primary" : "bg-white/60 text-muted-foreground")}>{entries.filter((entry) => value === "all" || entry.type === value).length}</span>
              </>
            ),
          }))}
        />
      </div>

      <div className="flex flex-wrap items-center gap-2.5">
        <div className="relative min-w-[220px] flex-1">
          <Search className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden />
          <label htmlFor="item-search" className="sr-only">
            Find a service or product
          </label>
          <input
            id="item-search"
            value={search}
            onChange={(event) => {
              setSearch(event.target.value);
              setPage(1);
            }}
            placeholder="Search, for example knotless or edge"
            autoComplete="off"
            className="h-[42px] w-full rounded-xl border border-input bg-card pr-3.5 pl-10 outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/30"
          />
        </div>
        <ModeButtons
          label="View"
          value={view}
          onChange={setView}
          options={[
            {
              value: "cards",
              label: (
                <>
                  <LayoutGrid className="size-4" aria-hidden />
                  Cards
                </>
              ),
            },
            {
              value: "table",
              label: (
                <>
                  <Rows3 className="size-4" aria-hidden />
                  Table
                </>
              ),
            },
          ]}
        />
      </div>

      <div role="group" aria-label="Category" className="flex flex-wrap gap-1.5">
        {[{ id: null, name: "Everything", tint: "#675B6E" }, ...chips].map((category) => {
          const on = categoryId === category.id;

          return (
            <button
              key={category.id ?? "all"}
              type="button"
              aria-pressed={on}
              onClick={() => {
                setCategoryId(category.id);
                setPage(1);
              }}
              className={cn("flex h-[34px] items-center gap-[7px] rounded-full border px-3 text-[13px]", on ? "border-[#1e0e26] bg-[#1e0e26] font-semibold text-white" : "border-input bg-card font-medium text-[#3d3342] hover:bg-muted")}
            >
              <span aria-hidden className="size-2 rounded-full" style={{ background: category.tint }} />
              {category.name}
            </button>
          );
        })}
      </div>

      {loading ? (
        <Skeleton className="h-60 rounded-2xl" />
      ) : list.length === 0 ? (
        <div className="rounded-[14px] border border-dashed border-[#d9cde2] p-7 text-center text-muted-foreground">
          Nothing matches. Try another word or clear the filters.{" "}
          <button
            type="button"
            className="font-bold text-primary hover:underline"
            onClick={() => {
              setSearch("");
              setCategoryId(null);
              setType("all");
              setPage(1);
            }}
          >
            Clear filters
          </button>
        </div>
      ) : view === "cards" ? (
        <ul aria-label="Services and products" className="grid grid-cols-[repeat(auto-fill,minmax(220px,1fr))] gap-3">
          {shown.map((entry) => {
            const state = card(entry);

            return (
              <li key={entry.id} className={cn("flex min-h-[150px] flex-col gap-3 rounded-2xl bg-card p-3.5 transition-[border-color,box-shadow]", state.added ? "border-[1.5px] border-[#9fd3b6]" : "border hover:shadow-[0_10px_24px_-14px_rgba(46,16,66,0.3)]")}>
                <div className="relative -mx-3.5 -mt-3.5 h-24 overflow-hidden rounded-t-[15px]">
                  <ItemThumb imageUrl={entry.imageUrl} type={entry.type} tint={entry.tint} wash className="size-full" iconClassName="size-7" />
                  <span className={cn("absolute top-2.5 left-2.5 rounded-full bg-white/90 px-[9px] py-[3px] text-[11px] font-bold", entry.type === "service" ? "text-primary" : "text-[#7a5a12]")}>{entry.type === "service" ? "Service" : "Product"}</span>
                </div>
                <div className="flex items-start justify-between gap-2.5">
                  <div className="min-w-0">
                    <p className="font-bold">{entry.name}</p>
                    <p className="text-xs text-muted-foreground">{entry.type === "service" ? entry.category : `${entry.category} · product`}</p>
                  </div>
                  {state.added ? <span className="shrink-0 rounded-full bg-success-soft px-2 py-[3px] text-[11px] font-bold text-success">{state.added} added</span> : null}
                </div>
                {entry.options.length > 1 ? <Sizes entry={entry} selected={state.option.id} onPick={state.pickSize} /> : null}
                {entry.type === "product" ? <Stepper label={`Quantity of ${entry.name}`} value={state.quantity} onChange={state.setQuantity} /> : null}
                <div className="mt-auto flex items-center justify-between gap-2">
                  <span className="font-heading text-[17px] font-extrabold tabular-nums">{state.option.priceKobo != null ? formatKobo(state.option.priceKobo) : ""}</span>
                  <button type="button" onClick={state.add} aria-label={state.addLabel} className="flex h-9 items-center gap-1.5 rounded-[10px] bg-primary px-3.5 text-[13px] font-bold text-primary-foreground hover:bg-[#4a2270]">
                    <Plus className="size-4" aria-hidden />
                    {state.quantity > 1 ? `Add ${state.quantity}` : "Add"}
                  </button>
                </div>
              </li>
            );
          })}
        </ul>
      ) : (
        <div className="overflow-x-auto rounded-[14px] border">
          <table aria-label="Services and products" className="w-full min-w-[640px] text-sm">
            <thead>
              <tr className="bg-[#faf8fc] text-left text-xs font-semibold text-muted-foreground">
                <th scope="col" className="w-16 py-2.5 pl-3.5">
                  <span className="sr-only">Image</span>
                </th>
                <th scope="col" className="px-3 py-2.5">
                  Item
                </th>
                <th scope="col" className="px-3 py-2.5">
                  Size
                </th>
                <th scope="col" className="px-3 py-2.5">
                  Price
                </th>
                <th scope="col" className="py-2.5 pr-3.5 pl-3">
                  Quantity
                </th>
              </tr>
            </thead>
            <tbody>
              {shown.map((entry) => {
                const state = card(entry);

                return (
                  <tr key={entry.id} className={cn("border-t border-[#f3eff6]", state.added ? "bg-[#f6fbf8]" : "hover:bg-[#fbf8fd]")}>
                    <td className="py-2.5 pl-3.5">
                      <ItemThumb imageUrl={entry.imageUrl} type={entry.type} tint={entry.tint} className="size-11 rounded-[11px]" />
                    </td>
                    <td className="px-3 py-2.5">
                      <span className="block font-bold">{entry.name}</span>
                      <span className="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground">
                        {entry.category}
                        {state.added ? <span className="rounded-full bg-success-soft px-2 py-px text-[11px] font-bold text-success">{state.added} added</span> : null}
                      </span>
                    </td>
                    <td className="px-3 py-2.5">{entry.options.length > 1 ? <Sizes entry={entry} selected={state.option.id} onPick={state.pickSize} small /> : <span className="text-[13px] text-muted-foreground">{entry.options[0].label}</span>}</td>
                    <td className="px-3 py-2.5 font-extrabold tabular-nums">{state.option.priceKobo != null ? formatKobo(state.option.priceKobo) : ""}</td>
                    <td className="py-2.5 pr-3.5 pl-3">
                      <span className="flex items-center gap-1.5">
                        {entry.type === "product" ? <Stepper label={`Quantity of ${entry.name}`} value={state.quantity} onChange={state.setQuantity} /> : null}
                        <button type="button" onClick={state.add} aria-label={state.addLabel} className="flex h-[34px] items-center gap-1.5 rounded-[9px] bg-primary px-3 text-[13px] font-bold text-primary-foreground hover:bg-[#4a2270]">
                          {state.quantity > 1 ? `Add ${state.quantity}` : "Add"}
                        </button>
                      </span>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      )}

      {list.length > 0 ? (
        <nav aria-label="Catalogue pages" className="flex flex-wrap items-center justify-between gap-2.5">
          <div className="flex flex-wrap items-center gap-2.5 text-[13px] text-muted-foreground">
            <span>
              Showing{" "}
              <strong className="text-foreground">
                {(current - 1) * perPage + 1} to {Math.min(current * perPage, list.length)}
              </strong>{" "}
              of <strong className="text-foreground">{list.length === 1 ? "1 item" : `${list.length} items`}</strong>
            </span>
            <label htmlFor="item-per-page">Per page</label>
            <select
              id="item-per-page"
              value={perPage}
              onChange={(event) => {
                setPerPage(Number(event.target.value));
                setPage(1);
              }}
              className="h-[34px] rounded-[9px] border border-input bg-card px-2"
            >
              {PER_PAGE.map((size) => (
                <option key={size} value={size}>
                  {size}
                </option>
              ))}
            </select>
          </div>
          {pages > 1 ? (
            <div className="flex items-center gap-1">
              <PageButton label="Previous page" disabled={current <= 1} onClick={() => setPage(current - 1)}>
                <ChevronLeft className="size-4" aria-hidden />
              </PageButton>
              {pageNumbers(current, pages).map((number, index) =>
                number === null ? (
                  <span key={`gap-${index}`} aria-hidden className="min-w-6 text-center text-muted-foreground">
                    …
                  </span>
                ) : (
                  <PageButton key={number} label={`Page ${number}`} current={number === current} onClick={() => setPage(number)}>
                    {number}
                  </PageButton>
                ),
              )}
              <PageButton label="Next page" disabled={current >= pages} onClick={() => setPage(current + 1)}>
                <ChevronRight className="size-4" aria-hidden />
              </PageButton>
            </div>
          ) : null}
        </nav>
      ) : null}
    </section>
  );
}

function pageNumbers(current: number, last: number): (number | null)[] {
  const numbers: (number | null)[] = [];

  for (let page = 1; page <= last; page++) {
    if (page === 1 || page === last || Math.abs(page - current) <= 1) {
      numbers.push(page);
    } else if (numbers[numbers.length - 1] !== null) {
      numbers.push(null);
    }
  }

  return numbers;
}

function PageButton({ label, current = false, disabled = false, onClick, children }: { label: string; current?: boolean; disabled?: boolean; onClick: () => void; children: React.ReactNode }) {
  return (
    <button
      type="button"
      aria-label={label}
      aria-current={current ? "page" : undefined}
      disabled={disabled}
      onClick={onClick}
      className={cn(
        "flex h-[38px] min-w-[38px] items-center justify-center rounded-[10px] border px-2 tabular-nums",
        current ? "border-primary bg-primary font-bold text-primary-foreground" : disabled ? "cursor-not-allowed border-[#ece6f0] bg-[#faf8fc] text-[#b9aec0]" : "border-input bg-card font-medium text-[#3d3342] hover:bg-muted",
      )}
    >
      {children}
    </button>
  );
}

function Sizes({ entry, selected, onPick, small = false }: { entry: Entry; selected: number; onPick: (index: number) => void; small?: boolean }) {
  return (
    <div role="radiogroup" aria-label={`Size of ${entry.name}`} className={cn("flex flex-wrap", small ? "gap-1" : "gap-1.5")}>
      {entry.options.map((option, index) => (
        <button
          key={option.id}
          type="button"
          role="radio"
          aria-checked={option.id === selected}
          onClick={() => onPick(index)}
          className={cn("h-[30px] rounded-lg border px-2.5 text-xs", option.id === selected ? "border-primary bg-primary font-bold text-primary-foreground" : "border-input bg-card font-medium text-[#3d3342] hover:bg-muted")}
        >
          {option.label}
        </button>
      ))}
    </div>
  );
}

function Stepper({ label, value, onChange }: { label: string; value: number; onChange: (value: number) => void }) {
  return (
    <div role="group" aria-label={label} className="inline-flex h-[34px] items-center self-start overflow-hidden rounded-[10px] border border-input bg-card">
      <button type="button" aria-label="One less" disabled={value <= 1} onClick={() => onChange(value - 1)} className="h-full w-8 bg-[#faf8fc] text-base text-[#3f1c60] disabled:cursor-not-allowed disabled:text-[#c9bfd0]">
        −
      </button>
      <span aria-live="polite" className="w-8 text-center font-bold tabular-nums">
        {value}
      </span>
      <button type="button" aria-label="One more" disabled={value >= MAX_QUANTITY} onClick={() => onChange(value + 1)} className="h-full w-8 bg-[#faf8fc] text-base text-[#3f1c60] disabled:cursor-not-allowed disabled:text-[#c9bfd0]">
        +
      </button>
    </div>
  );
}

/* Step 3: the visit -------------------------------------------------------- */

function LineRow({ line, staff, canAssign, onChange, onRemove }: { line: Line; staff: StaffMember[]; canAssign: boolean; onChange: (change: Partial<Line>) => void; onRemove: () => void }) {
  const toggle = (id: number) => onChange({ employeeIds: line.employeeIds.includes(id) ? line.employeeIds.filter((other) => other !== id) : [...line.employeeIds, id] });

  return (
    <li className="flex flex-col gap-2.5 border-b border-[#f3eff6] px-5 py-3.5">
      <div className="flex items-start gap-2.5">
        <div className="min-w-0 flex-1">
          <p className="font-bold">{line.name}</p>
          <p className="text-xs text-muted-foreground">{line.sub}</p>
        </div>
        {line.option.priceKobo != null ? <span className="font-bold tabular-nums">{formatKobo(line.option.priceKobo * line.quantity)}</span> : null}
        <button type="button" aria-label={`Remove ${line.name}`} onClick={onRemove} className="flex size-[30px] shrink-0 items-center justify-center rounded-lg text-lg text-[#a1202a] hover:bg-[#fdecec]">
          ×
        </button>
      </div>
      {line.type === "service" && canAssign ? (
        <div role="group" aria-label={`Assign ${line.name}`} className="flex flex-wrap items-center gap-1.5">
          <span className="text-xs text-muted-foreground">Assign</span>
          {staff.map((person) => {
            const on = line.employeeIds.includes(person.id);

            return (
              <button key={person.id} type="button" aria-pressed={on} title={person.name} onClick={() => toggle(person.id)} className={cn("h-[30px] rounded-full border px-2.5 text-xs", on ? "border-primary bg-primary font-bold text-primary-foreground" : "border-input bg-card font-medium text-[#3d3342] hover:bg-muted")}>
                {firstName(person.name)}
                {person.is_me ? " (you)" : ""}
              </button>
            );
          })}
          <button type="button" aria-pressed={line.employeeIds.length === 0} onClick={() => onChange({ employeeIds: [] })} className={cn("h-[30px] rounded-full border px-2.5 text-xs", line.employeeIds.length === 0 ? "border-primary bg-primary font-bold text-primary-foreground" : "border-input bg-card font-medium text-[#3d3342] hover:bg-muted")}>
            Later
          </button>
        </div>
      ) : null}
      {line.quantityAllowed ? (
        <div className="flex items-center gap-2.5">
          <span className="text-xs text-muted-foreground">Quantity</span>
          <Stepper label={`Quantity of ${line.name}`} value={line.quantity} onChange={(quantity) => onChange({ quantity })} />
        </div>
      ) : null}
    </li>
  );
}
