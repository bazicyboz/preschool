"use client";

import Link from "next/link";
import { useEffect, useMemo, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { AccountsNav, num } from "@/components/accounts";
import { errorText, field, Label, Notice, PageHeader, secondary, useFormat } from "@/components/kit";
import { api, download } from "@/lib/api";

type Doc = { type: string; id: string; no: string; date: string; amount: string; vat: string; name?: string | null };
type Box = { label: string; amount: string; vat: string; docs: Doc[] };
type Vat = { from: string; to: string; sales: Record<string, Box>; total_sales: { amount: string; vat: string }; purchases: Record<string, Box>; total_purchases: { amount: string; vat: string }; vat_due: string; vat_recoverable: string; net_vat: string; no_vat_set: Box };

/** The last eight calendar quarters, newest first. */
function quarters(today: string): { label: string; from: string; to: string }[] {
  const out = [];
  let y = Number(today.slice(0, 4));
  let q = Math.floor((Number(today.slice(5, 7)) - 1) / 3);
  for (let i = 0; i < 8; i++) {
    const start = q * 3 + 1;
    const end = new Date(Date.UTC(y, start + 2, 0)).getUTCDate();
    out.push({ label: `Q${q + 1} ${y}`, from: `${y}-${String(start).padStart(2, "0")}-01`, to: `${y}-${String(start + 2).padStart(2, "0")}-${end}` });
    q -= 1;
    if (q < 0) { q = 3; y -= 1; }
  }
  return out;
}

const LINK: Record<string, string> = { invoice: "/invoices/view?id=", expense: "/expenses", refund: "/refunds" };

export default function VatPage() {
  const { t, can, locale } = useSession();
  const a = t.m.acc;
  const f = useFormat();
  const options = useMemo(() => quarters(f.today), [f.today]);
  const [range, setRange] = useState({ from: options[1].from, to: options[1].to });
  const [vat, setVat] = useState<Vat | null>(null);
  const [open, setOpen] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  useEffect(() => {
    api<{ data: Vat }>(`/finance-reports/vat-return?from=${range.from}&to=${range.to}`).then((r) => setVat(r.data)).catch((e) => setError(errorText(e, t.m.common.failed)));
  }, [range, t.m.common.failed]);
  if (!can("finance.vat.read")) return <p className="text-sm text-[#6b6985]">{t.m.common.noAccess}</p>;

  const row = (key: string, box: Box) => (
    <tbody key={key}>
      <tr className="cursor-pointer border-t border-[#f4f4f9] hover:bg-[#fafaff]" onClick={() => setOpen(open === key ? null : key)}>
        <td className="px-4 py-2">{box.label}{box.docs.length > 0 && <span className="ms-2 text-xs text-brand">{box.docs.length}</span>}</td>
        <td className="px-4 py-2 text-end tabular-nums">{f.money(box.amount)}</td>
        <td className="px-4 py-2 text-end tabular-nums">{f.money(box.vat)}</td>
      </tr>
      {open === key && box.docs.map((d) => (
        <tr key={d.id} className="bg-[#fbfaff] text-[13px]">
          <td className="px-6 py-1.5">{LINK[d.type] ? <Link href={`/${locale}${LINK[d.type]}${LINK[d.type].endsWith("=") ? d.id : ""}`} className="text-brand" dir="ltr">{d.no}</Link> : d.no} · {f.date(d.date)}{d.name ? ` · ${d.name}` : ""}</td>
          <td className="px-4 py-1.5 text-end tabular-nums">{f.money(d.amount)}</td>
          <td className="px-4 py-1.5 text-end tabular-nums">{f.money(d.vat)}</td>
        </tr>
      ))}
    </tbody>
  );
  const total = (label: string, v: { amount: string; vat: string } | string) => (
    <tbody><tr className="border-t border-[#efeef6] bg-[#fbfaff] font-semibold"><td className="px-4 py-2">{label}</td><td className="px-4 py-2 text-end tabular-nums">{typeof v === "string" ? "" : f.money(v.amount)}</td><td className="px-4 py-2 text-end tabular-nums">{f.money(typeof v === "string" ? v : v.vat)}</td></tr></tbody>
  );
  const head = (label: string) => <thead><tr className="text-xs text-[#6b6985]"><th className="px-4 py-2.5 text-start font-medium">{label}</th><th className="px-4 py-2.5 text-end font-medium">{a.amount}</th><th className="px-4 py-2.5 text-end font-medium">{a.vat}</th></tr></thead>;

  return (
    <div>
      <AccountsNav />
      <PageHeader title={a.tabs.vat} lead={a.vatLead} action={<button type="button" onClick={() => download(`/finance-reports/vat-return/export?from=${range.from}&to=${range.to}`, "vat-return.csv").catch((e) => setError(errorText(e, t.m.common.failed)))} className={secondary}>{a.download}</button>} />
      <div className="mb-4 flex flex-wrap items-end gap-2.5">
        <Label text={a.quarters}>
          <select value={options.find((o) => o.from === range.from && o.to === range.to)?.label ?? ""} onChange={(e) => { const o = options.find((x) => x.label === e.target.value); if (o) setRange({ from: o.from, to: o.to }); }} className={field}>
            <option value="">—</option>
            {options.map((o) => <option key={o.label} value={o.label}>{o.label}</option>)}
          </select>
        </Label>
        <Label text={a.from}><input type="date" value={range.from} onChange={(e) => setRange({ ...range, from: e.target.value })} className={field} /></Label>
        <Label text={a.to}><input type="date" value={range.to} onChange={(e) => setRange({ ...range, to: e.target.value })} className={field} /></Label>
      </div>
      <Notice error={error} />
      {vat && (
        <>
          {vat.no_vat_set.docs.length > 0 && <div className="mb-3 rounded-xl border border-[#f1e2b8] bg-[#fff8e6] p-3 text-sm">{a.noVatSet.replace("{n}", String(vat.no_vat_set.docs.length)).replace("{a}", f.money(vat.no_vat_set.amount))}</div>}
          <div className="grid gap-4 lg:grid-cols-2">
            <div className="overflow-x-auto rounded-2xl border border-[#efeef6] bg-white">
              <table className="w-full text-sm">
                {head(a.sales)}
                {Object.entries(vat.sales).map(([k, b]) => row(k, b))}
                {total(a.box8, vat.total_sales)}
              </table>
            </div>
            <div className="overflow-x-auto rounded-2xl border border-[#efeef6] bg-white">
              <table className="w-full text-sm">
                {head(a.purchases)}
                {Object.entries(vat.purchases).map(([k, b]) => row(`p${k}`, b))}
                {total(a.box11, vat.total_purchases)}
                {total(a.box12, vat.vat_due)}
                {total(a.box13, vat.vat_recoverable)}
                {total(num(vat.net_vat) >= 0 ? a.box14Pay : a.box14Back, String(Math.abs(num(vat.net_vat))))}
              </table>
            </div>
          </div>
          <p className="mt-3 text-xs text-[#6b6985]">{a.vatNote}</p>
        </>
      )}
    </div>
  );
}
