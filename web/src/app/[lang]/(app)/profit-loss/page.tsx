"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { AccountsNav, num } from "@/components/accounts";
import { errorText, field, Label, Notice, PageHeader, secondary, Tabs, useFormat } from "@/components/kit";
import { api } from "@/lib/api";

type Line = { account_id: string; code: string; name_en: string; name_ar: string | null; months: Record<string, string> };
type PL = { months: string[]; income: Line[]; costs: Line[]; total_income: Record<string, string>; total_costs: Record<string, string>; profit: Record<string, string> };
type BsRow = { account_id: string | null; code: string; name_en: string; name_ar: string | null; amount: string };
type BS = { at: string; assets: BsRow[]; liabilities: BsRow[]; equity: BsRow[]; total_assets: string; total_liabilities: string; total_equity: string; balanced: boolean };
type Tab = "pl" | "bs";

export default function ProfitLossPage() {
  const { t, can } = useSession();
  const a = t.m.acc;
  const [tab, setTab] = useState<Tab>("pl");
  if (!can("finance.ledger.read")) return <p className="text-sm text-[#6b6985]">{t.m.common.noAccess}</p>;
  return (
    <div>
      <AccountsNav />
      <PageHeader title={tab === "pl" ? a.tabs.pl : a.balanceSheet} lead={tab === "pl" ? a.plLead : undefined} action={<button type="button" onClick={() => window.print()} className={secondary}>{a.print}</button>} />
      <div className="mb-4 print:hidden"><Tabs<Tab> value={tab} onChange={setTab} tabs={[{ value: "pl", label: a.tabs.pl }, { value: "bs", label: a.balanceSheet }]} /></div>
      {tab === "pl" ? <ProfitLoss /> : <BalanceSheet />}
    </div>
  );
}

