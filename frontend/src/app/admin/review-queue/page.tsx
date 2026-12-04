import type { Metadata } from "next";
import { ExceptionsList } from "@/components/billing/exceptions-list";
import { AreaShell } from "@/components/shared/area-shell";

export const metadata: Metadata = { title: "Review queue" };

export default function ExceptionsPage() {
  return (
    <AreaShell area="admin" title="Review queue" subtitle="Things that already happened and deserve a second look: exceptions, changed prices, removed items, reversals, refunds, end-of-day differences and transfers not received." permissions={["dashboard.view"]}>
      <ExceptionsList />
    </AreaShell>
  );
}
