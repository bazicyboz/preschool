"use client";

import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { FeesNav } from "@/components/SubNav";
import { AddButton, Chips, Drawer, errorText, field, Label, Notice, Pager, PageHeader, Pill, primary, quiet, SearchBox, secondary, Table, textarea, useFormat } from "@/components/kit";
import { fill, Picker } from "@/components/pickers";
import { api, type Paginated } from "@/lib/api";
import { useLookup, type Year } from "@/lib/lookups";
import { type FeeHead, type InstallmentPlan, INVOICE_TONE, type Invoice, type Student } from "@/lib/models";

const empty: Paginated<Invoice> = { data: [], meta: { current_page: 1, last_page: 1, total: 0, per_page: 25 } };

export default function InvoicesPage() {
  const { t, locale, can } = useSession();
  const m = t.m;
  const fe = m.fees;
  const f = useFormat();
  const router = useRouter();
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState(useSearchParams().get("status") ?? "");
  const [page, setPage] = useState(1);
  const [result, setResult] = useState<Paginated<Invoice> | null>(null);
  const [panel, setPanel] = useState<"" | "new" | "run">("");
  const [reload, setReload] = useState(0);

  useEffect(() => {
    const params = new URLSearchParams({ page: String(page), per_page: "25" });
    if (search) params.set("search", search);
    if (status) params.set("filter[status]", status);
    const timer = setTimeout(() => api<Paginated<Invoice>>(`/invoices?${params}`).then(setResult).catch(() => setResult(empty)), 250);
    return () => clearTimeout(timer);
  }, [search, status, page, reload]);

  if (!can("finance.invoice.read")) return <p className="text-sm text-[#6b6985]">{m.common.noAccess}</p>;

  return (
    <div>
      <FeesNav />
      <PageHeader
        title={fe.invoices}
        lead={fe.invoicesLead}
        action={can("finance.invoice.create") ? (
          <div className="flex flex-wrap gap-2">
            <button type="button" onClick={() => setPanel("run")} className={secondary}>{fe.runInvoices}</button>
            <AddButton label={fe.newInvoice} onClick={() => setPanel("new")} />
          </div>
        ) : undefined}
      />
      <div className="mb-3 flex flex-wrap gap-2.5">
        <SearchBox value={search} onChange={(v) => { setSearch(v); setPage(1); }} placeholder={fe.searchInvoices} />
      </div>
      <div className="mb-4">
        <Chips value={status} onChange={(v) => { setStatus(v); setPage(1); }} options={[{ value: "", label: m.common.all }, ...Object.keys(fe.statuses).map((k) => ({ value: k, label: fe.statuses[k] }))]} />
      </div>
      <Table
        rows={result?.data ?? null}
        rowKey={(r) => r.id}
        empty={fe.noInvoices}
        onRow={(r) => router.push(`/${locale}/invoices/view?id=${r.id}`)}
        columns={[
          { label: fe.invoiceNo, cell: (r) => (
            <div>
              <span className="font-semibold" dir="ltr">{r.invoice_no}</span>
              {r.installment_label && <div className="text-xs text-[#8a88a6]"><bdi>{r.installment_label}</bdi></div>}
            </div>
          ) },
          { label: fe.student, cell: (r) => <bdi>{r.student ? `${r.student.first_name_en} ${r.student.last_name_en ?? ""}` : r.family?.name ?? ""}</bdi> },
          { label: fe.dueDate, cell: (r) => f.date(r.due_date) },
          { label: fe.total, cell: (r) => <span className="tabular-nums">{f.money(r.total, r.currency)}</span>, className: "text-end" },
          { label: fe.balance, cell: (r) => <span className={`tabular-nums ${Number(r.balance_due) > 0 ? "font-semibold" : "text-[#8a88a6]"}`}>{f.money(r.balance_due, r.currency)}</span>, className: "text-end" },
          { label: m.common.status, cell: (r) => <Pill label={fe.statuses[r.status] ?? r.status} tone={INVOICE_TONE[r.status]} /> },
        ]}
      />
      <Pager page={page} last={result?.meta.last_page ?? 1} onPage={setPage} />
      {panel === "new" && <NewInvoice onClose={() => setPanel("")} onSaved={(id) => router.push(`/${locale}/invoices/view?id=${id}`)} />}
      {panel === "run" && <RunInvoices onClose={() => setPanel("")} onDone={() => setReload((n) => n + 1)} />}
    </div>
  );
}

