import type { Metadata } from "next";
import { ClosingsReview } from "@/components/closing/closings-review";
import { AreaShell } from "@/components/shared/area-shell";

export const metadata: Metadata = { title: "Closings" };

export default function ClosingsPage() {
  return (
    <AreaShell area="admin" title="End-of-day closings" subtitle="Each cashier counts what they took. bizzmag compares it with what was recorded. You approve the result." permissions={["closing.approve"]}>
      <ClosingsReview />
    </AreaShell>
  );
}
