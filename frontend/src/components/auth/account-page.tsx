"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { LogOut, MonitorSmartphone } from "lucide-react";
import { ChangePasswordForm } from "@/components/auth/change-password-form";
import { RequireAuth } from "@/components/auth/require-auth";
import { AreaShell } from "@/components/shared/area-shell";
import { initials } from "@/components/shared/kit";
import { Alert } from "@/components/ui/alert";
import { useAuth } from "@/lib/auth/auth-provider";
import { AREAS, areasFor } from "@/lib/auth/areas";
import { formatPhone } from "@/lib/format";

export function AccountPage() {
  return (
    <RequireAuth>
      <Account />
    </RequireAuth>
  );
}

function Account() {
  const auth = useAuth();
  const me = auth.me;

  if (!me) {
    return null;
  }

  // A temporary password: nothing else until a new one is chosen.
  if (me.user.must_change_password) {
    return (
      <main className="mx-auto w-full max-w-xl flex-1 space-y-5 px-4 py-8">
        <div>
          <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">{me.business.name}</p>
          <h1 className="font-heading text-2xl font-extrabold">My account</h1>
        </div>
        <Alert variant="warning">
          <strong>Choose a new password to continue.</strong> Your password was set by the salon, so only you should know the new one.
        </Alert>
        <section aria-labelledby="password-title" className="rounded-[20px] border bg-card">
          <div className="border-b border-[#f0ebf3] px-6 py-5">
            <h2 id="password-title" className="font-heading text-[19px] font-extrabold">
              Choose your own password
            </h2>
          </div>
          <div className="px-6 py-5">
            <ChangePasswordForm forced />
          </div>
        </section>
      </main>
    );
  }

  return (
    <AreaShell area={me.home} title="My account" mobileFirst={me.home === "staff"} hideTitle={me.home !== "staff"}>
      <AccountDetails />
    </AreaShell>
  );
}

/**
 * My account (the bizzmag design): who you are and what you may open,
 * changing your password, how this device keeps you signed in, and the
 * details staff accounts hold about you.
 */
