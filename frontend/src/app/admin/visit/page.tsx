import type { Metadata } from "next";
import { Suspense } from "react";
import { AreaShell } from "@/components/shared/area-shell";
import { RecordSkeleton } from "@/components/shared/page-skeletons";
import { VisitDetail } from "@/components/visits/visit-detail";

export const metadata: Metadata = { title: "Visit" };

export default function AdminVisitPage() {
  return (
    <AreaShell area="admin" title="Visit" hideTitle permissions={["order.view_all"]}>
      <Suspense fallback={<RecordSkeleton />}>
        <VisitDetail />
      </Suspense>
    </AreaShell>
  );
}
