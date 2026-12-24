"use client";

import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect } from "react";
import { BarChart3, Languages, LayoutDashboard, LogOut, Sparkles, Users } from "lucide-react";
import { useSession } from "./AppProviders";

/** Signed-in layout: navigation, language switch and sign-out. Sends signed-out users to the login page. */
export function AppShell({ children }: { children: React.ReactNode }) {
  const { locale, t, me, ready, can, signOut } = useSession();
  const router = useRouter();
  const pathname = usePathname();
  const other = locale === "ar" ? "en" : "ar";

  useEffect(() => {
    if (ready && !me) router.replace(`/${locale}/login`);
  }, [ready, me, locale, router]);

  if (!ready || !me) {
    return (
      <div className="theme-vision min-h-screen">
        <p className="p-8 text-slate-500">{t.loading}</p>
      </div>
    );
  }

  const nav = [
    { href: `/${locale}`, label: t.dashboard, icon: LayoutDashboard, show: true },
    { href: `/${locale}/leads`, label: t.leads, icon: Users, show: can("crm.lead.read") },
    { href: `/${locale}/reports`, label: t.reports.title, icon: BarChart3, show: can("reports.report.read") },
  ];
  const isActive = (href: string) =>
    href === `/${locale}` ? pathname === href || pathname === `${href}/` : pathname.startsWith(href);
  const current = nav.find((item) => isActive(item.href));

  return (
    <div className="theme-vision flex min-h-screen">
      <aside className="m-4 hidden w-64 shrink-0 flex-col rounded-xl bg-surface p-5 md:flex">
        <p className="mb-6 flex items-center gap-2 border-b border-slate-200 pb-6 text-sm font-semibold uppercase tracking-widest">
          <Sparkles className="size-4 text-teal-400" aria-hidden />
          {t.appName}
        </p>
        <nav className="flex flex-col gap-1">
          {nav
            .filter((item) => item.show)
            .map((item) => {
              const active = isActive(item.href);
              const Icon = item.icon;
              return (
                <Link
                  key={item.href}
                  href={item.href}
                  className={`flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm ${active ? "bg-slate-100 font-medium text-slate-900" : "text-slate-600 hover:bg-slate-50"}`}
                >
                  <span className={`flex size-8 items-center justify-center rounded-xl ${active ? "bg-brand text-white" : "bg-[#1a1f37] text-teal-400"}`}>
                    <Icon className="size-4" aria-hidden />
                  </span>
                  {item.label}
                </Link>
              );
            })}
        </nav>
      </aside>

      <div className="flex min-w-0 flex-1 flex-col">
        <header className="mx-4 mt-4 flex flex-wrap items-center gap-4 px-2 py-3 text-sm md:ms-0">
          <div className="me-auto">
            <p className="text-xs text-slate-500">{t.appName}</p>
            <p className="font-semibold">{current?.label ?? t.dashboard}</p>
          </div>
          <span className="text-slate-500">
            {me.user.first_name} · {me.tenant?.name}
          </span>
          <Link href={pathname.replace(/^\/(en|ar)/, `/${other}`)} className="flex items-center gap-1 text-slate-500 hover:text-slate-900">
            <Languages className="size-4" aria-hidden />
            {t.language}
          </Link>
          <button
            type="button"
            onClick={async () => {
              await signOut();
              router.replace(`/${locale}/login`);
            }}
            className="flex items-center gap-1 text-slate-500 hover:text-slate-900"
          >
            <LogOut className="size-4 rtl:-scale-x-100" aria-hidden />
            {t.signOut}
          </button>
        </header>
        {/* Small screens: the same links as the sidebar, in a row. */}
        <nav className="mx-4 flex gap-2 overflow-x-auto md:hidden">
          {nav
            .filter((item) => item.show)
            .map((item) => (
              <Link key={item.href} href={item.href} className={`whitespace-nowrap rounded-xl px-3 py-2 text-sm ${isActive(item.href) ? "bg-brand text-white" : "bg-surface text-slate-600"}`}>
                {item.label}
              </Link>
            ))}
        </nav>
        <main className="p-4 md:ps-0">{children}</main>
      </div>
    </div>
  );
}
