"use client";

import { keepPreviousData, useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { apiFetch } from "./client";
import type { Customer, CustomerListSummary, CustomerProfile, CustomerSegment, CustomerSort, Pagination } from "./types";

export type CustomerFilters = { q?: string; segment?: CustomerSegment; sort?: CustomerSort; page?: number; perPage?: number };

export const customerKeys = {
  list: (filters: CustomerFilters) => ["customers", filters] as const,
  customer: (id: number) => ["customer", id] as const,
  profile: (id: number) => ["customer", id, "profile"] as const,
};

export function useCustomers(filters: CustomerFilters) {
  return useQuery({
    queryKey: customerKeys.list(filters),
    queryFn: async () => {
      const result = await apiFetch<Customer[]>("customers", {
        query: {
          "filter[q]": filters.q || undefined,
          "filter[segment]": filters.segment && filters.segment !== "all" ? filters.segment : undefined,
          sort: filters.sort,
          page: filters.page,
          per_page: filters.perPage,
        },
      });

      return {
        customers: result.data,
        pagination: result.meta?.pagination as Pagination | undefined,
        counts: result.meta?.counts as Record<CustomerSegment, number> | undefined,
        summary: result.meta?.summary as CustomerListSummary | undefined,
      };
    },
    placeholderData: keepPreviousData,
  });
}

export function useCustomer(id: number | null) {
  return useQuery({
    queryKey: customerKeys.customer(id ?? 0),
    queryFn: async () => (await apiFetch<Customer>(`customers/${id}`)).data,
    enabled: id !== null,
  });
}

export function useCustomerProfile(id: number | null) {
  return useQuery({
    queryKey: customerKeys.profile(id ?? 0),
    queryFn: async () => (await apiFetch<CustomerProfile>(`customers/${id}/profile`)).data,
    enabled: id !== null,
  });
}

export function useCustomerMutation<TVariables>(request: (variables: TVariables) => Promise<Customer>) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: request,
    onSuccess: (customer) => {
      queryClient.setQueryData(customerKeys.customer(customer.id), customer);
      void queryClient.invalidateQueries({ queryKey: customerKeys.profile(customer.id) });
      void queryClient.invalidateQueries({ queryKey: ["customers"] });
    },
  });
}

export type CustomerInput = { name?: string; phone?: string | null; email?: string | null; notes?: string | null; confirm_duplicate?: boolean };

export async function createCustomer(body: CustomerInput): Promise<Customer> {
  return (await apiFetch<Customer>("customers", { method: "POST", body })).data;
}

export async function updateCustomer(id: number, version: number, body: CustomerInput): Promise<Customer> {
  return (await apiFetch<Customer>(`customers/${id}`, { method: "PATCH", body: { version, ...body } })).data;
}

export async function anonymiseCustomer(id: number): Promise<Customer> {
  return (await apiFetch<Customer>(`customers/${id}/anonymise`, { method: "POST", body: { confirm: "REMOVE" } })).data;
}

export async function setCustomerPhoto(id: number, photo: File): Promise<Customer> {
  const formData = new FormData();
  formData.append("photo", photo);

  return (await apiFetch<Customer>(`customers/${id}/photo`, { method: "POST", formData })).data;
}

export async function removeCustomerPhoto(id: number): Promise<Customer> {
  return (await apiFetch<Customer>(`customers/${id}/photo`, { method: "DELETE" })).data;
}
