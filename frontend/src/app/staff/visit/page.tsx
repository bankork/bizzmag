import type { Metadata } from "next";
import { Suspense } from "react";
import { StaffVisit } from "@/components/staff/staff-visit";
import { AreaShell } from "@/components/shared/area-shell";
import { RecordSkeleton } from "@/components/shared/page-skeletons";

export const metadata: Metadata = { title: "Visit" };

export default function StaffVisitPage() {
  return (
    <AreaShell area="staff" title="Visit" permissions={["order.view_open"]} mobileFirst hideTitle>
      <Suspense fallback={<RecordSkeleton />}>
        <StaffVisit />
      </Suspense>
    </AreaShell>
  );
}
