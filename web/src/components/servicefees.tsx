"use client";

import { useCallback, useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { Card, errorText, field, Label, Notice, Pill, primary, quiet, secondary, useFormat } from "@/components/kit";
import { api } from "@/lib/api";
import { useLookup, type Year } from "@/lib/lookups";

export type Svc = "CLASS" | "DAYCARE" | "TRANSPORT";
const SERVICES: Svc[] = ["CLASS", "DAYCARE", "TRANSPORT"];
type FeeRow = { service: Svc; ref_id: string; name_en: string; name_ar: string | null; monthly: string | null; yearly: string | null; package_price?: string; billing?: string };
type FeeRows = Record<Svc, FeeRow[]>;
type Billing = { students: number; invoices: number; lines: number; exempt: number; total: string; already: number };

const money = (v: string | null | undefined) => (v === null || v === undefined || v === "" ? "" : String(Number(v)));

/** Fees › Service fees: a monthly and a yearly fee for each class, daycare package and bus route, and the month's billing. */
export function ServiceFeesTab() {
  const { t, me, can } = useSession();
  const x = t.m.svc;
  const f = useFormat();
  const years = useLookup<Year>("/academic-years?sort=-start_date");
  const [yearId, setYearId] = useState("");
  const year = yearId || years.find((y) => y.is_current)?.id || years[0]?.id || "";
  const school = me?.schools[0]?.id ?? "";
  const [rows, setRows] = useState<FeeRows | null>(null);
  const [edits, setEdits] = useState<Record<string, { monthly: string; yearly: string }>>({});
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [month, setMonth] = useState(() => new Date().toLocaleDateString("en-CA").slice(0, 7));
  const [preview, setPreview] = useState<Billing | null>(null);
  const editable = can("finance.fee_structure.update");

  useEffect(() => {
    if (!year || !school) return;
    api<{ data: FeeRows }>(`/service-fees?school_id=${school}&academic_year_id=${year}`).then((r) => { setRows(r.data); setEdits({}); }).catch((e) => setError(errorText(e, t.m.common.failed)));
  }, [year, school, t.m.common.failed]);

  const key = (r: FeeRow) => `${r.service}:${r.ref_id}`;
  const value = (r: FeeRow, k: "monthly" | "yearly") => edits[key(r)]?.[k] ?? money(r[k]);
  const set = (r: FeeRow, k: "monthly" | "yearly", v: string) => setEdits((e) => ({ ...e, [key(r)]: { ...(e[key(r)] ?? { monthly: money(r.monthly), yearly: money(r.yearly) }), [k]: v } }));
  const save = () => {
    if (!rows) return;
    setBusy(true);
    setError(null);
    setNotice(null);
    const fees = Object.entries(edits).map(([k, v]) => { const [service, ref_id] = k.split(":"); return { service, ref_id, monthly: v.monthly || null, yearly: v.yearly || null }; });
    api<{ data: FeeRows }>("/service-fees", { method: "PUT", body: JSON.stringify({ school_id: school, academic_year_id: year, fees }) })
      .then((r) => { setRows(r.data); setEdits({}); setNotice(x.saved); })
      .catch((e) => setError(errorText(e, t.m.common.failed)))
      .finally(() => setBusy(false));
  };
  const check = () => {
    setBusy(true);
    setError(null);
    api<{ data: Billing }>(`/service-billing?school_id=${school}&month=${month}`).then((r) => setPreview(r.data)).catch((e) => setError(errorText(e, t.m.common.failed))).finally(() => setBusy(false));
  };
  const bill = () => {
    if (!preview || !window.confirm(x.billConfirm.replace("{n}", String(preview.invoices)).replace("{total}", f.money(preview.total)))) return;
    setBusy(true);
    setError(null);
    api<{ data: Billing }>("/service-billing", { method: "POST", body: JSON.stringify({ school_id: school, month }) })
      .then((r) => { setPreview(null); setNotice(x.billed.replace("{n}", String(r.data.invoices))); })
      .catch((e) => setError(errorText(e, t.m.common.failed)))
      .finally(() => setBusy(false));
  };
  const dirty = Object.keys(edits).length > 0;

  return (
    <div className="flex flex-col gap-4">
      <Notice error={error} message={notice} />
      <div className="flex flex-wrap items-end gap-3">
        <Label text={x.year}><select value={year} onChange={(e) => setYearId(e.target.value)} className={field}>{years.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}</select></Label>
        <p className="text-[13px] text-[#6b6985]">{x.lead}</p>
      </div>
      {!rows ? <p className="text-sm text-[#8a88a6]">{t.loading}</p> : SERVICES.map((s) => (
        <Card key={s} title={x.titles[s]}>
          {rows[s].length === 0 ? <p className="text-sm text-[#6b6985]">{x.none[s]}</p> : (
            <div className="overflow-x-auto">
              <table className="w-full min-w-[420px] text-sm">
                <thead className="text-xs text-[#8a88a6]"><tr><th className="py-2 text-start font-semibold">{x.cols[s]}</th><th className="py-2 text-start font-semibold">{x.monthly}</th><th className="py-2 text-start font-semibold">{x.yearly}</th></tr></thead>
                <tbody>
                  {rows[s].map((r) => (
                    <tr key={r.ref_id} className="border-t border-[#f0eff6]">
                      <td className="py-2 pe-3 font-semibold"><bdi>{f.name(r.name_en, r.name_ar)}</bdi>{r.package_price && <span className="block text-xs font-normal text-[#8a88a6]">{x.packagePrice.replace("{price}", f.money(r.package_price))}</span>}</td>
                      {(["monthly", "yearly"] as const).map((k) => (
                        <td key={k} className="py-2 pe-3"><input type="number" min="0" step="0.01" inputMode="decimal" dir="ltr" disabled={!editable} value={value(r, k)} onChange={(e) => set(r, k, e.target.value)} placeholder={k === "monthly" ? x.perMonth : x.perYear} aria-label={`${f.name(r.name_en, r.name_ar)} ${k === "monthly" ? x.monthly : x.yearly}`} className={`${field} w-36`} /></td>
                      ))}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </Card>
      ))}
      {editable && <div><button type="button" disabled={busy || !dirty} onClick={save} className={primary}>{x.save}</button></div>}
      {can("finance.invoice.create") && (
        <Card title={x.billTitle}>
          <p className="mb-3 text-[13px] text-[#6b6985]">{x.billLead}</p>
          <div className="flex flex-wrap items-end gap-2.5">
            <Label text={x.month}><input type="month" value={month} onChange={(e) => { setMonth(e.target.value); setPreview(null); }} className={field} /></Label>
            <button type="button" disabled={busy || !month} onClick={check} className={secondary}>{x.check}</button>
            {preview && <button type="button" disabled={busy || preview.invoices === 0} onClick={bill} className={primary}>{x.billN.replace("{n}", String(preview.invoices))}</button>}
          </div>
          {preview && <p className="mt-3 text-sm text-[#3b3957]">{x.preview.replace("{students}", String(preview.students)).replace("{n}", String(preview.invoices)).replace("{total}", f.money(preview.total)).replace("{exempt}", String(preview.exempt)).replace("{already}", String(preview.already))}</p>}
        </Card>
      )}
    </div>
  );
}

type StudentSvc = {
  id: string; service: Svc; ref_id: string | null; academic_year_id: string; plan: "MONTHLY" | "YEARLY"; amount: string; start_date: string; end_date: string | null;
  exemption: "NONE" | "FULL" | "PERCENT" | "FIXED"; exemption_value: string | null; exemption_reason: string | null; exemption_from: string | null; exemption_to: string | null;
  note: string | null; ref_name_en: string | null; ref_name_ar: string | null; exempt_now: string; pays_now: string; billed: boolean;
};
const blank = { service: "CLASS" as Svc, ref_id: "", plan: "MONTHLY" as "MONTHLY" | "YEARLY", amount: "", start_date: "", end_date: "", exemption: "NONE" as StudentSvc["exemption"], exemption_value: "", exemption_reason: "", exemption_from: "", exemption_to: "", note: "" };

/** A child's services (school fee, daycare, transport), what they pay, and any fee exemption. */
export function StudentServices({ studentId, schoolId }: { studentId: string; schoolId: string }) {
  const { t, can } = useSession();
  const x = t.m.svc;
  const f = useFormat();
  const years = useLookup<Year>("/academic-years?sort=-start_date");
  const year = years.find((y) => y.is_current)?.id || years[0]?.id || "";
  const [items, setItems] = useState<StudentSvc[] | null>(null);
  const [fees, setFees] = useState<FeeRows | null>(null);
  const [form, setForm] = useState<typeof blank | null>(null);
  const [editing, setEditing] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const editable = can("finance.fee_structure.update");
  const canExempt = can("finance.discount.create");

  const load = useCallback(() => {
    api<{ data: StudentSvc[] }>(`/students/${studentId}/services`).then((r) => setItems(r.data)).catch(() => setItems([]));
  }, [studentId]);
  useEffect(load, [load]);
  useEffect(() => {
    if (!form || fees || !year) return;
    api<{ data: FeeRows }>(`/service-fees?school_id=${schoolId}&academic_year_id=${year}`).then((r) => setFees(r.data)).catch(() => setFees({ CLASS: [], DAYCARE: [], TRANSPORT: [] }));
  }, [form, fees, schoolId, year]);

  const listed = form && fees && form.ref_id ? fees[form.service].find((r) => r.ref_id === form.ref_id) : null;
  const listPrice = listed ? (form?.plan === "YEARLY" ? listed.yearly : listed.monthly ?? (listed.billing === "MONTHLY" ? listed.package_price : null)) : null;
  const send = () => {
    if (!form) return;
    setBusy(true);
    setError(null);
    const body: Record<string, unknown> = { ...form, academic_year_id: editing ? undefined : year, ref_id: form.ref_id || null, amount: form.amount || undefined, end_date: form.end_date || null, note: form.note || null,
      exemption_value: form.exemption_value || null, exemption_reason: form.exemption_reason || null, exemption_from: form.exemption_from || null, exemption_to: form.exemption_to || null };
    if (!canExempt) ["exemption", "exemption_value", "exemption_reason", "exemption_from", "exemption_to"].forEach((k) => delete body[k]);
    if (editing) delete body.service;
    api<{ data: StudentSvc[] }>(editing ? `/student-services/${editing}` : `/students/${studentId}/services`, { method: editing ? "PATCH" : "POST", body: JSON.stringify(body) })
      .then((r) => { setItems(r.data); setForm(null); setEditing(null); })
      .catch((e) => setError(errorText(e, t.m.common.failed)))
      .finally(() => setBusy(false));
  };
  const remove = (s: StudentSvc) => {
    if (!window.confirm(x.removeConfirm)) return;
    api<{ data: StudentSvc[] }>(`/student-services/${s.id}`, { method: "DELETE" }).then((r) => setItems(r.data)).catch((e) => setError(errorText(e, t.m.common.failed)));
  };
  const exemptText = (s: StudentSvc) => s.exemption === "FULL" ? x.exFull : s.exemption === "PERCENT" ? x.exPercent.replace("{v}", String(Number(s.exemption_value))) : s.exemption === "FIXED" ? x.exFixed.replace("{v}", f.money(s.exemption_value)) : "";
  const per = (p: string) => (p === "MONTHLY" ? x.aMonth : x.aYear);

  return (
    <Card title={x.studentTitle} action={editable && !form ? <button type="button" onClick={() => { setEditing(null); setForm({ ...blank, start_date: new Date().toLocaleDateString("en-CA") }); }} className={secondary}>{x.add}</button> : undefined}>
      <Notice error={error} />
      {items === null ? <p className="text-sm text-[#8a88a6]">{t.loading}</p> : items.length === 0 && !form ? <p className="text-sm text-[#6b6985]">{x.studentNone}</p> : (
        <ul className="flex flex-col gap-2.5">
          {items.map((s) => (
            <li key={s.id} className="rounded-2xl border border-[#f0eff6] p-3">
              <div className="flex flex-wrap items-center gap-2">
                <span className="text-sm font-semibold">{x.titles[s.service]}</span>
                {s.ref_name_en && <span className="text-sm text-[#6b6985]"><bdi>{f.name(s.ref_name_en, s.ref_name_ar)}</bdi></span>}
                {s.exemption !== "NONE" && <Pill label={exemptText(s)} tone="green" />}
                {s.end_date && <Pill label={x.endsOn.replace("{d}", f.date(s.end_date))} tone="grey" />}
              </div>
              <p className="mt-1 text-sm"><bdi>{f.money(s.amount)} {per(s.plan)}</bdi>{Number(s.exempt_now) > 0 && <span className="text-[#177a70]"> · {x.paysNow.replace("{v}", f.money(s.pays_now))}</span>}</p>
              {s.exemption_reason && <p className="text-xs text-[#6b6985]">{x.reason}: <bdi>{s.exemption_reason}</bdi>{s.exemption_from || s.exemption_to ? ` · ${[s.exemption_from && f.date(s.exemption_from), s.exemption_to && f.date(s.exemption_to)].filter(Boolean).join(" – ")}` : ""}</p>}
              {s.note && <p className="text-xs text-[#8a88a6]"><bdi>{s.note}</bdi></p>}
              {editable && (
                <div className="mt-2 flex gap-3">
                  <button type="button" onClick={() => { setEditing(s.id); setForm({ service: s.service, ref_id: s.ref_id ?? "", plan: s.plan, amount: money(s.amount), start_date: s.start_date, end_date: s.end_date ?? "", exemption: s.exemption, exemption_value: money(s.exemption_value), exemption_reason: s.exemption_reason ?? "", exemption_from: s.exemption_from ?? "", exemption_to: s.exemption_to ?? "", note: s.note ?? "" }); }} className={quiet}>{x.edit}</button>
                  {!s.billed && <button type="button" onClick={() => remove(s)} className={`${quiet} text-[#c0264a]`}>{t.m.common.remove}</button>}
                </div>
              )}
            </li>
          ))}
        </ul>
      )}
      {form && (
        <div className="mt-3 flex flex-col gap-2.5 rounded-2xl bg-[#f7f6fc] p-3">
          {!editing && <Label text={x.service}><select value={form.service} onChange={(e) => setForm({ ...form, service: e.target.value as Svc, ref_id: "" })} className={field}>{SERVICES.map((s) => <option key={s} value={s}>{x.titles[s]}</option>)}</select></Label>}
          <Label text={x.cols[form.service]}>
            <select value={form.ref_id} onChange={(e) => setForm({ ...form, ref_id: e.target.value })} className={field}>
              <option value="">{x.notSet}</option>
              {(fees?.[form.service] ?? []).map((r) => <option key={r.ref_id} value={r.ref_id}>{f.name(r.name_en, r.name_ar)}</option>)}
            </select>
          </Label>
          <Label text={x.plan}><select value={form.plan} onChange={(e) => setForm({ ...form, plan: e.target.value as "MONTHLY" | "YEARLY" })} className={field}><option value="MONTHLY">{x.monthly}</option><option value="YEARLY">{x.yearly}</option></select></Label>
          <Label text={x.amount}><input type="number" min="0" step="0.01" dir="ltr" value={form.amount} onChange={(e) => setForm({ ...form, amount: e.target.value })} placeholder={listPrice ? x.listPrice.replace("{v}", f.money(listPrice)) : ""} className={field} /></Label>
          {!editing && listPrice && !form.amount && <p className="text-xs text-[#6b6985]">{x.usesList.replace("{v}", f.money(listPrice))}</p>}
          <div className="grid grid-cols-2 gap-2.5">
            <Label text={x.from}><input type="date" value={form.start_date} onChange={(e) => setForm({ ...form, start_date: e.target.value })} className={field} /></Label>
            <Label text={x.until}><input type="date" value={form.end_date} onChange={(e) => setForm({ ...form, end_date: e.target.value })} className={field} /></Label>
          </div>
          {canExempt && (
            <>
              <Label text={x.exemption}>
                <select value={form.exemption} onChange={(e) => setForm({ ...form, exemption: e.target.value as StudentSvc["exemption"] })} className={field}>
                  {(["NONE", "FULL", "PERCENT", "FIXED"] as const).map((k) => <option key={k} value={k}>{x.exKinds[k]}</option>)}
                </select>
              </Label>
              {(form.exemption === "PERCENT" || form.exemption === "FIXED") && <Label text={form.exemption === "PERCENT" ? x.exPercentLabel : x.exFixedLabel}><input type="number" min="0" step="0.01" dir="ltr" value={form.exemption_value} onChange={(e) => setForm({ ...form, exemption_value: e.target.value })} className={field} /></Label>}
              {form.exemption !== "NONE" && (
                <>
                  <Label text={x.reason}><input value={form.exemption_reason} onChange={(e) => setForm({ ...form, exemption_reason: e.target.value })} placeholder={x.reasonHint} className={field} /></Label>
                  <div className="grid grid-cols-2 gap-2.5">
                    <Label text={x.exFrom}><input type="date" value={form.exemption_from} onChange={(e) => setForm({ ...form, exemption_from: e.target.value })} className={field} /></Label>
                    <Label text={x.exTo}><input type="date" value={form.exemption_to} onChange={(e) => setForm({ ...form, exemption_to: e.target.value })} className={field} /></Label>
                  </div>
                </>
              )}
            </>
          )}
          <Label text={x.note}><input value={form.note} onChange={(e) => setForm({ ...form, note: e.target.value })} className={field} /></Label>
          <div className="flex gap-2.5">
            <button type="button" disabled={busy || !form.start_date || (!form.amount && !listPrice)} onClick={send} className={primary}>{editing ? t.m.common.save : x.add}</button>
            <button type="button" onClick={() => { setForm(null); setEditing(null); }} className={secondary}>{t.cancel}</button>
          </div>
        </div>
      )}
    </Card>
  );
}
