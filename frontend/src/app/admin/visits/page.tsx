import type { Metadata } from "next";
import { Suspense } from "react";
import { AreaShell } from "@/components/shared/area-shell";
import { CardsSkeleton } from "@/components/shared/page-skeletons";
import { VisitBoard } from "@/components/visits/visit-board";

export const metadata: Metadata = { title: "Visits" };

/** The Front desk visit board, opened from the Admin menu (navigation review N1). */
export default function AdminVisitsPage() {
  return (
    <AreaShell area="admin" title="Visits" permissions={["order.view_all"]} hideTitle>
      <Suspense fallback={<CardsSkeleton />}>
        <VisitBoard />
      </Suspense>
    </AreaShell>
  );
}
