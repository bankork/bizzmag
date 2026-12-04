import type { Metadata } from "next";
import { TeamPerformance } from "@/components/performance/team-performance";
import { AreaShell } from "@/components/shared/area-shell";

export const metadata: Metadata = { title: "Staff performance" };

export default function TeamPerformancePage() {
  return (
    <AreaShell area="admin" title="Team performance" subtitle="Who did the work, alone or together, and what it was worth. Shared work counts by each service's split." permissions={["report.team"]}>
      <TeamPerformance />
    </AreaShell>
  );
}
