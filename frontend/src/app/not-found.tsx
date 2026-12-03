import type { Metadata } from "next";
import { SearchX } from "lucide-react";
import { ProblemPage } from "@/components/shared/problem-page";

export const metadata: Metadata = { title: "Page not found" };

export default function NotFound() {
  return (
    <ProblemPage code="Error 404" icon={<SearchX />} title="We could not find that page">
      The address may be mistyped, or the page has moved. Your work is safe; nothing was changed.
    </ProblemPage>
  );
}
