import type { Metadata } from "next";
import { Suspense } from "react";
import { AreaShell } from "@/components/shared/area-shell";
import { VisitDetail } from "@/components/visits/visit-detail";
import { RecordSkeleton } from "@/components/shared/page-skeletons";

export const metadata: Metadata = { title: "Visit" };

export default function VisitPage() {
  return (
    <AreaShell area="desk" title="Visit" hideTitle permissions={["order.view_all"]}>
      <Suspense fallback={<RecordSkeleton />}>
        <VisitDetail />
      </Suspense>
    </AreaShell>
  );
}
