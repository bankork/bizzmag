"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { cn } from "cn";
import { useAuth } from "@/lib/auth/auth-provider";

const TABS = [
  { href: "/admin/bonuses/", label: "Calculations", permissions: ["bonus.calculate", "bonus.approve", "bonus.pay"] },
  { href: "/admin/bonuses/rules/", label: "Rules", permissions: ["bonus.configure", "bonus.calculate", "bonus.approve", "bonus.pay"] },
  { href: "/admin/bonuses/adjustments/", label: "Adjustments", permissions: ["bonus.approve"] },
];

/** Calculations, rules and adjustments, each shown to who may open it. */
export function BonusTabs() {
  const auth = useAuth();
  const pathname = usePathname();
  const tabs = TABS.filter((tab) => tab.permissions.some((permission) => auth.can(permission)));

  return (
    <div className="mb-6 flex flex-col gap-2">
      <nav aria-label="Bonuses" className="flex gap-1 overflow-x-auto border-b border-[#e8e1ed]">
        {tabs.map((tab) => (
          <Link
            key={tab.href}
            href={tab.href}
            aria-current={pathname === tab.href ? "page" : undefined}
            className={cn(
              "-mb-px inline-flex h-11 shrink-0 items-center border-b-2 px-3.5 text-sm whitespace-nowrap",
              pathname === tab.href ? "border-primary font-semibold text-accent-foreground" : "border-transparent font-medium text-muted-foreground hover:text-foreground",
            )}
          >
            {tab.label}
          </Link>
        ))}
      </nav>
      <p className="text-xs text-muted-foreground">Bonuses are worked out from billed work. This is not payroll.</p>
    </div>
  );
}
