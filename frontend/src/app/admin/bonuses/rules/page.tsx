import type { Metadata } from "next";
import { BonusRules } from "@/components/bonus/bonus-rules";
import { AreaShell } from "@/components/shared/area-shell";

export const metadata: Metadata = { title: "Bonus rules" };

export default function BonusRulesPage() {
  return (
    <AreaShell area="admin" title="Bonus rules" subtitle="Worked out from credited work each period, checked by you, then paid. Nothing is paid without approval." permissions={["bonus.configure", "bonus.calculate", "bonus.approve", "bonus.pay"]}>
      <BonusRules />
    </AreaShell>
  );
}
