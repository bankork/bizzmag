import type { Metadata } from "next";
import { ImportsView } from "@/components/imports/imports-view";
import { AreaShell } from "@/components/shared/area-shell";

export const metadata: Metadata = { title: "Imports" };

export default function ImportsPage() {
  return (
    <AreaShell area="admin" title="Imports" permissions={["import.run"]}>
      <ImportsView />
    </AreaShell>
  );
}
