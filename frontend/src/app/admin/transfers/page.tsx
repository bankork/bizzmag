import type { Metadata } from "next";
import { TransfersList } from "@/components/payments/transfers-list";
import { AreaShell } from "@/components/shared/area-shell";

export const metadata: Metadata = { title: "Transfers" };

export default function TransfersPage() {
  return (
    <AreaShell area="admin" title="Bank transfers" permissions={["transfer.verify"]}>
      <TransfersList />
    </AreaShell>
  );
}
