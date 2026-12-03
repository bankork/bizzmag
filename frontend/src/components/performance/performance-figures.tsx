import type { ReactNode } from "react";
import type { PerformanceBreakdown, PerformanceSummary } from "@/lib/api/types";
import { formatKobo } from "@/lib/money";

/** The definitions shown next to each figure (FR-PERF-003: each is labelled with its definition). */
export const DEFINITIONS = {
  allocated: "Your share of what the salon billed for the services you did, after discounts and before tax.",
  collected: "The part of that share the salon has been paid for so far.",
  participated: "The full value of every service you took part in. Not revenue, for information only.",
  customers: "Visits you worked on.",
};

function Figure({ label, value, help, emphasis = false }: { label: string; value: ReactNode; help?: string; emphasis?: boolean }) {
  return (
    <div className="rounded-lg border bg-card p-3">
      <p className="text-xs font-medium text-muted-foreground">{label}</p>
      <p className={emphasis ? "text-2xl font-semibold tabular-nums" : "text-lg font-semibold tabular-nums"}>{value}</p>
      {help ? <p className="mt-1 text-xs text-muted-foreground">{help}</p> : null}
    </div>
  );
}

/** One person's figures for a period, each with its one-line definition. */
export function PerformanceFigures({ person, own = false }: { person: PerformanceSummary; own?: boolean }) {
  const your = (text: string) => (own ? text : text.replace(/^Your /, "Their ").replace(/ you /g, " they ").replace(/^Visits you/, "Visits they"));

  return (
    <div className="space-y-3">
      <div className="grid gap-3 sm:grid-cols-2">
        <Figure label="Allocated contribution" value={formatKobo(person.allocated_kobo)} help={your(DEFINITIONS.allocated)} emphasis />
        <Figure label="Collected contribution" value={formatKobo(person.collected_kobo)} help={DEFINITIONS.collected} />
      </div>
      <div className="grid grid-cols-3 gap-3">
        <Figure label="Services" value={person.services} />
        <Figure label="Solo" value={person.solo} />
        <Figure label="With colleagues" value={person.collaborative} />
      </div>
      <div className="grid gap-3 sm:grid-cols-2">
        <Figure label="Customers served" value={person.customers} help={your(DEFINITIONS.customers)} />
        <Figure label="Participated value" value={formatKobo(person.participated_kobo)} help={your(DEFINITIONS.participated)} />
      </div>
      {person.provisional.services > 0 ? (
        <div className="rounded-lg border border-dashed p-3 text-sm" data-testid="provisional">
          <p className="font-medium">Provisional</p>
          <p className="text-muted-foreground">
            {person.provisional.services} {person.provisional.services === 1 ? "service" : "services"} on visits not billed yet, about {formatKobo(person.provisional.estimated_share_kobo)} as{" "}
            {own ? "your" : "their"} share before any discount. {own ? "It" : "This"} counts once the bill is finalised.
          </p>
        </div>
      ) : null}
    </div>
  );
}

/** Services or categories with their count and allocated contribution. */
export function BreakdownTable({ caption, rows }: { caption: string; rows: PerformanceBreakdown[] }) {
  if (rows.length === 0) {
    return null;
  }

  return (
    <table className="w-full text-sm">
      <caption className="pb-2 text-left font-medium">{caption}</caption>
      <thead>
        <tr className="border-b text-left text-xs text-muted-foreground">
          <th scope="col" className="py-1.5 font-medium">
            Name
          </th>
          <th scope="col" className="py-1.5 text-right font-medium">
            Services
          </th>
          <th scope="col" className="py-1.5 text-right font-medium">
            Allocated
          </th>
        </tr>
      </thead>
      <tbody>
        {rows.map((row) => (
          <tr key={row.id} className="border-b last:border-0">
            <td className="py-1.5">{row.name}</td>
            <td className="py-1.5 text-right tabular-nums">{row.services}</td>
            <td className="py-1.5 text-right tabular-nums">{formatKobo(row.allocated_kobo)}</td>
          </tr>
        ))}
      </tbody>
    </table>
  );
}
