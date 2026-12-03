"use client";

import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect, type ReactNode } from "react";
import { ShieldAlert } from "lucide-react";
import { buttonVariants } from "@/components/ui/button";
import { useAuth } from "@/lib/auth/auth-provider";
import { AREAS } from "@/lib/auth/areas";
import { peekSignOutReason } from "@/lib/auth/session-events";

type RequireAuthProps = {
  /** Any one of these permissions opens the page. Omit for any signed-in user. */
  permissions?: readonly string[];
  children: ReactNode;
};

export const PASSWORD_PAGE = "/account/";

/**
 * Shows the page only to a signed-in person with one of the permissions.
 *
 * Children are not rendered otherwise, so a refused page never calls the
 * API. This is for clarity only: the API refuses the same requests itself.
 */
export function RequireAuth({ permissions, children }: RequireAuthProps) {
  const auth = useAuth();
  const router = useRouter();
  const pathname = usePathname();
  const mustChangePassword = auth.me?.user.must_change_password === true && pathname !== PASSWORD_PAGE;

  useEffect(() => {
    if (auth.status === "anonymous") {
      // After choosing to sign out there is nothing to come back to.
      const next = `${window.location.pathname}${window.location.search}`;
      router.replace(peekSignOutReason() === "signed-out" ? "/login/" : `/login/?next=${encodeURIComponent(next)}`);
    } else if (mustChangePassword) {
      router.replace(PASSWORD_PAGE);
    }
  }, [auth.status, mustChangePassword, router]);

  if (auth.status !== "authenticated" || mustChangePassword) {
    return <PageSkeleton />;
  }

  if (permissions && !auth.canAny(permissions)) {
    return <NoAccess homeHref={AREAS[auth.me?.home ?? "staff"].href} />;
  }

  return children;
}

export function PageSkeleton() {
  return (
    <div className="flex min-h-dvh flex-1 flex-col items-center justify-center gap-6 bg-sidebar" role="status" aria-busy="true" aria-label="Loading">
      <span aria-hidden className="flex size-[72px] animate-pulse items-center justify-center rounded-[20px] bg-gold font-heading text-4xl font-extrabold text-gold-foreground">
        b
      </span>
      <p className="font-heading text-[22px] font-extrabold text-white">bizzmag</p>
      <span aria-hidden className="relative h-[3px] w-44 overflow-hidden rounded-full bg-white/10">
        <span className="absolute inset-y-0 left-0 w-2/5 animate-pulse rounded-full bg-gold" />
      </span>
    </div>
  );
}

function NoAccess({ homeHref }: { homeHref: string }) {
  return (
    <div className="mx-auto flex w-full max-w-md flex-1 flex-col items-center justify-center gap-4 px-4 py-16 text-center">
      <ShieldAlert className="size-10 text-muted-foreground" aria-hidden />
      <div className="space-y-1">
        <h1 className="text-lg font-semibold">You do not have access to this page</h1>
        <p className="text-sm text-muted-foreground">If you need it for your work, ask the salon owner to change your role.</p>
      </div>
      <Link href={homeHref} className={buttonVariants({ variant: "outline" })}>
        Go to my area
      </Link>
    </div>
  );
}
