"use client";

import { useEffect } from "react";
import { RotateCcw, TriangleAlert } from "lucide-react";
import { ProblemPage } from "@/components/shared/problem-page";

/**
 * Shown when a page fails to draw. Nothing was saved by the failure; trying
 * again redraws the page. The reference helps support find the cause.
 */
export default function ErrorPage({ error, reset }: { error: Error & { digest?: string }; reset: () => void }) {
  useEffect(() => {
    console.error(error);
  }, [error]);

  return (
    <ProblemPage
      code="Something went wrong"
      icon={<TriangleAlert />}
      title="This page could not be shown"
      action={
        <button type="button" onClick={reset} className="inline-flex h-11 items-center gap-2 rounded-xl border border-input bg-card px-4 font-semibold text-accent-foreground hover:bg-muted">
          <RotateCcw className="size-4" aria-hidden />
          Try again
        </button>
      }
    >
      <p>Please try again. If it keeps happening, tell the salon owner{error.digest ? " and give this reference:" : "."}</p>
      {error.digest ? <p className="mt-2 font-mono text-sm text-foreground select-all">{error.digest}</p> : null}
    </ProblemPage>
  );
}
