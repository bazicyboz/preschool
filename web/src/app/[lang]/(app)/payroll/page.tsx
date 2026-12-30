"use client";

import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { AccountsNav, isMoney, monthName, num, RUN_TONE } from "@/components/accounts";
import { Card, Drawer, errorText, field, Label, Notice, PageHeader, Pill, primary, Table, Tabs, useFormat } from "@/components/kit";
import { api } from "@/lib/api";

type Run = { id: string; month: string; status: keyof typeof RUN_TONE; gross_total: string; deduction_total: string; net_total: string; lines_count: number; paid_on: string | null };
type Salary = { basic: string; housing: string; transport: string; other_allowance: string; pay_method: "BANK" | "CASH"; iban: string | null; bank_routing_code: string | null; labour_personal_no: string | null };
type StaffRow = { id: string; employee_no: string; first_name_en: string; last_name_en: string | null; first_name_ar: string | null; last_name_ar: string | null; designation: string; join_date: string; salary: Salary | null; monthly: string | null; end_of_service: string | null };
type Tab = "runs" | "setup" | "wps";

export default function PayrollPage() {
  const { t, can } = useSession();
  const a = t.m.acc;
  const [tab, setTab] = useState<Tab>("runs");
  if (!can("finance.payroll.read")) return <p className="text-sm text-[#6b6985]">{t.m.common.noAccess}</p>;
  return (
    <div>
      <AccountsNav />
      <PageHeader title={a.tabs.payroll} lead={a.payrollLead} />
      <div className="mb-4"><Tabs<Tab> value={tab} onChange={setTab} tabs={[{ value: "runs", label: a.runs }, { value: "setup", label: a.salarySetup }, ...(can("finance.payroll.approve") ? [{ value: "wps" as Tab, label: a.wpsSettings }] : [])]} /></div>
      {tab === "runs" && <Runs />}
      {tab === "setup" && <Setup />}
      {tab === "wps" && <WpsSettings />}
    </div>
  );
}

function Runs() {
  const { t, can, me, locale } = useSession();
  const a = t.m.acc;
  const f = useFormat();
  const router = useRouter();
  const school = me?.schools[0]?.id ?? "";
  const [rows, setRows] = useState<Run[] | null>(null);
  const [month, setMonth] = useState(f.today.slice(0, 7));
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  useEffect(() => {
    if (school) api<{ data: Run[] }>(`/payroll-runs?school_id=${school}`).then((r) => setRows(r.data)).catch(() => setRows([]));
  }, [school]);
  const start = () => {
    setBusy(true);
    setError(null);
    api<{ data: Run }>("/payroll-runs", { method: "POST", body: JSON.stringify({ school_id: school, month }) })
      .then((r) => router.push(`/${locale}/payroll/run?id=${r.data.id}`))
      .catch((e) => setError(errorText(e, t.m.common.failed)))
      .finally(() => setBusy(false));
  };
  return (
    <div>
      {can("finance.payroll.create") && (
        <div className="mb-4 flex flex-wrap items-end gap-2.5">
          <Label text={a.month}><input type="month" value={month} onChange={(e) => setMonth(e.target.value)} className={field} /></Label>
          <button type="button" onClick={start} disabled={busy || !month} className={primary}>{a.newRun}</button>
        </div>
      )}
      <Notice error={error} />
      <Table<Run>
        rows={rows}
        rowKey={(r) => r.id}
        empty={a.noRuns}
        onRow={(r) => router.push(`/${locale}/payroll/run?id=${r.id}`)}
        columns={[
          { label: a.month, cell: (r) => <span className="font-semibold">{monthName(r.month, locale)}</span> },
          { label: a.staff, cell: (r) => a.staffCount.replace("{n}", String(r.lines_count)) },
          { label: a.gross, className: "text-end", cell: (r) => <span className="tabular-nums">{f.money(r.gross_total)}</span> },
          { label: a.deductions, className: "text-end", cell: (r) => <span className="tabular-nums">{f.money(r.deduction_total)}</span> },
          { label: a.net, className: "text-end", cell: (r) => <span className="font-semibold tabular-nums">{f.money(r.net_total)}</span> },
          { label: a.status, cell: (r) => <Pill label={r.status === "PAID" && r.paid_on ? a.paidOnDate.replace("{d}", f.date(r.paid_on)) : a.runStatuses[r.status]} tone={RUN_TONE[r.status]} /> },
        ]}
      />
    </div>
  );
}

