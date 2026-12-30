"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { AccountsNav, isMoney, num, type LedgerAccount } from "@/components/accounts";
import { AddButton, Card, Drawer, errorText, field, Label, Notice, Pager, PageHeader, Pill, primary, quiet, secondary, Tabs, useFormat } from "@/components/kit";
import { api, type Paginated } from "@/lib/api";

type Tab = "chart" | "journal";
type Entry = { id: string; entry_no: string | null; date: string; memo: string | null; source_type: string | null; is_manual: boolean; lines: { id: string; debit: string; credit: string; memo: string | null; account: { id: string; code: string; name_en: string; name_ar: string | null } }[] };
const TYPES = ["ASSET", "LIABILITY", "EQUITY", "INCOME", "EXPENSE"] as const;

export default function AccountsPage() {
  const { t, can } = useSession();
  const a = t.m.acc;
  const [tab, setTab] = useState<Tab>("chart");
  const [rows, setRows] = useState<LedgerAccount[] | null>(null);
  const [locked, setLocked] = useState<string | null>(null);
  const [reload, setReload] = useState(0);
  useEffect(() => {
    api<{ data: LedgerAccount[]; meta: { locked_until: string | null } }>("/ledger-accounts").then((r) => { setRows(r.data); setLocked(r.meta.locked_until); }).catch(() => setRows([]));
  }, [reload]);
  if (!can("finance.ledger.read")) return <p className="text-sm text-[#6b6985]">{t.m.common.noAccess}</p>;
  return (
    <div>
      <AccountsNav />
      <PageHeader title={a.tabs.accounts} lead={a.accountsLead} />
      <div className="mb-4"><Tabs<Tab> value={tab} onChange={setTab} tabs={[{ value: "chart", label: a.tabs.accounts }, { value: "journal", label: a.journal }]} /></div>
      {tab === "chart" ? <Chart rows={rows} locked={locked} onChanged={() => setReload((n) => n + 1)} /> : <Journal accounts={rows ?? []} onChanged={() => setReload((n) => n + 1)} />}
    </div>
  );
}

function Chart({ rows, locked, onChanged }: { rows: LedgerAccount[] | null; locked: string | null; onChanged: () => void }) {
  const { t, can, locale } = useSession();
  const a = t.m.acc;
  const f = useFormat();
  const [adding, setAdding] = useState(false);
  return (
    <div className="grid gap-4 lg:grid-cols-[1fr_320px]">
      <div>
        {can("finance.ledger.create") && <div className="mb-3 flex justify-end"><AddButton label={a.addAccount} onClick={() => setAdding(true)} /></div>}
        <div className="overflow-x-auto rounded-2xl border border-[#efeef6] bg-white">
          <table className="w-full min-w-[520px] text-sm">
            <thead><tr className="text-start text-xs text-[#6b6985]"><th className="px-4 py-2.5 text-start font-medium">{a.code}</th><th className="px-4 py-2.5 text-start font-medium">{a.account}</th><th className="px-4 py-2.5 text-end font-medium">{a.balance}</th></tr></thead>
            <tbody>
              {rows === null && <tr><td colSpan={3} className="px-4 py-6 text-[#8a88a6]">{t.loading}</td></tr>}
              {TYPES.map((type) => {
                const group = (rows ?? []).filter((r) => r.type === type);
                if (!group.length) return null;
                const sum = group.reduce((s, r) => s + num(r.balance), 0);
                return [
                  <tr key={type} className="border-t border-[#efeef6] bg-[#fbfaff] font-semibold"><td className="px-4 py-2" /><td className="px-4 py-2">{a.types[type]}</td><td className="px-4 py-2 text-end tabular-nums">{f.money(sum)}</td></tr>,
                  ...group.map((r) => (
                    <tr key={r.id} className="border-t border-[#f4f4f9] hover:bg-[#fafaff]">
                      <td className="px-4 py-2 tabular-nums" dir="ltr">{r.code}</td>
                      <td className="px-4 py-2">
                        <Link href={`/${locale}/accounts/ledger?id=${r.id}`} className={`hover:text-brand ${r.is_active ? "" : "text-[#8a88a6] line-through"}`}>{f.name(r.name_en, r.name_ar)}</Link>
                        {r.system_key && <span className="ms-2 text-[11px] text-[#8a88a6]">{a.autoAccount}</span>}
                      </td>
                      <td className="px-4 py-2 text-end tabular-nums">{f.money(r.balance)}</td>
                    </tr>
                  )),
                ];
              })}
            </tbody>
          </table>
        </div>
      </div>
      <div className="flex flex-col gap-4">
        <LockCard key={locked ?? "open"} locked={locked} onChanged={onChanged} />
        <Card title={a.autoPost}>
          <ul className="flex flex-col gap-2 text-[13px]">
            {a.flows.map(([title, text]) => <li key={title}><span className="font-semibold">{title}:</span> <span className="text-[#6b6985]">{text}</span></li>)}
          </ul>
        </Card>
      </div>
      {adding && <AddAccount onClose={() => setAdding(false)} onSaved={() => { setAdding(false); onChanged(); }} />}
    </div>
  );
}