function AccountDetails() {
  const auth = useAuth();
  const router = useRouter();
  const me = auth.me;

  if (!me) {
    return null;
  }

  const idleMinutes = Math.round(me.session.idle_timeout_seconds / 60);
  const owner = me.roles.some((role) => role.system_key === "owner");
  const areas = areasFor(me.permissions);

  async function signOut() {
    await auth.signOut();
    router.replace("/login/");
  }

  return (
    <div className="flex flex-col gap-5">
      <section aria-label="Profile" className="rounded-[20px] border bg-card">
        <div className="relative h-[88px] overflow-hidden rounded-t-[20px] bg-[#2a1433]">
          <span aria-hidden className="absolute -top-24 right-10 size-[260px] rounded-full border border-gold/30" />
        </div>
        <div className="flex flex-col gap-3.5 px-6 pb-[22px]">
          <span className="relative z-10 -mt-[46px] flex size-[92px] items-center justify-center rounded-full border-4 border-card bg-[#3a1d4a] font-heading text-[32px] font-extrabold text-[#f5e3b3]">{initials(me.user.name)}</span>
          <div className="flex flex-wrap items-end justify-between gap-3.5">
            <div className="min-w-0">
              <div className="flex flex-wrap items-center gap-2.5">
                <h1 className="font-heading text-[28px] font-extrabold tracking-[-0.02em]">My account</h1>
                {me.roles.map((role) => (
                  <span key={role.id} className="rounded-full bg-plum px-2.5 py-[3px] text-xs font-bold text-[#f5e3b3]">
                    {role.name}
                  </span>
                ))}
              </div>
              <p className="mt-1 text-[13px] text-muted-foreground">{[me.user.name, me.user.email, formatPhone(me.user.phone)].filter(Boolean).join(" · ")}</p>
            </div>
            {areas.length > 0 ? (
              <nav aria-label="Areas you can open" className="flex flex-wrap gap-2">
                {areas.map((area) => (
                  <Link key={area.key} href={area.href} className="inline-flex h-9 items-center rounded-[10px] bg-[#f3eef7] px-3 text-[13px] font-semibold text-[#3f1c60] hover:bg-muted">
                    {area.title}
                  </Link>
                ))}
              </nav>
            ) : null}
          </div>
        </div>
      </section>

      <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_340px]">
        <div className="flex min-w-0 flex-col gap-5">
          <section aria-labelledby="password-title" className="rounded-[20px] border bg-card">
            <div className="border-b border-[#f0ebf3] px-6 py-5">
              <h2 id="password-title" className="font-heading text-[19px] font-extrabold">
                Change password
              </h2>
              <p className="text-[13px] text-muted-foreground">You stay signed in on this device. Other devices are signed out.</p>
            </div>
            <div className="px-6 pt-5 pb-6">
              <ChangePasswordForm forced={false} />
            </div>
          </section>

          <section aria-labelledby="device-title" className="rounded-[20px] border bg-card">
            <div className="flex flex-wrap items-center justify-between gap-2.5 px-6 py-5">
              <div>
                <h2 id="device-title" className="font-heading text-[19px] font-extrabold">
                  This device
                </h2>
                <p className="text-[13px] text-muted-foreground">Changing your password signs out every other device.</p>
              </div>
              <button type="button" onClick={signOut} className="inline-flex h-10 items-center gap-2 rounded-xl border border-input bg-card px-3.5 text-sm font-semibold text-[#3f1c60] hover:bg-muted">
                <LogOut className="size-4" aria-hidden />
                Sign out
              </button>
            </div>
            <div className="flex items-center gap-3.5 border-t border-[#f3eff6] px-6 py-3.5">
              <span className="flex size-[42px] shrink-0 items-center justify-center rounded-xl bg-[#f3eef7] text-primary">
                <MonitorSmartphone className="size-5" aria-hidden />
              </span>
              <div className="min-w-0">
                <p className="font-semibold">
                  {me.session.kind === "personal" ? "Your own phone" : "This browser"} <span className="ml-1 rounded-full bg-success-soft px-2 py-0.5 text-[11px] font-bold text-success">This device</span>
                </p>
                <p className="text-xs text-muted-foreground">
                  {me.session.kind === "personal"
                    ? `You stay signed in until you have been inactive for ${Math.round(idleMinutes / 1440)} days.`
                    : `For safety you are signed out after ${idleMinutes} minutes without activity.`}
                </p>
              </div>
            </div>
          </section>
        </div>

        <section aria-labelledby="details-title" className="flex flex-col gap-3.5 rounded-[20px] border bg-card p-5">
          <h2 id="details-title" className="font-heading text-[17px] font-extrabold">
            My details
          </h2>
          <dl className="flex flex-col gap-3 text-sm">
            <Detail label="Full name" value={me.user.name} />
            <Detail label="Phone, for signing in" value={formatPhone(me.user.phone) || "None"} />
            <Detail label="Email, for signing in" value={me.user.email ?? "None"} />
            <Detail label="Role" value={owner ? "Owner, every permission" : me.roles.map((role) => role.name).join(", ")} />
            {me.user.employee_profile?.job_title ? <Detail label="Job" value={me.user.employee_profile.job_title} /> : null}
            <Detail label="Salon" value={me.business.name} />
          </dl>
          {auth.can("user.manage") ? (
            <Link href={`/admin/users/edit/?id=${me.user.id}`} className="text-[13px] font-semibold text-primary hover:underline">
              Change these in Staff
            </Link>
          ) : (
            <p className="text-xs text-muted-foreground">To change these, ask the owner or a manager.</p>
          )}
          <p className="text-xs text-muted-foreground">Back to {AREAS[me.home].title} from the menu.</p>
        </section>
      </div>
    </div>
  );
}

function Detail({ label, value }: { label: string; value: string }) {
  return (
    <div>
      <dt className="text-xs text-muted-foreground">{label}</dt>
      <dd className="font-semibold break-words">{value}</dd>
    </div>
  );
}
