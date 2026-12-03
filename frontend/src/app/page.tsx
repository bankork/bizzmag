import { ApiStatus } from "@/components/shared/api-status";
import { AreaChooser } from "@/components/shared/area-chooser";
import { BrandLayout } from "@/components/shared/brand-layout";

export default function Home() {
  return (
    <BrandLayout>
      <AreaChooser />
      <ApiStatus />
    </BrandLayout>
  );
}
