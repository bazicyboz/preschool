"use client";

import { useRouter, useSearchParams } from "next/navigation";
import { useCallback, useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { AccountsNav, isMoney, monthName, num, RUN_TONE, type BankAccount } from "@/components/accounts";
import { errorText, field, Label, Notice, PageHeader, Pill, primary, quiet, secondary, useFormat } from "@/components/kit";
import { api, download, openPage } from "@/lib/api";

type Line = {
  id: string; staff_id: string; basic: string; housing: string; transport: string; other_allowance: string; gross: string; days_worked: string; unpaid_days: string; unpaid_deduction: string;
  advance_deduction: string; other_deduction: string; addition: string; net: string; pay_method: "BANK" | "CASH"; note: string | null; has_iban: boolean;
  staff?: { employee_no: string; first_name_en: string; last_name_en: string | null; first_name_ar: string | null; last_name_ar: string | null; designation: string } | null;
};
type Run = { id: string; month: string; status: keyof typeof RUN_TONE; gross_total: string; deduction_total: string; net_total: string; approved_at: string | null; paid_on: string | null; bank_account_id: string | null; lines: Line[]; by_bank: string; in_cash: string };
type Edit = Partial<Record<"unpaid_days" | "advance_deduction" | "other_deduction" | "addition" | "note", string>>;

export default function PayrollRunPage() {
  const { t, can, locale } = useSession();
  const a = t.m.acc;
  const f = useFormat();
  const router = useRouter();
  const id = useSearchParams().get("id") ?? "";
  const [run, setRun] = useState<Run | null>(null);
  const [edits, setEdits] = useState<Record<string, Edit>>({});
  const [banks, setBanks] = useState<BankAccount[]>([]);
  const [paying, setPaying] = useState(false);
  const [pay, setPay] = useState({ paid_on: f.today, bank_account_id: "" });
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    if (id) api<{ data: Run }>(`/payroll-runs/${id}`).then((r) => setRun(r.data)).catch((e) => setError(errorText(e, t.m.common.failed)));
    if (can("finance.bank.read")) api<{ data: BankAccount[] }>("/bank-accounts").then((r) => { setBanks(r.data); setPay((p) => ({ ...p, bank_account_id: r.data.find((b) => b.kind === "BANK")?.id ?? "" })); }).catch(() => undefined);
  }, [id, can, t.m.common.failed]);

  const act = useCallback((path: string, init: RequestInit = { method: "POST" }) => {
    setBusy(true);
    setError(null);
    return api<{ data: Run }>(path, init).then((r) => { setRun(r.data); return r.data; }).catch((e) => { setError(errorText(e, t.m.common.failed)); return null; }).finally(() => setBusy(false));
  }, [t.m.common.failed]);

  if (!can("finance.payroll.read")) return <p className="text-sm text-[#6b6985]">{t.m.common.noAccess}</p>;
  if (!run) return <div><AccountsNav /><Notice error={error} /></div>;

  const draft = run.status === "DRAFT" && can("finance.payroll.create");
  const name = (l: Line) => f.name(`${l.staff?.first_name_en ?? ""} ${l.staff?.last_name_en ?? ""}`, l.staff?.first_name_ar ? `${l.staff.first_name_ar} ${l.staff.last_name_ar ?? ""}` : null);
  const value = (l: Line, k: keyof Edit) => edits[l.id]?.[k] ?? (k === "note" ? l.note ?? "" : String(num(l[k])));
  const set = (l: Line, k: keyof Edit, v: string) => setEdits((e) => ({ ...e, [l.id]: { ...e[l.id], [k]: v } }));
  const saveLine = (l: Line) => {
    const e = edits[l.id];
    if (!e) return;
    const body: Record<string, string | null> = {};
    for (const [k, v] of Object.entries(e)) body[k] = k === "note" ? (v || null) : (v || "0");
    if (Object.entries(body).some(([k, v]) => k !== "note" && k !== "unpaid_days" && !isMoney(String(v)))) return;
    act(`/payroll-lines/${l.id}`, { method: "PATCH", body: JSON.stringify(body) }).then((r) => r && setEdits((x) => { const n = { ...x }; delete n[l.id]; return n; }));
  };
  const approve = () => window.confirm(a.approveConfirm.replace("{m}", monthName(run.month, locale)).replace("{total}", f.money(run.net_total))) && act(`/payroll-runs/${run.id}/approve`);
  const remove = () => {
    if (!window.confirm(a.deleteRunConfirm.replace("{m}", monthName(run.month, locale)))) return;
    api(`/payroll-runs/${run.id}`, { method: "DELETE" }).then(() => router.push(`/${locale}/payroll`)).catch((e) => setError(errorText(e, t.m.common.failed)));
  };
  const input = (l: Line, k: keyof Edit, w = "w-20") => (
    <input dir="ltr" inputMode="decimal" value={value(l, k)} disabled={!draft} onChange={(e) => set(l, k, e.target.value)} onBlur={() => saveLine(l)} onKeyDown={(e) => e.key === "Enter" && saveLine(l)} className={`h-8 ${w} rounded-lg border border-[#e4e3ee] bg-white px-2 text-end text-[13px] tabular-nums disabled:border-transparent disabled:bg-transparent`} />
  );

  return (
    <div>
      <AccountsNav />
      <PageHeader title={a.runFor.replace("{m}", monthName(run.month, locale))} back={{ href: `/${locale}/payroll`, label: a.tabs.payroll }} />
      <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div className="rounded-2xl border border-[#efeef6] bg-white p-4"><div className="text-xs text-[#6b6985]">{a.gross}</div><div className="mt-1 text-lg font-semibold tabular-nums">{f.money(run.gross_total)}</div><div className="text-xs text-[#8a88a6]">{a.staffCount.replace("{n}", String(run.lines.length))}</div></div>
        <div className="rounded-2xl border border-[#efeef6] bg-white p-4"><div className="text-xs text-[#6b6985]">{a.deductions}</div><div className="mt-1 text-lg font-semibold tabular-nums">{f.money(run.deduction_total)}</div></div>
        <div className="rounded-2xl border border-[#efeef6] bg-white p-4"><div className="text-xs text-[#6b6985]">{a.toPay}</div><div className="mt-1 text-lg font-semibold tabular-nums">{f.money(run.net_total)}</div><div className="text-xs text-[#8a88a6]">{a.byBankCash.replace("{b}", f.money(run.by_bank)).replace("{c}", f.money(run.in_cash))}</div></div>
        <div className="rounded-2xl border border-[#efeef6] bg-white p-4"><div className="text-xs text-[#6b6985]">{a.status}</div><div className="mt-1.5"><Pill label={a.runStatuses[run.status]} tone={RUN_TONE[run.status]} /></div><div className="mt-1 text-xs text-[#8a88a6]">{run.paid_on ? a.paidOnDate.replace("{d}", f.date(run.paid_on)) : run.approved_at ? a.approvedBy.replace("{d}", f.date(run.approved_at)) : ""}</div></div>
      </div>
      <div className="mb-3 flex flex-wrap gap-2">
        {draft && <button type="button" disabled={busy} onClick={() => act(`/payroll-runs/${run.id}/refresh`)} className={secondary}>{a.refresh}</button>}
        {run.status === "DRAFT" && can("finance.payroll.approve") && <button type="button" disabled={busy || Object.keys(edits).length > 0} onClick={approve} className={primary}>{a.approve}</button>}
        {run.status !== "DRAFT" && can("finance.payroll.approve") && num(run.by_bank) > 0 && <button type="button" onClick={() => download(`/payroll-runs/${run.id}/wps`, `salaries-${run.month}.SIF`).catch((e) => setError(errorText(e, t.m.common.failed)))} className={secondary}>{a.wps}</button>}
        {run.status === "APPROVED" && can("finance.payroll.approve") && !paying && <button type="button" onClick={() => setPaying(true)} className={primary}>{a.markPaid}</button>}
        {draft && <button type="button" onClick={remove} className="text-sm text-[#c0264a]">{a.deleteRun}</button>}
      </div>
      {paying && (
        <div className="mb-3 flex max-w-xl flex-col gap-2.5 rounded-2xl border border-[#d9d5f5] bg-[#fbfaff] p-3">
          <p className="text-[13px] font-semibold">{a.paidTitle}</p>
          <p className="text-xs text-[#6b6985]">{a.paidHint}</p>
          <div className="grid grid-cols-2 gap-2.5">
            <Label text={a.paidFrom}><select value={pay.bank_account_id} onChange={(e) => setPay({ ...pay, bank_account_id: e.target.value })} className={field}>{banks.filter((b) => b.is_active && b.kind !== "CARD").map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></Label>
            <Label text={a.paidOn}><input type="date" value={pay.paid_on} onChange={(e) => setPay({ ...pay, paid_on: e.target.value })} className={field} /></Label>
          </div>
          <div className="flex gap-2"><button type="button" disabled={busy || !pay.bank_account_id} onClick={() => act(`/payroll-runs/${run.id}/paid`, { method: "POST", body: JSON.stringify(pay) }).then((r) => r && setPaying(false))} className={primary}>{a.markPaid}</button><button type="button" onClick={() => setPaying(false)} className={quiet}>{t.cancel}</button></div>
        </div>
      )}
      {run.status !== "DRAFT" && num(run.by_bank) > 0 && <p className="mb-3 text-xs text-[#6b6985]">{a.wpsHint}</p>}
      <Notice error={error} />
      <div className="overflow-x-auto rounded-2xl border border-[#efeef6] bg-white">
        <table className="w-full min-w-[980px] text-sm">
          <thead><tr className="text-xs text-[#6b6985]">
            {[a.staff, a.gross, a.daysPaid, a.unpaidDays, a.unpaid, a.advance, a.otherDeduction, a.addition, a.net, a.payMethod, ""].map((h, i) => <th key={i} className={`px-3 py-2.5 font-medium ${i === 0 || i >= 9 ? "text-start" : "text-end"}`}>{h}</th>)}
          </tr></thead>
          <tbody>
            {run.lines.map((l) => (
              <tr key={l.id} className="border-t border-[#f4f4f9] align-middle">
                <td className="px-3 py-2"><bdi className="font-semibold">{name(l)}</bdi><div className="text-xs text-[#8a88a6]">{l.staff?.designation}</div></td>
                <td className="px-3 py-2 text-end tabular-nums">{f.money(l.gross)}</td>
                <td className="px-3 py-2 text-end tabular-nums">{num(l.days_worked)}</td>
                <td className="px-3 py-2 text-end">{input(l, "unpaid_days", "w-14")}</td>
                <td className="px-3 py-2 text-end tabular-nums">{f.money(l.unpaid_deduction)}</td>
                <td className="px-3 py-2 text-end">{input(l, "advance_deduction")}</td>
                <td className="px-3 py-2 text-end">{input(l, "other_deduction")}</td>
                <td className="px-3 py-2 text-end">{input(l, "addition")}</td>
                <td className="px-3 py-2 text-end font-semibold tabular-nums">{f.money(l.net)}</td>
                <td className="px-3 py-2">{a.payMethods[l.pay_method]}{l.pay_method === "BANK" && !l.has_iban && <div><Pill label={a.iban} tone="red" /></div>}</td>
                <td className="px-3 py-2"><button type="button" onClick={() => openPage(`/payroll-lines/${l.id}/payslip`).catch((e) => setError(errorText(e, t.m.common.failed)))} className="text-xs font-semibold text-brand">{a.payslip}</button></td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
      <p className="mt-2 text-xs text-[#8a88a6]">{a.leaveNote}</p>
    </div>
  );
}
