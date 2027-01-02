"use client";

import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { FeesNav } from "@/components/SubNav";
import { AddButton, Card, Drawer, errorText, field, Label, Notice, PageHeader, Pill, primary, secondary, Table, Tabs, useFormat } from "@/components/kit";
import { api } from "@/lib/api";
import { ServiceFeesTab } from "@/components/servicefees";
import { pickablePrograms, type Program, useLookup, type Year } from "@/lib/lookups";
import type { Discount, FeeHead, FeeStructure, InstallmentPlan, TaxRate } from "@/lib/models";

type Tab = "services" | "structures" | "heads" | "plans" | "discounts" | "taxes";
const PATHS: Record<Exclude<Tab, "services">, string> = { structures: "/fee-structures", heads: "/fee-heads", plans: "/installment-plans", discounts: "/discounts", taxes: "/tax-rates" };

export default function FeeSetupPage() {
  const { t, can } = useSession();
  const m = t.m;
  const fe = m.fees;
  const f = useFormat();
  const [tab, setTab] = useState<Tab>("services");
  const [rows, setRows] = useState<Record<Exclude<Tab, "services">, unknown[] | null>>({ structures: null, heads: null, plans: null, discounts: null, taxes: null });
  const [adding, setAdding] = useState(false);
  const [reload, setReload] = useState(0);
  const heads = (rows.heads ?? []) as FeeHead[];
  const taxes = (rows.taxes ?? []) as TaxRate[];

  useEffect(() => {
    let live = true;
    (Object.keys(PATHS) as Exclude<Tab, "services">[]).forEach((k) => {
      api<{ data: unknown[] }>(PATHS[k]).then((r) => live && setRows((x) => ({ ...x, [k]: r.data }))).catch(() => live && setRows((x) => ({ ...x, [k]: [] })));
    });
    return () => { live = false; };
  }, [reload]);

  if (!can("finance.fee_structure.read")) return <p className="text-sm text-[#6b6985]">{m.common.noAccess}</p>;

  const addLabel = { services: "", structures: fe.newStructure, heads: fe.newHead, plans: fe.newPlan, discounts: fe.newDiscount, taxes: fe.newTax }[tab];
  const yn = (v: boolean) => (v ? m.common.yes : m.common.no);

  return (
    <div>
      <FeesNav />
      <PageHeader title={fe.setup} lead={fe.setupLead} action={can("finance.fee_structure.create") && tab !== "services" ? <AddButton label={addLabel} onClick={() => setAdding(true)} /> : undefined} />
      <Tabs value={tab} onChange={setTab} tabs={[{ value: "services" as Tab, label: m.svc.tab }, ...(Object.keys(PATHS) as Tab[]).map((k) => ({ value: k, label: fe.tabs[k as Exclude<Tab, "services">] }))]} />
      {tab === "services" && <ServiceFeesTab />}
      {tab === "structures" && (
        rows.structures === null ? <p className="text-sm text-[#8a88a6]">{t.loading}</p>
          : rows.structures.length === 0 ? <p className="rounded-[14px] bg-[#f7f6fc] p-4 text-sm text-[#6b6985]">{fe.nothingYet}</p>
          : (
            <div className="grid gap-4 md:grid-cols-2">
              {(rows.structures as FeeStructure[]).map((s) => (
                <Card key={s.id} title={s.name} action={s.program && <Pill label={s.program.code} tone="purple" />}>
                  <ul className="flex flex-col gap-1.5 text-sm">
                    {s.items.map((i) => (
                      <li key={i.id} className="flex items-center gap-2">
                        <bdi className="flex-1">{f.name(i.fee_head?.name_en, i.fee_head?.name_ar)}</bdi>
                        <span className="text-xs text-[#8a88a6]">{fe.frequencies[i.frequency]}</span>
                        <span className="w-28 text-end tabular-nums">{f.money(i.amount, s.currency)}</span>
                      </li>
                    ))}
                  </ul>
                  {s.approved_ref && <p className="mt-2 text-xs text-[#8a88a6]">{fe.approvedRef}: <span dir="ltr">{s.approved_ref}</span></p>}
                </Card>
              ))}
            </div>
          )
      )}
      {tab === "heads" && (
        <Table rows={rows.heads as FeeHead[] | null} rowKey={(r) => r.id} empty={fe.nothingYet} columns={[
          { label: fe.code, cell: (r) => <span dir="ltr" className="font-semibold">{r.code}</span> },
          { label: m.common.name, cell: (r) => <bdi>{f.name(r.name_en, r.name_ar)}</bdi> },
          { label: fe.vat, cell: (r) => { const tax = taxes.find((x) => x.id === r.tax_rate_id); return tax ? `${tax.name}` : m.common.none; } },
          { label: fe.refundable, cell: (r) => yn(r.is_refundable) },
          { label: fe.discountable, cell: (r) => yn(r.is_discountable) },
          { label: m.common.status, cell: (r) => <Pill label={r.is_active ? m.students.statuses.ACTIVE : m.common.no} tone={r.is_active ? "green" : "grey"} /> },
        ]} />
      )}
      {tab === "plans" && (
        rows.plans === null ? <p className="text-sm text-[#8a88a6]">{t.loading}</p>
          : rows.plans.length === 0 ? <p className="rounded-[14px] bg-[#f7f6fc] p-4 text-sm text-[#6b6985]">{fe.nothingYet}</p>
          : (
            <div className="grid gap-4 md:grid-cols-2">
              {(rows.plans as InstallmentPlan[]).map((p) => (
                <Card key={p.id} title={p.name}>
                  <ul className="flex flex-col gap-1.5 text-sm">
                    {p.items.map((i) => (
                      <li key={i.id} className="flex items-center gap-2">
                        <bdi className="flex-1">{i.label}</bdi>
                        <span className="text-xs text-[#8a88a6]">{f.date(i.due_date)}</span>
                        <span className="w-16 text-end tabular-nums">{Number(i.percentage)}%</span>
                      </li>
                    ))}
                  </ul>
                </Card>
              ))}
            </div>
          )
      )}
      {tab === "discounts" && (
        <Table rows={rows.discounts as Discount[] | null} rowKey={(r) => r.id} empty={fe.nothingYet} columns={[
          { label: fe.code, cell: (r) => <span dir="ltr" className="font-semibold">{r.code}</span> },
          { label: m.common.name, cell: (r) => <bdi>{r.name}</bdi> },
          { label: fe.category, cell: (r) => fe.categories[r.category] ?? r.category },
          { label: fe.value, cell: (r) => (r.type === "PERCENT" ? `${Number(r.value)}%` : f.money(r.value)) },
          { label: fe.needsApproval, cell: (r) => yn(r.requires_approval) },
          { label: fe.validTo, cell: (r) => f.date(r.valid_to) },
        ]} />
      )}
      {tab === "taxes" && (
        <Table rows={rows.taxes as TaxRate[] | null} rowKey={(r) => r.id} empty={fe.nothingYet} minWidth={480} columns={[
          { label: fe.code, cell: (r) => <span dir="ltr" className="font-semibold">{r.code}</span> },
          { label: m.common.name, cell: (r) => <bdi>{r.name}</bdi> },
          { label: fe.rate, cell: (r) => `${Number(r.rate)}%` },
        ]} />
      )}
      {adding && <AddSetup tab={tab} heads={heads} taxes={taxes} title={addLabel} onClose={() => setAdding(false)} onSaved={() => { setAdding(false); setReload((n) => n + 1); }} />}
    </div>
  );
}

