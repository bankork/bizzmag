import type { ReactNode } from "react";
import { Check } from "lucide-react";

const POINTS = [
  "Staff record their own work in three taps from their phone.",
  "Shared work is credited fairly, by the split you set.",
  "Discounts, refunds and changes wait for approval and stay in the audit log.",
];

/**
 * The two-panel brand page from the design (sign in, the start page and
 * error pages): the dark plum panel with the promise on the left, the task
 * on the right. On a phone the panel shrinks to a header.
 */
export function BrandLayout({ children, compact = false }: { children: ReactNode; compact?: boolean }) {
  return (
    <div className="flex min-h-dvh flex-1 flex-wrap">
      <section aria-label="About bizzmag" className="relative flex flex-[1_1_460px] flex-col justify-between gap-12 overflow-hidden bg-sidebar px-6 py-10 text-[#ede3f2] sm:px-[clamp(24px,5vw,72px)] sm:py-12">
        <span aria-hidden className="absolute -top-36 -right-36 size-[420px] rounded-full border border-gold/20" />
        <span aria-hidden className="absolute -top-16 -right-16 size-64 rounded-full border border-gold/15" />
        <BrandMark />
        {compact ? null : (
          <div className="relative flex max-w-[520px] flex-col gap-5">
            <p className="text-[13px] font-semibold tracking-[0.1em] text-gold uppercase">Salon operations</p>
            <p className="font-heading text-[clamp(30px,4vw,48px)] leading-[1.08] font-extrabold tracking-[-0.03em] text-white">Every service recorded. Every naira accounted for.</p>
            <p className="text-base text-[#cdbfd6]">What the customer asked for, what the team did, what was billed and what was paid, kept apart so nothing quietly changes.</p>
            <ul className="mt-2 hidden flex-col gap-3.5 sm:flex">
              {POINTS.map((point) => (
                <li key={point} className="flex items-start gap-3">
                  <span className="flex size-7 shrink-0 items-center justify-center rounded-lg bg-gold/15 text-gold">
                    <Check className="size-[15px]" strokeWidth={2.2} aria-hidden />
                  </span>
                  <span>{point}</span>
                </li>
              ))}
            </ul>
          </div>
        )}
        <span aria-hidden />
      </section>

      <main className="flex flex-[999_1_480px] items-center justify-center px-6 py-12">
        <div className="flex w-full max-w-[440px] flex-col gap-6">{children}</div>
      </main>
    </div>
  );
}

export function BrandMark() {
  return (
    <div className="relative flex items-center gap-3">
      <span aria-hidden className="flex size-11 items-center justify-center rounded-[13px] bg-gold font-heading text-[22px] font-extrabold text-gold-foreground">
        b
      </span>
      <span className="font-heading text-[22px] font-extrabold text-white">bizzmag</span>
    </div>
  );
}
