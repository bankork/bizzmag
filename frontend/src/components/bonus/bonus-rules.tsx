"use client";

import { useState } from "react";
import { Gift, Pencil, Plus } from "lucide-react";
import { cn } from "cn";
import { BonusTabs } from "@/components/bonus/bonus-tabs";
import { RuleEditor } from "@/components/bonus/rule-editor";
import { ConfirmDialog } from "@/components/admin/confirm-dialog";
import { EmptyState } from "@/components/shared/kit";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import { bonusRequests, useBonusMutation, useBonusRule, useBonusRules } from "@/lib/api/bonuses";
import type { BonusRule } from "@/lib/api/types";
import { useAuth } from "@/lib/auth/auth-provider";
import { describeFormula, describeMinimums } from "@/lib/bonus-rules";
import { formatDateTime } from "@/lib/format";

/**
 * Admin › Bonuses › Rules (FR-BON-001 to 007, 015): each rule in plain
 * words with its filters and minimums; the owner creates, edits (a new
 * version) and switches rules off or on.
 */
export function BonusRules() {
  const auth = useAuth();
  const rules = useBonusRules();
  const [editing, setEditing] = useState<number | "new" | null>(null);
  const canEdit = auth.can("bonus.configure");
  const list = rules.data ?? [];
  const inUse = list.filter((rule) => rule.is_active).length;

  return (
    <div>
      <BonusTabs />
      <div className="flex flex-col gap-5">
        <div className="flex flex-wrap items-center justify-between gap-3 rounded-[18px] border bg-card px-5 py-4">
          <div className="flex items-center gap-3.5">
            <span className="flex size-11 items-center justify-center rounded-xl bg-gold-soft text-gold-text">
              <Gift className="size-5" aria-hidden />
            </span>
            <div>
              <p className="font-heading text-[17px] font-bold">{rules.data ? `${list.length} ${list.length === 1 ? "rule" : "rules"}, ${inUse} in use` : "Bonus rules"}</p>
              <p className="text-[13px] text-muted-foreground">A rule turns credited work into a bonus. Changing a rule keeps the old version for bonuses already worked out.</p>
            </div>
          </div>
          {canEdit && editing === null ? (
            <Button type="button" onClick={() => setEditing("new")}>
              <Plus aria-hidden />
              New rule
            </Button>
          ) : null}
        </div>

        {editing === "new" ? <RuleEditor onDone={() => setEditing(null)} /> : null}
        {rules.isPending ? <Skeleton className="h-48 w-full rounded-[18px]" /> : null}
        {rules.isError ? <Alert variant="destructive">{rules.error.message}</Alert> : null}

        {rules.data && list.length === 0 && editing !== "new" ? (
          <EmptyState icon={Gift} title="No bonus rules yet">
            <p>Set how staff earn on top of their pay, for example:</p>
            <ul className="mt-3 grid gap-2 text-left sm:grid-cols-3">
              {EXAMPLES.map((example) => (
                <li key={example.title} className="rounded-xl border bg-[#faf8fc] p-3">
                  <p className="font-semibold text-foreground">{example.title}</p>
                  <p className="text-xs">{example.body}</p>
                </li>
              ))}
            </ul>
            {canEdit ? (
              <Button type="button" className="mt-4" onClick={() => setEditing("new")}>
                <Plus aria-hidden />
                Create the first rule
              </Button>
            ) : null}
          </EmptyState>
        ) : null}

        {list.length > 0 ? (
          <ul className="grid grid-cols-[repeat(auto-fill,minmax(340px,1fr))] gap-4" aria-label="Bonus rules">
            {list.map((rule) => (
              <li key={rule.id} className={editing === rule.id ? "col-span-full" : undefined}>
                {editing === rule.id ? <EditRule id={rule.id} onDone={() => setEditing(null)} /> : <RuleCard rule={rule} canEdit={canEdit} onEdit={() => setEditing(rule.id)} />}
              </li>
            ))}
          </ul>
        ) : null}
      </div>
    </div>
  );
}

const EXAMPLES = [
  { title: "A share above a target", body: "10% of what each person is credited above ₦250,000 in the month." },
  { title: "A minimum to qualify", body: "Nothing until at least 15 services are credited in the month." },
  { title: "Rising rates", body: "2% up to ₦200,000, then 4% on everything above it." },
];

