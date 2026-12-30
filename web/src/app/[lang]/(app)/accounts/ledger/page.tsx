"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { AccountsNav, num, type LedgerAccount } from "@/components/accounts";
import { field, Label, PageHeader, Pill, useFormat } from "@/components/kit";
import { api } from "@/lib/api";

type Line = { id: string; date: string; debit: string; credit: string; memo: string | null; detail: string | null; entry_no: string | null; source_type: string | null; source_id: string | null; balance: string; matched: boolean };
type Ledger = { account: LedgerAccount; opening: string; closing: string; lines: Line[] };

const LINK: Record<string, string> = { invoice: "/invoices/view?id=", payment: "/payments?id=", refund: "/refunds", expense: "/expenses", payroll: "/payroll/run?id=", bank: "/bank" };

export default function LedgerPage() {
  const { t, can, locale } = useSession();
  const a = t.m.acc;
  const f = useFormat();
  const id = useSearchParams().get("id") ?? "";
  const year = f.today.slice(0, 4);
  const [range, setRange] = useState({ from: `${year}-01-01`, to: f.today });
  const [data, setData] = useState<Ledger | null>(null);
  useEffect(() => {
    if (!id || !range.from || !range.to) return;
    api<{ data: Ledger }>(`/ledger-accounts/${id}/ledger?from=${range.from}&to=${range.to}`).then((r) => setData(r.data)).catch(() => setData(null));
  }, [id, range]);
  if (!can("finance.ledger.read")) return <p className="text-sm text-[#6b6985]">{t.m.common.noAccess}</p>;
  const link = (l: Line) => (l.source_type && LINK[l.source_type] ? `/${locale}${LINK[l.source_type]}${LINK[l.source_type].endsWith("=") ? l.source_id : ""}` : null);
  return (
    <div>
      <AccountsNav />
      <PageHeader title={data ? a.ledgerOf.replace("{name}", `${data.account.code} ${f.name(data.account.name_en, data.account.name_ar)}`) : a.ledger} back={{ href: `/${locale}/accounts`, label: a.tabs.accounts }} />
      <div className="mb-4 flex flex-wrap items-end gap-2.5">
        <Label text={a.from}><input type="date" value={range.from} onChange={(e) => setRange({ ...range, from: e.target.value })} className={field} /></Label>
        <Label text={a.to}><input type="date" value={range.to} onChange={(e) => setRange({ ...range, to: e.target.value })} className={field} /></Label>
      </div>
      {data && (
        <div className="overflow-x-auto rounded-2xl border border-[#efeef6] bg-white">
          <table className="w-full min-w-[640px] text-sm">
            <thead><tr className="text-xs text-[#6b6985]"><th className="px-4 py-2.5 text-start font-medium">{a.date}</th><th className="px-4 py-2.5 text-start font-medium">{a.detail}</th><th className="px-4 py-2.5 text-end font-medium">{a.debit}</th><th className="px-4 py-2.5 text-end font-medium">{a.credit}</th><th className="px-4 py-2.5 text-end font-medium">{a.balance}</th></tr></thead>
            <tbody>
              <tr className="border-t border-[#efeef6] bg-[#fbfaff]"><td className="px-4 py-2">{f.date(range.from)}</td><td className="px-4 py-2 font-semibold">{a.opening}</td><td /><td /><td className="px-4 py-2 text-end font-semibold tabular-nums">{f.money(data.opening)}</td></tr>
              {data.lines.length === 0 && <tr><td colSpan={5} className="px-4 py-5 text-[#8a88a6]">{a.noLines}</td></tr>}
              {data.lines.map((l) => {
                const href = link(l);
                return (
                  <tr key={l.id} className="border-t border-[#f4f4f9]">
                    <td className="px-4 py-2 whitespace-nowrap">{f.date(l.date)}</td>
                    <td className="px-4 py-2">
                      {href ? <Link href={href} className="hover:text-brand"><bdi>{l.detail}</bdi></Link> : <bdi>{l.detail}</bdi>}
                      {l.memo && <span className="text-[#8a88a6]"> · {l.memo}</span>}
                      {l.entry_no && <span className="ms-1 text-xs text-[#8a88a6]" dir="ltr">{l.entry_no}</span>}
                      {l.matched && <span className="ms-2"><Pill label={a.matched} tone="green" /></span>}
                    </td>
                    <td className="px-4 py-2 text-end tabular-nums">{num(l.debit) ? f.money(l.debit) : ""}</td>
                    <td className="px-4 py-2 text-end tabular-nums">{num(l.credit) ? f.money(l.credit) : ""}</td>
                    <td className="px-4 py-2 text-end tabular-nums">{f.money(l.balance)}</td>
                  </tr>
                );
              })}
              <tr className="border-t border-[#efeef6] bg-[#fbfaff]"><td className="px-4 py-2">{f.date(range.to)}</td><td className="px-4 py-2 font-semibold">{a.closing}</td><td /><td /><td className="px-4 py-2 text-end font-semibold tabular-nums">{f.money(data.closing)}</td></tr>
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
}
