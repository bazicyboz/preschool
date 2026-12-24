"use client";

import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect } from "react";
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
    return <p className="p-8 text-slate-500">{t.loading}</p>;
  }

  const nav = [
    { href: `/${locale}`, label: t.dashboard, show: true },
    { href: `/${locale}/leads`, label: t.leads, show: can("crm.lead.read") },
    { href: `/${locale}/reports`, label: t.reports.title, show: can("reports.report.read") },
  ];

  return (
    <div className="flex min-h-screen bg-slate-50">
      <aside className="w-60 shrink-0 border-e border-slate-200 bg-white p-4">
        <p className="mb-6 text-lg font-semibold text-teal-700">{t.appName}</p>
        <nav className="flex flex-col gap-1">
          {nav
            .filter((item) => item.show)
            .map((item) => (
              <Link
                key={item.href}
                href={item.href}
                className={`rounded-md px-3 py-2 text-sm ${pathname === item.href ? "bg-teal-50 font-medium text-teal-800" : "text-slate-700 hover:bg-slate-100"}`}
              >
                {item.label}
              </Link>
            ))}
        </nav>
      </aside>
      <div className="flex min-w-0 flex-1 flex-col">
        <header className="flex items-center justify-end gap-4 border-b border-slate-200 bg-white px-6 py-3 text-sm">
          <span className="text-slate-600">
            {me.user.first_name} · {me.tenant?.name}
          </span>
          <Link href={pathname.replace(/^\/(en|ar)/, `/${other}`)} className="text-teal-700 hover:underline">
            {t.language}
          </Link>
          <button
            type="button"
            onClick={async () => {
              await signOut();
              router.replace(`/${locale}/login`);
            }}
            className="rounded-md border border-slate-300 px-3 py-1 text-slate-700 hover:bg-slate-100"
          >
            {t.signOut}
          </button>
        </header>
        <main className="p-6">{children}</main>
      </div>
    </div>
  );
}