type Line = { fee_head_id: string; description: string; quantity: string; unit_amount: string; discount_amount: string };

type TaxRow = { id: string; code: string; name: string; rate: string; is_active?: boolean };

function NewInvoice({ onClose, onSaved }: { onClose: () => void; onSaved: (id: string) => void }) {
  const { t, can } = useSession();
  const m = t.m;
  const fe = m.fees;
  const f = useFormat();
  const loadedHeads = useLookup<FeeHead>("/fee-heads");
  const [addedHeads, setAddedHeads] = useState<FeeHead[]>([]);
  const heads = [...loadedHeads, ...addedHeads.filter((a) => !loadedHeads.some((h) => h.id === a.id))];
  const taxes = useLookup<TaxRow>(can("finance.fee_structure.create") ? "/tax-rates" : null);
  const [newHead, setNewHead] = useState<{ line: number; name_en: string; name_ar: string; code: string; tax_rate_id: string } | null>(null);
  const [studentId, setStudentId] = useState("");
  const [dates, setDates] = useState({ issue_date: f.today, due_date: f.today, notes: "", issue: true });
  const [lines, setLines] = useState<Line[]>([{ fee_head_id: "", description: "", quantity: "1", unit_amount: "", discount_amount: "" }]);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const setLine = (i: number, key: keyof Line, value: string) => setLines((rows) => rows.map((r, j) => {
    if (j !== i) return r;
    const next = { ...r, [key]: value };
    if (key === "fee_head_id" && !r.description) next.description = f.name(heads.find((h) => h.id === value)?.name_en, heads.find((h) => h.id === value)?.name_ar);
    return next;
  }));
  const addHead = () => {
    if (!newHead) return;
    setError(null);
    const code = (newHead.code || newHead.name_en).toUpperCase().replace(/[^A-Z0-9]+/g, "_").replace(/^_|_$/g, "").slice(0, 30);
    api<{ data: FeeHead }>("/fee-heads", { method: "POST", body: JSON.stringify({ code, name_en: newHead.name_en, name_ar: newHead.name_ar || null, tax_rate_id: newHead.tax_rate_id || null }) })
      .then((r) => { setAddedHeads((x) => [...x, { ...r.data, is_active: true }]); setLine(newHead.line, "fee_head_id", r.data.id); setNewHead(null); })
      .catch((e) => setError(errorText(e, t.m.common.failed)));
  };
  const sum = lines.reduce((s, l) => s + Number(l.quantity || 0) * Number(l.unit_amount || 0) - Number(l.discount_amount || 0), 0);

  const save = () => {
    setBusy(true);
    setError(null);
    const body = { student_id: studentId, ...dates, notes: dates.notes || null, lines: lines.map((l) => ({ ...l, discount_amount: l.discount_amount || null, quantity: l.quantity || null })) };
    api<{ data: Invoice }>("/invoices", { method: "POST", body: JSON.stringify(body) })
      .then((r) => onSaved(r.data.id))
      .catch((e) => setError(errorText(e, t.m.common.failed)))
      .finally(() => setBusy(false));
  };

  return (
    <Drawer title={fe.newInvoice} onClose={onClose}>
      <Picker<Student>
        label={fe.student}
        placeholder={m.students.search}
        path="/students?filter[status]=ACTIVE"
        value={studentId}
        onPick={(s) => setStudentId(s.id)}
        render={(s) => (
          <>
            <bdi className="flex-1">{f.name(`${s.first_name_en} ${s.last_name_en ?? ""}`, s.first_name_ar)}</bdi>
            <span className="text-xs text-[#8a88a6]" dir="ltr">{s.student_no}</span>
          </>
        )}
      />
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={fe.issueDate}><input type="date" value={dates.issue_date} onChange={(e) => setDates({ ...dates, issue_date: e.target.value })} className={field} /></Label>
        <Label text={fe.dueDate}><input type="date" value={dates.due_date} onChange={(e) => setDates({ ...dates, due_date: e.target.value })} className={field} /></Label>
      </div>
      <h3 className="text-sm font-semibold">{fe.lines}</h3>
      {lines.map((l, i) => (
        <div key={i} className="grid grid-cols-2 gap-2 rounded-xl bg-white p-2.5">
          <Label text={fe.feeItem} className="col-span-2">
            <select value={newHead?.line === i ? "__new" : l.fee_head_id} onChange={(e) => (e.target.value === "__new" ? setNewHead({ line: i, name_en: "", name_ar: "", code: "", tax_rate_id: "" }) : (setNewHead(null), setLine(i, "fee_head_id", e.target.value)))} className={field}>
              <option value="">{m.common.choose}</option>
              {heads.filter((h) => h.is_active).map((h) => <option key={h.id} value={h.id}>{f.name(h.name_en, h.name_ar)}</option>)}
              {can("finance.fee_structure.create") && <option value="__new">+ {fe.newItemInline}</option>}
            </select>
          </Label>
          {newHead?.line === i && (
            <div className="col-span-2 flex flex-col gap-2.5 rounded-2xl border border-[#d9d5f5] bg-[#fbfaff] p-3">
              <p className="text-[13px] font-semibold">{fe.newItemInline}</p>
              <div className="grid grid-cols-2 gap-2.5">
                <Label text={fe.itemNameEn}><input value={newHead.name_en} onChange={(e) => setNewHead({ ...newHead, name_en: e.target.value })} placeholder="Uniform" className={field} /></Label>
                <Label text={fe.itemNameAr}><input dir="rtl" value={newHead.name_ar} onChange={(e) => setNewHead({ ...newHead, name_ar: e.target.value })} className={field} /></Label>
                <Label text={fe.itemCode}><input dir="ltr" value={newHead.code} onChange={(e) => setNewHead({ ...newHead, code: e.target.value.toUpperCase() })} placeholder="UNIFORM" className={field} /></Label>
                <Label text={fe.itemVat}>
                  <select value={newHead.tax_rate_id} onChange={(e) => setNewHead({ ...newHead, tax_rate_id: e.target.value })} className={field}>
                    <option value="">{fe.noVat}</option>
                    {taxes.filter((x) => x.is_active !== false).map((x) => <option key={x.id} value={x.id}>{`${x.name} (${Number(x.rate)}%)`}</option>)}
                  </select>
                </Label>
              </div>
              <p className="text-xs text-[#6b6985]">{fe.itemSavedNote}</p>
              <div className="flex gap-2">
                <button type="button" onClick={addHead} disabled={!newHead.name_en} className={secondary}>{fe.addItem}</button>
                <button type="button" onClick={() => setNewHead(null)} className={quiet}>{t.cancel}</button>
              </div>
            </div>
          )}
          <Label text={fe.description} className="col-span-2"><input value={l.description} onChange={(e) => setLine(i, "description", e.target.value)} className={field} /></Label>
          <Label text={fe.unitAmount}><input inputMode="decimal" dir="ltr" value={l.unit_amount} onChange={(e) => setLine(i, "unit_amount", e.target.value)} className={field} /></Label>
          <Label text={fe.quantity}><input inputMode="decimal" dir="ltr" value={l.quantity} onChange={(e) => setLine(i, "quantity", e.target.value)} className={field} /></Label>
          <Label text={fe.discount}><input inputMode="decimal" dir="ltr" value={l.discount_amount} onChange={(e) => setLine(i, "discount_amount", e.target.value)} className={field} /></Label>
          {lines.length > 1 && <button type="button" onClick={() => setLines(lines.filter((_, j) => j !== i))} className="self-end text-start text-xs text-[#c0264a]">{m.common.remove}</button>}
        </div>
      ))}
      <button type="button" onClick={() => setLines([...lines, { fee_head_id: "", description: "", quantity: "1", unit_amount: "", discount_amount: "" }])} className={secondary}>{fe.addLine}</button>
      <p className="text-sm text-[#6b6985]">{fe.subtotal}: <span className="font-semibold tabular-nums text-[#1f1d3a]">{f.money(sum)}</span></p>
      <Label text={m.common.note}><textarea value={dates.notes} onChange={(e) => setDates({ ...dates, notes: e.target.value })} className={textarea} /></Label>
      <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={dates.issue} onChange={(e) => setDates({ ...dates, issue: e.target.checked })} className="accent-[#6c5ce7]" />{fe.issueNow}</label>
      <Notice error={error} />
      <button type="button" onClick={save} disabled={busy || !studentId || lines.some((l) => !l.fee_head_id || !l.description || !l.unit_amount)} className={primary}>{m.common.save}</button>
    </Drawer>
  );
}

