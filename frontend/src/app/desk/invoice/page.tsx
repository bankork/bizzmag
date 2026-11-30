import type { Metadata } from "next";
import { Suspense } from "react";
import { InvoiceView } from "@/components/billing/invoice-view";
import { AreaShell } from "@/components/shared/area-shell";
import { Skeleton } from "@/components/ui/skeleton";

export const metadata: Metadata = { title: "Invoice" };

export default function InvoicePage() {
  return (
    <AreaShell area="desk" title="Invoice" permissions={["invoice.view"]}>
      <Suspense fallback={<Skeleton className="h-96 w-full" />}>
        <InvoiceView />
      </Suspense>
    </AreaShell>
  );
}
