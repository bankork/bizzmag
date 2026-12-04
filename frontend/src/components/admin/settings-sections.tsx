"use client";

import Link from "next/link";
import { useRef, useState, type FormEvent, type ReactNode } from "react";
import { ChevronRight, Clock, Hash, Minus, Percent, Plus, Store, type LucideIcon } from "lucide-react";
import { cn } from "cn";
import { TaxForm, TaxHistory } from "@/components/admin/tax-settings";
import { describedBy, FormField } from "@/components/shared/form-field";
import { useToast } from "@/components/shared/toast";
import { Alert } from "@/components/ui/alert";
import { Input } from "@/components/ui/input";
import { Skeleton } from "@/components/ui/skeleton";
import { Textarea } from "@/components/ui/textarea";
import { useSettings, useSettingsMutation, useTax } from "@/lib/api/admin";
import { apiFetch } from "@/lib/api/client";
import { ApiError } from "@/lib/api/errors";
import type { BusinessSettings, RangedSetting } from "@/lib/api/types";
import { formatPhone } from "@/lib/format";
import { numberFormatProblems, previewNumber } from "@/lib/number-format";

type SectionKey = "details" | "numbering" | "limits" | "tax";

const SECTIONS: { key: SectionKey; label: string; note: string; icon: LucideIcon }[] = [
  { key: "details", label: "Salon details", note: "Name, contact, logo", icon: Store },
  { key: "numbering", label: "Numbering", note: "Visits, invoices, receipts", icon: Hash },
  { key: "limits", label: "Time limits", note: "Sign-out and late work", icon: Clock },
  { key: "tax", label: "Tax", note: "VAT on bills", icon: Percent },
];

/**
 * Admin › Settings (the bizzmag design): how the salon appears on bills,
 * how things are numbered, and the rules everyone works by, one section at
 * a time. Changes wait in a bar at the bottom until saved or discarded;
 * every change is kept in the audit log.
 */
export function SettingsSections() {
  const settings = useSettings();
  const [section, setSection] = useState<SectionKey>("details");

  return (
    <div className="grid items-start gap-6 lg:grid-cols-[280px_minmax(0,1fr)]">
      <nav aria-label="Settings sections" className="flex flex-col gap-1 rounded-[18px] border bg-card p-2 lg:sticky lg:top-24">
        {SECTIONS.map((item) => (
          <button
            key={item.key}
            type="button"
            aria-current={section === item.key ? "page" : undefined}
            onClick={() => setSection(item.key)}
            className={cn("flex items-center gap-3 rounded-xl p-3 text-left", section === item.key ? "bg-[#f3eef7]" : "hover:bg-[#fbf8fd]")}
          >
            <span className={cn("flex size-9 shrink-0 items-center justify-center rounded-[10px]", section === item.key ? "bg-primary text-primary-foreground" : "bg-[#f3eef7] text-primary")}>
              <item.icon className="size-[17px]" aria-hidden />
            </span>
            <span className="min-w-0">
              <span className={cn("block font-semibold", section === item.key && "text-[#3f1c60]")}>{item.label}</span>
              <span className="block text-xs text-muted-foreground">{item.note}</span>
            </span>
          </button>
        ))}
        <div className="mx-2 my-1 h-px bg-[#f0ebf3]" />
        <Link href="/admin/roles/" className="flex items-center justify-between rounded-xl px-3 py-2.5 font-medium text-[#3d3342] hover:bg-[#fbf8fd]">
          Roles and limits <ChevronRight className="size-4 text-muted-foreground" aria-hidden />
        </Link>
        <Link href="/admin/users/" className="flex items-center justify-between rounded-xl px-3 py-2.5 font-medium text-[#3d3342] hover:bg-[#fbf8fd]">
          Staff accounts <ChevronRight className="size-4 text-muted-foreground" aria-hidden />
        </Link>
      </nav>

      <div className="flex min-w-0 flex-col gap-4 pb-24">
        {section === "tax" ? (
          <TaxSection />
        ) : settings.isPending ? (
          <Skeleton className="h-96 w-full rounded-[20px]" />
        ) : settings.isError ? (
          <Alert variant="destructive">{settings.error.message}</Alert>
        ) : section === "details" ? (
          <ProfileSection key={`details-${settings.data.version}`} settings={settings.data} />
        ) : section === "numbering" ? (
          <NumberingSection key={`numbering-${settings.data.version}`} settings={settings.data} />
        ) : (
          <TimeLimitsSection key={`limits-${settings.data.version}`} settings={settings.data} />
        )}
      </div>
    </div>
  );
}

