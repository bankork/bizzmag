import type { Metadata } from "next";
import { Suspense } from "react";
import { AreaShell } from "@/components/shared/area-shell";
import { NewVisitForm } from "@/components/visits/new-visit-form";

export const metadata: Metadata = { title: "New visit" };

export default function NewVisitPage() {
  return (
    <AreaShell area="desk" title="New visit" permissions={["order.create"]} hideTitle>
      <Suspense>
        <NewVisitForm />
      </Suspense>
    </AreaShell>
  );
}
