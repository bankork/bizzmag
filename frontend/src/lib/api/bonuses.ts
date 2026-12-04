"use client";

import { useMutation, useQuery, useQueryClient, keepPreviousData } from "@tanstack/react-query";
import { apiFetch, apiFetchPage, type PageQuery } from "./client";
import { downloadFile } from "./reporting";
import type {
  BonusInput,
  BonusAdjustment,
  BonusAdjustmentState,
  BonusLine,
  BonusResult,
  BonusRule,
  BonusRuleDefinition,
  BonusRun,
  BonusRunBrief,
  MyPerformance,
  PeriodQuery,
  TeamPerformance,
  MyWork,
} from "./types";

/**
 * Phase 7: staff performance (SRS §4.17) and bonuses (§4.18). Calculating
 * and every bonus decision carry an Idempotency-Key made once per press.
 */

export const bonusKeys = {
  all: ["bonuses"] as const,
  myPerformance: (period: PeriodQuery) => ["bonuses", "performance", "mine", period] as const,
  team: (period: PeriodQuery) => ["bonuses", "performance", "team", period] as const,
  person: (id: number, period: PeriodQuery) => ["bonuses", "performance", "person", id, period] as const,
  myBonuses: ["bonuses", "mine"] as const,
  rules: ["bonuses", "rules"] as const,
  rule: (id: number) => ["bonuses", "rules", id] as const,
  runs: (ruleId?: number) => ["bonuses", "runs", ruleId ?? "all"] as const,
  run: (id: number) => ["bonuses", "run", id] as const,
  line: (id: number) => ["bonuses", "line", id] as const,
  adjustments: (state?: BonusAdjustmentState) => ["bonuses", "adjustments", state ?? "all"] as const,
};

function periodQuery(period: PeriodQuery): Record<string, string> {
  return "period" in period ? { period: period.period } : { from: period.from, to: period.to };
}

export function useMyPerformance(period: PeriodQuery) {
  return useQuery({ queryKey: bonusKeys.myPerformance(period), queryFn: async () => (await apiFetch<MyPerformance>("performance/mine", { query: periodQuery(period) })).data });
}

export function useTeamPerformance(period: PeriodQuery, enabled = true) {
  return useQuery({ queryKey: bonusKeys.team(period), queryFn: async () => (await apiFetch<TeamPerformance>("performance/team", { query: periodQuery(period) })).data, enabled, placeholderData: keepPreviousData });
}

/** One staff member's recorded work, newest first, for their profile. */
export function usePersonWork(employeeId: number, page: PageQuery = {}) {
  return useQuery({
    queryKey: ["performance", "person-work", employeeId, page] as const,
    queryFn: () => apiFetchPage<MyWork>(`performance/team/${employeeId}/work`, page),
    placeholderData: keepPreviousData,
  });
}

export function usePersonPerformance(id: number | null, period: PeriodQuery) {
  return useQuery({
    queryKey: bonusKeys.person(id ?? 0, period),
    queryFn: async () => (await apiFetch<MyPerformance>(`performance/team/${id}`, { query: periodQuery(period) })).data,
    enabled: id !== null,
  });
}

export function teamPerformanceCsv(period: PeriodQuery) {
  return downloadFile("performance/team", { ...periodQuery(period), format: "csv" }, "staff-performance.csv");
}

export function useMyBonuses(page: PageQuery = {}) {
  return useQuery({ queryKey: [...bonusKeys.myBonuses, page], queryFn: () => apiFetchPage<BonusLine>("bonuses/mine", page), placeholderData: keepPreviousData });
}

export function useBonusRules() {
  return useQuery({ queryKey: bonusKeys.rules, queryFn: async () => (await apiFetch<BonusRule[]>("bonus-rules")).data });
}

export function useBonusRule(id: number | null) {
  return useQuery({ queryKey: bonusKeys.rule(id ?? 0), queryFn: async () => (await apiFetch<BonusRule>(`bonus-rules/${id}`)).data, enabled: id !== null });
}

