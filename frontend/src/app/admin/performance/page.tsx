import type { Metadata } from "next";
import { TeamPerformance } from "@/components/performance/team-performance";
import { AreaShell } from "@/components/shared/area-shell";

export const metadata: Metadata = { title: "Staff performance" };

export default function TeamPerformancePage() {
  return (
    <AreaShell area="admin" title="Staff performance" permissions={["report.team"]}>
      <TeamPerformance />
    </AreaShell>
  );
}
