import type { Metadata } from "next";
import { InvoiceList } from "@/components/billing/invoice-list";
import { AreaShell } from "@/components/shared/area-shell";

export const metadata: Metadata = { title: "Invoices" };

export default function InvoicesPage() {
  return (
    <AreaShell area="desk" title="Invoices" permissions={["invoice.view"]}>
      <InvoiceList />
    </AreaShell>
  );
}
