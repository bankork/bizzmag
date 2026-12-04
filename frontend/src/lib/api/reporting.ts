"use client";

import { useMutation, useQuery, useQueryClient, keepPreviousData } from "@tanstack/react-query";
import { config } from "@/lib/config";
import { apiFetch, apiFetchPage, type PageQuery } from "./client";
import { ApiError } from "./errors";
import { paymentKeys } from "./payments";
import type {
  AuditFilters,
  AuditPage,
  Closing,
  ClosingBrief,
  ClosingStatus,
  Dashboard,
  Declaration,
  ImportBatch,
  ImportRow,
  ImportType,
  MyClosing,
  PeriodQuery,
  PosDayTotal,
  Report,
  ReportName,
} from "./types";

/**
 * Phase 6: end of day (SRS §4.16), the owner dashboard and reports
 * (§4.19), imports (§4.21) and the audit search (FR-AUD-007). Submitting and
 * deciding a closing carry an Idempotency-Key made once per press.
 */

export const reportingKeys = {
  all: ["reporting"] as const,
  myClosing: (day?: string) => ["reporting", "closing", "mine", day ?? "today"] as const,
  closings: (filters: ClosingFilters, page: PageQuery = {}) => ["reporting", "closings", filters, page] as const,
  closing: (id: number) => ["reporting", "closing", id] as const,
  posTotal: (day: string) => ["reporting", "pos-total", day] as const,
  dashboard: (period: PeriodQuery) => ["reporting", "dashboard", period] as const,
  report: (name: ReportName, period: PeriodQuery) => ["reporting", "report", name, period] as const,
  imports: ["reporting", "imports"] as const,
  importRows: (id: number, outcome?: string, page: PageQuery = {}) => ["reporting", "imports", id, "rows", outcome ?? "all", page] as const,
  audit: (filters: AuditFilters) => ["reporting", "audit", filters] as const,
  auditActions: ["reporting", "audit", "actions"] as const,
};

export type ClosingFilters = { day?: string; status?: ClosingStatus; from?: string; to?: string };

function periodQuery(period: PeriodQuery): Record<string, string> {
  return "period" in period ? { period: period.period } : { from: period.from, to: period.to };
}

export function useMyClosing(day?: string) {
  return useQuery({
    queryKey: reportingKeys.myClosing(day),
    queryFn: async () => (await apiFetch<MyClosing>("closings/mine", { query: day ? { day } : {} })).data,
  });
}

export type ClosingCounts = { submitted: number; draft: number; overdue: number; approved: number };

export type ClosingSummary = { net_difference_kobo: number; short: number; over: number; matched_first_time_percent: number | null };

export function useClosings(filters: ClosingFilters, page: PageQuery = {}) {
  const query: Record<string, string> = {};

  for (const [key, value] of Object.entries(filters)) {
    if (value) {
      query[`filter[${key}]`] = value;
    }
  }

  return useQuery({
    queryKey: reportingKeys.closings(filters, page),
    queryFn: async () => {
      const result = await apiFetchPage<ClosingBrief>("closings", page, { query });

      return { ...result, counts: result.meta?.counts as ClosingCounts | undefined, summary: result.meta?.summary as ClosingSummary | undefined };
    },
    placeholderData: keepPreviousData,
  });
}

export function useClosing(id: number | null) {
  return useQuery({
    queryKey: reportingKeys.closing(id ?? 0),
    queryFn: async () => (await apiFetch<Closing>(`closings/${id}`)).data,
    enabled: id !== null,
  });
}

export function usePosTotal(day: string | undefined) {
  return useQuery({
    queryKey: reportingKeys.posTotal(day ?? ""),
    queryFn: async () => (await apiFetch<PosDayTotal>("closings/pos-total", { query: { day: day ?? "" } })).data,
    enabled: Boolean(day),
  });
}

/** Closings change what the desk may record, so money views are refreshed too. */
export function useClosingMutation<TVariables>(request: (variables: TVariables) => Promise<Closing>) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: request,
    onSuccess: (closing) => {
      queryClient.setQueryData(reportingKeys.closing(closing.id), closing);
      void queryClient.invalidateQueries({ queryKey: reportingKeys.all });
      void queryClient.invalidateQueries({ queryKey: paymentKeys.all });
    },
  });
}

export const closingRequests = {
  save: async ({ id, declaration }: { id: number; declaration: Declaration }) => (await apiFetch<Closing>(`closings/${id}`, { method: "PATCH", body: declaration })).data,
  submit: async ({ id, declaration, key }: { id: number; declaration: Declaration; key: string }) =>
    (await apiFetch<Closing>(`closings/${id}/submit`, { method: "POST", body: declaration, idempotencyKey: key })).data,
  approve: async ({ id, key }: { id: number; key: string }) => (await apiFetch<Closing>(`closings/${id}/approve`, { method: "POST", idempotencyKey: key })).data,
  return: async ({ id, reason, key }: { id: number; reason: string; key: string }) => (await apiFetch<Closing>(`closings/${id}/return`, { method: "POST", body: { reason }, idempotencyKey: key })).data,
  reopen: async ({ id, reason, key }: { id: number; reason: string; key: string }) => (await apiFetch<Closing>(`closings/${id}/reopen`, { method: "POST", body: { reason }, idempotencyKey: key })).data,
};

