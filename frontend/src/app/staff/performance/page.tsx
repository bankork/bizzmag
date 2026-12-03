import type { Metadata } from "next";
import { MyPerformance } from "@/components/performance/my-performance";
import { AreaShell } from "@/components/shared/area-shell";

export const metadata: Metadata = { title: "My performance" };

export default function MyPerformancePage() {
  return (
    <AreaShell area="staff" title="My performance" permissions={["report.own"]} mobileFirst>
      <MyPerformance />
    </AreaShell>
  );
}