function TaxSection() {
  const tax = useTax();

  return (
    <>
      {tax.isPending ? <Skeleton className="h-64 w-full rounded-[20px]" /> : null}
      {tax.isError ? <Alert variant="destructive">{tax.error.message}</Alert> : null}
      {tax.data ? <TaxForm key={tax.data.version} tax={tax.data} /> : null}
      <TaxHistory />
    </>
  );
}

type Status = { failure: string | null; fieldErrors: Record<string, string> };

/** Saves one section, sending the version the screen was loaded with. */
function useSectionSave() {
  const toast = useToast();
  const [status, setStatus] = useState<Status>({ failure: null, fieldErrors: {} });
  const mutation = useSettingsMutation(async (body: Record<string, unknown>) => (await apiFetch<BusinessSettings>("settings", { method: "PATCH", body })).data);

  async function save(body: Record<string, unknown>) {
    setStatus({ failure: null, fieldErrors: {} });

    try {
      await mutation.mutateAsync(body);
      toast("Settings saved");
    } catch (error) {
      if (error instanceof ApiError && error.code === "STALE") {
        setStatus({ failure: "Someone else saved settings while you were editing. Reload the page to see their changes, then try again.", fieldErrors: {} });
      } else if (error instanceof ApiError && Object.keys(error.fields).length > 0) {
        setStatus({ failure: null, fieldErrors: Object.fromEntries(Object.entries(error.fields).map(([field, messages]) => [field, messages[0]])) });
      } else {
        setStatus({ failure: error instanceof ApiError ? error.message : "Something went wrong. Please try again.", fieldErrors: {} });
      }
    }
  }

  return { status, save, saving: mutation.isPending };
}

function Section({
  id,
  title,
  description,
  status,
  saving,
  dirty,
  onDiscard,
  onSubmit,
  children,
}: {
  id: string;
  title: string;
  description?: string;
  status: Status;
  saving: boolean;
  dirty: boolean;
  onDiscard: () => void;
  onSubmit: (event: FormEvent) => void;
  children: ReactNode;
}) {
  return (
    <form noValidate onSubmit={onSubmit}>
      <section aria-labelledby={`${id}-title`} className="rounded-[20px] border bg-card">
        <div className="border-b border-[#f0ebf3] px-6 py-[22px]">
          <h2 id={`${id}-title`} className="font-heading text-xl font-extrabold">
            {title}
          </h2>
          {description ? <p className="text-[13px] text-muted-foreground">{description}</p> : null}
        </div>
        <div className="flex flex-col gap-[18px] px-6 py-[22px]">
          {status.failure ? <Alert variant="destructive">{status.failure}</Alert> : null}
          {children}
        </div>
      </section>
      {dirty ? (
        <div role="region" aria-label="Unsaved changes" className="fixed inset-x-4 bottom-5 z-40 mx-auto flex max-w-2xl flex-wrap items-center gap-3 rounded-2xl bg-sidebar py-3 pr-3 pl-[18px] text-white shadow-[0_20px_40px_-16px_rgba(30,14,38,0.6)] md:left-[calc(15rem+1rem)] xl:left-[calc(16rem+1rem)]">
          <span aria-hidden className="size-2 rounded-full bg-gold" />
          <span className="flex-1 font-medium">You have unsaved changes</span>
          <button type="button" onClick={onDiscard} className="h-10 rounded-[10px] bg-white/10 px-3.5 font-semibold">
            Discard
          </button>
          <button type="submit" disabled={saving} className="h-10 rounded-[10px] bg-gold px-4 font-bold text-[#1e0e26] disabled:opacity-70">
            {saving ? "Saving..." : "Save changes"}
          </button>
        </div>
      ) : null}
    </form>
  );
}

