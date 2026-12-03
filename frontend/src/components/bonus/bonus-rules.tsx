"use client";

import { useState } from "react";
import { BonusTabs } from "@/components/bonus/bonus-tabs";
import { RuleEditor } from "@/components/bonus/rule-editor";
import { ConfirmDialog } from "@/components/admin/confirm-dialog";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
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

  return (
    <div>
      <BonusTabs />
      <div className="space-y-4">
        {canEdit && editing === null ? (
          <Button type="button" onClick={() => setEditing("new")}>
            New rule
          </Button>
        ) : null}
        {editing === "new" ? <RuleEditor onDone={() => setEditing(null)} /> : null}
        {rules.isPending ? <Skeleton className="h-40 w-full" /> : null}
        {rules.isError ? <Alert variant="destructive">{rules.error.message}</Alert> : null}
        {rules.data?.length === 0 ? <p className="rounded-xl border bg-card p-6 text-center text-sm text-muted-foreground">No bonus rules yet.</p> : null}
        <ul className="space-y-3" aria-label="Bonus rules">
          {rules.data?.map((rule) => (
            <li key={rule.id}>
              {editing === rule.id ? <EditRule id={rule.id} onDone={() => setEditing(null)} /> : <RuleCard rule={rule} canEdit={canEdit} onEdit={() => setEditing(rule.id)} />}
            </li>
          ))}
        </ul>
      </div>
    </div>
  );
}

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
    ? [filters.category_ids.length ? `${filters.category_ids.length} service categories` : null, filters.role_ids.length ? `${filters.role_ids.length} roles` : null, filters.employee_ids.length ? `${filters.employee_ids.length} people` : null].filter(Boolean)
    : [];

  return (
    <div className="space-y-2 rounded-xl border bg-card p-4" data-testid="bonus-rule">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <p className="flex flex-wrap items-center gap-2">
          <span className="font-semibold">{rule.name}</span>
          <Badge variant={rule.is_active ? "success" : "muted"}>{rule.is_active ? "On" : "Off"}</Badge>
          <span className="text-xs text-muted-foreground">Version {rule.version_no}</span>
        </p>
        <div className="flex flex-wrap gap-2">
          {canEdit ? (
            <Button type="button" size="sm" variant="outline" onClick={onEdit}>
              Edit
            </Button>
          ) : null}
          {canEdit ? (
            <ConfirmDialog
              trigger={rule.is_active ? "Switch off" : "Switch on"}
              title={`${rule.is_active ? "Switch off" : "Switch on"} ${rule.name}`}
              description={rule.is_active ? "It can no longer be calculated. Bonuses already calculated and adjustments waiting for it stay as they are." : "It can be calculated again."}
              confirmLabel={rule.is_active ? "Switch off" : "Switch on"}
              onConfirm={async () => {
                await setActive.mutateAsync({ id: rule.id, active: !rule.is_active });
              }}
            />
          ) : null}
        </div>
      </div>
      {definition ? <p className="text-sm">{describeFormula(definition)}.</p> : null}
      {definition && describeMinimums(definition) ? <p className="text-sm text-muted-foreground">{describeMinimums(definition)}</p> : null}
      <p className="text-sm text-muted-foreground">{counted.length > 0 ? `Counts only: ${counted.join(", ")}.` : "Counts everyone and every service."}</p>
      <details onToggle={(event) => setHistory((event.target as HTMLDetailsElement).open)} className="text-sm">
        <summary className="cursor-pointer text-muted-foreground">Versions</summary>
        <ul className="mt-2 space-y-1">
          {detail.data?.versions?.map((version) => (
            <li key={version.version_no}>
              Version {version.version_no}: {describeFormula(version.definition)}. By {version.created_by}, {formatDateTime(version.created_at)}.
            </li>
          ))}
        </ul>
      </details>
    </div>
  );
}