function AddSetup({ tab, heads, taxes, title, onClose, onSaved }: { tab: Tab; heads: FeeHead[]; taxes: TaxRate[]; title: string; onClose: () => void; onSaved: () => void }) {
  const { t, me } = useSession();
  const m = t.m;
  const fe = m.fees;
  const f = useFormat();
  const years = useLookup<Year>(tab === "structures" ? "/academic-years" : null);
  const programs = useLookup<Program>(tab === "structures" ? "/programs" : null);
  const [form, setForm] = useState<Record<string, string | boolean>>({ school_id: me?.schools[0]?.id ?? "", type: "PERCENT", category: "SIBLING", requires_approval: true, is_refundable: true, is_discountable: true });
  const [items, setItems] = useState<Record<string, string>[]>([{}]);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const set = (key: string, value: string | boolean) => setForm((x) => ({ ...x, [key]: value }));
  const text = (key: string, label: string, props: React.InputHTMLAttributes<HTMLInputElement> = {}) => (
    <Label text={label}><input value={String(form[key] ?? "")} onChange={(e) => set(key, e.target.value)} className={field} {...props} /></Label>
  );
  const check = (key: string, label: string) => (
    <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={Boolean(form[key])} onChange={(e) => set(key, e.target.checked)} className="accent-[#6c5ce7]" />{label}</label>
  );
  const setItem = (i: number, key: string, value: string) => setItems((rows) => rows.map((r, j) => (j === i ? { ...r, [key]: value } : r)));
  const yearId = String(form.academic_year_id || years.find((y) => y.is_current)?.id || "");

  const save = () => {
    setBusy(true);
    setError(null);
    const clean = Object.fromEntries(Object.entries(form).map(([k, v]) => [k, v === "" ? null : v]));
    const body = tab === "structures" ? { ...clean, academic_year_id: yearId, items: items.map((i) => ({ fee_head_id: i.fee_head_id, amount: i.amount, frequency: i.frequency || "ANNUAL" })) }
      : tab === "plans" ? { name: form.name, items }
      : clean;
    api(PATHS[tab as Exclude<Tab, "services">], { method: "POST", body: JSON.stringify(body) })
      .then(onSaved)
      .catch((e) => setError(errorText(e, t.m.common.failed)))
      .finally(() => setBusy(false));
  };

  return (
    <Drawer title={title} onClose={onClose}>
      {tab === "taxes" && (
        <div className="grid grid-cols-2 gap-2.5">
          {text("code", fe.code, { dir: "ltr" })}
          {text("rate", fe.rate, { inputMode: "decimal", dir: "ltr" })}
          <div className="col-span-2">{text("name", m.common.name)}</div>
        </div>
      )}
      {tab === "heads" && (
        <>
          {text("code", fe.code, { dir: "ltr" })}
          {text("name_en", fe.nameEn)}
          {text("name_ar", fe.nameAr, { dir: "rtl" })}
          <Label text={fe.vat}>
            <select value={String(form.tax_rate_id ?? "")} onChange={(e) => set("tax_rate_id", e.target.value)} className={field}>
              <option value="">{m.common.none}</option>
              {taxes.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}
            </select>
          </Label>
          {check("is_refundable", fe.refundable)}
          {check("is_discountable", fe.discountable)}
        </>
      )}
      {tab === "discounts" && (
        <div className="grid grid-cols-2 gap-2.5">
          {text("code", fe.code, { dir: "ltr" })}
          {text("name", m.common.name)}
          <Label text={fe.category}>
            <select value={String(form.category)} onChange={(e) => set("category", e.target.value)} className={field}>
              {Object.keys(fe.categories).map((k) => <option key={k} value={k}>{fe.categories[k]}</option>)}
            </select>
          </Label>
          <Label text={fe.discountType}>
            <select value={String(form.type)} onChange={(e) => set("type", e.target.value)} className={field}>
              <option value="PERCENT">{fe.percent}</option>
              <option value="FIXED">{fe.fixed}</option>
            </select>
          </Label>
          {text("value", fe.value, { inputMode: "decimal", dir: "ltr" })}
          {form.category === "SIBLING" ? text("sibling_order", fe.siblingOrder, { inputMode: "numeric", dir: "ltr" }) : <span />}
          <Label text={fe.feeItem} className="col-span-2">
            <select value={String(form.fee_head_id ?? "")} onChange={(e) => set("fee_head_id", e.target.value)} className={field}>
              <option value="">{m.common.all}</option>
              {heads.filter((h) => h.is_discountable).map((h) => <option key={h.id} value={h.id}>{f.name(h.name_en, h.name_ar)}</option>)}
            </select>
          </Label>
          {text("valid_from", fe.validFrom, { type: "date" })}
          {text("valid_to", fe.validTo, { type: "date" })}
          <div className="col-span-2">{check("requires_approval", fe.needsApproval)}</div>
        </div>
      )}
      {tab === "structures" && (
        <>
          {text("name", m.common.name)}
          <div className="grid grid-cols-2 gap-2.5">
            <Label text={m.common.year}>
              <select value={yearId} onChange={(e) => set("academic_year_id", e.target.value)} className={field}>
                {years.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}
              </select>
            </Label>
            <Label text={m.common.program}>
              <select value={String(form.program_id ?? "")} onChange={(e) => set("program_id", e.target.value)} className={field}>
                <option value="">{m.common.choose}</option>
                {pickablePrograms(programs, String(form.program_id ?? "")).map((p) => <option key={p.id} value={p.id}>{f.name(p.name_en, p.name_ar)}</option>)}
              </select>
            </Label>
          </div>
          {(me?.schools.length ?? 0) > 1 && (
            <Label text={m.common.branch}>
              <select value={String(form.school_id)} onChange={(e) => set("school_id", e.target.value)} className={field}>
                {me!.schools.map((s) => <option key={s.id} value={s.id}>{f.name(s.name_en, s.name_ar)}</option>)}
              </select>
            </Label>
          )}
          {text("approved_ref", fe.approvedRef, { dir: "ltr" })}
        </>
      )}
      {(tab === "structures" || tab === "plans") && (
        <>
          {tab === "plans" && text("name", m.common.name)}
          <h3 className="text-sm font-semibold">{fe.lines}</h3>
          {items.map((it, i) => (
            <div key={i} className="grid grid-cols-2 gap-2 rounded-xl bg-white p-2.5">
              {tab === "structures" ? (
                <>
                  <Label text={fe.feeItem} className="col-span-2">
                    <select value={it.fee_head_id ?? ""} onChange={(e) => setItem(i, "fee_head_id", e.target.value)} className={field}>
                      <option value="">{m.common.choose}</option>
                      {heads.filter((h) => h.is_active).map((h) => <option key={h.id} value={h.id}>{f.name(h.name_en, h.name_ar)}</option>)}
                    </select>
                  </Label>
                  <Label text={fe.amount}><input inputMode="decimal" dir="ltr" value={it.amount ?? ""} onChange={(e) => setItem(i, "amount", e.target.value)} className={field} /></Label>
                  <Label text={fe.run.frequencies}>
                    <select value={it.frequency ?? "ANNUAL"} onChange={(e) => setItem(i, "frequency", e.target.value)} className={field}>
                      {Object.keys(fe.frequencies).map((k) => <option key={k} value={k}>{fe.frequencies[k]}</option>)}
                    </select>
                  </Label>
                </>
              ) : (
                <>
                  <Label text={m.common.name} className="col-span-2"><input value={it.label ?? ""} onChange={(e) => setItem(i, "label", e.target.value)} className={field} /></Label>
                  <Label text={fe.percentage}><input inputMode="decimal" dir="ltr" value={it.percentage ?? ""} onChange={(e) => setItem(i, "percentage", e.target.value)} className={field} /></Label>
                  <Label text={fe.dueDate}><input type="date" value={it.due_date ?? ""} onChange={(e) => setItem(i, "due_date", e.target.value)} className={field} /></Label>
                </>
              )}
              {items.length > 1 && <button type="button" onClick={() => setItems(items.filter((_, j) => j !== i))} className="text-start text-xs text-[#c0264a]">{m.common.remove}</button>}
            </div>
          ))}
          <button type="button" onClick={() => setItems([...items, {}])} className={secondary}>{fe.addLine}</button>
          {tab === "plans" && <p className="text-xs text-[#8a88a6]">{fe.mustTotal}</p>}
        </>
      )}
      <Notice error={error} />
      <button type="button" onClick={save} disabled={busy} className={primary}>{m.common.save}</button>
    </Drawer>
  );
}
