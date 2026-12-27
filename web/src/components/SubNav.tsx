"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useSession } from "@/components/AppProviders";

/** A row of links between sibling screens of one area. */
export function SubNav({ label, links }: { label: string; links: { href: string; label: string; show: boolean }[] }) {
  const { locale } = useSession();
  const pathname = usePathname();
  const shown = links.filter((l) => l.show);
  if (shown.length < 2) return null;
  return (
    <nav aria-label={label} className="mb-4 flex flex-wrap gap-2">
      {shown.map((l) => {
        const base = `/${locale}${l.href}`;
        const deeper = shown.some((o) => o.href !== l.href && o.href.startsWith(`${l.href}/`) && pathname.startsWith(`/${locale}${o.href}`));
        const active = pathname.startsWith(base) && !deeper;
        return (
          <Link key={l.href} href={`/${locale}${l.href}`} aria-current={active ? "page" : undefined} className={`rounded-full px-3.5 py-1.5 text-[13px] font-semibold ${active ? "bg-[#1f1d3a] text-white" : "bg-[#f4f4f9] text-[#4b4966] hover:bg-[#ecebf5]"}`}>
            {l.label}
          </Link>
        );
      })}
    </nav>
  );
}

/** Links between the fee screens: invoices, payments, refunds, setup. */
export function FeesNav() {
  const { t, can } = useSession();
  const fe = t.m.fees;
  return (
    <SubNav label={t.m.nav.fees} links={[
      { href: "/invoices", label: fe.invoices, show: can("finance.invoice.read") },
      { href: "/payments", label: fe.payments, show: can("finance.payment.read") },
      { href: "/refunds", label: fe.refunds, show: can("finance.refund.read") },
      { href: "/fees", label: fe.setup, show: can("finance.fee_structure.read") },
    ]} />
  );
}

export function StaffNav() {
  const { t, can } = useSession();
  return (
    <SubNav label={t.m.nav.staff} links={[
      { href: "/staff", label: t.m.staff.title, show: can("staff.staff.read") },
      { href: "/leave-requests", label: t.m.leave.title, show: can("staff.leave.read") },
    ]} />
  );
}

export function ClassroomNav() {
  const { t, can } = useSession();
  const c = t.m.classroom;
  return (
    <SubNav label={t.m.nav.classroom} links={[
      { href: "/lesson-plans", label: c.lessonPlans, show: can("academics.lesson_plan.read") },
      { href: "/daily-logs", label: c.dailyLogs, show: can("academics.daily_log.read") },
      { href: "/observations", label: c.observations, show: can("academics.observation.read") },
    ]} />
  );
}

export function MessagesNav() {
  const { t, can } = useSession();
  return (
    <SubNav label={t.m.nav.messages} links={[
      { href: "/messages", label: t.m.messages.title, show: can("communication.message.read") || can("portal.message.read") },
      { href: "/announcements", label: t.m.announcements.title, show: can("communication.announcement.read") },
    ]} />
  );
}
