import { StickyNote } from "lucide-react";

/** The desk's note for staff, given when the visit was opened. */
export function StaffNote({ note }: { note: string | null | undefined }) {
  if (!note) {
    return null;
  }

  return (
    <p className="flex items-start gap-2.5 rounded-[14px] border border-[#f3deb6] bg-[#faf6ec] px-3.5 py-3 text-sm text-[#6e5214]">
      <StickyNote className="mt-0.5 size-4 shrink-0" aria-hidden />
      <span>
        <strong className="font-semibold">Note for staff:</strong> {note}
      </span>
    </p>
  );
}
