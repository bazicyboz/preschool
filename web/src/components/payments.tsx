"use client";

import { useCallback, useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { Drawer, errorText, Facts, field, Label, Notice, Pill, primary, secondary, textarea, useFormat } from "@/components/kit";
import { Picker } from "@/components/pickers";
import { api, openPage, type Paginated } from "@/lib/api";
import { type Family, type Invoice, PAYMENT_TONE, type Payment, REFUND_TONE } from "@/lib/models";

const MANUAL = ["POS_CARD", "CASH", "CHEQUE", "BANK_TRANSFER"];

/** Records money taken at the desk, against one invoice or a family's open invoices. */
export function RecordPayment({ schoolId, familyId, invoice, onClose, onSaved }: { schoolId?: string; familyId?: string | null; invoice?: Invoice; onClose: () => void; onSaved: (p: Payment) => void }) {
  const { t, me } = useSession();
  const m = t.m;
  const fe = m.fees;
  const f = useFormat();
  const [form, setForm] = useState({ school_id: schoolId ?? me?.schools[0]?.id ?? "", family_id: familyId ?? "", amount: invoice ? Number(invoice.balance_due).toFixed(2) : "", method: "POS_CARD", reference: "", cheque_date: "", bank_name: "", notes: "" });
  const [openInvoices, setOpenInvoices] = useState<Invoice[]>(invoice ? [invoice] : []);
  const [split, setSplit] = useState<Record<string, string>>(invoice ? { [invoice.id]: Number(invoice.balance_due).toFixed(2) } : {});
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    if (invoice || !form.family_id) return;
    api<Paginated<Invoice>>(`/invoices?per_page=50&sort=due_date&filter[family_id]=${form.family_id}&filter[status]=ISSUED,PARTIALLY_PAID,OVERDUE`)
      .then((r) => setOpenInvoices(r.data.filter((i) => i.school_id === form.school_id)))
      .catch(() => setOpenInvoices([]));
  }, [invoice, form.family_id, form.school_id]);

  const set = (key: keyof typeof form, value: string) => setForm((x) => ({ ...x, [key]: value }));
  const save = () => {
    setBusy(true);
    setError(null);
    const allocations = Object.entries(split).filter(([, v]) => Number(v) > 0).map(([invoice_id, amount]) => ({ invoice_id, amount }));
    const body = {
      ...Object.fromEntries(Object.entries(form).map(([k, v]) => [k, v === "" ? null : v])),
      allocations: allocations.length ? allocations : null,
    };
    api<{ data: Payment }>("/payments", { method: "POST", body: JSON.stringify(body) })
      .then((r) => onSaved(r.data))
      .catch((e) => setError(errorText(e, t.dash.saveFailed)))
      .finally(() => setBusy(false));
  };

  return (
    <Drawer title={fe.recordPayment} onClose={onClose}>
      {invoice ? (
        <p className="rounded-xl bg-white p-3 text-sm"><span dir="ltr" className="font-semibold">{invoice.invoice_no}</span> · {fe.balance} {f.money(invoice.balance_due, invoice.currency)}</p>
      ) : (
        <>
          {(me?.schools.length ?? 0) > 1 && (
            <Label text={m.common.branch}>
              <select value={form.school_id} onChange={(e) => set("school_id", e.target.value)} className={field}>
                {me!.schools.map((s) => <option key={s.id} value={s.id}>{f.name(s.name_en, s.name_ar)}</option>)}
              </select>
            </Label>
          )}
          <Picker<Family>
            label={fe.family}
            placeholder={m.families.search}
            path="/families"
            value={form.family_id}
            onPick={(fam) => { set("family_id", fam.id); setSplit({}); }}
            render={(fam) => (
              <>
                <bdi className="flex-1">{fam.name}</bdi>
                <span className="text-xs text-[#8a88a6]" dir="ltr">{fam.family_no}</span>
              </>
            )}
          />
        </>
      )}
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={fe.amount}><input inputMode="decimal" dir="ltr" value={form.amount} onChange={(e) => set("amount", e.target.value)} className={field} /></Label>
        <Label text={fe.method}>
          <select value={form.method} onChange={(e) => set("method", e.target.value)} className={field}>
            {MANUAL.map((k) => <option key={k} value={k}>{fe.methods[k]}</option>)}
          </select>
        </Label>
        {form.method !== "CASH" && <Label text={fe.reference}><input dir="ltr" value={form.reference} onChange={(e) => set("reference", e.target.value)} className={field} /></Label>}
        {form.method === "CHEQUE" && <Label text={fe.chequeDate}><input type="date" value={form.cheque_date} onChange={(e) => set("cheque_date", e.target.value)} className={field} /></Label>}
        {(form.method === "CHEQUE" || form.method === "BANK_TRANSFER") && <Label text={fe.bank}><input value={form.bank_name} onChange={(e) => set("bank_name", e.target.value)} className={field} /></Label>}
      </div>
      {!invoice && form.family_id && (
        <div className="flex flex-col gap-1.5">
          <h3 className="text-sm font-semibold">{fe.allocate}</h3>
          <p className="text-xs text-[#8a88a6]">{fe.allocateAuto}</p>
          {openInvoices.length === 0 && <p className="text-sm text-[#6b6985]">{fe.noOpen}</p>}
          {openInvoices.map((i) => (
            <div key={i.id} className="flex items-center gap-2 rounded-[10px] bg-white px-2.5 py-2 text-[13px]">
              <div className="flex-1">
                <span dir="ltr" className="font-semibold">{i.invoice_no}</span>
                <div className="text-xs text-[#8a88a6]">{fe.dueDate} {f.date(i.due_date)} · {fe.balance} {f.money(i.balance_due, i.currency)}</div>
              </div>
              <input inputMode="decimal" dir="ltr" aria-label={`${fe.allocate} ${i.invoice_no}`} value={split[i.id] ?? ""} onChange={(e) => setSplit({ ...split, [i.id]: e.target.value })} className={`${field} w-28`} />
            </div>
          ))}
        </div>
      )}
      <Label text={m.common.note}><textarea value={form.notes} onChange={(e) => set("notes", e.target.value)} className={textarea} /></Label>
      <Notice error={error} />
      <button type="button" onClick={save} disabled={busy || !form.amount || (!invoice && !form.family_id) || (["CHEQUE", "BANK_TRANSFER"].includes(form.method) && !form.reference)} className={primary}>{fe.recordPayment}</button>
    </Drawer>
  );
}