function LockCard({ locked, onChanged }: { locked: string | null; onChanged: () => void }) {
  const { t, can } = useSession();
  const a = t.m.acc;
  const f = useFormat();
  const [date, setDate] = useState(locked ?? "");
  const [error, setError] = useState<string | null>(null);
  const save = () => api("/finance-settings", { method: "PUT", body: JSON.stringify({ books_locked_until: date || null }) }).then(onChanged).catch((e) => setError(errorText(e, t.m.common.failed)));
  return (
    <Card title={a.lockTitle}>
      <div className="mb-2"><Pill label={locked ? a.lockedUntil.replace("{d}", f.date(locked)) : a.notLocked} tone={locked ? "purple" : "grey"} /></div>
      <p className="mb-2 text-xs text-[#6b6985]">{a.lockLead}</p>
      {can("finance.ledger.approve") && (
        <div className="flex gap-2">
          <input type="date" value={date} max={f.today} onChange={(e) => setDate(e.target.value)} className={`${field} flex-1`} />
          <button type="button" onClick={save} disabled={(date || null) === locked} className={secondary}>{a.saveLock}</button>
        </div>
      )}
      <Notice error={error} />
    </Card>
  );
}

function AddAccount({ onClose, onSaved }: { onClose: () => void; onSaved: () => void }) {
  const { t } = useSession();
  const a = t.m.acc;
  const [v, setV] = useState({ type: "EXPENSE", code: "", name_en: "", name_ar: "" });
  const [error, setError] = useState<string | null>(null);
  const save = () => api("/ledger-accounts", { method: "POST", body: JSON.stringify({ ...v, code: v.code || null, name_ar: v.name_ar || null }) }).then(onSaved).catch((e) => setError(errorText(e, t.m.common.failed)));
  return (
    <Drawer title={a.addAccount} onClose={onClose}>
      <Label text={a.type}><select value={v.type} onChange={(e) => setV({ ...v, type: e.target.value })} className={field}>{TYPES.map((x) => <option key={x} value={x}>{a.typeOne[x]}</option>)}</select></Label>
      <Label text={a.code}><input dir="ltr" inputMode="numeric" value={v.code} onChange={(e) => setV({ ...v, code: e.target.value.replace(/\D/g, "") })} placeholder="5210" className={field} /></Label>
      <Label text={a.nameEn}><input value={v.name_en} onChange={(e) => setV({ ...v, name_en: e.target.value })} className={field} /></Label>
      <Label text={a.nameAr}><input dir="rtl" value={v.name_ar} onChange={(e) => setV({ ...v, name_ar: e.target.value })} className={field} /></Label>
      <Notice error={error} />
      <button type="button" onClick={save} disabled={!v.name_en.trim()} className={primary}>{t.m.common.save}</button>
    </Drawer>
  );
}