export function useBonusRuns(ruleId?: number, page: PageQuery = {}) {
  return useQuery({
    queryKey: [...bonusKeys.runs(ruleId), page],
    queryFn: () => apiFetchPage<BonusRunBrief>("bonus-runs", page, { query: ruleId ? { "filter[rule_id]": String(ruleId) } : {} }),
    placeholderData: keepPreviousData,
  });
}

export function useBonusRun(id: number | null) {
  return useQuery({ queryKey: bonusKeys.run(id ?? 0), queryFn: async () => (await apiFetch<BonusRun>(`bonus-runs/${id}`)).data, enabled: id !== null });
}

export function useBonusLine(id: number | null) {
  return useQuery({ queryKey: bonusKeys.line(id ?? 0), queryFn: async () => (await apiFetch<BonusLine>(`bonus-calculations/${id}`)).data, enabled: id !== null });
}

/** The bills a bonus used, one page at a time (a busy month can have thousands). */
export function useBonusInputs(id: number, page: PageQuery) {
  return useQuery({
    queryKey: [...bonusKeys.line(id), "inputs", page],
    queryFn: () => apiFetchPage<BonusInput>(`bonus-calculations/${id}/inputs`, page),
    placeholderData: keepPreviousData,
  });
}

export function useBonusAdjustments(state?: BonusAdjustmentState, page: PageQuery = {}) {
  return useQuery({
    queryKey: [...bonusKeys.adjustments(state), page],
    queryFn: () => apiFetchPage<BonusAdjustment>("bonus-adjustments", page, { query: state ? { "filter[state]": state } : {} }),
    placeholderData: keepPreviousData,
  });
}

/** Any bonus change refreshes every bonus view and the dashboard. */
export function useBonusMutation<TVariables, TResult>(request: (variables: TVariables) => Promise<TResult>) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: request,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: bonusKeys.all });
      void queryClient.invalidateQueries({ queryKey: ["reporting", "dashboard"] });
    },
  });
}

export type RuleInput = { name: string; definition: BonusRuleDefinition };

export const bonusRequests = {
  createRule: async (input: RuleInput) => (await apiFetch<BonusRule>("bonus-rules", { method: "POST", body: input })).data,
  updateRule: async ({ id, ...input }: RuleInput & { id: number }) => (await apiFetch<BonusRule>(`bonus-rules/${id}`, { method: "PATCH", body: input })).data,
  setActive: async ({ id, active }: { id: number; active: boolean }) => (await apiFetch<BonusRule>(`bonus-rules/${id}/${active ? "activate" : "deactivate"}`, { method: "POST" })).data,
  preview: async ({ definition, sample }: { definition: BonusRuleDefinition; sample: number }) =>
    (await apiFetch<BonusResult>("bonus-rules/preview", { method: "POST", body: { definition, sample } })).data,
  calculate: async ({ ruleId, periodStart, key }: { ruleId: number; periodStart: string; key: string }) =>
    (await apiFetch<BonusRun>(`bonus-rules/${ruleId}/calculate`, { method: "POST", body: { period_start: periodStart }, idempotencyKey: key })).data,
  approveRun: async ({ id, key }: { id: number; key: string }) => (await apiFetch<BonusRun>(`bonus-runs/${id}/approve`, { method: "POST", idempotencyKey: key })).data,
  approve: async ({ id, key }: { id: number; key: string }) => (await apiFetch<BonusLine>(`bonus-calculations/${id}/approve`, { method: "POST", idempotencyKey: key })).data,
  void: async ({ id, reason, key }: { id: number; reason: string; key: string }) =>
    (await apiFetch<BonusLine>(`bonus-calculations/${id}/void`, { method: "POST", body: { reason }, idempotencyKey: key })).data,
  pay: async ({ id, paidOn, method, reference, key }: { id: number; paidOn: string; method: "cash" | "transfer"; reference: string; key: string }) =>
    (await apiFetch<BonusLine>(`bonus-calculations/${id}/pay`, { method: "POST", body: { paid_on: paidOn, method, reference: reference || null }, idempotencyKey: key })).data,
};
