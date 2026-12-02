"use client";

import { useState } from "react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import type { PeriodPreset, PeriodQuery } from "@/lib/api/types";

const PRESETS: { value: PeriodPreset; label: string }[] = [
  { value: "today", label: "Today" },
  { value: "week", label: "This week" },
  { value: "month", label: "This month" },
  { value: "year", label: "This year" },
];

/** Today, this week, this month, this year, or a custom range of up to a year (FR-DASH-009). */
export function PeriodPicker({ value, onChange }: { value: PeriodQuery; onChange: (period: PeriodQuery) => void }) {
  const [custom, setCustom] = useState("from" in value);
  const [from, setFrom] = useState("from" in value ? value.from : "");
  const [to, setTo] = useState("from" in value ? value.to : "");

  return (
    <div className="space-y-2">
      <div className="flex flex-wrap gap-2" role="group" aria-label="Period">
        {PRESETS.map((preset) => {
          const active = !custom && "period" in value && value.period === preset.value;

          return (
            <Button
              key={preset.value}
              type="button"
              size="sm"
              variant={active ? "default" : "outline"}
              aria-pressed={active}
              onClick={() => {
                setCustom(false);
                onChange({ period: preset.value });
              }}
            >
              {preset.label}
            </Button>
          );
        })}
        <Button type="button" size="sm" variant={custom ? "default" : "outline"} aria-pressed={custom} onClick={() => setCustom(true)}>
          Choose dates
        </Button>
      </div>
      {custom ? (
        <form
          className="flex flex-wrap items-end gap-2"
          onSubmit={(event) => {
            event.preventDefault();

            if (from && to) {
              onChange({ from, to });
            }
          }}
        >
          <label className="space-y-1 text-sm">
            <span className="block">From</span>
            <Input type="date" value={from} onChange={(event) => setFrom(event.target.value)} className="w-44" aria-label="From" />
          </label>
          <label className="space-y-1 text-sm">
            <span className="block">To</span>
            <Input type="date" value={to} onChange={(event) => setTo(event.target.value)} className="w-44" aria-label="To" />
          </label>
          <Button type="submit" size="sm" disabled={!from || !to}>
            Show
          </Button>
        </form>
      ) : null}
    </div>
  );
}
