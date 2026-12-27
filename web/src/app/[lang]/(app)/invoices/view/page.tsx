"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useCallback, useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { Card, errorText, Facts, Notice, PageHeader, Pill, primary, secondary, textarea, useFormat } from "@/components/kit";
import { RecordPayment } from "@/components/payments";
import { api, openPage } from "@/lib/api";
import { INVOICE_TONE, type Invoice } from "@/lib/models";

export default function InvoicePage() {
  const id = useSearchParams().get("id") ?? "";
  const { t, can, locale } = useSession();
  const m = t.m;
  const fe = m.fees;
  const f = useFormat();
  const [invoice, setInvoice] = useState<Invoice | null>(null);
  const [missing, setMissing] = useState(false);
  const [paying, setPaying] = useState(false);
  const [reason, setReason] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [message, setMessage] = useState<string | null>(null);

  const load = useCallback(() => api<{ data: Invoice }>(`/invoices/${id}`).then((r) => setInvoice(r.data)).catch(() => setMissing(true)), [id]);
  useEffect(() => { load(); }, [load]);

  if (!can("finance.invoice.read")) return <p className="text-sm text-[#6b6985]">{m.common.noAccess}</p>;
  if (missing) return <p className="text-sm text-[#6b6985]">{m.common.notFound}</p>;
  if (!invoice) return <p className="text-sm text-[#8a88a6]">{t.loading}</p>;

  const act = (path: string, body: object, done: string) => {
    setBusy(true);
    setError(null);
    setMessage(null);
    api<{ data: Invoice }>(path, { method: "POST", body: JSON.stringify(body) })
      .then(() => { setMessage(done); setReason(""); return load(); })
      .catch((e) => setError(errorText(e, t.dash.saveFailed)))
      .finally(() => setBusy(false));
  };
  const open = ["ISSUED", "PARTIALLY_PAID", "OVERDUE"].includes(invoice.status) && Number(invoice.balance_due) > 0;
  const who = invoice.student ? `${invoice.student.first_name_en} ${invoice.student.last_name_en ?? ""}`.trim() : invoice.family?.name ?? "";

  return (
    <div>
      <PageHeader
        title={invoice.invoice_no}
        lead={[who, invoice.installment_label].filter(Boolean).join(" · ")}
        back={{ href: "/invoices", label: fe.invoices }}
        action={<Pill label={fe.statuses[invoice.status] ?? invoice.status} tone={INVOICE_TONE[invoice.status]} />}
      />
      <div className="grid gap-4 lg:grid-cols-[1fr_340px]">
        <div className="flex flex-col gap-4">
          <Card title={fe.lines}>
            <div className="overflow-x-auto">
              <table className="w-full min-w-[520px] text-sm">
                <thead>
                  <tr className="text-xs text-[#8a88a6]">
                    <th className="border-b border-[#efeef5] py-2 text-start font-medium">{fe.description}</th>
                    <th className="border-b border-[#efeef5] py-2 text-end font-medium">{fe.quantity}</th>
                    <th className="border-b border-[#efeef5] py-2 text-end font-medium">{fe.unitAmount}</th>
                    <th className="border-b border-[#efeef5] py-2 text-end font-medium">{fe.vat}</th>
                    <th className="border-b border-[#efeef5] py-2 text-end font-medium">{fe.total}</th>
                  </tr>
                </thead>
                <tbody>
                  {invoice.lines?.map((l) => (
                    <tr key={l.id}>
                      <td className="border-b border-[#f3f2f8] py-2.5"><bdi>{l.description}</bdi>{Number(l.discount_amount) > 0 && <div className="text-xs text-[#177a70]">{fe.discount} −{f.money(l.discount_amount)}</div>}</td>
                      <td className="border-b border-[#f3f2f8] py-2.5 text-end tabular-nums">{Number(l.quantity)}</td>
                      <td className="border-b border-[#f3f2f8] py-2.5 text-end tabular-nums">{f.money(l.unit_amount, invoice.currency)}</td>
                      <td className="border-b border-[#f3f2f8] py-2.5 text-end tabular-nums">{Number(l.tax_rate_percent)}%</td>
                      <td className="border-b border-[#f3f2f8] py-2.5 text-end tabular-nums">{f.money(l.line_total, invoice.currency)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <dl className="ms-auto mt-3 grid max-w-72 grid-cols-2 gap-y-1.5 text-sm">
              <dt className="text-[#6b6985]">{fe.subtotal}</dt><dd className="text-end tabular-nums">{f.money(invoice.subtotal, invoice.currency)}</dd>
              {Number(invoice.discount_total) > 0 && <><dt className="text-[#6b6985]">{fe.discount}</dt><dd className="text-end tabular-nums">−{f.money(invoice.discount_total, invoice.currency)}</dd></>}
              <dt className="text-[#6b6985]">{fe.vat}</dt><dd className="text-end tabular-nums">{f.money(invoice.tax_total, invoice.currency)}</dd>
              <dt className="font-semibold">{fe.total}</dt><dd className="text-end font-semibold tabular-nums">{f.money(invoice.total, invoice.currency)}</dd>
              <dt className="text-[#6b6985]">{fe.paid}</dt><dd className="text-end tabular-nums">{f.money(invoice.amount_paid, invoice.currency)}</dd>
              <dt className="font-semibold">{fe.balance}</dt><dd className="text-end font-semibold tabular-nums">{f.money(invoice.balance_due, invoice.currency)}</dd>
            </dl>
          </Card>
          <Card title={fe.paymentsOnInvoice}>
            {invoice.allocations?.length ? (
              <ul className="flex flex-col gap-1.5 text-sm">
                {invoice.allocations.map((a) => (
                  <li key={a.id} className="flex items-center gap-3 rounded-xl bg-[#f7f6fc] px-3 py-2">
                    <Link href={`/${locale}/payments?id=${a.payment_id}`} className="flex-1 text-brand hover:underline">{fe.payment}</Link>
                    <span className="text-xs text-[#8a88a6]">{f.date(a.created_at)}</span>
                    <span className="tabular-nums">{f.money(a.amount, invoice.currency)}</span>
                  </li>
                ))}
              </ul>
            ) : <p className="text-sm text-[#8a88a6]">{fe.noPaymentsYet}</p>}
          </Card>
        </div>
        <div className="flex flex-col gap-4">
          <Card>
            <Facts items={[
              [fe.issueDate, f.date(invoice.issue_date)],
              [fe.dueDate, f.date(invoice.due_date)],
              [fe.family, invoice.family?.name],
              [m.common.note, invoice.notes],
              [fe.voidReason, invoice.void_reason],
            ]} />
            <div className="mt-4 flex flex-col gap-2">
              {invoice.status === "DRAFT" && can("finance.invoice.update") && (
                <button type="button" disabled={busy} onClick={() => act(`/invoices/${id}/issue`, {}, fe.issued)} className={primary}>{fe.issue}</button>
              )}
              {open && can("finance.payment.create") && <button type="button" onClick={() => setPaying(true)} className={primary}>{fe.recordPayment}</button>}
              {invoice.status !== "DRAFT" && (
                <button type="button" onClick={() => openPage(`/invoices/${id}/print`).catch((e) => setError(errorText(e, t.dash.saveFailed)))} className={secondary}>{fe.printInvoice}</button>
              )}
            </div>
            <div className="mt-3"><Notice error={error} message={message} /></div>
          </Card>
          {invoice.status !== "VOID" && Number(invoice.amount_paid) === 0 && can("finance.invoice.approve") && (
            <Card title={fe.voidIt}>
              <label className="flex flex-col gap-1.5 text-xs text-[#6b6985]">
                {fe.voidReason}
                <textarea value={reason} onChange={(e) => setReason(e.target.value)} className={textarea} />
              </label>
              <button type="button" disabled={busy || !reason.trim()} onClick={() => window.confirm(fe.voidIt + "?") && act(`/invoices/${id}/void`, { reason }, fe.voided)} className="mt-2 inline-flex h-10 w-full items-center justify-center rounded-xl bg-[#fdecef] px-4 text-sm font-semibold text-[#c0264a] disabled:opacity-60">{fe.voidIt}</button>
            </Card>
          )}
        </div>
      </div>
      {paying && (
        <RecordPayment
          schoolId={invoice.school_id}
          familyId={invoice.family_id}
          invoice={invoice}
          onClose={() => setPaying(false)}
          onSaved={() => { setPaying(false); setMessage(fe.recorded); load(); }}
        />
      )}
    </div>
  );
}
