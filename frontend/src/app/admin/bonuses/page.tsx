import type { Metadata } from "next";
import { BonusCalculations } from "@/components/bonus/bonus-calculations";
import { AreaShell } from "@/components/shared/area-shell";

export const metadata: Metadata = { title: "Bonuses" };

export default function BonusesPage() {
  return (
    <AreaShell area="admin" title="Bonuses" subtitle="Worked out from credited work each period, checked by you, then paid. Nothing is paid without approval." permissions={["bonus.calculate", "bonus.approve", "bonus.pay"]}>
      <BonusCalculations />
    </AreaShell>
  );
}
