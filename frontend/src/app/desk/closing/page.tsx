import type { Metadata } from "next";
import { Suspense } from "react";
import { EndOfDay } from "@/components/closing/end-of-day";
import { AreaShell } from "@/components/shared/area-shell";
import { RecordSkeleton } from "@/components/shared/page-skeletons";

export const metadata: Metadata = { title: "End of day" };

export default function EndOfDayPage() {
  return (
    <AreaShell area="desk" title="End of day" permissions={["closing.submit"]}>
      <Suspense fallback={<RecordSkeleton />}>
        <EndOfDay />
      </Suspense>
    </AreaShell>
  );
}
