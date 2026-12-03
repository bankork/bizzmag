import { ArrowLeftRight, BadgeCheck, Gift, MoonStar, Receipt, TriangleAlert, Wallet, type LucideIcon } from "lucide-react";
import type { WorkQueue } from "@/lib/api/types";

type Key = keyof WorkQueue;

/** Where each waiting item is dealt with. The server sends only the counts the person may open. */
export const WORK_QUEUE: { key: Key; label: string; href: string; icon: LucideIcon }[] = [
  { key: "approvals", label: "Approvals waiting", href: "/admin/approvals/", icon: BadgeCheck },
  { key: "review_queue", label: "Review queue", href: "/admin/review-queue/", icon: TriangleAlert },
  { key: "unpaid_bills", label: "Unpaid bills", href: "/admin/invoices/?show=owed", icon: Receipt },
  { key: "closings_to_approve", label: "Closings to approve", href: "/admin/closings/", icon: MoonStar },
  { key: "transfers_to_confirm", label: "Transfers to confirm", href: "/admin/transfers/", icon: ArrowLeftRight },
  { key: "bonuses_to_approve", label: "Bonuses to approve", href: "/admin/bonuses/", icon: Gift },
  { key: "bonuses_to_pay", label: "Bonuses to pay", href: "/admin/bonuses/", icon: Wallet },
];

/** Menu links that show a count, by the link's address. */
export const NAV_COUNTS: Record<string, Key[]> = {
  "/admin/approvals/": ["approvals"],
  "/admin/review-queue/": ["review_queue"],
  "/admin/closings/": ["closings_to_approve"],
  "/admin/transfers/": ["transfers_to_confirm"],
  "/admin/bonuses/": ["bonuses_to_approve", "bonuses_to_pay"],
  "/desk/invoices/": ["unpaid_bills"],
  "/admin/invoices/": ["unpaid_bills"],
};

export function navCount(queue: WorkQueue | undefined, href: string): number {
  return (NAV_COUNTS[href] ?? []).reduce((total, key) => total + (queue?.[key] ?? 0), 0);
}