function ProfileSection({ settings }: { settings: BusinessSettings }) {
  const { status, save, saving } = useSectionSave();
  const initial = {
    name: settings.profile.name,
    phone: formatPhone(settings.profile.phone),
    email: settings.profile.email ?? "",
    address: settings.profile.address ?? "",
    receipt_footer: settings.profile.receipt_footer ?? "",
    invoice_footer: settings.profile.invoice_footer ?? "",
  };
  const [values, setValues] = useState(initial);
  const set = (key: keyof typeof values) => (value: string) => setValues((current) => ({ ...current, [key]: value }));
  const error = (key: string) => status.fieldErrors[`profile.${key}`];
  const dirty = (Object.keys(initial) as (keyof typeof initial)[]).some((key) => values[key] !== initial[key]);
  const field = (key: "name" | "phone" | "email", label: string, hint?: string) => (
    <FormField id={`profile-${key}`} label={label} hint={hint} error={error(key)}>
      <Input
        id={`profile-${key}`}
        type={key === "email" ? "email" : "text"}
        inputMode={key === "phone" ? "tel" : undefined}
        value={values[key]}
        onChange={(event) => set(key)(event.target.value)}
        aria-invalid={error(key) ? true : undefined}
        aria-describedby={describedBy(`profile-${key}`, hint, error(key))}
      />
    </FormField>
  );

  return (
    <Section
      id="details"
      title="Salon details"
      description="Shown on receipts and invoices."
      status={status}
      saving={saving}
      dirty={dirty}
      onDiscard={() => setValues(initial)}
      onSubmit={(event) => {
        event.preventDefault();
        void save({
          version: settings.version,
          profile: Object.fromEntries(Object.entries(values).map(([key, value]) => [key, key === "name" ? value.trim() : value.trim() || null])),
        });
      }}
    >
      <LogoField logoUrl={settings.profile.logo_url} name={settings.profile.name} />
      <div className="grid gap-4 sm:grid-cols-2">
        {field("name", "Salon name", "On bills, the side menu and staff phones.")}
        {field("phone", "Phone number")}
        {field("email", "Email (optional)")}
      </div>
      <FormField id="profile-address" label="Address" error={error("address")}>
        <Textarea id="profile-address" value={values.address} onChange={(event) => set("address")(event.target.value)} rows={2} />
      </FormField>
      <div className="grid gap-4 sm:grid-cols-2">
        <FormField id="profile-receipt" label="Receipt footer" error={error("receipt_footer")}>
          <Textarea id="profile-receipt" value={values.receipt_footer} onChange={(event) => set("receipt_footer")(event.target.value)} rows={2} />
        </FormField>
        <FormField id="profile-invoice" label="Invoice footer" error={error("invoice_footer")}>
          <Textarea id="profile-invoice" value={values.invoice_footer} onChange={(event) => set("invoice_footer")(event.target.value)} rows={2} />
        </FormField>
      </div>
      <p className="text-xs text-muted-foreground">
        Currency: {settings.profile.currency}. Time zone: {settings.profile.timezone}.
      </p>
    </Section>
  );
}

function LogoField({ logoUrl, name }: { logoUrl: string | null; name: string }) {
  const input = useRef<HTMLInputElement>(null);
  const toast = useToast();
  const [failure, setFailure] = useState<string | null>(null);
  const upload = useSettingsMutation(async (file: File) => {
    const formData = new FormData();
    formData.append("logo", file);

    return (await apiFetch<BusinessSettings>("settings/logo", { method: "POST", formData })).data;
  });

  return (
    <div className="flex flex-wrap items-center gap-4">
      <span className="flex size-[72px] shrink-0 items-center justify-center overflow-hidden rounded-[20px] bg-plum font-heading text-[30px] font-extrabold text-gold">
        {/* eslint-disable-next-line @next/next/no-img-element -- static export serves the logo from the API */}
        {logoUrl ? <img src={logoUrl} alt="Salon logo" className="size-full bg-white object-contain" /> : name.slice(0, 1).toUpperCase()}
      </span>
      <div className="min-w-0 flex-1">
        <p className="font-semibold">Logo on bills</p>
        <p className="text-xs text-muted-foreground">Square PNG or JPEG, up to 1 MB. A letter is used until you add one.</p>
        {failure ? <p className="text-sm text-destructive">{failure}</p> : null}
      </div>
      <input
        ref={input}
        type="file"
        accept="image/png,image/jpeg"
        className="sr-only"
        id="logo-upload"
        onChange={async (event) => {
          const file = event.target.files?.[0];
          event.target.value = "";
          setFailure(null);

          if (file) {
            try {
              await upload.mutateAsync(file);
              toast("Logo updated");
            } catch (error) {
              setFailure(error instanceof ApiError ? (error.fieldMessage("logo") ?? error.message) : "The logo could not be uploaded.");
            }
          }
        }}
      />
      <label htmlFor="logo-upload" className="inline-flex h-10 cursor-pointer items-center rounded-xl border border-input bg-card px-3.5 text-sm font-semibold text-[#3f1c60] hover:bg-muted">
        {upload.isPending ? "Uploading..." : logoUrl ? "Change logo" : "Upload logo"}
      </label>
    </div>
  );
}

