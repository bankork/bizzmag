"use client";

import { keepPreviousData, useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { apiFetch, apiFetchPage } from "./client";
import type { AllocationMethod, Approval, CustomerVisit, Execution, MyWork, Order, OrderStatus, Pagination, RefundChoice, StaffMember } from "./types";

/**
 * Visits, their items and recorded work (SRS §4.5 to §4.8). Every change
 * answers with the whole visit as the signed-in person may see it, and the
 * lists are refetched so everyone's screen catches up.
 */

/** How often open visits refresh by themselves while a screen shows them. */
export const LIVE_REFRESH_MS = 15_000;

export type OrderFilters = { status?: OrderStatus | "all" | "billed_today" | "recently_billed" | "owed"; q?: string; page?: number };

export const visitKeys = {
  all: ["visits"] as const,
  list: (filters: OrderFilters) => ["visits", "list", filters] as const,
  order: (id: number) => ["visits", "order", id] as const,
  approvals: ["visits", "approvals"] as const,
  decided: (page: number) => ["visits", "approvals", "decided", page] as const,
  mine: (filters: MyWorkFilters) => ["visits", "mine", filters] as const,
  customer: (id: number) => ["visits", "customer", id] as const,
  staff: ["staff-directory"] as const,
};

export function useOrders(filters: OrderFilters, live = true) {
  return useQuery({
    queryKey: visitKeys.list(filters),
    queryFn: async () => {
      const result = await apiFetch<Order[]>("orders", { query: { "filter[status]": filters.status, "filter[q]": filters.q || undefined, page: filters.page } });

      return { orders: result.data, pagination: result.meta?.pagination as Pagination | undefined };
    },
    placeholderData: keepPreviousData,
    refetchInterval: live ? LIVE_REFRESH_MS : false,
  });
}

export function useOrder(id: number | null) {
  return useQuery({
    queryKey: visitKeys.order(id ?? 0),
    queryFn: async () => (await apiFetch<Order>(`orders/${id}`)).data,
    enabled: id !== null,
    refetchInterval: LIVE_REFRESH_MS,
  });
}

export function useStaffDirectory() {
  return useQuery({ queryKey: visitKeys.staff, queryFn: async () => (await apiFetch<StaffMember[]>("staff-directory")).data, staleTime: 60_000 });
}

export function useApprovals() {
  return useQuery({ queryKey: visitKeys.approvals, queryFn: async () => (await apiFetch<Approval[]>("approvals")).data, refetchInterval: LIVE_REFRESH_MS });
}

export type DecidedApproval = {
  type: "additional_service" | "discount";
  title: string;
  customer_name: string;
  order: { id: number; reference: string };
  approved: boolean;
  reason: string | null;
  decided_by: string | null;
  decided_at: string;
};

/** Requests answered today, newest first, and the average wait this week. */
export function useDecidedApprovals(page = 1) {
  return useQuery({
    queryKey: visitKeys.decided(page),
    queryFn: async () => {
      const result = await apiFetch<DecidedApproval[]>("approvals/decided", { query: { page } });

      return { items: result.data, pagination: result.meta?.pagination as Pagination | undefined, averageWait: (result.meta?.average_wait_minutes as number | null | undefined) ?? null };
    },
    placeholderData: keepPreviousData,
    refetchInterval: LIVE_REFRESH_MS,
  });
}

export type MyWorkFilters = { page?: number; period?: "today" | "week" | "month"; kind?: "solo" | "shared" };

export function useMyWork(filters: MyWorkFilters = {}) {
  return useQuery({
    queryKey: visitKeys.mine(filters),
    queryFn: async () => {
      const result = await apiFetch<MyWork[]>("executions/mine", { query: { page: filters.page, period: filters.period, kind: filters.kind } });

      return {
        work: result.data,
        pagination: result.meta?.pagination as Pagination | undefined,
        summary: (result.meta?.summary as { total: number; solo: number; shared: number } | undefined) ?? { total: 0, solo: 0, shared: 0 },
      };
    },
    placeholderData: keepPreviousData,
  });
}

export function useCustomerVisits(customerId: number | null, enabled: boolean, page = 1) {
  return useQuery({
    queryKey: [...visitKeys.customer(customerId ?? 0), page],
    queryFn: () => apiFetchPage<CustomerVisit>(`customers/${customerId}/orders`, { page }),
    enabled: enabled && customerId !== null,
    placeholderData: keepPreviousData,
  });
}

/** Any change to a visit: store the returned visit and refresh the lists. */
export function useVisitMutation<TVariables, TResult>(request: (variables: TVariables) => Promise<TResult>) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: request,
    onSuccess: (result) => {
      if (isOrder(result)) {
        queryClient.setQueryData(visitKeys.order(result.id), result);
      }

      void queryClient.invalidateQueries({ queryKey: visitKeys.all });
    },
  });
}

