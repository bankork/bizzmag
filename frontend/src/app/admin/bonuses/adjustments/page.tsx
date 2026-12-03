import type { Metadata } from "next";
import { BonusAdjustments } from "@/components/bonus/bonus-adjustments";
import { AreaShell } from "@/components/shared/area-shell";

export const metadata: Metadata = { title: "Bonus adjustments" };

export default function BonusAdjustmentsPage() {
  return (
    <AreaShell area="admin" title="Bonus adjustments" permissions={["bonus.approve"]}>
      <BonusAdjustments />
    </AreaShell>
  );
}