function Setup() {
  const { t, me, can } = useSession();
  const a = t.m.acc;
  const f = useFormat();
  const school = me?.schools[0]?.id ?? "";
  const [rows, setRows] = useState<StaffRow[] | null>(null);
  const [meta, setMeta] = useState<{ monthly_total: string; end_of_service_total: string } | null>(null);
  const [editing, setEditing] = useState<StaffRow | null>(null);
  const [reload, setReload] = useState(0);
  useEffect(() => {
    if (school) api<{ data: StaffRow[]; meta: { monthly_total: string; end_of_service_total: string } }>(`/payroll/salaries?school_id=${school}`).then((r) => { setRows(r.data); setMeta(r.meta); }).catch(() => setRows([]));
  }, [school, reload]);
  return (
    <div>
      {meta && (
        <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
          <div className="rounded-2xl border border-[#efeef6] bg-white p-4"><div className="text-xs text-[#6b6985]">{a.monthly}</div><div className="mt-1 text-lg font-semibold tabular-nums">{f.money(meta.monthly_total)}</div></div>
          <div className="rounded-2xl border border-[#efeef6] bg-white p-4"><div className="text-xs text-[#6b6985]">{a.endOfService}</div><div className="mt-1 text-lg font-semibold tabular-nums">{f.money(meta.end_of_service_total)}</div><div className="mt-0.5 text-xs text-[#8a88a6]">{a.eosHint}</div></div>
        </div>
      )}
      <Table<StaffRow>
        rows={rows}
        rowKey={(r) => r.id}
        empty={a.noStaff}
        onRow={can("finance.payroll.create") ? (r) => setEditing(r) : undefined}
        columns={[
          { label: a.staff, cell: (r) => <div><bdi className="font-semibold">{f.name(`${r.first_name_en} ${r.last_name_en ?? ""}`, r.first_name_ar ? `${r.first_name_ar} ${r.last_name_ar ?? ""}` : null)}</bdi><div className="text-xs text-[#8a88a6]">{r.designation}</div></div> },
          { label: a.basic, className: "text-end", cell: (r) => <span className="tabular-nums">{r.salary ? f.money(r.salary.basic) : <Pill label={a.noSalary} tone="orange" />}</span> },
          { label: a.monthly, className: "text-end", cell: (r) => <span className="tabular-nums">{r.monthly ? f.money(r.monthly) : ""}</span> },
          { label: a.payMethod, cell: (r) => (r.salary ? a.payMethods[r.salary.pay_method] : "") },
          { label: a.endOfService, className: "text-end", cell: (r) => <span className="tabular-nums">{r.end_of_service ? f.money(r.end_of_service) : ""}</span> },
        ]}
      />
      {editing && <SalaryForm row={editing} onClose={() => setEditing(null)} onSaved={() => { setEditing(null); setReload((n) => n + 1); }} />}
    </div>
  );
}

