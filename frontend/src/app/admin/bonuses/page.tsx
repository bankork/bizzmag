import type { Metadata } from "next";
import { BonusCalculations } from "@/components/bonus/bonus-calculations";
import { AreaShell } from "@/components/shared/area-shell";

export const metadata: Metadata = { title: "Bonuses" };

export default function BonusesPage() {
  return (
    <AreaShell area="admin" title="Bonuses" permissions={["bonus.calculate", "bonus.approve", "bonus.pay"]}>
      <BonusCalculations />
    </AreaShell>
  );
}