const DOCUMENTS = [
  { key: "order", label: "Visit reference", next: "Next visit" },
  { key: "invoice", label: "Invoice number", next: "Next invoice" },
  { key: "receipt", label: "Receipt number", next: "Next receipt" },
] as const;

function NumberingSection({ settings }: { settings: BusinessSettings }) {
  const { status, save, saving } = useSectionSave();
  const initial = { order: settings.numbering.order.format, invoice: settings.numbering.invoice.format, receipt: settings.numbering.receipt.format };
  const [formats, setFormats] = useState(initial);
  const today = new Date();
  const dirty = DOCUMENTS.some(({ key }) => formats[key] !== initial[key]);

  return (
    <Section
      id="numbering"
      title="Numbering"
      description="Numbers never repeat and never go back, so gaps show if something was removed."
      status={status}
      saving={saving}
      dirty={dirty}
      onDiscard={() => setFormats(initial)}
      onSubmit={(event) => {
        event.preventDefault();

        if (DOCUMENTS.some(({ key }) => numberFormatProblems(formats[key]).length > 0)) {
          return;
        }

        void save({ version: settings.version, numbering: formats });
      }}
    >
      <div className="grid gap-4 sm:grid-cols-3">
        {DOCUMENTS.map(({ key, label }) => {
          const problems = numberFormatProblems(formats[key]);
          const error = status.fieldErrors[`numbering.${key}`] ?? problems[0];
          const hint = problems.length === 0 ? `Next one looks like ${previewNumber(formats[key], today)}` : undefined;

          return (
            <FormField key={key} id={`numbering-${key}`} label={label} hint={hint} error={error}>
              <Input
                id={`numbering-${key}`}
                value={formats[key]}
                spellCheck={false}
                className="font-mono"
                onChange={(event) => setFormats((current) => ({ ...current, [key]: event.target.value }))}
                aria-invalid={error ? true : undefined}
                aria-describedby={describedBy(`numbering-${key}`, hint, error)}
              />
            </FormField>
          );
        })}
      </div>
      <div className="grid gap-3 sm:grid-cols-3">
        {DOCUMENTS.map(({ key, next }) => (
          <div key={key} className="rounded-[14px] border border-dashed border-[#d9cde2] bg-[#faf8fc] p-4">
            <p className="text-xs text-muted-foreground">{next}</p>
            <p className="truncate font-heading text-xl font-extrabold text-[#3f1c60] tabular-nums">{numberFormatProblems(formats[key]).length === 0 ? previewNumber(formats[key], today) : "Check the format"}</p>
          </div>
        ))}
      </div>
      <p className="text-xs text-muted-foreground">
        Codes: {"{YYYY}"} year, {"{YY}"} short year, {"{MM}"} month, {"{DD}"} day, {"{YYMMDD}"} date, {"{SEQ:5}"} running number with 5 digits. The running number starts again each day, month or year, depending on the smallest date code used.
      </p>
      <Alert variant="info">Changing a format does not renumber existing documents. Numbers already issued keep their old format.</Alert>
    </Section>
  );
}

