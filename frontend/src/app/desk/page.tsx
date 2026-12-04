import type { Metadata } from "next";
import { Suspense } from "react";
import { AreaShell } from "@/components/shared/area-shell";
import { CardsSkeleton } from "@/components/shared/page-skeletons";
import { VisitBoard } from "@/components/visits/visit-board";

export const metadata: Metadata = { title: "Front desk" };

export default function DeskHome() {
  return (
    <AreaShell area="desk" title="Visits" permissions={["order.view_all", "order.create"]} hideTitle>
      <Suspense fallback={<CardsSkeleton />}>
        <VisitBoard />
      </Suspense>
    </AreaShell>
  );
}