function RunInvoices({ onClose, onDone }: { onClose: () => void; onDone: () => void }) {
  const { t, me } = useSession();
  const m = t.m;
  const fe = m.fees;
  const f = useFormat();
  const years = useLookup<Year>("/academic-years");
  const plans = useLookup<InstallmentPlan>("/installment-plans");
  const [form, setForm] = useState({ academic_year_id: "", school_id: "", label: "", issue_date: f.today, due_date: f.today, installment_plan_item_id: "", issue: true });
  const [frequencies, setFrequencies] = useState<string[]>(["TERM"]);
  const [message, setMessage] = useState<string | null>(null);
  const [previewed, setPreviewed] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const yearId = form.academic_year_id || years.find((y) => y.is_current)?.id || "";

  const send = (dryRun: boolean) => {
    setBusy(true);
    setError(null);
    const body = { ...form, academic_year_id: yearId, school_id: form.school_id || null, installment_plan_item_id: form.installment_plan_item_id || null, frequencies, dry_run: dryRun };
    api<{ data: { created: number; skipped: number; total: string } }>("/invoice-runs", { method: "POST", body: JSON.stringify(body) })
      .then((r) => {
        const values = { n: r.data.created, skipped: r.data.skipped, total: f.money(r.data.total) };
        setMessage(fill(dryRun ? fe.run.previewResult : fe.run.created, values));
        setPreviewed(dryRun);
        if (!dryRun) onDone();
      })
      .catch((e) => setError(errorText(e, t.m.common.failed)))
      .finally(() => setBusy(false));
  };
  const change = (patch: Partial<typeof form>) => { setForm({ ...form, ...patch }); setPreviewed(false); };

  return (
    <Drawer title={fe.runInvoices} onClose={onClose}>
      <Label text={fe.run.year}>
        <select value={yearId} onChange={(e) => change({ academic_year_id: e.target.value })} className={field}>
          {years.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}
        </select>
      </Label>
      {(me?.schools.length ?? 0) > 1 && (
        <Label text={m.common.branch}>
          <select value={form.school_id} onChange={(e) => change({ school_id: e.target.value })} className={field}>
            <option value="">{m.common.all}</option>
            {me!.schools.map((s) => <option key={s.id} value={s.id}>{f.name(s.name_en, s.name_ar)}</option>)}
          </select>
        </Label>
      )}
      <Label text={fe.label}><input value={form.label} onChange={(e) => change({ label: e.target.value })} className={field} /></Label>
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={fe.issueDate}><input type="date" value={form.issue_date} onChange={(e) => change({ issue_date: e.target.value })} className={field} /></Label>
        <Label text={fe.dueDate}><input type="date" value={form.due_date} onChange={(e) => change({ due_date: e.target.value })} className={field} /></Label>
      </div>
      <fieldset className="flex flex-col gap-1.5 text-sm">
        <legend className="mb-1.5 text-xs text-[#6b6985]">{fe.run.frequencies}</legend>
        {Object.keys(fe.frequencies).map((k) => (
          <label key={k} className="flex items-center gap-2">
            <input type="checkbox" checked={frequencies.includes(k)} onChange={(e) => { setFrequencies(e.target.checked ? [...frequencies, k] : frequencies.filter((x) => x !== k)); setPreviewed(false); }} className="accent-[#6c5ce7]" />
            {fe.frequencies[k]}
          </label>
        ))}
      </fieldset>
      <Label text={fe.run.plan}>
        <select value={form.installment_plan_item_id} onChange={(e) => change({ installment_plan_item_id: e.target.value })} className={field}>
          <option value="">{m.common.none}</option>
          {plans.map((p) => p.items.map((i) => <option key={i.id} value={i.id}>{`${p.name}: ${i.label} (${Number(i.percentage)}%)`}</option>))}
        </select>
      </Label>
      <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.issue} onChange={(e) => change({ issue: e.target.checked })} className="accent-[#6c5ce7]" />{fe.issueNow}</label>
      <Notice error={error} message={message} />
      <div className="flex gap-2">
        <button type="button" onClick={() => send(true)} disabled={busy || !yearId || !form.label || frequencies.length === 0} className={secondary}>{fe.run.preview}</button>
        <button type="button" onClick={() => send(false)} disabled={busy || !previewed} className={primary}>{fe.run.create}</button>
      </div>
    </Drawer>
  );
}
