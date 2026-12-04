import type { Metadata } from "next";
import { AreaShell } from "@/components/shared/area-shell";
import { ApprovalsQueue } from "@/components/visits/approvals-queue";

export const metadata: Metadata = { title: "Approvals" };

export default function ApprovalsPage() {
  return (
    <AreaShell area="admin" title="Approvals" subtitle="Requests that wait for you before a bill changes. The person who asked sees your answer under the bell." permissions={["additional.decide", "discount.approve"]}>
      <ApprovalsQueue />
    </AreaShell>
  );
}
