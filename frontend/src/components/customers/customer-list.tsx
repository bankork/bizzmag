"use client";

import { useState } from "react";
import { Search as SearchIcon, UsersRound } from "lucide-react";
import { DataTable, Pager, type Column } from "@/components/shared/data-table";
import { AddCustomerDialog } from "@/components/customers/add-customer-dialog";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { useCustomers, type CustomerFilters } from "@/lib/api/customers";
import type { Customer } from "@/lib/api/types";
import { formatBusinessDay } from "@/lib/format";
import { useAuth } from "@/lib/auth/auth-provider";

/**
 * Customer search (FR-CUS-008). `basePath` keeps the person in their own
 * area: /desk/customers/ or /admin/customers/.
 */
export function CustomerList({ basePath }: { basePath: string }) {
  const auth = useAuth();
  const [search, setSearch] = useState("");
  const [filters, setFilters] = useState<CustomerFilters>({ q: "", page: 1, perPage: 25 });
  const customers = useCustomers(filters);
  const pagination = customers.data?.pagination;
  const showContact = auth.can("customer.view_contact");

  const columns: Column<Customer>[] = [
    { key: "name", header: "Name", cell: (customer) => customer.name },
    {
      key: "phone",
      header: "Phone",
      cell: (customer) => <span className="text-muted-foreground tabular-nums">{showContact ? customer.phone_display || "No phone" : customer.has_phone ? "Phone on file" : "No phone"}</span>,
    },
    { key: "email", header: "Email", hideBelow: "md", cell: (customer) => <span className="text-muted-foreground">{showContact ? customer.email || "" : customer.has_email ? "Email on file" : ""}</span> },
    { key: "since", header: "Customer since", hideBelow: "lg", cell: (customer) => <span className="text-muted-foreground">{customer.created_at ? formatBusinessDay(customer.created_at.slice(0, 10)) : ""}</span> },
  ];

  return (
    <div className="flex flex-col gap-5">
      <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <form
          role="search"
          className="flex flex-1 gap-2"
          onSubmit={(event) => {
            event.preventDefault();
            setFilters((current) => ({ ...current, q: search.trim(), page: 1 }));
          }}
        >
          <label htmlFor="customer-search" className="sr-only">
            Search customers
          </label>
          <div className="relative w-full sm:max-w-sm">
            <SearchIcon className="pointer-events-none absolute top-3.5 left-3.5 size-[17px] text-muted-foreground" aria-hidden />
            <Input id="customer-search" placeholder={showContact ? "Name or phone number" : "Name"} value={search} onChange={(event) => setSearch(event.target.value)} className="pl-10" />
          </div>
          <Button type="submit" variant="outline">
            Search
          </Button>
        </form>
        {auth.can("customer.manage") ? <AddCustomerDialog basePath={basePath} /> : null}
      </div>

      {customers.isError ? <Alert variant="destructive">{customers.error.message}</Alert> : null}

      <DataTable
        label="Customers"
        columns={columns}
        rows={customers.data?.customers}
        rowKey={(customer) => customer.id}
        rowHref={(customer) => `${basePath}edit/?id=${customer.id}`}
        loading={customers.isPending || customers.isPlaceholderData}
        empty={{ icon: UsersRound, title: filters.q ? "Nobody matches this search" : "No customers yet" }}
        footer={
          <Pager
            pagination={pagination}
            onPage={(page) => setFilters((current) => ({ ...current, page }))}
            onPageSize={(perPage) => setFilters((current) => ({ ...current, perPage, page: 1 }))}
            noun="customer"
          />
        }
      />
    </div>
  );
}
