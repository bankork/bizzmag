"use client";

import { keepPreviousData, useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { config } from "@/lib/config";
import { apiFetch } from "./client";
import { ApiError } from "./errors";
import type { BillPreview, DiscountKind, ExceptionRow, Invoice, InvoiceSummary, Order, Pagination } from "./types";
import { LIVE_REFRESH_MS, visitKeys } from "./visits";

/**
 * Bills (SRS §4.9 to §4.12): the draft and what stops it, discounts,
 * finalisation and issued invoices. Every amount comes from the server;
 * the screen only shows it (BR-016).
 */

export const billKeys = {
  all: ["bills"] as const,
  preview: (orderId: number) => ["bills", "preview", orderId] as const,
  invoices: (filters: InvoiceFilters) => ["bills", "invoices", filters] as const,
  invoice: (id: number) => ["bills", "invoice", id] as const,
  exceptions: (reviewed: ExceptionFilter) => ["bills", "exceptions", reviewed] as const,
};

export type InvoiceFilters = { q?: string; page?: number };

export type ExceptionFilter = "all" | "no" | "yes";

export function useBill(orderId: number, enabled = true) {
  return useQuery({
    queryKey: billKeys.preview(orderId),
    queryFn: async () => (await apiFetch<BillPreview>(`orders/${orderId}/invoice-preview`)).data,
    enabled,
    refetchInterval: LIVE_REFRESH_MS,
  });
}

export function useInvoices(filters: InvoiceFilters) {
  return useQuery({
    queryKey: billKeys.invoices(filters),
    queryFn: async () => {
      const result = await apiFetch<InvoiceSummary[]>("invoices", { query: { "filter[q]": filters.q || undefined, page: filters.page } });

      return { invoices: result.data, pagination: result.meta?.pagination as Pagination | undefined };
    },
    placeholderData: keepPreviousData,
  });
}

export function useInvoice(id: number | null) {
  return useQuery({
    queryKey: billKeys.invoice(id ?? 0),
    queryFn: async () => (await apiFetch<Invoice>(`invoices/${id}`)).data,
    enabled: id !== null,
  });
}

export function useExceptions(reviewed: ExceptionFilter) {
  return useQuery({
    queryKey: billKeys.exceptions(reviewed),
    queryFn: async () => (await apiFetch<ExceptionRow[]>("exceptions", { query: { "filter[reviewed]": reviewed === "all" ? undefined : reviewed } })).data,
    refetchInterval: 60_000,
  });
}

/**
 * Fetches the A4 PDF with the session cookie and returns it as a file the
 * browser can open, print or save. A plain link would not carry the
 * request headers the API needs to recognise the session.
 */
export async function fetchInvoicePdf(invoiceId: number): Promise<Blob> {
  const response = await fetch(`${config.apiUrl}/api/v1/invoices/${invoiceId}/pdf`, {
    credentials: "include",
    headers: { Accept: "application/pdf", "X-Requested-With": "XMLHttpRequest" },
  });

  if (!response.ok) {
    throw new ApiError({ status: response.status, code: response.status === 403 ? "FORBIDDEN" : "SERVER_ERROR", message: response.status === 403 ? "You do not have permission to print invoices." : "The PDF could not be made. Please try again." });
  }

  return response.blob();
}

/** Any change to a bill: store the returned bill and refresh bills and visits. */
export function useBillMutation<TVariables, TResult>(request: (variables: TVariables) => Promise<TResult>) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: request,
    onSuccess: (result) => {
      if (isBill(result)) {
        queryClient.setQueryData(billKeys.preview(result.order_id), result);
      }

      void queryClient.invalidateQueries({ queryKey: billKeys.all });
      void queryClient.invalidateQueries({ queryKey: visitKeys.all });
    },
  });
}

function isBill(value: unknown): value is BillPreview {
  return typeof value === "object" && value !== null && "order_id" in value && "findings" in value;
}

async function postBill(path: string, body?: unknown): Promise<BillPreview> {
  return (await apiFetch<BillPreview>(path, { method: "POST", body })).data;
}

export type NewDiscount = { orderId: number; orderItemId: number | null; kind: DiscountKind; value: number; reason: string };

export const billRequests = {
  discount: ({ orderId, orderItemId, kind, value, reason }: NewDiscount) => postBill(`orders/${orderId}/discounts`, { order_item_id: orderItemId, kind, value, reason }),
  removeDiscount: ({ discountId, reason }: { discountId: number; reason: string }) => postBill(`discounts/${discountId}/remove`, { reason }),
  approveDiscount: ({ requestId }: { requestId: number }) => postBill(`approvals/${requestId}/approve`),
  rejectDiscount: ({ requestId, reason }: { requestId: number; reason: string }) => postBill(`approvals/${requestId}/reject`, { reason }),
  withdrawDiscount: ({ requestId }: { requestId: number }) => postBill(`approvals/${requestId}/withdraw`),
  /** One idempotency key per press of the button: a retry finalises once. */
  finalise: async ({ orderId, displayedTotal, exceptionReason, key }: { orderId: number; displayedTotal: number; exceptionReason?: string | null; key: string }) =>
    (await apiFetch<Invoice>(`orders/${orderId}/finalise`, {
      method: "POST",
      body: { displayed_total_kobo: displayedTotal, ...(exceptionReason ? { with_exception: true, reason: exceptionReason } : {}) },
      idempotencyKey: key,
    })).data,
  decideCancelledWork: async ({ itemId, decision, reason }: { itemId: number; decision: "reinstate" | "confirm_cancellation"; reason: string }) =>
    (await apiFetch<Order>(`order-items/${itemId}/reconciliation-decision`, { method: "POST", body: { decision, reason } })).data,
  review: async ({ subjectType, subjectId, note }: { subjectType: ExceptionRow["subject_type"]; subjectId: number; note: string | null }) =>
    (await apiFetch<ExceptionRow[]>("exceptions/review", { method: "POST", body: { subject_type: subjectType, subject_id: subjectId, note } })).data,
};
