"use client";

import { useCallback, useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { AccountsNav, CHEQUE_TONE, isMoney, LINE_TONE, num, type BankAccount, type LedgerAccount } from "@/components/accounts";
import { AddButton, Drawer, errorText, field, Label, Notice, PageHeader, Pill, primary, quiet, secondary, Table, Tabs, useFormat } from "@/components/kit";
import { api } from "@/lib/api";

type Tab = "transactions" | "statement" | "cheques";
type Txn = { id: string; date: string; debit: string; credit: string; detail: string | null; memo: string | null; balance: string; matched: boolean };
type StmtLine = { id: string; date: string; description: string | null; reference: string | null; amount: string; status: "UNMATCHED" | "MATCHED" | "IGNORED"; match: { date: string; detail: string | null } | null };
type Cheque = { id: string; receipt_no: string | null; amount: string; reference: string | null; cheque_date: string | null; bank_name: string | null; cheque_status: keyof typeof CHEQUE_TONE; can_deposit: boolean; family?: { name: string } | null };
const METHODS = ["CASH", "BANK_TRANSFER", "CHEQUE", "POS_CARD", "CARD_ONLINE", "WALLET"];

export default function BankPage() {
  const { t, can } = useSession();
  const a = t.m.acc;
  const f = useFormat();
  const [banks, setBanks] = useState<BankAccount[] | null>(null);
  const [selected, setSelected] = useState("");
  const [tab, setTab] = useState<Tab>("transactions");
  const [editing, setEditing] = useState<BankAccount | "new" | null>(null);
  const [moving, setMoving] = useState(false);
  const [reload, setReload] = useState(0);
  const refresh = useCallback(() => setReload((n) => n + 1), []);
  useEffect(() => {
    api<{ data: BankAccount[] }>("/bank-accounts").then((r) => { setBanks(r.data); setSelected((s) => s || r.data.find((b) => b.kind === "BANK")?.id || r.data[0]?.id || ""); }).catch(() => setBanks([]));
  }, [reload]);
  if (!can("finance.bank.read")) return <p className="text-sm text-[#6b6985]">{t.m.common.noAccess}</p>;
  const bank = banks?.find((b) => b.id === selected);
  return (
    <div>
      <AccountsNav />
      <PageHeader title={a.tabs.bank} lead={a.bankLead} action={can("finance.bank.create") ? <div className="flex gap-2"><button type="button" onClick={() => setMoving(true)} className={secondary}>{a.moveMoney}</button><AddButton label={a.addBank} onClick={() => setEditing("new")} /></div> : undefined} />
      <div className="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
        {(banks ?? []).map((b) => (
          <div key={b.id} role="button" tabIndex={0} onClick={() => setSelected(b.id)} onKeyDown={(e) => e.key === "Enter" && setSelected(b.id)} className={`cursor-pointer rounded-2xl border p-4 text-start ${b.id === selected ? "border-brand bg-[#f7f5ff]" : "border-[#efeef6] bg-white hover:border-[#d9d5f5]"} ${b.is_active ? "" : "opacity-60"}`}>
            <div className="flex items-center justify-between gap-2"><span className="text-xs text-[#6b6985]">{a.kinds[b.kind]}</span>{can("finance.bank.update") && <button type="button" onClick={(e) => { e.stopPropagation(); setEditing(b); }} className="text-xs text-brand">{a.edit}</button>}</div>
            <div className="mt-0.5 font-semibold"><bdi>{b.name}</bdi></div>
            <div className="mt-1 text-lg font-semibold tabular-nums">{f.money(b.balance)}</div>
            <div className="mt-0.5 text-xs text-[#8a88a6]">{b.unmatched ? a.toMatch.replace("{n}", String(b.unmatched)) : b.statement_to ? a.statementTo.replace("{d}", f.date(b.statement_to)) : a.booksBalance}</div>
          </div>
        ))}
      </div>
      <div className="mb-4"><Tabs<Tab> value={tab} onChange={setTab} tabs={[{ value: "transactions", label: a.transactions }, { value: "statement", label: a.statement }, { value: "cheques", label: a.cheques }]} /></div>
      {bank && tab === "transactions" && <Transactions bank={bank} reload={reload} />}
      {bank && tab === "statement" && <Statement bank={bank} onChanged={refresh} />}
      {tab === "cheques" && <Cheques />}
      {editing && <BankForm bank={editing === "new" ? null : editing} onClose={() => setEditing(null)} onSaved={() => { setEditing(null); refresh(); }} />}
      {moving && banks && <MoveMoney banks={banks} onClose={() => setMoving(false)} onSaved={() => { setMoving(false); refresh(); }} />}
    </div>
  );
}

function Transactions({ bank, reload }: { bank: BankAccount; reload: number }) {
  const { t } = useSession();
  const a = t.m.acc;
  const f = useFormat();
  const [range, setRange] = useState({ from: `${f.today.slice(0, 7)}-01`, to: f.today });
  const [rows, setRows] = useState<Txn[] | null>(null);
  const [opening, setOpening] = useState("0");
  useEffect(() => {
    api<{ data: { opening: string; lines: Txn[] } }>(`/ledger-accounts/${bank.ledger_account_id}/ledger?from=${range.from}&to=${range.to}`).then((r) => { setRows(r.data.lines); setOpening(r.data.opening); }).catch(() => setRows([]));
  }, [bank.ledger_account_id, range, reload]);
  return (
    <div>
      <div className="mb-3 flex flex-wrap items-end gap-2.5">
        <Label text={a.from}><input type="date" value={range.from} onChange={(e) => setRange({ ...range, from: e.target.value })} className={field} /></Label>
        <Label text={a.to}><input type="date" value={range.to} onChange={(e) => setRange({ ...range, to: e.target.value })} className={field} /></Label>
        <p className="pb-2 text-sm text-[#6b6985]">{a.opening}: <span className="font-semibold tabular-nums text-[#1f1d3a]">{f.money(opening)}</span></p>
      </div>
      <Table<Txn>
        rows={rows}
        rowKey={(r) => r.id}
        empty={a.noLines}
        columns={[
          { label: a.date, cell: (r) => f.date(r.date) },
          { label: a.detail, cell: (r) => <div><bdi>{r.detail}</bdi>{r.memo && <span className="text-[#8a88a6]"> · {r.memo}</span>}</div> },
          { label: a.amount, className: "text-end", cell: (r) => <span className={`tabular-nums ${num(r.debit) ? "text-[#177a70]" : ""}`}>{num(r.debit) ? `+${f.money(r.debit)}` : `−${f.money(r.credit)}`}</span> },
          { label: a.balance, className: "text-end", cell: (r) => <span className="tabular-nums">{f.money(r.balance)}</span> },
          { label: "", cell: (r) => (r.matched ? <Pill label={a.matched} tone="green" /> : null) },
        ]}
      />
    </div>
  );
}

function Statement({ bank, onChanged }: { bank: BankAccount; onChanged: () => void }) {
  const { t, can } = useSession();
  const a = t.m.acc;
  const f = useFormat();
  const [status, setStatus] = useState<string>("UNMATCHED");
  const [rows, setRows] = useState<StmtLine[] | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [open, setOpen] = useState<StmtLine | null>(null);
  const [reload, setReload] = useState(0);
  useEffect(() => {
    api<{ data: StmtLine[] }>(`/bank-accounts/${bank.id}/statement${status ? `?status=${status}` : ""}`).then((r) => setRows(r.data)).catch(() => setRows([]));
  }, [bank.id, status, reload]);
  const upload = (file: File) => {
    setBusy(true);
    setError(null);
    setNotice(null);
    const body = new FormData();
    body.append("file", file);
    api<{ data: { added: number; skipped: number; matched: number } }>(`/bank-accounts/${bank.id}/statement`, { method: "POST", body })
      .then((r) => { setNotice(a.imported.replace("{a}", String(r.data.added)).replace("{m}", String(r.data.matched)).replace("{s}", String(r.data.skipped))); setReload((n) => n + 1); onChanged(); })
      .catch((e) => setError(errorText(e, t.m.common.failed)))
      .finally(() => setBusy(false));
  };
  const setLine = (l: StmtLine, s: string) => api(`/statement-lines/${l.id}/status`, { method: "POST", body: JSON.stringify({ status: s }) }).then(() => { setReload((n) => n + 1); onChanged(); }).catch((e) => setError(errorText(e, t.m.common.failed)));
  return (
    <div>
      {can("finance.bank.update") && (
        <div className="mb-3 flex flex-wrap items-center gap-3">
          <label className={`${primary} cursor-pointer ${busy ? "opacity-60" : ""}`}>{a.upload}<input type="file" accept=".xlsx,.xls,.csv" className="hidden" disabled={busy} onChange={(e) => { if (e.target.files?.[0]) upload(e.target.files[0]); e.target.value = ""; }} /></label>
          <p className="text-xs text-[#6b6985]">{a.uploadHint}</p>
        </div>
      )}
      <Notice error={error} message={notice} />
      <div className="mb-3 flex flex-wrap gap-2">
        {["UNMATCHED", "MATCHED", "IGNORED", ""].map((s) => <button key={s} type="button" onClick={() => setStatus(s)} className={`rounded-full px-3 py-1.5 text-[13px] font-semibold ${status === s ? "bg-[#1f1d3a] text-white" : "bg-[#f4f4f9] text-[#4b4966]"}`}>{s ? a.lineStatuses[s] : t.m.common.all}</button>)}
      </div>
      <Table<StmtLine>
        rows={rows}
        rowKey={(r) => r.id}
        empty={a.noLines}
        columns={[
          { label: a.date, cell: (r) => f.date(r.date) },
          { label: a.bankSays, cell: (r) => <div dir="ltr" className="text-start">{r.description}{r.reference && <span className="text-xs text-[#8a88a6]"> · {r.reference}</span>}</div> },
          { label: a.amount, className: "text-end", cell: (r) => <span className={`tabular-nums ${num(r.amount) > 0 ? "text-[#177a70]" : ""}`}>{num(r.amount) > 0 ? "+" : "−"}{f.money(Math.abs(num(r.amount)))}</span> },
          { label: a.inApp, cell: (r) => (r.match ? <bdi>{r.match.detail}</bdi> : <span className="text-[#8a88a6]">{a.nothingYet}</span>) },
          { label: a.status, cell: (r) => (
            <div className="flex flex-wrap items-center gap-2">
              <Pill label={a.lineStatuses[r.status]} tone={LINE_TONE[r.status]} />
              {can("finance.bank.update") && r.status === "UNMATCHED" && <><button type="button" onClick={() => setOpen(r)} className="text-xs font-semibold text-brand">{a.match}</button><button type="button" onClick={() => setLine(r, "IGNORED")} className="text-xs text-[#6b6985]">{a.ignore}</button></>}
              {can("finance.bank.update") && r.status !== "UNMATCHED" && <button type="button" onClick={() => setLine(r, "UNMATCHED")} className="text-xs text-[#6b6985]">{a.unmatch}</button>}
            </div>
          ) },
        ]}
      />
      {open && <MatchLine line={open} onClose={() => setOpen(null)} onDone={() => { setOpen(null); setReload((n) => n + 1); onChanged(); }} />}
    </div>
  );
}

function MatchLine({ line, onClose, onDone }: { line: StmtLine; onClose: () => void; onDone: () => void }) {
  const { t, can } = useSession();
  const a = t.m.acc;
  const f = useFormat();
  const [rows, setRows] = useState<{ id: string; date: string; amount: string; detail: string | null }[] | null>(null);
  const [accounts, setAccounts] = useState<LedgerAccount[]>([]);
  const [post, setPost] = useState({ account_id: "", memo: line.description ?? "" });
  const [error, setError] = useState<string | null>(null);
  useEffect(() => {
    api<{ data: { id: string; date: string; amount: string; detail: string | null }[] }>(`/statement-lines/${line.id}/candidates`).then((r) => setRows(r.data)).catch(() => setRows([]));
    if (can("finance.ledger.read")) api<{ data: LedgerAccount[] }>("/ledger-accounts").then((r) => setAccounts(r.data)).catch(() => undefined);
  }, [line.id, can]);
  const fail = (e: unknown) => setError(errorText(e, t.m.common.failed));
  const match = (id: string) => api(`/statement-lines/${line.id}/match`, { method: "POST", body: JSON.stringify({ journal_line_id: id }) }).then(onDone).catch(fail);
  const book = () => api(`/statement-lines/${line.id}/post`, { method: "POST", body: JSON.stringify(post) }).then(onDone).catch(fail);
  return (
    <Drawer title={a.matchTitle} onClose={onClose}>
      <p className="text-sm"><span className="font-semibold">{f.date(line.date)}</span> · <span dir="ltr">{line.description}</span> · <span className="font-semibold tabular-nums">{f.money(line.amount)}</span></p>
      <h3 className="text-sm font-semibold">{a.pickLine}</h3>
      {rows?.length === 0 && <p className="text-sm text-[#8a88a6]">{a.noCandidates}</p>}
      <div className="flex flex-col gap-2">
        {rows?.map((r) => (
          <button key={r.id} type="button" onClick={() => match(r.id)} className={`flex items-center justify-between gap-2 rounded-xl border p-2.5 text-start text-sm hover:border-brand ${Math.abs(num(r.amount) - Math.abs(num(line.amount))) < 0.005 ? "border-[#bfe8df] bg-[#f3fbf9]" : "border-[#efeef6] bg-white"}`}>
            <span>{f.date(r.date)} · <bdi>{r.detail}</bdi></span><span className="font-semibold tabular-nums">{f.money(r.amount)}</span>
          </button>
        ))}
      </div>
      {can("finance.ledger.create") && accounts.length > 0 && (
        <div className="flex flex-col gap-2.5 rounded-2xl border border-[#d9d5f5] bg-[#fbfaff] p-3">
          <p className="text-[13px] font-semibold">{a.bookTo}</p>
          <p className="text-xs text-[#6b6985]">{a.bookHint}</p>
          <Label text={a.account}>
            <select value={post.account_id} onChange={(e) => setPost({ ...post, account_id: e.target.value })} className={field}>
              <option value="">{t.m.common.choose}</option>
              {accounts.filter((x) => x.is_active).map((x) => <option key={x.id} value={x.id}>{`${x.code} ${f.name(x.name_en, x.name_ar)}`}</option>)}
            </select>
          </Label>
          <Label text={a.memo}><input value={post.memo} onChange={(e) => setPost({ ...post, memo: e.target.value })} className={field} /></Label>
          <button type="button" onClick={book} disabled={!post.account_id} className={secondary}>{a.bookIt}</button>
        </div>
      )}
      <Notice error={error} />
    </Drawer>
  );
}

function Cheques() {
  const { t, can } = useSession();
  const a = t.m.acc;
  const f = useFormat();
  const [status, setStatus] = useState("RECEIVED");
  const [rows, setRows] = useState<Cheque[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [reload, setReload] = useState(0);
  useEffect(() => {
    api<{ data: Cheque[] }>(`/cheques${status ? `?status=${status}` : ""}`).then((r) => setRows(r.data)).catch(() => setRows([]));
  }, [status, reload]);
  const set = (c: Cheque, s: string) => api(`/payments/${c.id}/cheque`, { method: "PATCH", body: JSON.stringify({ status: s }) }).then(() => setReload((n) => n + 1)).catch((e) => setError(errorText(e, t.m.common.failed)));
  return (
    <div>
      <div className="mb-3 flex flex-wrap gap-2">
        {["RECEIVED", "DEPOSITED", "CLEARED", "BOUNCED", ""].map((s) => <button key={s} type="button" onClick={() => setStatus(s)} className={`rounded-full px-3 py-1.5 text-[13px] font-semibold ${status === s ? "bg-[#1f1d3a] text-white" : "bg-[#f4f4f9] text-[#4b4966]"}`}>{s ? a.chequeStatuses[s] : t.m.common.all}</button>)}
      </div>
      <Notice error={error} />
      <Table<Cheque>
        rows={rows}
        rowKey={(r) => r.id}
        empty={a.noCheques}
        columns={[
          { label: a.chequeDate, cell: (r) => <div>{f.date(r.cheque_date)}{!r.can_deposit && <div><Pill label={a.notYetDue} tone="orange" /></div>}</div> },
          { label: a.chequeNo, cell: (r) => <div dir="ltr" className="text-start">{r.reference}{r.bank_name && <span className="text-xs text-[#8a88a6]"> · {r.bank_name}</span>}</div> },
          { label: a.family, cell: (r) => <bdi>{r.family?.name ?? ""}</bdi> },
          { label: a.amount, className: "text-end", cell: (r) => <span className="tabular-nums">{f.money(r.amount)}</span> },
          { label: a.status, cell: (r) => (
            <div className="flex flex-wrap items-center gap-2">
              <Pill label={a.chequeStatuses[r.cheque_status]} tone={CHEQUE_TONE[r.cheque_status]} />
              {can("finance.bank.update") && (
                <select value="" onChange={(e) => e.target.value && set(r, e.target.value)} className="h-8 rounded-lg border border-[#e4e3ee] bg-white px-2 text-xs">
                  <option value="">{a.edit}</option>
                  {Object.keys(a.chequeStatuses).filter((k) => k !== r.cheque_status).map((k) => <option key={k} value={k}>{a.chequeStatuses[k]}</option>)}
                </select>
              )}
            </div>
          ) },
        ]}
      />
      <p className="mt-2 text-xs text-[#8a88a6]">{a.bouncedHint}</p>
    </div>
  );
}

function BankForm({ bank, onClose, onSaved }: { bank: BankAccount | null; onClose: () => void; onSaved: () => void }) {
  const { t } = useSession();
  const a = t.m.acc;
  const fe = t.m.fees;
  const [v, setV] = useState({ name: bank?.name ?? "", kind: bank?.kind ?? "BANK", bank_name: bank?.bank_name ?? "", iban: bank?.iban ?? "", opening_balance: bank ? String(num(bank.opening_balance)) : "", opening_date: bank?.opening_date ?? "", methods: bank?.methods ?? [], is_active: bank?.is_active ?? true });
  const [error, setError] = useState<string | null>(null);
  const save = () => {
    const body: Record<string, unknown> = { name: v.name, bank_name: v.bank_name || null, iban: v.iban.replace(/\s/g, "") || null, opening_balance: v.opening_balance || "0", opening_date: v.opening_date || null, methods: v.methods };
    if (bank) body.is_active = v.is_active; else body.kind = v.kind;
    api(bank ? `/bank-accounts/${bank.id}` : "/bank-accounts", { method: bank ? "PATCH" : "POST", body: JSON.stringify(body) }).then(onSaved).catch((e) => setError(errorText(e, t.m.common.failed)));
  };
  const toggle = (m: string) => setV({ ...v, methods: v.methods.includes(m) ? v.methods.filter((x) => x !== m) : [...v.methods, m] });
  return (
    <Drawer title={bank ? a.editBank : a.addBank} onClose={onClose}>
      {!bank && <Label text={a.type}><select value={v.kind} onChange={(e) => setV({ ...v, kind: e.target.value as BankAccount["kind"] })} className={field}>{Object.keys(a.kinds).map((k) => <option key={k} value={k}>{a.kinds[k]}</option>)}</select></Label>}
      <Label text={a.name}><input value={v.name} onChange={(e) => setV({ ...v, name: e.target.value })} className={field} /></Label>
      {v.kind === "BANK" && <div className="grid grid-cols-2 gap-2.5">
        <Label text={a.bankName}><input value={v.bank_name} onChange={(e) => setV({ ...v, bank_name: e.target.value })} className={field} /></Label>
        <Label text={a.iban}><input dir="ltr" value={v.iban} onChange={(e) => setV({ ...v, iban: e.target.value.toUpperCase() })} placeholder="AE07 0331 2345 6789 0123 456" className={field} /></Label>
      </div>}
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={a.openingBalance}><input dir="ltr" inputMode="decimal" value={v.opening_balance} onChange={(e) => setV({ ...v, opening_balance: e.target.value })} className={field} /></Label>
        <Label text={a.openingDate}><input type="date" value={v.opening_date} onChange={(e) => setV({ ...v, opening_date: e.target.value })} className={field} /></Label>
      </div>
      <div>
        <p className="mb-1.5 text-xs font-medium text-[#6b6985]">{a.methodsHere}</p>
        <div className="flex flex-wrap gap-2">{METHODS.map((m) => <label key={m} className="flex items-center gap-1.5 rounded-full bg-[#f4f4f9] px-3 py-1.5 text-[13px]"><input type="checkbox" checked={v.methods.includes(m)} onChange={() => toggle(m)} className="accent-[#6c5ce7]" />{fe.methods[m] ?? m}</label>)}</div>
      </div>
      {bank && <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={v.is_active} onChange={(e) => setV({ ...v, is_active: e.target.checked })} className="accent-[#6c5ce7]" />{a.active}</label>}
      <Notice error={error} />
      <button type="button" onClick={save} disabled={!v.name.trim() || (v.opening_balance !== "" && !/^-?\d{1,10}(\.\d{1,2})?$/.test(v.opening_balance)) || (num(v.opening_balance) !== 0 && !v.opening_date)} className={primary}>{t.m.common.save}</button>
    </Drawer>
  );
}

function MoveMoney({ banks, onClose, onSaved }: { banks: BankAccount[]; onClose: () => void; onSaved: () => void }) {
  const { t } = useSession();
  const a = t.m.acc;
  const f = useFormat();
  const live = banks.filter((b) => b.is_active);
  const [v, setV] = useState({ from_id: live.find((b) => b.kind === "CASH")?.id ?? live[0]?.id ?? "", to_id: live.find((b) => b.kind === "BANK")?.id ?? "", amount: "", date: f.today, memo: "" });
  const [error, setError] = useState<string | null>(null);
  const save = () => api("/bank-transfers", { method: "POST", body: JSON.stringify({ ...v, memo: v.memo || null }) }).then(onSaved).catch((e) => setError(errorText(e, t.m.common.failed)));
  return (
    <Drawer title={a.moveMoney} onClose={onClose}>
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={a.fromAccount}><select value={v.from_id} onChange={(e) => setV({ ...v, from_id: e.target.value })} className={field}>{live.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></Label>
        <Label text={a.toAccount}><select value={v.to_id} onChange={(e) => setV({ ...v, to_id: e.target.value })} className={field}><option value="">{t.m.common.choose}</option>{live.filter((b) => b.id !== v.from_id).map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></Label>
        <Label text={a.amount}><input dir="ltr" inputMode="decimal" value={v.amount} onChange={(e) => setV({ ...v, amount: e.target.value })} className={field} /></Label>
        <Label text={a.date}><input type="date" value={v.date} onChange={(e) => setV({ ...v, date: e.target.value })} className={field} /></Label>
      </div>
      <Label text={a.memo}><input value={v.memo} onChange={(e) => setV({ ...v, memo: e.target.value })} className={field} /></Label>
      <Notice error={error} />
      <div className="flex gap-2"><button type="button" onClick={save} disabled={!v.from_id || !v.to_id || !isMoney(v.amount) || num(v.amount) <= 0} className={primary}>{a.moveMoney}</button><button type="button" onClick={onClose} className={quiet}>{t.cancel}</button></div>
    </Drawer>
  );
}
