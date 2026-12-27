"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useSession } from "@/components/AppProviders";

/** Links between the fee screens: invoices, payments, refunds, setup. */
export function FeesNav() {
  const { t, locale, can } = useSession();
  const fe = t.m.fees;
  const pathname = usePathname();
  const links = [
    { href: "/invoices", label: fe.invoices, show: can("finance.invoice.read") },
    { href: "/payments", label: fe.payments, show: can("finance.payment.read") },
    { href: "/refunds", label: fe.refunds, show: can("finance.refund.read") },
    { href: "/fees", label: fe.setup, show: can("finance.fee_structure.read") },
  ].filter((l) => l.show);
  return (
    <nav aria-label={t.m.nav.fees} className="mb-4 flex flex-wrap gap-2">
      {links.map((l) => {
        const active = pathname.startsWith(`/${locale}${l.href}`);
        return (
          <Link key={l.href} href={`/${locale}${l.href}`} aria-current={active ? "page" : undefined} className={`rounded-full px-3.5 py-1.5 text-[13px] font-semibold ${active ? "bg-[#1f1d3a] text-white" : "bg-[#f4f4f9] text-[#4b4966] hover:bg-[#ecebf5]"}`}>
            {l.label}
          </Link>
        );
      })}
    </nav>
  );
}
