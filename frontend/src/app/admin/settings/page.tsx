import type { Metadata } from "next";
import { SettingsSections } from "@/components/admin/settings-sections";
import { AreaShell } from "@/components/shared/area-shell";

export const metadata: Metadata = { title: "Settings" };

export default function SettingsPage() {
  return (
    <AreaShell area="admin" title="Settings" subtitle="How the salon appears on bills, how things are numbered, and the rules everyone works by. Every change is kept in the audit log." permissions={["settings.manage"]}>
      <SettingsSections />
    </AreaShell>
  );
}
