import type { Metadata } from "next";
import { Suspense } from "react";
import { CustomerEditor } from "@/components/customers/customer-editor";
import { AreaShell } from "@/components/shared/area-shell";
import { RecordSkeleton } from "@/components/shared/page-skeletons";

export const metadata: Metadata = { title: "Customer" };

export default function CustomerPage() {
  return (
    <AreaShell area="admin" title="Customer" permissions={["customer.view"]} hideTitle>
      <Suspense fallback={<RecordSkeleton />}>
        <CustomerEditor basePath="/admin/customers/" />
      </Suspense>
    </AreaShell>
  );
}
