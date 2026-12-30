"use client";

import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { PasswordGate } from "@/components/PasswordGate";
import { useEffect, useState } from "react";
import { Baby, BarChart3, Bell, Building2, Bus, CalendarCheck, ClipboardList, GraduationCap, HeartHandshake, House, IdCard, Landmark, LayoutGrid, LogOut, MessagesSquare, NotebookPen, Receipt, Route as RouteIcon, Search, Settings, Shapes, Sun, Sunrise, UserCog, Users, Wallet } from "lucide-react";
import { useSession } from "./AppProviders";
import { api } from "@/lib/api";

/**
 * Signed-in layout: a white rounded panel on a lavender page, with a slim
 * icon rail and a top bar (search, language, notifications, account).
 * Sends signed-out users to the login page.
 */
export function AppShell({ children }: { children: React.ReactNode }) {
  const { locale, t, me, ready, can, signOut } = useSession();
  const router = useRouter();
  const pathname = usePathname();
  const [query, setQuery] = useState("");
  const [unread, setUnread] = useState(0);

  useEffect(() => {
    if (ready && !me) router.replace(`/${locale}/login`);
  }, [ready, me, locale, router]);

  useEffect(() => {
    if (me) api<{ unread: number }>("/notifications?unread=1").then((r) => setUnread(r.unread ?? 0)).catch(() => undefined);
  }, [me]);

  if (!ready || !me) {
    return (
      <div className="theme-light min-h-screen">
        <p className="p-8 text-slate-500">{t.loading}</p>
      </div>
    );
  }

  if (me.user.must_change_password) return <PasswordGate />;

  const accountsHome = [["expenses", "finance.expense.read"], ["bank", "finance.bank.read"], ["accounts", "finance.ledger.read"], ["vat", "finance.vat.read"], ["payroll", "finance.payroll.read"]].find(([, p]) => can(p))?.[0] ?? "";
  const nav = [
    { href: `/${locale}`, label: t.dashboard, icon: LayoutGrid, show: true },
    { href: `/${locale}/leads`, label: t.leads, icon: Users, show: can("crm.lead.read") },
    { href: `/${locale}/teacher`, label: t.m.nav.myDay, icon: Sun, show: can("academics.daily_log.update") && !can("academics.class.create") },
    { href: `/${locale}/portal`, label: t.m.nav.portal, icon: HeartHandshake, show: can("portal.child.read") },
    { href: `/${locale}/portal/invoices`, label: t.m.portal.invoices, icon: Wallet, show: can("portal.invoice.read") },
    { href: `/${locale}/applications`, label: t.m.nav.admissions, icon: ClipboardList, show: can("admissions.application.read") },
    { href: `/${locale}/students`, label: t.m.nav.students, icon: Baby, show: can("students.student.read") },
    { href: `/${locale}/families`, label: t.m.nav.families, icon: House, show: can("students.family.read") },
    { href: `/${locale}/classes`, label: t.m.nav.classes, icon: Shapes, show: can("academics.class.read") },
    { href: `/${locale}/attendance`, label: t.m.nav.attendance, icon: CalendarCheck, show: can("attendance.student.read") || can("attendance.staff.read") },
    { href: `/${locale}/lesson-plans`, label: t.m.nav.classroom, icon: NotebookPen, show: can("academics.lesson_plan.read") || can("academics.daily_log.read"), also: ["/daily-logs", "/observations"] },
    { href: `/${locale}/staff`, label: t.m.nav.staff, icon: IdCard, show: can("staff.staff.read") || can("staff.leave.read"), also: ["/leave-requests"] },
    { href: `/${locale}/invoices`, label: t.m.nav.fees, icon: Receipt, show: can("finance.invoice.read") || can("finance.payment.read"), also: ["/payments", "/refunds", "/fees"] },
    { href: `/${locale}/${accountsHome}`, label: t.m.acc.nav, icon: Landmark, show: Boolean(accountsHome), also: ["/expenses", "/bank", "/accounts", "/profit-loss", "/vat", "/payroll"] },
    { href: `/${locale}/facility`, label: t.m.nav.facility, icon: Building2, show: can("facility.room.read") },
    { href: `/${locale}/daycare`, label: t.m.nav.daycare, icon: Sunrise, show: can("daycare.enrolment.read") },
    { href: `/${locale}/transport`, label: t.m.nav.transport, icon: Bus, show: can("transport.route.read") },
    { href: `/${locale}/driver`, label: t.m.nav.driver, icon: RouteIcon, show: can("transport.trip.update") && !can("transport.route.read") },
    { href: `/${locale}/${can("communication.message.read") || can("portal.message.read") ? "messages" : "announcements"}`, label: t.m.nav.messages, icon: MessagesSquare, show: can("communication.message.read") || can("portal.message.read") || can("communication.announcement.read"), also: ["/messages", "/announcements"] },
    { href: `/${locale}/settings`, label: t.m.nav.settings, icon: Settings, show: can("tenancy.setting.read") || can("tenancy.school.read") || can("iam.audit_log.read") || can("crm.setting.read") },
    { href: `/${locale}/users`, label: t.users.title, icon: UserCog, show: can("iam.user.read") },
    { href: `/${locale}/reports`, label: t.reports.title, icon: BarChart3, show: can("reports.report.read") },
  ].filter((item) => item.show);
  const isActive = (href: string) => (href === `/${locale}` ? pathname === href || pathname === `${href}/` : pathname.startsWith(href));
  const on = (item: (typeof nav)[number]) =>
    (isActive(item.href) && !nav.some((o) => o !== item && o.href.startsWith(`${item.href}/`) && isActive(o.href))) ||
    ("also" in item && Boolean(item.also?.some((p) => isActive(`/${locale}${p}`))));
  const current = nav.find(on);
  const initials = `${me.user.first_name?.[0] ?? ""}${me.user.last_name?.[0] ?? ""}`.toUpperCase();

  return (
    <div className="theme-light min-h-screen p-3 sm:p-6 lg:p-8">
      <div className="panel-shadow mx-auto flex min-h-[calc(100vh-4rem)] max-w-[1440px] flex-wrap overflow-hidden rounded-[28px] bg-white">
        <nav aria-label={t.dash.menu} className="hidden w-[76px] shrink-0 flex-col items-center gap-2.5 overflow-y-auto border-e border-[#f0eff6] py-7 md:flex">
          <span className="mb-8 flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand text-white" title={me.tenant?.name ?? t.appName}>
            <GraduationCap className="size-5" aria-hidden />
          </span>
          {nav.map((item) => {
            const Icon = item.icon;
            const active = on(item);
            return (
              <Link
                key={item.href}
                href={item.href}
                aria-label={item.label}
                title={item.label}
                aria-current={active ? "page" : undefined}
                className={`flex size-11 shrink-0 items-center justify-center rounded-xl transition ${active ? "bg-teal-50 text-brand" : "text-[#a4a2bb] hover:bg-slate-50 hover:text-[#6b6985]"}`}
              >
                <Icon className="size-5" aria-hidden />
              </Link>
            );
          })}
        </nav>

        <div className="flex min-w-0 flex-[999_1_560px] flex-col">
          <header className="flex flex-wrap items-center gap-3 border-b border-[#f0eff6] px-5 py-4 sm:px-7">
            <span className="me-auto text-sm font-semibold">{current?.label ?? t.dashboard}</span>
            <form
              role="search"
              onSubmit={(e) => {
                e.preventDefault();
                router.push(`/${locale}/leads?search=${encodeURIComponent(query)}`);
              }}
              className={`flex h-10 w-56 items-center gap-2 rounded-xl bg-[#f4f4f9] px-3 text-sm text-[#8a88a6] ${can("crm.lead.read") ? "" : "hidden"}`}
            >
              <label className="sr-only" htmlFor="app-search">{t.dash.searchLeads}</label>
              <input id="app-search" type="search" value={query} onChange={(e) => setQuery(e.target.value)} placeholder={t.dash.searchLeads} className="min-w-0 flex-1 bg-transparent text-[#1f1d3a] outline-none" />
              <Search className="size-4" aria-hidden />
            </form>
            <div className="flex rounded-xl bg-[#f4f4f9] p-1 text-sm" role="group" aria-label="Language">
              {(["en", "ar"] as const).map((lang) => (
                <Link
                  key={lang}
                  href={pathname.replace(/^\/(en|ar)/, `/${lang}`)}
                  className={`rounded-lg px-2.5 py-1 ${locale === lang ? "bg-white font-medium text-[#1f1d3a] shadow-sm" : "text-[#8a88a6]"}`}
                >
                  {lang === "en" ? "EN" : "عربي"}
                </Link>
              ))}
            </div>
            <span className="relative flex size-10 items-center justify-center rounded-xl text-[#6b6985]" title={t.dash.notifications}>
              <Bell className="size-5" aria-label={t.dash.notifications} />
              {unread > 0 && (
                <span className="absolute end-1 top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-[#f0476a] px-1 text-[10px] font-bold text-white">{unread > 9 ? "9+" : unread}</span>
              )}
            </span>
            <Link href={`/${locale}/settings?tab=me`} aria-label={t.m.settings.tabs.me} className="flex size-10 items-center justify-center rounded-full bg-[#1f1d3a] text-[13px] font-semibold text-white" title={`${me.user.first_name} · ${me.tenant?.name ?? ""}`}>
              {initials || "•"}
            </Link>
            <button
              type="button"
              aria-label={t.signOut}
              title={t.signOut}
              onClick={async () => {
                await signOut();
                router.replace(`/${locale}/login`);
              }}
              className="flex size-10 items-center justify-center rounded-xl text-[#8a88a6] hover:bg-slate-50 hover:text-[#1f1d3a]"
            >
              <LogOut className="size-5 rtl:-scale-x-100" aria-hidden />
            </button>
          </header>

          {/* Small screens: the rail's links as a row. */}
          <nav className="flex gap-2 overflow-x-auto px-5 pt-3 md:hidden" aria-label={t.dash.menu}>
            {nav.map((item) => (
              <Link key={item.href} href={item.href} className={`whitespace-nowrap rounded-xl px-3 py-2 text-sm ${on(item) ? "bg-brand text-white" : "bg-[#f4f4f9] text-[#6b6985]"}`}>
                {item.label}
              </Link>
            ))}
          </nav>

          <main className="min-w-0 flex-1 p-5 sm:p-7">{children}</main>
        </div>
      </div>
    </div>
  );
}