function ProfitLoss() {
  const { t, locale } = useSession();
  const a = t.m.acc;
  const f = useFormat();
  const tag = locale === "ar" ? "ar-AE-u-nu-latn" : "en-GB";
  const year = Number(f.today.slice(0, 4));
  const month = Number(f.today.slice(5, 7));
  const start = month >= 9 ? `${year}-09-01` : `${year - 1}-09-01`;
  const [range, setRange] = useState({ from: start, to: f.today });
  const [data, setData] = useState<PL | null>(null);
  const [error, setError] = useState<string | null>(null);
  useEffect(() => {
    api<{ data: PL }>(`/finance-reports/profit-loss?from=${range.from}&to=${range.to}`).then((r) => setData(r.data)).catch((e) => setError(errorText(e, t.m.common.failed)));
  }, [range, t.m.common.failed]);
  const label = (m: string) => new Intl.DateTimeFormat(tag, { month: "short", year: "2-digit", timeZone: "UTC" }).format(new Date(`${m}-15T00:00:00Z`));
  const cells = (values: Record<string, string>, bold = false) => [...(data?.months ?? []), "total"].map((m) => <td key={m} className={`px-3 py-2 text-end tabular-nums ${bold ? "font-semibold" : ""} ${m === "total" ? "bg-[#fbfaff]" : ""}`}>{Math.round(num(values[m])).toLocaleString(tag)}</td>);
  const line = (l: Line) => (
    <tr key={l.account_id} className="border-t border-[#f4f4f9]">
      <td className="sticky start-0 bg-white px-3 py-2"><Link href={`/${locale}/accounts/ledger?id=${l.account_id}`} className="hover:text-brand">{f.name(l.name_en, l.name_ar)}</Link></td>
      {cells(l.months)}
    </tr>
  );
  return (
    <div>
      <div className="mb-4 flex flex-wrap items-end gap-2.5 print:hidden">
        <Label text={a.from}><input type="date" value={range.from} onChange={(e) => setRange({ ...range, from: e.target.value })} className={field} /></Label>
        <Label text={a.to}><input type="date" value={range.to} onChange={(e) => setRange({ ...range, to: e.target.value })} className={field} /></Label>
      </div>
      <Notice error={error} />
      {data && (
        <div className="overflow-x-auto rounded-2xl border border-[#efeef6] bg-white">
          <table className="w-full min-w-[640px] text-sm">
            <thead><tr className="text-xs text-[#6b6985]"><th className="sticky start-0 bg-white px-3 py-2.5 text-start font-medium">AED</th>{data.months.map((m) => <th key={m} className="px-3 py-2.5 text-end font-medium">{label(m)}</th>)}<th className="bg-[#fbfaff] px-3 py-2.5 text-end font-medium">{a.total}</th></tr></thead>
            <tbody>
              <tr className="border-t border-[#efeef6]"><td colSpan={data.months.length + 2} className="px-3 py-2 font-semibold">{a.income}</td></tr>
              {data.income.map(line)}
              <tr className="border-t border-[#efeef6] bg-[#fbfaff]"><td className="sticky start-0 bg-[#fbfaff] px-3 py-2 font-semibold">{a.totalIncome}</td>{cells(data.total_income, true)}</tr>
              <tr className="border-t border-[#efeef6]"><td colSpan={data.months.length + 2} className="px-3 py-2 font-semibold">{a.costs}</td></tr>
              {data.costs.map(line)}
              <tr className="border-t border-[#efeef6] bg-[#fbfaff]"><td className="sticky start-0 bg-[#fbfaff] px-3 py-2 font-semibold">{a.totalCosts}</td>{cells(data.total_costs, true)}</tr>
              <tr className="border-t-2 border-[#e4e3ee]"><td className="sticky start-0 bg-white px-3 py-2.5 font-semibold">{a.profit}</td>{[...data.months, "total"].map((m) => <td key={m} className={`px-3 py-2.5 text-end font-semibold tabular-nums ${num(data.profit[m]) < 0 ? "text-[#c0264a]" : "text-[#177a70]"}`}>{Math.round(num(data.profit[m])).toLocaleString(tag)}</td>)}</tr>
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
}

function BalanceSheet() {
  const { t } = useSession();
  const a = t.m.acc;
  const f = useFormat();
  const [at, setAt] = useState(f.today);
  const [data, setData] = useState<BS | null>(null);
  const [error, setError] = useState<string | null>(null);
  useEffect(() => {
    api<{ data: BS }>(`/finance-reports/balance-sheet?at=${at}`).then((r) => setData(r.data)).catch((e) => setError(errorText(e, t.m.common.failed)));
  }, [at, t.m.common.failed]);
  const group = (title: string, rows: BsRow[], totalLabel: string, value: string) => (
    <>
      <tr className="border-t border-[#efeef6]"><td colSpan={2} className="px-4 py-2 font-semibold">{title}</td></tr>
      {rows.map((r) => <tr key={r.account_id ?? r.name_en} className="border-t border-[#f4f4f9]"><td className="px-6 py-1.5">{r.code && <span className="me-2 text-xs text-[#8a88a6]" dir="ltr">{r.code}</span>}{f.name(r.name_en, r.name_ar)}</td><td className="px-4 py-1.5 text-end tabular-nums">{f.money(r.amount)}</td></tr>)}
      <tr className="border-t border-[#efeef6] bg-[#fbfaff]"><td className="px-4 py-2 font-semibold">{totalLabel}</td><td className="px-4 py-2 text-end font-semibold tabular-nums">{f.money(value)}</td></tr>
    </>
  );
  return (
    <div>
      <div className="mb-4 print:hidden"><Label text={a.bsAt}><input type="date" value={at} onChange={(e) => setAt(e.target.value)} className={field} /></Label></div>
      <Notice error={error} />
      {data && (
        <div className="grid gap-4 lg:grid-cols-2">
          <div className="overflow-hidden rounded-2xl border border-[#efeef6] bg-white"><table className="w-full text-sm"><tbody>{group(a.assets, data.assets, a.totalAssets, data.total_assets)}</tbody></table></div>
          <div className="overflow-hidden rounded-2xl border border-[#efeef6] bg-white">
            <table className="w-full text-sm"><tbody>
              {group(a.liabilities, data.liabilities, a.liabilities, data.total_liabilities)}
              {group(a.equity, data.equity, a.equity, data.total_equity)}
              <tr className="border-t-2 border-[#e4e3ee]"><td className="px-4 py-2.5 font-semibold">{a.totalLiabEq}</td><td className="px-4 py-2.5 text-end font-semibold tabular-nums">{f.money(num(data.total_liabilities) + num(data.total_equity))}</td></tr>
            </tbody></table>
          </div>
        </div>
      )}
    </div>
  );
}
