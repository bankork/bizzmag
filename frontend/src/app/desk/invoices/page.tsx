import type { Metadata } from "next";
import { Suspense } from "react";
import { InvoiceList } from "@/components/billing/invoice-list";
import { AreaShell } from "@/components/shared/area-shell";
import { TableSkeleton } from "@/components/shared/page-skeletons";

export const metadata: Metadata = { title: "Invoices" };

export default function InvoicesPage() {
  return (
    <AreaShell area="desk" title="Invoices" permissions={["invoice.view"]} hideTitle>
      <Suspense fallback={<TableSkeleton />}>
        <InvoiceList />
      </Suspense>
    </AreaShell>
  );
}
