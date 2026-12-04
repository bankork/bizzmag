import type { Metadata } from "next";
import { Suspense } from "react";
import { ItemEditor } from "@/components/catalogue/item-editor";
import { AreaShell } from "@/components/shared/area-shell";
import { RecordSkeleton } from "@/components/shared/page-skeletons";

export const metadata: Metadata = { title: "Catalogue item" };

export default function CatalogueItemPage() {
  return (
    <AreaShell area="admin" title="Catalogue item" permissions={["catalogue.manage"]} hideTitle>
      <Suspense fallback={<RecordSkeleton />}>
        <ItemEditor />
      </Suspense>
    </AreaShell>
  );
}