function isOrder(value: unknown): value is Order {
  return typeof value === "object" && value !== null && "reference" in value && "items" in value;
}

export type NewVisitItem = { catalogue_item_id: number; quantity?: number; employee_ids?: number[] };

export type NewVisit = { customer_id?: number | null; guest_name?: string | null; guest_phone?: string | null; staff_note?: string | null; items: NewVisitItem[] };

async function post(path: string, body?: unknown, idempotencyKey?: string): Promise<Order> {
  return (await apiFetch<Order>(path, { method: "POST", body, idempotencyKey })).data;
}

/** A change that may need a refund with it (FR-PAY-015) carries one key per press. */
type WithRefund = { refund?: RefundChoice; key?: string };

export const visitRequests = {
  create: (visit: NewVisit) => post("orders", visit),
  addItem: ({ orderId, item }: { orderId: number; item: NewVisitItem }) => post(`orders/${orderId}/items`, item),
  requestExtra: ({ orderId, itemId, note }: { orderId: number; itemId: number; note?: string | null }) => post(`orders/${orderId}/additional-requests`, { catalogue_item_id: itemId, note }),
  linkCustomer: ({ orderId, customerId }: { orderId: number; customerId: number }) => post(`orders/${orderId}/customer`, { customer_id: customerId }),
  cancelVisit: ({ orderId, reason }: { orderId: number; reason: string }) => post(`orders/${orderId}/cancel`, { reason }),
  assign: async ({ itemId, employeeIds }: { itemId: number; employeeIds: number[] }) =>
    (await apiFetch<Order>(`order-items/${itemId}/assignments`, { method: "PUT", body: { employee_ids: employeeIds } })).data,
  cancelItem: ({ itemId, reason, refund, key }: { itemId: number; reason: string } & WithRefund) => post(`order-items/${itemId}/cancel`, { reason, ...(refund ? { refund } : {}) }, refund ? key : undefined),
  overridePrice: ({ itemId, priceKobo, reason, refund, key }: { itemId: number; priceKobo: number; reason: string } & WithRefund) =>
    post(`order-items/${itemId}/price-override`, { price_kobo: priceKobo, reason, ...(refund ? { refund } : {}) }, refund ? key : undefined),
  approve: ({ itemId }: { itemId: number }) => post(`order-items/${itemId}/approve`),
  reject: ({ itemId, reason }: { itemId: number; reason: string }) => post(`order-items/${itemId}/reject`, { reason }),
  withdraw: ({ itemId }: { itemId: number }) => post(`order-items/${itemId}/withdraw`),
};

export type SplitInput = { method: AllocationMethod; primary_share_bp?: number | null; shares?: { employee_id: number; share_bp: number }[]; reason: string };

export const workRequests = {
  /** One idempotency key per tap intent: a retry on a weak signal records once. */
  submit: async ({ itemId, colleagueIds, primaryId, key }: { itemId: number; colleagueIds: number[]; primaryId?: number | null; key: string }) =>
    (await apiFetch<Execution & { order_id: number }>(`order-items/${itemId}/executions`, {
      method: "POST",
      body: { contributor_employee_ids: colleagueIds, ...(primaryId ? { primary_employee_id: primaryId } : {}) },
      idempotencyKey: key,
    })).data,
  join: ({ executionId }: { executionId: number }) => post(`executions/${executionId}/join`),
  editPeople: async ({ executionId, employeeIds }: { executionId: number; employeeIds: number[] }) =>
    (await apiFetch<Order>(`executions/${executionId}/contributors`, { method: "PUT", body: { employee_ids: employeeIds } })).data,
  dispute: ({ executionId, reason }: { executionId: number; reason: string }) => post(`executions/${executionId}/dispute`, { reason }),
  dismissDispute: ({ executionId, reason }: { executionId: number; reason: string }) => post(`executions/${executionId}/dismiss-dispute`, { reason }),
  cancel: ({ executionId, reason }: { executionId: number; reason: string }) => post(`executions/${executionId}/cancel`, { reason }),
  overrideSplit: ({ executionId, split, primaryId }: { executionId: number; split: SplitInput; primaryId?: number }) =>
    post(`executions/${executionId}/allocation`, { ...split, ...(primaryId ? { primary_employee_id: primaryId } : {}) }),
  correct: ({ executionId, employeeIds, primaryId, reason }: { executionId: number; employeeIds: number[]; primaryId: number; reason: string }) =>
    post(`executions/${executionId}/correct`, { employee_ids: employeeIds, primary_employee_id: primaryId, reason }),
};
