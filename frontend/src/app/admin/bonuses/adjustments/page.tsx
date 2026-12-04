import type { Metadata } from "next";
import { BonusAdjustments } from "@/components/bonus/bonus-adjustments";
import { AreaShell } from "@/components/shared/area-shell";

export const metadata: Metadata = { title: "Bonus adjustments" };

export default function BonusAdjustmentsPage() {
  return (
    <AreaShell area="admin" title="Bonus adjustments" subtitle="Worked out from credited work each period, checked by you, then paid. Nothing is paid without approval." permissions={["bonus.approve"]}>
      <BonusAdjustments />
    </AreaShell>
  );
}