export function useDashboard(period: PeriodQuery) {
  return useQuery({
    queryKey: reportingKeys.dashboard(period),
    queryFn: async () => (await apiFetch<Dashboard>("dashboard", { query: periodQuery(period) })).data,
    refetchInterval: 120_000,
  });
}

export function useReport(name: ReportName, period: PeriodQuery) {
  return useQuery({ queryKey: reportingKeys.report(name, period), queryFn: async () => (await apiFetch<Report>(`reports/${name}`, { query: periodQuery(period) })).data });
}

/** A CSV or XLSX file from the API (a report or an import template), as a Blob with its file name. */
export async function downloadFile(path: string, query: Record<string, string>, fallbackName: string): Promise<{ blob: Blob; name: string }> {
  const url = new URL(`${config.apiUrl}/api/v1/${path}`);

  for (const [key, value] of Object.entries(query)) {
    url.searchParams.set(key, value);
  }

  const response = await fetch(url, { credentials: "include", headers: { Accept: "text/csv, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet", "X-Requested-With": "XMLHttpRequest" } });

  if (!response.ok) {
    throw new ApiError({ status: response.status, code: response.status === 403 ? "FORBIDDEN" : "SERVER_ERROR", message: response.status === 403 ? "You do not have permission to download this." : "The file could not be made. Please try again." });
  }

  const disposition = response.headers.get("Content-Disposition") ?? "";
  const name = /filename="([^"]+)"/.exec(disposition)?.[1] ?? fallbackName;

  return { blob: await response.blob(), name };
}

/** Saves a Blob as a file in the browser. */
export function saveBlob(blob: Blob, name: string): void {
  const link = document.createElement("a");
  link.href = URL.createObjectURL(blob);
  link.download = name;
  document.body.append(link);
  link.click();
  link.remove();
  setTimeout(() => URL.revokeObjectURL(link.href), 1000);
}

export function reportCsv(name: ReportName, period: PeriodQuery) {
  return downloadFile(`reports/${name}`, { ...periodQuery(period), format: "csv" }, `${name}.csv`);
}

export function useImports(page: PageQuery = {}) {
  return useQuery({ queryKey: [...reportingKeys.imports, page], queryFn: () => apiFetchPage<ImportBatch>("imports", page), placeholderData: keepPreviousData });
}

export function useImportRows(id: number | null, outcome?: string, page: PageQuery = {}) {
  return useQuery({
    queryKey: reportingKeys.importRows(id ?? 0, outcome, page),
    queryFn: () => apiFetchPage<ImportRow>(`imports/${id}/rows`, page, { query: outcome ? { "filter[outcome]": outcome } : {} }),
    enabled: id !== null,
    placeholderData: keepPreviousData,
  });
}

export function useImportMutation<TVariables>(request: (variables: TVariables) => Promise<ImportBatch>) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: request,
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: reportingKeys.imports });
      void queryClient.invalidateQueries({ queryKey: ["catalogue"] });
      void queryClient.invalidateQueries({ queryKey: ["customers"] });
    },
  });
}

export const importRequests = {
  upload: async ({ type, file }: { type: ImportType; file: File }) => {
    const form = new FormData();
    form.append("type", type);
    form.append("file", file);

    return (await apiFetch<ImportBatch>("imports", { method: "POST", formData: form })).data;
  },
  commit: async ({ id, createDuplicates }: { id: number; createDuplicates: boolean }) =>
    (await apiFetch<ImportBatch>(`imports/${id}/commit`, { method: "POST", body: { create_duplicates: createDuplicates } })).data,
  discard: async ({ id }: { id: number }) => (await apiFetch<ImportBatch>(`imports/${id}/discard`, { method: "POST" })).data,
};

export function importTemplate(type: ImportType, format: "csv" | "xlsx") {
  return downloadFile(`imports/templates/${type}`, { format }, `${type}-template.${format}`);
}

export function useAudit(filters: AuditFilters) {
  const query: Record<string, string> = {};

  for (const [key, value] of Object.entries(filters)) {
    if (value !== undefined && value !== "") {
      query[key] = String(value);
    }
  }

  return useQuery({ queryKey: reportingKeys.audit(filters), queryFn: async () => (await apiFetch<AuditPage>("audit", { query })).data, placeholderData: keepPreviousData });
}

export function useAuditActions() {
  return useQuery({ queryKey: reportingKeys.auditActions, queryFn: async () => (await apiFetch<{ action: string; label: string }[]>("audit/actions")).data, staleTime: Infinity });
}
