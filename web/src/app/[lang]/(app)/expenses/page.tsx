"use client";

import { useCallback, useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { AccountsNav, EXPENSE_TONE, isMoney, num, Stat, type BankAccount, type Expense, type ExpenseCategory, type Supplier } from "@/components/accounts";
import { AddButton, Chips, Drawer, errorText, Facts, field, Label, Notice, Pager, PageHeader, Pill, primary, quiet, SearchBox, secondary, Table, Tabs, textarea, useFormat } from "@/components/kit";
import { api, download, type Paginated } from "@/lib/api";

type Summary = { month_total: string; month_count: number; unpaid_total: string; unpaid_count: number; due_soon: number; vat_claim: string; missing_receipts: number };
type TaxRate = { id: string; name: string; rate: string; is_active: boolean };
type Tab = "expenses" | "suppliers" | "categories";

/** Lists the pickers an expense form needs. */
function useChoices(reload: number) {
  const { can } = useSession();
  const [suppliers, setSuppliers] = useState<Supplier[]>([]);
  const [categories, setCategories] = useState<ExpenseCategory[]>([]);
  const [taxes, setTaxes] = useState<TaxRate[]>([]);
  const [banks, setBanks] = useState<BankAccount[]>([]);
  useEffect(() => {
    if (can("finance.supplier.read")) api<{ data: Supplier[] }>("/suppliers").then((r) => setSuppliers(r.data)).catch(() => undefined);
    api<{ data: ExpenseCategory[] }>("/expense-categories").then((r) => setCategories(r.data)).catch(() => undefined);
    api<{ data: TaxRate[] }>("/tax-rates").then((r) => setTaxes(r.data)).catch(() => undefined);
    if (can("finance.bank.read")) api<{ data: BankAccount[] }>("/bank-accounts").then((r) => setBanks(r.data)).catch(() => undefined);
  }, [reload, can]);
  return { suppliers, categories, taxes, banks };
}

export default function ExpensesPage() {
  const { t, can } = useSession();
  const a = t.m.acc;
  const [tab, setTab] = useState<Tab>("expenses");
  const [reload, setReload] = useState(0);
  const choices = useChoices(reload);
  if (!can("finance.expense.read")) return <p className="text-sm text-[#6b6985]">{t.m.common.noAccess}</p>;
  return (
    <div>
      <AccountsNav />
      <PageHeader title={a.tabs.expenses} lead={a.expensesLead} />
      <div className="mb-4">
        <Tabs<Tab> value={tab} onChange={setTab} tabs={[
          { value: "expenses", label: a.tabs.expenses },
          ...(can("finance.supplier.read") ? [{ value: "suppliers" as Tab, label: a.suppliers }] : []),
          { value: "categories", label: a.categories },
        ]} />
      </div>
      {tab === "expenses" && <ExpenseList choices={choices} onChanged={() => setReload((n) => n + 1)} />}
      {tab === "suppliers" && <Suppliers rows={choices.suppliers} onChanged={() => setReload((n) => n + 1)} />}
      {tab === "categories" && <Categories rows={choices.categories} onChanged={() => setReload((n) => n + 1)} />}
    </div>
  );
}

function ExpenseList({ choices, onChanged }: { choices: ReturnType<typeof useChoices>; onChanged: () => void }) {
  const { t, can, me } = useSession();
  const a = t.m.acc;
  const f = useFormat();
  const [status, setStatus] = useState("");
  const [search, setSearch] = useState("");
  const [page, setPage] = useState(1);
  const [result, setResult] = useState<(Paginated<Expense> & { meta: { summary?: Summary } }) | null>(null);
  const [editing, setEditing] = useState<Expense | "new" | null>(null);
  const [open, setOpen] = useState<Expense | null>(null);
  const [reload, setReload] = useState(0);
  const school = me?.schools[0]?.id ?? "";

  useEffect(() => {
    const q = new URLSearchParams({ page: String(page), per_page: "25" });
    if (school) q.set("school_id", school);
    if (status) q.set("status", status);
    if (search) q.set("search", search);
    const timer = setTimeout(() => api<Paginated<Expense> & { meta: { summary?: Summary } }>(`/expenses?${q}`).then(setResult).catch(() => setResult(null)), 250);
    return () => clearTimeout(timer);
  }, [status, search, page, school, reload]);

  const s = result?.meta.summary;
  const done = (e?: Expense) => { setReload((n) => n + 1); onChanged(); if (e) setOpen(e); };
  return (
    <div>
      {s && (
        <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
          <Stat label={a.spentMonth} value={f.money(s.month_total)} hint={a.expensesCount.replace("{n}", String(s.month_count))} />
          <Stat label={a.notPaid} value={f.money(s.unpaid_total)} hint={a.billsDue.replace("{n}", String(s.unpaid_count)).replace("{d}", String(s.due_soon))} />
          <Stat label={a.vatClaim} value={f.money(s.vat_claim)} hint={a.vatClaimHint} />
          <Stat label={a.missingReceipts} value={String(s.missing_receipts)} hint={a.missingHint} />
        </div>
      )}
      <div className="mb-3 flex flex-wrap items-center justify-between gap-2.5">
        <SearchBox value={search} onChange={(v) => { setSearch(v); setPage(1); }} placeholder={a.searchExpenses} />
        {can("finance.expense.create") && <AddButton label={a.addExpense} onClick={() => setEditing("new")} />}
      </div>
      <div className="mb-4"><Chips value={status} onChange={(v) => { setStatus(v); setPage(1); }} options={[{ value: "", label: t.m.common.all }, ...(["UNPAID", "PAID", "VOID"] as const).map((k) => ({ value: k, label: a.statuses[k] }))]} /></div>
      <Table<Expense>
        rows={result?.data ?? null}
        rowKey={(r) => r.id}
        empty={a.noExpenses}
        onRow={(r) => setOpen(r)}
        columns={[
          { label: a.date, cell: (r) => <div>{f.date(r.date)}<div className="text-xs text-[#8a88a6]" dir="ltr">{r.expense_no}</div></div> },
          { label: a.supplier, cell: (r) => <bdi>{r.supplier?.name ?? "—"}</bdi> },
          { label: a.category, cell: (r) => f.name(r.category?.name_en, r.category?.name_ar) },
          { label: a.total, className: "text-end", cell: (r) => <span className="tabular-nums">{f.money(r.total)}</span> },
          { label: a.vat, className: "text-end", cell: (r) => <span className="tabular-nums">{num(r.tax_amount) ? f.money(r.tax_amount) : "—"}</span> },
          { label: a.status, cell: (r) => (
            <div className="flex flex-wrap gap-1.5">
              <Pill label={r.status === "PAID" ? `${a.statuses.PAID}${r.bank_account ? `, ${r.bank_account.name}` : ""}` : r.status === "UNPAID" && r.due_date ? a.dueOn.replace("{d}", f.date(r.due_date)) : a.statuses[r.status]} tone={EXPENSE_TONE[r.status]} />
              {!r.has_receipt && r.status !== "VOID" && <Pill label={a.noReceipt} tone="red" />}
            </div>
          ) },
        ]}
      />
      {result && <Pager page={result.meta.current_page} last={result.meta.last_page} onPage={setPage} />}
      {editing && <ExpenseForm expense={editing === "new" ? null : editing} choices={choices} onClose={() => setEditing(null)} onSaved={(e) => { setEditing(null); done(e); }} />}
      {open && !editing && <ExpensePanel expense={open} banks={choices.banks} onClose={() => setOpen(null)} onEdit={() => setEditing(open)} onChanged={(e) => done(e)} />}
    </div>
  );
}

function ExpenseForm({ expense, choices, onClose, onSaved }: { expense: Expense | null; choices: ReturnType<typeof useChoices>; onClose: () => void; onSaved: (e: Expense) => void }) {
  const { t, me } = useSession();
  const a = t.m.acc;
  const f = useFormat();
  const paidLocked = expense?.status === "PAID";
  const [v, setV] = useState({
    school_id: expense?.school_id ?? me?.schools[0]?.id ?? "",
    date: expense?.date ?? f.today,
    supplier_id: expense?.supplier_id ?? "",
    category_id: expense?.category_id ?? "",
    supplier_ref: expense?.supplier_ref ?? "",
    description: expense?.description ?? "",
    amount: expense ? String(num(expense.amount)) : "",
    tax_rate_id: expense?.tax_rate_id ?? "",
    tax_amount: expense ? String(num(expense.tax_amount)) : "",
    has_tax_invoice: expense?.has_tax_invoice ?? true,
    reverse_charge: expense?.reverse_charge ?? false,
    due_date: expense?.due_date ?? "",
    bank_account_id: "",
    paid_on: f.today,
  });
  const [taxTyped, setTaxTyped] = useState(Boolean(expense));
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const rate = choices.taxes.find((x) => x.id === v.tax_rate_id);
  const autoTax = rate && isMoney(v.amount) ? (Math.round(num(v.amount) * num(rate.rate)) / 100).toFixed(2) : "0.00";
  const tax = taxTyped && v.tax_amount !== "" ? v.tax_amount : autoTax;
  const total = num(v.amount) + (v.reverse_charge ? 0 : num(tax));
  const category = choices.categories.find((c) => c.id === v.category_id);

  const save = () => {
    setBusy(true);
    setError(null);
    const body: Record<string, unknown> = {
      supplier_id: v.supplier_id || null, category_id: v.category_id, supplier_ref: v.supplier_ref || null, description: v.description || null,
    };
    if (!paidLocked) Object.assign(body, { date: v.date, amount: v.amount, tax_rate_id: v.tax_rate_id || null, tax_amount: tax, has_tax_invoice: v.has_tax_invoice, reverse_charge: v.reverse_charge, due_date: v.due_date || null });
    if (!expense) Object.assign(body, { school_id: v.school_id, ...(v.bank_account_id ? { bank_account_id: v.bank_account_id, paid_on: v.paid_on } : {}) });
    api<{ data: Expense }>(expense ? `/expenses/${expense.id}` : "/expenses", { method: expense ? "PATCH" : "POST", body: JSON.stringify(body) })
      .then((r) => onSaved(r.data))
      .catch((e) => setError(errorText(e, t.m.common.failed)))
      .finally(() => setBusy(false));
  };

  return (
    <Drawer title={expense ? a.editExpense : a.addExpense} onClose={onClose}>
      {!expense && (me?.schools.length ?? 0) > 1 && (
        <Label text={a.branch}><select value={v.school_id} onChange={(e) => setV({ ...v, school_id: e.target.value })} className={field}>{me?.schools.map((s) => <option key={s.id} value={s.id}>{f.name(s.name_en, s.name_ar)}</option>)}</select></Label>
      )}
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={a.date}><input type="date" value={v.date} disabled={paidLocked} onChange={(e) => setV({ ...v, date: e.target.value })} className={field} /></Label>
        <Label text={a.supplier}>
          <select value={v.supplier_id} onChange={(e) => setV({ ...v, supplier_id: e.target.value })} className={field}>
            <option value="">{a.noSupplier}</option>
            {choices.suppliers.filter((s) => s.is_active || s.id === v.supplier_id).map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
          </select>
        </Label>
        <Label text={a.category}>
          <select value={v.category_id} onChange={(e) => setV({ ...v, category_id: e.target.value })} className={field}>
            <option value="">{t.m.common.choose}</option>
            {choices.categories.filter((c) => c.is_active || c.id === v.category_id).map((c) => <option key={c.id} value={c.id}>{f.name(c.name_en, c.name_ar)}</option>)}
          </select>
        </Label>
        <Label text={a.supplierRef}><input dir="ltr" value={v.supplier_ref} onChange={(e) => setV({ ...v, supplier_ref: e.target.value })} className={field} /></Label>
        <Label text={a.amountNet}><input inputMode="decimal" dir="ltr" value={v.amount} disabled={paidLocked} onChange={(e) => setV({ ...v, amount: e.target.value })} className={field} /></Label>
        <Label text={a.vat}>
          <select value={v.tax_rate_id} disabled={paidLocked} onChange={(e) => { setV({ ...v, tax_rate_id: e.target.value }); setTaxTyped(false); }} className={field}>
            <option value="">{a.noVat}</option>
            {choices.taxes.filter((x) => x.is_active !== false).map((x) => <option key={x.id} value={x.id}>{`${x.name} (${num(x.rate)}%)`}</option>)}
          </select>
        </Label>
        <Label text={a.vatAmount}><input inputMode="decimal" dir="ltr" value={tax} disabled={paidLocked} onChange={(e) => { setTaxTyped(true); setV({ ...v, tax_amount: e.target.value }); }} className={field} /></Label>
        <Label text={a.total}><div className="flex h-10 items-center text-sm font-semibold tabular-nums">{f.money(total)}</div></Label>
      </div>
      <Label text={a.description}><input value={v.description} onChange={(e) => setV({ ...v, description: e.target.value })} className={field} /></Label>
      {!paidLocked && (
        <div className="flex flex-col gap-1.5 text-sm">
          <label className="flex items-center gap-2"><input type="checkbox" checked={v.has_tax_invoice} onChange={(e) => setV({ ...v, has_tax_invoice: e.target.checked })} className="accent-[#6c5ce7]" />{a.hasTaxInvoice}</label>
          <label className="flex items-center gap-2"><input type="checkbox" checked={v.reverse_charge} onChange={(e) => setV({ ...v, reverse_charge: e.target.checked })} className="accent-[#6c5ce7]" />{a.reverseCharge}</label>
        </div>
      )}
      {!expense && (
        <div className="grid grid-cols-2 gap-2.5">
          <Label text={a.paidFrom}>
            <select value={v.bank_account_id} onChange={(e) => setV({ ...v, bank_account_id: e.target.value })} className={field}>
              <option value="">{a.notPaidYet}</option>
              {choices.banks.filter((b) => b.is_active).map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
            </select>
          </Label>
          {v.bank_account_id
            ? <Label text={a.paidOn}><input type="date" value={v.paid_on} onChange={(e) => setV({ ...v, paid_on: e.target.value })} className={field} /></Label>
            : <Label text={a.dueDate}><input type="date" value={v.due_date} onChange={(e) => setV({ ...v, due_date: e.target.value })} className={field} /></Label>}
        </div>
      )}
      {expense && !paidLocked && <Label text={a.dueDate}><input type="date" value={v.due_date} onChange={(e) => setV({ ...v, due_date: e.target.value })} className={field} /></Label>}
      {category && <p className="text-xs text-[#6b6985]">{a.postsTo.replace("{account}", `${category.account?.code ?? ""} ${f.name(category.name_en, category.name_ar)}`)}</p>}
      <Notice error={error} />
      <button type="button" onClick={save} disabled={busy || !v.category_id || (!paidLocked && !isMoney(v.amount)) || (!paidLocked && tax !== "" && !isMoney(tax))} className={primary}>{t.m.common.save}</button>
    </Drawer>
  );
}

function ExpensePanel({ expense, banks, onClose, onEdit, onChanged }: { expense: Expense; banks: BankAccount[]; onClose: () => void; onEdit: () => void; onChanged: (e: Expense) => void }) {
  const { t, can } = useSession();
  const a = t.m.acc;
  const f = useFormat();
  const [e, setE] = useState(expense);
  const [paying, setPaying] = useState(false);
  const [pay, setPay] = useState({ paid_on: f.today, bank_account_id: banks.find((b) => b.kind === "BANK")?.id ?? "" });
  const [cancelling, setCancelling] = useState(false);
  const [reason, setReason] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const run = useCallback((path: string, init: RequestInit) => {
    setBusy(true);
    setError(null);
    api<{ data: Expense }>(path, init).then((r) => { setE(r.data); onChanged(r.data); setPaying(false); setCancelling(false); }).catch((x) => setError(errorText(x, t.m.common.failed))).finally(() => setBusy(false));
  }, [onChanged, t.m.common.failed]);
  const upload = (file: File) => { const body = new FormData(); body.append("file", file); run(`/expenses/${e.id}/receipt`, { method: "POST", body }); };

  return (
    <Drawer title={`${e.expense_no}${e.supplier ? ` · ${e.supplier.name}` : ""}`} onClose={onClose}>
      <div className="flex flex-wrap gap-1.5"><Pill label={a.statuses[e.status]} tone={EXPENSE_TONE[e.status]} />{!e.has_receipt && e.status !== "VOID" && <Pill label={a.noReceipt} tone="red" />}</div>
      <Facts items={[
        [a.date, f.date(e.date)],
        [a.category, f.name(e.category?.name_en, e.category?.name_ar)],
        ...(e.supplier_ref ? [[a.supplierRef, <span key="r" dir="ltr">{e.supplier_ref}</span>] as [string, React.ReactNode]] : []),
        ...(e.description ? [[a.description, e.description] as [string, React.ReactNode]] : []),
        [a.amountNet, f.money(e.amount)],
        [a.vat, `${f.money(e.tax_amount)}${e.reverse_charge ? `, ${a.reverseCharge.split(" (")[0]}` : ""}`],
        [a.total, <strong key="t">{f.money(e.total)}</strong>],
        ...(e.status === "PAID" ? [[a.paidFrom, `${e.bank_account?.name ?? ""}, ${f.date(e.paid_on)}`] as [string, React.ReactNode]] : e.due_date ? [[a.dueDate, f.date(e.due_date)] as [string, React.ReactNode]] : []),
        ...(e.void_reason ? [[a.statuses.VOID, e.void_reason] as [string, React.ReactNode]] : []),
      ]} />
      <div className="flex flex-wrap gap-2">
        {e.has_receipt && <button type="button" onClick={() => download(`/expenses/${e.id}/receipt`, e.receipt_name ?? "receipt").catch((x) => setError(errorText(x, t.m.common.failed)))} className={secondary}>{a.openReceipt}</button>}
        {can("finance.expense.update") && e.status !== "VOID" && (
          <label className={`${secondary} cursor-pointer`}>{a.attachReceipt}<input type="file" accept=".pdf,image/*" className="hidden" onChange={(x) => x.target.files?.[0] && upload(x.target.files[0])} /></label>
        )}
        {can("finance.expense.update") && e.status !== "VOID" && <button type="button" onClick={onEdit} className={secondary}>{a.edit}</button>}
        {can("finance.expense.update") && e.status === "UNPAID" && !paying && <button type="button" onClick={() => setPaying(true)} className={primary}>{a.pay}</button>}
      </div>
      {paying && (
        <div className="flex flex-col gap-2.5 rounded-2xl border border-[#d9d5f5] bg-[#fbfaff] p-3">
          <p className="text-[13px] font-semibold">{a.payTitle.replace("{no}", e.expense_no)}</p>
          <div className="grid grid-cols-2 gap-2.5">
            <Label text={a.paidFrom}><select value={pay.bank_account_id} onChange={(x) => setPay({ ...pay, bank_account_id: x.target.value })} className={field}>{banks.filter((b) => b.is_active).map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></Label>
            <Label text={a.paidOn}><input type="date" value={pay.paid_on} onChange={(x) => setPay({ ...pay, paid_on: x.target.value })} className={field} /></Label>
          </div>
          <div className="flex gap-2">
            <button type="button" disabled={busy || !pay.bank_account_id} onClick={() => run(`/expenses/${e.id}/pay`, { method: "POST", body: JSON.stringify(pay) })} className={primary}>{a.pay}</button>
            <button type="button" onClick={() => setPaying(false)} className={quiet}>{t.cancel}</button>
          </div>
        </div>
      )}
      {can("finance.expense.approve") && e.status !== "VOID" && (cancelling ? (
        <div className="flex flex-col gap-2.5 rounded-2xl border border-[#f3d3db] bg-[#fff8f9] p-3">
          <Label text={a.cancelReason}><textarea value={reason} onChange={(x) => setReason(x.target.value)} className={textarea} /></Label>
          <div className="flex gap-2">
            <button type="button" disabled={busy || !reason.trim()} onClick={() => run(`/expenses/${e.id}/void`, { method: "POST", body: JSON.stringify({ reason }) })} className={primary}>{a.cancelExpense}</button>
            <button type="button" onClick={() => setCancelling(false)} className={quiet}>{t.cancel}</button>
          </div>
        </div>
      ) : <button type="button" onClick={() => setCancelling(true)} className="self-start text-sm text-[#c0264a]">{a.cancelExpense}</button>)}
      <Notice error={error} />
    </Drawer>
  );
}

function Suppliers({ rows, onChanged }: { rows: Supplier[]; onChanged: () => void }) {
  const { t, can } = useSession();
  const a = t.m.acc;
  const f = useFormat();
  const [editing, setEditing] = useState<Supplier | "new" | null>(null);
  return (
    <div>
      {can("finance.supplier.create") && <div className="mb-3 flex justify-end"><AddButton label={a.addSupplier} onClick={() => setEditing("new")} /></div>}
      <Table<Supplier>
        rows={rows}
        rowKey={(r) => r.id}
        empty={a.noSuppliers}
        onRow={can("finance.supplier.update") ? (r) => setEditing(r) : undefined}
        columns={[
          { label: a.name, cell: (r) => <div><bdi className="font-semibold">{r.name}</bdi>{!r.is_active && <span className="ms-2"><Pill label={a.inactive} tone="grey" /></span>}</div> },
          { label: a.trn, cell: (r) => <span dir="ltr">{r.trn ?? "—"}</span> },
          { label: a.phone, cell: (r) => <span dir="ltr">{r.phone ?? ""}</span> },
          { label: a.owed, className: "text-end", cell: (r) => <span className="tabular-nums">{f.money(r.owed)}</span> },
          { label: a.paidTotal, className: "text-end", cell: (r) => <span className="tabular-nums">{f.money(r.paid)}</span> },
        ]}
      />
      {editing && <SupplierForm supplier={editing === "new" ? null : editing} onClose={() => setEditing(null)} onSaved={() => { setEditing(null); onChanged(); }} />}
    </div>
  );
}

function SupplierForm({ supplier, onClose, onSaved }: { supplier: Supplier | null; onClose: () => void; onSaved: () => void }) {
  const { t } = useSession();
  const a = t.m.acc;
  const [v, setV] = useState({ name: supplier?.name ?? "", trn: supplier?.trn ?? "", phone: supplier?.phone ?? "", email: supplier?.email ?? "", address: supplier?.address ?? "", payment_terms_days: supplier?.payment_terms_days?.toString() ?? "", notes: supplier?.notes ?? "", is_active: supplier?.is_active ?? true });
  const [error, setError] = useState<string | null>(null);
  const save = () => {
    setError(null);
    const body = { ...v, trn: v.trn || null, phone: v.phone || null, email: v.email || null, address: v.address || null, notes: v.notes || null, payment_terms_days: v.payment_terms_days === "" ? null : Number(v.payment_terms_days) };
    api(supplier ? `/suppliers/${supplier.id}` : "/suppliers", { method: supplier ? "PATCH" : "POST", body: JSON.stringify(body) }).then(onSaved).catch((e) => setError(errorText(e, t.m.common.failed)));
  };
  return (
    <Drawer title={supplier ? a.editSupplier : a.addSupplier} onClose={onClose}>
      <Label text={a.name}><input value={v.name} onChange={(e) => setV({ ...v, name: e.target.value })} className={field} /></Label>
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={a.trn}><input dir="ltr" inputMode="numeric" value={v.trn} onChange={(e) => setV({ ...v, trn: e.target.value.replace(/\D/g, "") })} className={field} /></Label>
        <Label text={a.terms}><input dir="ltr" inputMode="numeric" value={v.payment_terms_days} onChange={(e) => setV({ ...v, payment_terms_days: e.target.value.replace(/\D/g, "") })} className={field} /></Label>
        <Label text={a.phone}><input dir="ltr" value={v.phone} onChange={(e) => setV({ ...v, phone: e.target.value })} className={field} /></Label>
        <Label text={a.email}><input dir="ltr" type="email" value={v.email} onChange={(e) => setV({ ...v, email: e.target.value })} className={field} /></Label>
      </div>
      <p className="text-xs text-[#6b6985]">{a.termsHint}</p>
      <Label text={a.address}><input value={v.address} onChange={(e) => setV({ ...v, address: e.target.value })} className={field} /></Label>
      <Label text={a.notes}><textarea value={v.notes} onChange={(e) => setV({ ...v, notes: e.target.value })} className={textarea} /></Label>
      {supplier && <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={v.is_active} onChange={(e) => setV({ ...v, is_active: e.target.checked })} className="accent-[#6c5ce7]" />{a.active}</label>}
      <Notice error={error} />
      <button type="button" onClick={save} disabled={!v.name.trim()} className={primary}>{t.m.common.save}</button>
    </Drawer>
  );
}

function Categories({ rows, onChanged }: { rows: ExpenseCategory[]; onChanged: () => void }) {
  const { t, can } = useSession();
  const a = t.m.acc;
  const f = useFormat();
  const [adding, setAdding] = useState(false);
  const [v, setV] = useState({ name_en: "", name_ar: "" });
  const [error, setError] = useState<string | null>(null);
  const add = () => {
    setError(null);
    api("/expense-categories", { method: "POST", body: JSON.stringify({ name_en: v.name_en, name_ar: v.name_ar || null }) }).then(() => { setAdding(false); setV({ name_en: "", name_ar: "" }); onChanged(); }).catch((e) => setError(errorText(e, t.m.common.failed)));
  };
  const toggle = (c: ExpenseCategory) => api(`/expense-categories/${c.id}`, { method: "PATCH", body: JSON.stringify({ is_active: !c.is_active }) }).then(onChanged).catch((e) => setError(errorText(e, t.m.common.failed)));
  return (
    <div>
      {can("finance.expense.create") && <div className="mb-3 flex justify-end"><AddButton label={a.addCategory} onClick={() => setAdding(true)} /></div>}
      <Notice error={error} />
      <Table<ExpenseCategory>
        rows={rows}
        rowKey={(r) => r.id}
        empty={a.noExpenses}
        columns={[
          { label: a.name, cell: (r) => <span className={r.is_active ? "" : "text-[#8a88a6] line-through"}>{f.name(r.name_en, r.name_ar)}</span> },
          { label: a.account, cell: (r) => <span dir="ltr">{r.account ? `${r.account.code} ${r.account.name_en}` : ""}</span> },
          { label: "", className: "text-end", cell: (r) => (can("finance.expense.update") ? <button type="button" onClick={() => toggle(r)} className="text-xs text-brand">{r.is_active ? a.turnOff : a.turnOn}</button> : null) },
        ]}
      />
      {adding && (
        <Drawer title={a.addCategory} onClose={() => setAdding(false)}>
          <Label text={a.nameEn}><input value={v.name_en} onChange={(e) => setV({ ...v, name_en: e.target.value })} className={field} /></Label>
          <Label text={a.nameAr}><input dir="rtl" value={v.name_ar} onChange={(e) => setV({ ...v, name_ar: e.target.value })} className={field} /></Label>
          <p className="text-xs text-[#6b6985]">{a.newAccountFor}</p>
          <Notice error={error} />
          <button type="button" onClick={add} disabled={!v.name_en.trim()} className={primary}>{t.m.common.save}</button>
        </Drawer>
      )}
    </div>
  );
}