const PERIODS: Record<string, string> = { weekly: "Weekly", monthly: "Monthly" };

function EditRule({ id, onDone }: { id: number; onDone: () => void }) {
  const rule = useBonusRule(id);

  return rule.data ? <RuleEditor rule={rule.data} onDone={onDone} /> : <Skeleton className="h-64 w-full" />;
}

function RuleCard({ rule, canEdit, onEdit }: { rule: BonusRule; canEdit: boolean; onEdit: () => void }) {
  const setActive = useBonusMutation(bonusRequests.setActive);
  const [history, setHistory] = useState(false);
  const detail = useBonusRule(history ? rule.id : null);
  const definition = rule.definition;
  const filters = definition?.filters;
  const counted = filters
    ? [filters.category_ids.length ? `${filters.category_ids.length} service ${filters.category_ids.length === 1 ? "category" : "categories"}` : null, filters.role_ids.length ? `${filters.role_ids.length} ${filters.role_ids.length === 1 ? "role" : "roles"}` : null, filters.employee_ids.length ? `${filters.employee_ids.length} ${filters.employee_ids.length === 1 ? "person" : "people"}` : null].filter(Boolean)
    : [];
  const minimums = definition ? describeMinimums(definition) : null;

  return (
    <article className={cn("flex h-full flex-col gap-3 rounded-[18px] border bg-card p-5", !rule.is_active && "bg-[#fcfbfd]")} data-testid="bonus-rule">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <span className="flex flex-wrap items-center gap-2">
          <span className={cn("rounded-full px-2.5 py-0.5 text-xs font-bold", rule.is_active ? "bg-success-soft text-success" : "bg-[#f1eff2] text-[#5a4e60]")}>{rule.is_active ? "In use" : "Paused"}</span>
          {definition ? <span className="rounded-full bg-[#f3eef7] px-2.5 py-0.5 text-xs font-semibold text-primary">{PERIODS[definition.period] ?? definition.period}</span> : null}
        </span>
        <span className="text-xs text-muted-foreground">Version {rule.version_no}</span>
      </div>
      <h2 className="font-heading text-[17px] font-bold">{rule.name}</h2>
      {definition ? <p className="text-[#3d3342]">{describeFormula(definition)}.</p> : null}
      <p className="rounded-[10px] bg-[#faf6ec] px-3 py-2.5 text-[13px] text-[#6e5214]">
        {minimums ? `${minimums} ` : ""}
        {counted.length > 0 ? `Counts only: ${counted.join(", ")}.` : "Counts everyone and every service."}
      </p>
      <div className="mt-auto flex flex-wrap items-center justify-between gap-2 border-t border-[#f3eff6] pt-3">
        <span className="text-xs text-muted-foreground">Changed {formatDateTime(rule.updated_at)}</span>
        {canEdit ? (
          <div className="flex flex-wrap gap-1.5">
            <Button type="button" size="sm" variant="outline" onClick={onEdit}>
              <Pencil aria-hidden />
              Edit
            </Button>
            <ConfirmDialog
              trigger={rule.is_active ? "Pause" : "Use again"}
              triggerSize="sm"
              title={`${rule.is_active ? "Pause" : "Use again:"} ${rule.name}`}
              description={rule.is_active ? "It can no longer be calculated. Bonuses already calculated and adjustments waiting for it stay as they are." : "It can be calculated again."}
              confirmLabel={rule.is_active ? "Pause rule" : "Use again"}
              onConfirm={async () => {
                await setActive.mutateAsync({ id: rule.id, active: !rule.is_active });
              }}
            />
          </div>
        ) : null}
      </div>
      <details onToggle={(event) => setHistory((event.target as HTMLDetailsElement).open)} className="text-sm">
        <summary className="cursor-pointer text-[13px] font-semibold text-primary">Earlier versions</summary>
        <ol className="mt-2 flex flex-col gap-2 border-l-2 border-[#efe8f4] pl-3.5">
          {detail.isPending && history ? <Skeleton className="h-10" /> : null}
          {detail.data?.versions?.map((version) => (
            <li key={version.version_no} className="text-[13px]">
              <span className="font-semibold">Version {version.version_no}:</span> {describeFormula(version.definition)}.
              <span className="block text-xs text-muted-foreground">
                {version.created_by} · {formatDateTime(version.created_at)}
              </span>
            </li>
          ))}
        </ol>
      </details>
    </article>
  );
}
