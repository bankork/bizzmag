"use client";

import { keepPreviousData, useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { apiFetch, apiFetchPage, type PageQuery } from "./client";
import type { BillPreview, DiscountKind, ExceptionRow, Invoice, InvoiceSummary, Order, Pagination, RefundChoice } from "./types";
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
  exceptions: (reviewed: ExceptionFilter, page: PageQuery = {}) => ["bills", "exceptions", reviewed, page] as const,
};

export type InvoiceFilters = { q?: string; page?: number; perPage?: number; owed?: boolean };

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
      const result = await apiFetch<InvoiceSummary[]>("invoices", { query: { "filter[q]": filters.q || undefined, "filter[payment]": filters.owed ? "owed" : undefined, page: filters.page, per_page: filters.perPage } });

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

export function useExceptions(reviewed: ExceptionFilter, page: PageQuery = {}) {
  return useQuery({
    queryKey: billKeys.exceptions(reviewed, page),
    queryFn: () => apiFetchPage<ExceptionRow>("exceptions", page, { query: { "filter[reviewed]": reviewed === "all" ? undefined : reviewed } }),
    placeholderData: keepPreviousData,
    refetchInterval: 60_000,
  });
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

async function postBill(path: string, body?: unknown, idempotencyKey?: string): Promise<BillPreview> {
  return (await apiFetch<BillPreview>(path, { method: "POST", body, idempotencyKey })).data;
}

/** A change that may need a refund with it (FR-PAY-015) carries one key per press. */
export type WithRefund = { refund?: RefundChoice; key?: string };

export type NewDiscount = { orderId: number; orderItemId: number | null; kind: DiscountKind; value: number; reason: string } & WithRefund;

export const billRequests = {
  discount: ({ orderId, orderItemId, kind, value, reason, refund, key }: NewDiscount) => postBill(`orders/${orderId}/discounts`, { order_item_id: orderItemId, kind, value, reason, ...(refund ? { refund } : {}) }, refund ? key : undefined),
  removeDiscount: ({ discountId, reason }: { discountId: number; reason: string }) => postBill(`discounts/${discountId}/remove`, { reason }),
  approveDiscount: ({ requestId, refund, key }: { requestId: number } & WithRefund) => postBill(`approvals/${requestId}/approve`, refund ? { refund } : undefined, refund ? key : undefined),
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
