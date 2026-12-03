"use client";

import Link from "next/link";
import { BadgeCheck, BookOpen, ChartColumn, Gift, UserRoundPlus, type LucideIcon } from "lucide-react";
import { Dashboard } from "@/components/reporting/dashboard";
import { WORK_QUEUE } from "@/components/shared/work-queue";
import { useWorkQueue } from "@/lib/api/notifications";
import { useAuth } from "@/lib/auth/auth-provider";

const QUICK: { href: string; label: string; permission: string; icon: LucideIcon }[] = [
  { href: "/admin/approvals/", label: "Approve requests", permission: "additional.decide", icon: BadgeCheck },
  { href: "/admin/users/", label: "Add staff", permission: "user.manage", icon: UserRoundPlus },
  { href: "/admin/catalogue/", label: "Edit prices", permission: "catalogue.manage", icon: BookOpen },
  { href: "/admin/bonuses/", label: "Run bonuses", permission: "bonus.calculate", icon: Gift },
  { href: "/admin/reports/", label: "Reports", permission: "report.financial", icon: ChartColumn },
];

/** Admin home: the dashboard, with what is waiting and quick actions in the dark card. */
export function AdminOverview() {
  const auth = useAuth();

  if (auth.can("dashboard.view")) {
    return <Dashboard aside={<QuickActions />} />;
  }

  return (
    <div className="flex max-w-xl flex-col gap-6">
      <h1 className="font-heading text-[30px] font-extrabold tracking-tight">Hello{auth.me ? `, ${auth.me.user.name.split(/\s+/)[0]}` : ""}</h1>
      <QuickActions />
    </div>
  );
}

function QuickActions() {
  const auth = useAuth();
  const queue = useWorkQueue();
  const waiting = WORK_QUEUE.filter((tile) => (queue.data?.[tile.key] ?? 0) > 0);
  const quick = QUICK.filter((action) => auth.can(action.permission));

  return (
    <section aria-labelledby="quick-title" className="flex flex-col gap-4 rounded-[18px] bg-sidebar p-5 text-[#ede3f2]">
      <nav aria-label="Waiting for you" className="flex flex-col gap-2">
        <h2 className="font-heading text-base font-bold text-white">Waiting for you</h2>
        {waiting.length === 0 ? (
          <p className="text-[13px] text-sidebar-foreground">Nothing waiting. Everything is up to date.</p>
        ) : (
          <ul className="flex flex-col gap-1">
            {waiting.map((tile) => (
              <li key={tile.key}>
                <Link href={tile.href} className="flex min-h-10 items-center gap-3 rounded-xl px-2.5 text-[13px] font-semibold hover:bg-white/[0.07] hover:text-white">
                  <tile.icon className="size-[18px] text-gold" aria-hidden />
                  <span className="flex-1">{tile.label}</span>
                  <span className="rounded-full bg-gold px-2 text-[11px] font-bold text-gold-foreground tabular-nums" data-testid={`queue-${tile.key}`}>
                    {queue.data?.[tile.key]}
                  </span>
                </Link>
              </li>
            ))}
          </ul>
        )}
      </nav>
      {quick.length > 0 ? (
        <div className="flex flex-col gap-3 border-t border-white/10 pt-4">
          <h2 id="quick-title" className="font-heading text-base font-bold text-white">
            Quick actions
          </h2>
          <div className="grid grid-cols-2 gap-2.5">
            {quick.map((action) => (
              <Link key={action.href} href={action.href} className="flex flex-col gap-2 rounded-[14px] bg-white/[0.06] p-3.5 text-[13px] font-semibold text-[#ede3f2] hover:bg-white/10 hover:text-white">
                <action.icon className="size-5 text-gold" aria-hidden />
                {action.label}
              </Link>
            ))}
          </div>
        </div>
      ) : (
        <span id="quick-title" className="sr-only">
          Quick actions
        </span>
      )}
    </section>
  );
}
