import type { Metadata } from "next";
import { ClosingsReview } from "@/components/closing/closings-review";
import { AreaShell } from "@/components/shared/area-shell";

export const metadata: Metadata = { title: "Closings" };

export default function ClosingsPage() {
  return (
    <AreaShell area="admin" title="End-of-day closings" permissions={["closing.approve"]}>
      <ClosingsReview />
    </AreaShell>
  );
}