function SalaryForm({ row, onClose, onSaved }: { row: StaffRow; onClose: () => void; onSaved: () => void }) {
  const { t } = useSession();
  const a = t.m.acc;
  const f = useFormat();
  const s = row.salary;
  const [v, setV] = useState({ basic: s ? String(num(s.basic)) : "", housing: s ? String(num(s.housing)) : "", transport: s ? String(num(s.transport)) : "", other_allowance: s ? String(num(s.other_allowance)) : "", pay_method: s?.pay_method ?? "BANK", iban: s?.iban ?? "", bank_routing_code: s?.bank_routing_code ?? "", labour_personal_no: s?.labour_personal_no ?? "" });
  const [error, setError] = useState<string | null>(null);
  const money = (k: "basic" | "housing" | "transport" | "other_allowance") => v[k] === "" || isMoney(v[k]);
  const save = () => {
    setError(null);
    api(`/payroll/salaries/${row.id}`, { method: "PUT", body: JSON.stringify({ ...v, housing: v.housing || "0", transport: v.transport || "0", other_allowance: v.other_allowance || "0", iban: v.iban.replace(/\s/g, "") || null, bank_routing_code: v.bank_routing_code || null, labour_personal_no: v.labour_personal_no || null }) })
      .then(onSaved).catch((e) => setError(errorText(e, t.m.common.failed)));
  };
  const total = num(v.basic) + num(v.housing) + num(v.transport) + num(v.other_allowance);
  return (
    <Drawer title={a.editSalary.replace("{name}", f.name(`${row.first_name_en} ${row.last_name_en ?? ""}`, row.first_name_ar))} onClose={onClose}>
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={a.basic}><input dir="ltr" inputMode="decimal" value={v.basic} onChange={(e) => setV({ ...v, basic: e.target.value })} className={field} /></Label>
        <Label text={a.housing}><input dir="ltr" inputMode="decimal" value={v.housing} onChange={(e) => setV({ ...v, housing: e.target.value })} className={field} /></Label>
        <Label text={a.transport}><input dir="ltr" inputMode="decimal" value={v.transport} onChange={(e) => setV({ ...v, transport: e.target.value })} className={field} /></Label>
        <Label text={a.otherAllowance}><input dir="ltr" inputMode="decimal" value={v.other_allowance} onChange={(e) => setV({ ...v, other_allowance: e.target.value })} className={field} /></Label>
      </div>
      <p className="text-sm text-[#6b6985]">{a.monthly}: <span className="font-semibold tabular-nums text-[#1f1d3a]">{f.money(total)}</span></p>
      <Label text={a.payMethod}><select value={v.pay_method} onChange={(e) => setV({ ...v, pay_method: e.target.value as "BANK" | "CASH" })} className={field}><option value="BANK">{a.payMethods.BANK}</option><option value="CASH">{a.payMethods.CASH}</option></select></Label>
      {v.pay_method === "BANK" && (
        <>
          <Label text={a.iban}><input dir="ltr" value={v.iban} onChange={(e) => setV({ ...v, iban: e.target.value.toUpperCase() })} placeholder="AE07 0331 2345 6789 0123 456" className={field} /></Label>
          <p className="text-xs font-medium text-[#6b6985]">{a.wpsFields}</p>
          <div className="grid grid-cols-2 gap-2.5">
            <Label text={a.routing}><input dir="ltr" inputMode="numeric" value={v.bank_routing_code} onChange={(e) => setV({ ...v, bank_routing_code: e.target.value.replace(/\D/g, "") })} className={field} /></Label>
            <Label text={a.personalNo}><input dir="ltr" inputMode="numeric" value={v.labour_personal_no} onChange={(e) => setV({ ...v, labour_personal_no: e.target.value.replace(/\D/g, "") })} className={field} /></Label>
          </div>
        </>
      )}
      <Notice error={error} />
      <button type="button" onClick={save} disabled={!isMoney(v.basic) || !money("housing") || !money("transport") || !money("other_allowance")} className={primary}>{t.m.common.save}</button>
    </Drawer>
  );
}

function WpsSettings() {
  const { t } = useSession();
  const a = t.m.acc;
  const [v, setV] = useState({ employer_id: "", employer_bank_code: "", employer_reference: "" });
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  useEffect(() => {
    api<{ data: { employer_id: string | null; employer_bank_code: string | null; employer_reference: string | null } }>("/payroll/settings").then((r) => setV({ employer_id: r.data.employer_id ?? "", employer_bank_code: r.data.employer_bank_code ?? "", employer_reference: r.data.employer_reference ?? "" })).catch(() => undefined);
  }, []);
  const save = () => {
    setError(null);
    setNotice(null);
    api("/payroll/settings", { method: "PUT", body: JSON.stringify({ employer_id: v.employer_id || null, employer_bank_code: v.employer_bank_code || null, employer_reference: v.employer_reference || null }) }).then(() => setNotice(a.saved)).catch((e) => setError(errorText(e, t.m.common.failed)));
  };
  return (
    <div className="max-w-lg">
      <Card title={a.wpsSettings}>
        <div className="flex flex-col gap-2.5">
          <Label text={a.employerId}><input dir="ltr" inputMode="numeric" value={v.employer_id} onChange={(e) => setV({ ...v, employer_id: e.target.value.replace(/\D/g, "") })} className={field} /></Label>
          <Label text={a.employerBank}><input dir="ltr" inputMode="numeric" value={v.employer_bank_code} onChange={(e) => setV({ ...v, employer_bank_code: e.target.value.replace(/\D/g, "") })} className={field} /></Label>
          <Label text={a.employerRef}><input value={v.employer_reference} onChange={(e) => setV({ ...v, employer_reference: e.target.value })} className={field} /></Label>
          <p className="text-xs text-[#6b6985]">{a.wpsHint}</p>
          <Notice error={error} message={notice} />
          <button type="button" onClick={save} className={primary}>{t.m.common.save}</button>
        </div>
      </Card>
    </div>
  );
}
