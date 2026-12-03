"use client";

import Link from "next/link";
import type { ReactNode } from "react";
import { ArrowLeft, House } from "lucide-react";

/**
 * A full page for when something cannot be shown (not found, an error), in
 * the design's style: the brand mark, a short code, plain words and a way on.
 */
export function ProblemPage({ code, icon, title, children, action }: { code: string; icon: ReactNode; title: string; children: ReactNode; action?: ReactNode }) {
  return (
    <main className="relative flex min-h-dvh flex-1 flex-col items-center justify-center overflow-hidden bg-background px-6 py-16 text-center">
      <span aria-hidden className="absolute -top-40 -right-40 size-[480px] rounded-full border border-primary/10" />
      <span aria-hidden className="absolute -bottom-48 -left-48 size-[520px] rounded-full border border-gold/20" />
      <Link href="/" className="relative mb-10 flex items-center gap-3" aria-label="bizzmag, start page">
        <span aria-hidden className="flex size-10 items-center justify-center rounded-xl bg-sidebar font-heading text-xl font-extrabold text-gold">
          b
        </span>
        <span className="font-heading text-xl font-extrabold">bizzmag</span>
      </Link>
      <div className="relative flex max-w-md flex-col items-center gap-4">
        <span aria-hidden className="flex size-16 items-center justify-center rounded-[20px] bg-muted text-primary [&_svg]:size-7">
          {icon}
        </span>
        <p className="text-[13px] font-semibold tracking-[0.1em] text-gold-text uppercase">{code}</p>
        <h1 className="font-heading text-[30px] leading-tight font-extrabold tracking-tight">{title}</h1>
        <div className="text-muted-foreground">{children}</div>
        <div className="mt-2 flex flex-wrap justify-center gap-2.5">
          {action}
          <button
            type="button"
            onClick={() => window.history.back()}
            className="inline-flex h-11 items-center gap-2 rounded-xl border border-input bg-card px-4 font-semibold text-accent-foreground hover:bg-muted"
          >
            <ArrowLeft className="size-4" aria-hidden />
            Go back
          </button>
          <Link href="/" className="inline-flex h-11 items-center gap-2 rounded-xl bg-primary px-4 font-semibold text-primary-foreground hover:bg-[#4a1f70]">
            <House className="size-4" aria-hidden />
            Start page
          </Link>
        </div>
      </div>
    </main>
  );
}
