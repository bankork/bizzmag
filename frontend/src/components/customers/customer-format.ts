import type { Customer } from "@/lib/api/types";
import { formatKobo } from "@/lib/money";

export type CustomerTag = "regular" | "new" | "owing" | "returning" | "removed";

/** Six visits or more makes a regular, as on the server. */
export const REGULAR_VISITS = 6;

export function tagOf(customer: Pick<Customer, "is_removed" | "visits" | "owes_kobo">): CustomerTag {
  if (customer.is_removed) {
    return "removed";
  }

  if ((customer.owes_kobo ?? 0) > 0) {
    return "owing";
  }

  const visits = customer.visits ?? 0;

  return visits >= REGULAR_VISITS ? "regular" : visits <= 1 ? "new" : "returning";
}

export const TAGS: Record<CustomerTag, { label: string; className: string }> = {
  regular: { label: "Regular", className: "bg-gold-soft text-[#7a5a12]" },
  new: { label: "New", className: "bg-info-soft text-info" },
  owing: { label: "Owes", className: "bg-warning-soft text-[#8f5300]" },
  returning: { label: "Returning", className: "bg-[#f3eef7] text-primary" },
  removed: { label: "Removed", className: "bg-[#f1eff2] text-[#5a4e60]" },
};

const AVATARS = ["bg-[#f3eef7] text-primary", "bg-gold-soft text-[#7a5a12]", "bg-success-soft text-success", "bg-info-soft text-info"];

export function avatarTone(id: number): string {
  return AVATARS[id % AVATARS.length];
}

/** "Today", "3 days ago", "5 weeks ago", by the salon's calendar. */
export function lastVisitLabel(iso: string | null | undefined, now: Date = new Date()): string {
  if (!iso) {
    return "No visits yet";
  }

  const day = (date: Date) => new Intl.DateTimeFormat("en-CA", { timeZone: "Africa/Lagos" }).format(date);
  const days = Math.round((Date.parse(day(now)) - Date.parse(day(new Date(iso)))) / 86_400_000);

  if (days <= 0) {
    return "Today";
  }

  if (days === 1) {
    return "Yesterday";
  }

  if (days < 14) {
    return `${days} days ago`;
  }

  if (days < 60) {
    return `${Math.round(days / 7)} weeks ago`;
  }

  const months = Math.round(days / 30);

  return months < 24 ? `${months} months ago` : `${Math.round(days / 365)} years ago`;
}

/** A CSV of customers that a spreadsheet cannot run as a formula. */
export function customersCsv(customers: Customer[]): string {
  const cell = (value: string | number) => {
    const text = String(value);
    const safe = /^[=+\-@\t\r]/.test(text) ? `'${text}` : text;

    return /[",\n]/.test(safe) ? `"${safe.replace(/"/g, '""')}"` : safe;
  };
  const rows = customers.map((customer) => [
    customer.name,
    customer.phone_display ?? "",
    customer.email ?? "",
    customer.visits ?? "",
    customer.last_visit_at ? customer.last_visit_at.slice(0, 10) : "",
    customer.spent_kobo !== undefined ? formatKobo(customer.spent_kobo) : "",
    customer.owes_kobo !== undefined ? formatKobo(customer.owes_kobo) : "",
  ]);

  return [["Name", "Phone", "Email", "Visits", "Last visit", "Spent", "Owes"], ...rows].map((row) => row.map(cell).join(",")).join("\n");
}

export function downloadText(filename: string, text: string, type = "text/csv;charset=utf-8") {
  const url = URL.createObjectURL(new Blob([text], { type }));
  const link = document.createElement("a");
  link.href = url;
  link.download = filename;
  link.click();
  URL.revokeObjectURL(url);
}
