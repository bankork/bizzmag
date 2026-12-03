"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect } from "react";
import { ArrowRight, LayoutDashboard, Scissors, Store, type LucideIcon } from "lucide-react";
import { Skeleton } from "@/components/ui/skeleton";
import type { AreaKey } from "@/lib/api/types";
import { useAuth } from "@/lib/auth/auth-provider";
import { AREAS, areasFor } from "@/lib/auth/areas";

const ICONS: Record<AreaKey, LucideIcon> = { staff: Scissors, desk: Store, admin: LayoutDashboard };

/**
 * The start page. Signed-out visitors are asked to sign in. Someone who can
 * use only one area goes straight to it; someone with several chooses.
 */
export function AreaChooser() {
  const auth = useAuth();
  const router = useRouter();
  const areas = areasFor(auth.permissions);

  useEffect(() => {
    if (auth.status === "authenticated" && areas.length === 1) {
      router.replace(areas[0].href);
    }
  }, [auth.status, areas, router]);

  if (auth.status === "anonymous") {
    return (
      <>
        <div>
          <h1 className="font-heading text-[30px] font-extrabold tracking-tight">Welcome to bizzmag</h1>
          <p className="mt-1.5 text-muted-foreground">Sign in to go to the area your role allows.</p>
        </div>
        <Link
          href="/login/"
          className="inline-flex h-12 items-center justify-center gap-2 rounded-xl bg-primary font-semibold text-primary-foreground shadow-[0_10px_24px_-12px_rgba(91,42,134,0.7)] hover:bg-[#4a1f70]"
        >
          Sign in
          <ArrowRight className="size-4" aria-hidden />
        </Link>
      </>
    );
  }

  const firstName = auth.me?.user.name.split(/\s+/)[0];

  return (
    <>
      <div>
        <h1 className="font-heading text-[30px] font-extrabold tracking-tight">{auth.status === "loading" ? "Choose where to work" : `Welcome back${firstName ? `, ${firstName}` : ""}`}</h1>
        <p className="mt-1.5 text-muted-foreground">Choose where to work. You can switch area at any time from the top bar.</p>
      </div>
      {auth.status === "loading" ? (
        <ul role="status" aria-label="Checking your sign-in" className="flex flex-col gap-3">
          {Array.from({ length: 3 }, (_, index) => (
            <li key={index} className="flex items-center gap-4 rounded-[18px] border bg-card p-4">
              <Skeleton className="size-11 rounded-xl" />
              <div className="flex flex-1 flex-col gap-2">
                <Skeleton className="h-4 w-32" />
                <Skeleton className="h-3 w-56" />
              </div>
            </li>
          ))}
        </ul>
      ) : (
        <ul className="flex flex-col gap-3">
          {areas.map((area) => {
            const Icon = ICONS[area.key];

            return (
              <li key={area.key}>
                <Link
                  href={area.href}
                  className="group flex items-center gap-4 rounded-[18px] border bg-card p-4 transition-[transform,box-shadow,border-color] hover:-translate-y-0.5 hover:border-[#c9b4da] hover:shadow-[0_14px_30px_-16px_rgba(46,16,66,0.3)]"
                >
                  <span aria-hidden className="flex size-11 shrink-0 items-center justify-center rounded-xl bg-muted text-primary group-hover:bg-primary group-hover:text-primary-foreground">
                    <Icon className="size-5" />
                  </span>
                  <span className="min-w-0 flex-1">
                    <span className="block font-heading text-base font-bold">{area.title}</span>
                    <span className="block text-[13px] text-muted-foreground">{AREAS[area.key].description}</span>
                  </span>
                  <ArrowRight className="size-4 text-muted-foreground group-hover:text-primary" aria-hidden />
                </Link>
              </li>
            );
          })}
        </ul>
      )}
    </>
  );
}
