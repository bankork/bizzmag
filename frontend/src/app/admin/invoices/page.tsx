import type { Metadata } from "next";
import { Suspense } from "react";
import { InvoiceList } from "@/components/billing/invoice-list";
import { AreaShell } from "@/components/shared/area-shell";
import { TableSkeleton } from "@/components/shared/page-skeletons";

export const metadata: Metadata = { title: "Invoices" };

/** The invoice list, opened from the Admin menu (navigation review N1). */
export default function AdminInvoicesPage() {
  return (
    <AreaShell area="admin" title="Invoices" permissions={["invoice.view"]} hideTitle>
      <Suspense fallback={<TableSkeleton />}>
        <InvoiceList />
      </Suspense>
    </AreaShell>
  );
}
