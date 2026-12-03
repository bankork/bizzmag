import type { Metadata } from "next";
import { BonusRules } from "@/components/bonus/bonus-rules";
import { AreaShell } from "@/components/shared/area-shell";

export const metadata: Metadata = { title: "Bonus rules" };

export default function BonusRulesPage() {
  return (
    <AreaShell area="admin" title="Bonus rules" permissions={["bonus.configure", "bonus.calculate", "bonus.approve", "bonus.pay"]}>
      <BonusRules />
    </AreaShell>
  );
}
