import type { Metadata } from "next";
import { ExceptionsList } from "@/components/billing/exceptions-list";
import { AreaShell } from "@/components/shared/area-shell";

export const metadata: Metadata = { title: "Needs attention" };

export default function ExceptionsPage() {
  return (
    <AreaShell area="admin" title="Needs attention" permissions={["dashboard.view"]}>
      <ExceptionsList />
    </AreaShell>
  );
}