function Journal({ accounts, onChanged }: { accounts: LedgerAccount[]; onChanged: () => void }) {
  const { t, can } = useSession();
  const a = t.m.acc;
  const f = useFormat();
  const [page, setPage] = useState(1);
  const [manual, setManual] = useState(true);
  const [result, setResult] = useState<Paginated<Entry> | null>(null);
  const [adding, setAdding] = useState(false);
  const [reload, setReload] = useState(0);
  const [error, setError] = useState<string | null>(null);
  useEffect(() => {
    api<Paginated<Entry>>(`/journal-entries?page=${page}&per_page=20${manual ? "&manual=1" : ""}`).then(setResult).catch(() => setResult(null));
  }, [page, manual, reload]);
  const remove = (e: Entry) => {
    if (!window.confirm(a.deleteEntryConfirm.replace("{no}", e.entry_no ?? ""))) return;
    api(`/journal-entries/${e.id}`, { method: "DELETE" }).then(() => { setReload((n) => n + 1); onChanged(); }).catch((x) => setError(errorText(x, t.m.common.failed)));
  };
  return (
    <div>
      <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
        <p className="text-sm text-[#6b6985]">{a.journalLead}</p>
        {can("finance.ledger.create") && <AddButton label={a.addEntry} onClick={() => setAdding(true)} />}
      </div>
      <label className="mb-3 flex items-center gap-2 text-sm"><input type="checkbox" checked={!manual} onChange={(e) => { setManual(!e.target.checked); setPage(1); }} className="accent-[#6c5ce7]" />{a.autoPost}</label>
      <Notice error={error} />
      <div className="flex flex-col gap-3">
        {result?.data.length === 0 && <p className="text-sm text-[#8a88a6]">{a.noEntries}</p>}
        {result?.data.map((e) => (
          <div key={e.id} className="rounded-2xl border border-[#efeef6] bg-white p-3">
            <div className="mb-2 flex flex-wrap items-center justify-between gap-2 text-sm">
              <div><span className="font-semibold">{f.date(e.date)}</span> · <bdi>{e.memo}</bdi> {e.entry_no && <span className="text-xs text-[#8a88a6]" dir="ltr">{e.entry_no}</span>}</div>
              {e.is_manual && can("finance.ledger.create") && <button type="button" onClick={() => remove(e)} className="text-xs text-[#c0264a]">{a.deleteEntry}</button>}
            </div>
            <table className="w-full text-[13px]">
              <tbody>
                {e.lines.map((l) => (
                  <tr key={l.id} className="border-t border-[#f4f4f9]">
                    <td className="py-1 pe-2" dir="ltr">{l.account.code}</td>
                    <td className="py-1">{f.name(l.account.name_en, l.account.name_ar)}{l.memo && <span className="text-[#8a88a6]"> · {l.memo}</span>}</td>
                    <td className="py-1 text-end tabular-nums">{num(l.debit) ? f.money(l.debit) : ""}</td>
                    <td className="py-1 text-end tabular-nums">{num(l.credit) ? f.money(l.credit) : ""}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        ))}
      </div>
      {result && <Pager page={result.meta.current_page} last={result.meta.last_page} onPage={setPage} />}
      {adding && <NewEntry accounts={accounts} onClose={() => setAdding(false)} onSaved={() => { setAdding(false); setReload((n) => n + 1); onChanged(); }} />}
    </div>
  );
}

function NewEntry({ accounts, onClose, onSaved }: { accounts: LedgerAccount[]; onClose: () => void; onSaved: () => void }) {
  const { t } = useSession();
  const a = t.m.acc;
  const f = useFormat();
  const blank = { account_id: "", debit: "", credit: "", memo: "" };
  const [head, setHead] = useState({ date: f.today, memo: "" });
  const [lines, setLines] = useState([blank, blank]);
  const [error, setError] = useState<string | null>(null);
  const debits = lines.reduce((s, l) => s + num(l.debit), 0);
  const credits = lines.reduce((s, l) => s + num(l.credit), 0);
  const ok = head.memo.trim() && lines.every((l) => l.account_id && (isMoney(l.debit) !== isMoney(l.credit))) && Math.abs(debits - credits) < 0.005 && debits > 0;
  const set = (i: number, k: keyof typeof blank, v: string) => setLines((rows) => rows.map((r, j) => (j === i ? { ...r, [k]: v } : r)));
  const save = () => api("/journal-entries", { method: "POST", body: JSON.stringify({ ...head, lines: lines.map((l) => ({ ...l, debit: l.debit || null, credit: l.credit || null, memo: l.memo || null })) }) }).then(onSaved).catch((e) => setError(errorText(e, t.m.common.failed)));
  return (
    <Drawer title={a.addEntry} onClose={onClose}>
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={a.date}><input type="date" value={head.date} onChange={(e) => setHead({ ...head, date: e.target.value })} className={field} /></Label>
        <Label text={a.memo}><input value={head.memo} onChange={(e) => setHead({ ...head, memo: e.target.value })} className={field} /></Label>
      </div>
      {lines.map((l, i) => (
        <div key={i} className="grid grid-cols-2 gap-2 rounded-xl bg-white p-2.5">
          <Label text={a.account} className="col-span-2">
            <select value={l.account_id} onChange={(e) => set(i, "account_id", e.target.value)} className={field}>
              <option value="">{t.m.common.choose}</option>
              {accounts.filter((x) => x.is_active).map((x) => <option key={x.id} value={x.id}>{`${x.code} ${f.name(x.name_en, x.name_ar)}`}</option>)}
            </select>
          </Label>
          <Label text={a.debit}><input inputMode="decimal" dir="ltr" value={l.debit} onChange={(e) => set(i, "debit", e.target.value)} className={field} /></Label>
          <Label text={a.credit}><input inputMode="decimal" dir="ltr" value={l.credit} onChange={(e) => set(i, "credit", e.target.value)} className={field} /></Label>
          {lines.length > 2 && <button type="button" onClick={() => setLines(lines.filter((_, j) => j !== i))} className="self-end text-start text-xs text-[#c0264a]">{t.m.common.remove}</button>}
        </div>
      ))}
      <button type="button" onClick={() => setLines([...lines, blank])} className={secondary}>{a.addLine}</button>
      <p className={`text-sm ${Math.abs(debits - credits) < 0.005 ? "text-[#6b6985]" : "text-[#c0264a]"}`}>{a.mustBalance.replace("{d}", f.money(debits)).replace("{c}", f.money(credits))}</p>
      <Notice error={error} />
      <div className="flex gap-2"><button type="button" onClick={save} disabled={!ok} className={primary}>{t.m.common.save}</button><button type="button" onClick={onClose} className={quiet}>{t.cancel}</button></div>
    </Drawer>
  );
}
