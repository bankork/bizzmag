import type { Metadata } from "next";
import { Suspense } from "react";
import { InvoiceView } from "@/components/billing/invoice-view";
import { AreaShell } from "@/components/shared/area-shell";
import { RecordSkeleton } from "@/components/shared/page-skeletons";

export const metadata: Metadata = { title: "Invoice" };

export default function AdminInvoicePage() {
  return (
    <AreaShell area="admin" title="Invoice" permissions={["invoice.view"]} hideTitle>
      <Suspense fallback={<RecordSkeleton />}>
        <InvoiceView />
      </Suspense>
    </AreaShell>
  );
}
