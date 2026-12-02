import type { Metadata } from "next";
import { Suspense } from "react";
import { EndOfDay } from "@/components/closing/end-of-day";
import { AreaShell } from "@/components/shared/area-shell";
import { Skeleton } from "@/components/ui/skeleton";

export const metadata: Metadata = { title: "End of day" };

export default function EndOfDayPage() {
  return (
    <AreaShell area="desk" title="End of day" permissions={["closing.submit"]}>
      <Suspense fallback={<Skeleton className="h-72 w-full" />}>
        <EndOfDay />
      </Suspense>
    </AreaShell>
  );
}