/** One payment: where it went, its receipt, and any refunds. */
export function PaymentPanel({ id, onClose, onChanged }: { id: string; onClose: () => void; onChanged: () => void }) {
  const { t, can } = useSession();
  const m = t.m;
  const fe = m.fees;
  const f = useFormat();
  const [payment, setPayment] = useState<Payment | null>(null);
  const [refund, setRefund] = useState({ amount: "", reason: "", invoice_id: "" });
  const [asking, setAsking] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const load = useCallback(() => api<{ data: Payment }>(`/payments/${id}`).then((r) => setPayment(r.data)).catch((e) => setError(errorText(e, m.common.notFound))), [id, m.common.notFound]);
  useEffect(() => { load(); }, [load]);

  const ask = () => {
    setBusy(true);
    setError(null);
    api("/refunds", { method: "POST", body: JSON.stringify({ payment_id: id, amount: refund.amount, reason: refund.reason, invoice_id: refund.invoice_id || null }) })
      .then(() => { setMessage(fe.refundRequested); setAsking(false); setRefund({ amount: "", reason: "", invoice_id: "" }); onChanged(); return load(); })
      .catch((e) => setError(errorText(e, t.dash.saveFailed)))
      .finally(() => setBusy(false));
  };

  return (
    <Drawer title={payment?.receipt_no ?? fe.payment} onClose={onClose}>
      {!payment ? <Notice error={error} message={error ? null : t.loading} /> : (
        <>
          <div className="flex items-center gap-2">
            <span className="flex-1 text-2xl font-semibold tabular-nums">{f.money(payment.amount, payment.currency)}</span>
            <Pill label={fe.paymentStatuses[payment.status] ?? payment.status} tone={PAYMENT_TONE[payment.status]} />
          </div>
          <Facts items={[
            [fe.method, fe.methods[payment.method] ?? payment.method],
            [fe.paidAt, f.dateTime(payment.paid_at)],
            [fe.reference, payment.reference],
            [fe.chequeDate, f.date(payment.cheque_date)],
            [fe.bank, payment.bank_name],
            [m.common.note, payment.notes],
          ]} />
          <h3 className="text-sm font-semibold">{fe.allocate}</h3>
          <ul className="flex flex-col gap-1.5 text-sm">
            {payment.allocations?.map((a) => (
              <li key={a.id} className="flex items-center gap-2 rounded-xl bg-white px-3 py-2">
                <span className="flex-1" dir="ltr">{a.invoice?.invoice_no ?? a.invoice_id.slice(0, 8)}</span>
                <span className="tabular-nums">{f.money(a.amount, payment.currency)}</span>
              </li>
            ))}
          </ul>
          {payment.receipt_no && <button type="button" onClick={() => openPage(`/payments/${id}/receipt`).catch((e) => setError(errorText(e, t.dash.saveFailed)))} className={secondary}>{fe.receipt}</button>}
          {payment.refunds && payment.refunds.length > 0 && (
            <>
              <h3 className="text-sm font-semibold">{fe.refunds}</h3>
              <ul className="flex flex-col gap-1.5 text-sm">
                {payment.refunds.map((r) => (
                  <li key={r.id} className="flex items-center gap-2 rounded-xl bg-white px-3 py-2">
                    <span className="flex-1" dir="ltr">{r.refund_no}</span>
                    <span className="tabular-nums">{f.money(r.amount, payment.currency)}</span>
                    <Pill label={fe.refundStatuses[r.status] ?? r.status} tone={REFUND_TONE[r.status]} />
                  </li>
                ))}
              </ul>
            </>
          )}
          {["SUCCEEDED", "PARTIALLY_REFUNDED"].includes(payment.status) && can("finance.refund.create") && (
            asking ? (
              <div className="flex flex-col gap-2.5 rounded-xl bg-white p-3">
                <Label text={fe.amount}><input inputMode="decimal" dir="ltr" value={refund.amount} onChange={(e) => setRefund({ ...refund, amount: e.target.value })} className={field} /></Label>
                {(payment.allocations?.length ?? 0) > 1 && (
                  <Label text={fe.invoiceNo}>
                    <select value={refund.invoice_id} onChange={(e) => setRefund({ ...refund, invoice_id: e.target.value })} className={field}>
                      <option value="">{m.common.none}</option>
                      {payment.allocations!.map((a) => <option key={a.invoice_id} value={a.invoice_id}>{a.invoice?.invoice_no ?? a.invoice_id.slice(0, 8)}</option>)}
                    </select>
                  </Label>
                )}
                <Label text={m.common.reason}><textarea value={refund.reason} onChange={(e) => setRefund({ ...refund, reason: e.target.value })} className={textarea} /></Label>
                <button type="button" onClick={ask} disabled={busy || !refund.amount || !refund.reason.trim()} className={primary}>{fe.requestRefund}</button>
              </div>
            ) : <button type="button" onClick={() => setAsking(true)} className={secondary}>{fe.requestRefund}</button>
          )}
          <Notice error={error} message={message} />
        </>
      )}
    </Drawer>
  );
}
