"use client";

import { useMutation, useQuery, useQueryClient, keepPreviousData } from "@tanstack/react-query";
import { config } from "@/lib/config";
import { billKeys } from "./billing";
import { apiFetch, apiFetchPage, type PageQuery } from "./client";
import { ApiError } from "./errors";
import type { AmendmentChanges, AmendmentPreview, Delivery, DocumentType, Invoice, PaymentMethod, Receipt, ShareLink, TimelineEvent, Transfer, TransferStatus, VisitPayments } from "./types";
import { LIVE_REFRESH_MS, visitKeys } from "./visits";

/**
 * Money on a visit (SRS §4.13 to §4.15), bill corrections and voids
 * (FR-INV-007, FR-INV-015), documents (§4.14) and the visit history
 * (FR-AUD-010). Every call that moves money carries an Idempotency-Key
 * made once per press of the button, so a retry on a weak connection never
 * pays or refunds twice (§7.7.4).
 */

export const paymentKeys = {
  all: ["payments"] as const,
  visit: (orderId: number) => ["payments", "visit", orderId] as const,
  transfers: (status: TransferStatus, page: PageQuery = {}) => ["payments", "transfers", status, page] as const,
  timeline: (orderId: number) => ["payments", "timeline", orderId] as const,
};

export function useVisitPayments(orderId: number, enabled = true) {
  return useQuery({
    queryKey: paymentKeys.visit(orderId),
    queryFn: async () => (await apiFetch<VisitPayments>(`orders/${orderId}/payments`)).data,
    enabled,
    refetchInterval: LIVE_REFRESH_MS,
  });
}

export function useTransfers(status: TransferStatus, page: PageQuery = {}) {
  return useQuery({
    queryKey: paymentKeys.transfers(status, page),
    queryFn: () => apiFetchPage<Transfer>("transfers", page, { query: { "filter[status]": status } }),
    placeholderData: keepPreviousData,
    refetchInterval: 60_000,
  });
}

export function useTimeline(orderId: number, enabled = true) {
  return useQuery({
    queryKey: paymentKeys.timeline(orderId),
    queryFn: async () => (await apiFetch<TimelineEvent[]>(`orders/${orderId}/timeline`)).data,
    enabled,
  });
}

/** Any money change: store the visit's money and refresh bills, visits and history. */
export function useMoneyMutation<TVariables, TResult>(request: (variables: TVariables) => Promise<TResult>) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: request,
    onSuccess: (result) => {
      if (isVisitPayments(result)) {
        queryClient.setQueryData(paymentKeys.visit(result.order_id), result);
      }

      void queryClient.invalidateQueries({ queryKey: paymentKeys.all });
      void queryClient.invalidateQueries({ queryKey: billKeys.all });
      void queryClient.invalidateQueries({ queryKey: visitKeys.all });
    },
  });
}

function isVisitPayments(value: unknown): value is VisitPayments {
  return typeof value === "object" && value !== null && "order_id" in value && "payments" in value;
}

export const paymentRequests = {
  record: async ({ orderId, method, amountKobo, reference, key }: { orderId: number; method: PaymentMethod; amountKobo: number; reference: string | null; key: string }) =>
    (await apiFetch<VisitPayments>(`orders/${orderId}/payments`, { method: "POST", body: { method, amount_kobo: amountKobo, external_reference: reference }, idempotencyKey: key })).data,
  reverse: async ({ paymentId, reason, key }: { paymentId: number; reason: string; key: string }) =>
    (await apiFetch<VisitPayments>(`payments/${paymentId}/reverse`, { method: "POST", body: { reason }, idempotencyKey: key })).data,
  refund: async ({ orderId, amountKobo, method, reason, key }: { orderId: number; amountKobo: number; method: PaymentMethod; reason: string; key: string }) =>
    (await apiFetch<VisitPayments>(`orders/${orderId}/refunds`, { method: "POST", body: { amount_kobo: amountKobo, method, reason }, idempotencyKey: key })).data,
  verify: async ({ paymentId, key }: { paymentId: number; key: string }) => (await apiFetch<Transfer>(`payments/${paymentId}/verify`, { method: "POST", idempotencyKey: key })).data,
  reject: async ({ paymentId, reason, key }: { paymentId: number; reason: string; key: string }) =>
    (await apiFetch<Transfer>(`payments/${paymentId}/reject-transfer`, { method: "POST", body: { reason }, idempotencyKey: key })).data,
  previewAmendment: async ({ orderId, changes }: { orderId: number; changes: AmendmentChanges }) =>
    (await apiFetch<AmendmentPreview>(`orders/${orderId}/amendments/preview`, { method: "POST", body: changes })).data,
  amend: async ({ orderId, changes, displayedTotal, key }: { orderId: number; changes: AmendmentChanges; displayedTotal: number; key: string }) =>
    (await apiFetch<Invoice>(`orders/${orderId}/amendments`, { method: "POST", body: { ...changes, displayed_total_kobo: displayedTotal }, idempotencyKey: key })).data,
  voidInvoice: async ({ invoiceId, reason, key }: { invoiceId: number; reason: string; key: string }) =>
    (await apiFetch<Invoice>(`invoices/${invoiceId}/void`, { method: "POST", body: { reason }, idempotencyKey: key })).data,
};

export const documentRequests = {
  receipt: async (id: number) => (await apiFetch<Receipt>(`receipts/${id}`)).data,
  shareLink: async ({ type, id }: { type: DocumentType; id: number }) => (await apiFetch<ShareLink>("documents/share-links", { method: "POST", body: { document_type: type, document_id: id } })).data,
  email: async ({ type, id, email }: { type: DocumentType; id: number; email: string }) =>
    (await apiFetch<Delivery>("documents/email", { method: "POST", body: { document_type: type, document_id: id, email } })).data,
};

/**
 * Fetches an invoice or receipt PDF with the session cookie. A plain link
 * would not carry the headers the API needs to recognise the session.
 */
export async function fetchDocumentPdf(type: DocumentType, id: number, revision?: number): Promise<Blob> {
  const path = type === "invoice" ? `invoices/${id}/pdf${revision ? `?revision=${revision}` : ""}` : `receipts/${id}/pdf`;
  const response = await fetch(`${config.apiUrl}/api/v1/${path}`, {
    credentials: "include",
    headers: { Accept: "application/pdf", "X-Requested-With": "XMLHttpRequest" },
  });

  if (!response.ok) {
    throw new ApiError({ status: response.status, code: response.status === 403 ? "FORBIDDEN" : "SERVER_ERROR", message: response.status === 403 ? "You do not have permission to print this document." : "The PDF could not be made. Please try again." });
  }

  return response.blob();
}
