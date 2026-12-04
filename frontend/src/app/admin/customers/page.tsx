import type { Metadata } from "next";
import { CustomerActions, CustomerList } from "@/components/customers/customer-list";
import { AreaShell } from "@/components/shared/area-shell";

export const metadata: Metadata = { title: "Customers" };

export default function CustomersPage() {
  return (
    <AreaShell
      area="admin"
      title="Customers"
      subtitle="Everyone who has visited, with what they spend and what they owe."
      permissions={["customer.view"]}
      actions={<CustomerActions basePath="/admin/customers/" imports />}
    >
      <CustomerList basePath="/admin/customers/" />
    </AreaShell>
  );
}