const LIMITS = [
  { group: "sessions", key: "idle_minutes_privileged", label: "Sign out cashiers and managers after", unit: "min idle", hint: "Anyone who can handle money, bills or settings." },
  { group: "sessions", key: "idle_days_low_risk", label: "Sign out staff on their own phones after", unit: "days idle", hint: "People who only record their own work." },
  { group: "windows", key: "late_submission_hours", label: "Late work window", unit: "hours", hint: "How long after a bill is final staff can still record work on it." },
  { group: "windows", key: "transfer_alert_days", label: "Unconfirmed transfer alert", unit: "days", hint: "Warn when a bank transfer is still not confirmed after this long." },
  { group: "windows", key: "share_link_days", label: "Shared receipt links expire after", unit: "days", hint: "Links sent to customers stop working after this." },
] as const;

function TimeLimitsSection({ settings }: { settings: BusinessSettings }) {
  const { status, save, saving } = useSectionSave();
  const current = (group: "windows" | "sessions", key: string): RangedSetting => (settings[group] as Record<string, RangedSetting>)[key];
  const initial: Record<string, string> = Object.fromEntries(LIMITS.map(({ group, key }) => [key, String(current(group, key).value)]));
  const [values, setValues] = useState<Record<string, string>>(initial);
  const dirty = LIMITS.some(({ key }) => values[key] !== initial[key]);

  return (
    <Section
      id="limits"
      title="Time limits"
      description="Keep money screens safe on shared devices, and give staff fair time to record work."
      status={status}
      saving={saving}
      dirty={dirty}
      onDiscard={() => setValues(initial)}
      onSubmit={(event) => {
        event.preventDefault();
        const body: Record<string, unknown> = { version: settings.version, windows: {}, sessions: {} };

        for (const { group, key } of LIMITS) {
          (body[group] as Record<string, number>)[key] = Number(values[key]);
        }

        void save(body);
      }}
    >
      <div className="-my-2 divide-y divide-[#f3eff6]">
        {LIMITS.map(({ group, key, label, unit, hint }) => {
          const setting = current(group, key);
          const min = setting.range?.min ?? 0;
          const max = setting.range?.max ?? Number.MAX_SAFE_INTEGER;
          const value = Number(values[key]);
          const error = status.fieldErrors[`${group}.${key}`];
          const step = (by: number) => setValues((all) => ({ ...all, [key]: String(Math.min(max, Math.max(min, (Number.isFinite(value) ? value : min) + by))) }));

          return (
            <div key={key} className="flex flex-wrap items-center gap-4 py-4">
              <div className="min-w-[220px] flex-1">
                <label htmlFor={`limit-${key}`} className="font-semibold">
                  {label}
                </label>
                <p id={`limit-${key}-hint`} className="text-xs text-muted-foreground">
                  {hint} Allowed {setting.range?.min} to {setting.range?.max}, default {setting.default}.
                </p>
                {error ? <p className="text-xs text-destructive">{error}</p> : null}
              </div>
              <div className="flex h-11 items-center overflow-hidden rounded-xl border border-input">
                <button type="button" aria-label={`Less: ${label}`} disabled={value <= min} onClick={() => step(-1)} className="flex h-full w-10 items-center justify-center bg-[#faf8fc] text-[#3f1c60] disabled:opacity-40">
                  <Minus className="size-4" aria-hidden />
                </button>
                <input
                  id={`limit-${key}`}
                  inputMode="numeric"
                  value={values[key]}
                  onChange={(event) => setValues((all) => ({ ...all, [key]: event.target.value.replace(/\D/g, "") }))}
                  aria-describedby={`limit-${key}-hint`}
                  aria-invalid={error ? true : undefined}
                  className="h-full w-14 border-0 text-center font-bold tabular-nums outline-none"
                />
                <span className="px-2.5 text-[13px] whitespace-nowrap text-muted-foreground">{unit}</span>
                <button type="button" aria-label={`More: ${label}`} disabled={value >= max} onClick={() => step(1)} className="flex h-full w-10 items-center justify-center bg-[#faf8fc] text-[#3f1c60] disabled:opacity-40">
                  <Plus className="size-4" aria-hidden />
                </button>
              </div>
            </div>
          );
        })}
      </div>
    </Section>
  );
}
