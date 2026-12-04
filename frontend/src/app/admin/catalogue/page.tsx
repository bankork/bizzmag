import type { Metadata } from "next";
import { CatalogueList } from "@/components/catalogue/catalogue-list";
import { AreaShell } from "@/components/shared/area-shell";

export const metadata: Metadata = { title: "Catalogue" };

export default function CataloguePage() {
  return (
    <AreaShell area="admin" title="Catalogue" subtitle="Services and products, their prices, and how credit is shared when more than one person works." permissions={["catalogue.manage"]}>
      <CatalogueList />
    </AreaShell>
  );
}
