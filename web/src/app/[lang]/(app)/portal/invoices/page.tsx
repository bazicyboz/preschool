"use client";

import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { errorText, Notice, PageHeader, Pill, primary, useFormat } from "@/components/kit";
import { fill } from "@/components/pickers";
import { PortalNav } from "@/components/portal";
import { api } from "@/lib/api";
import { INVOICE_TONE, type Invoice } from "@/lib/models";

type ParentInvoice = Invoice & { student?: { id: string; first_name_en: string; first_name_ar: string | null } | null; lines?: { id: string; description: string; line_total: string }[] };
const OPEN = ["ISSUED", "PARTIALLY_PAID", "OVERDUE"];

export default function PortalInvoicesPage() {
  const { t, can } = useSession();
  const m = t.m;
  const p = m.portal;
  const fe = m.fees;
  const f = useFormat();
  const [rows, setRows] = useState<ParentInvoice[] | null>(null);
  const [picked, setPicked] = useState<string[]>([]);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [message, setMessage] = useState<string | null>(null);

  useEffect(() => {
    api<{ data: ParentInvoice[] }>("/parent/invoices").then((r) => setRows(r.data)).catch(() => setRows([]));
  }, []);

  if (!can("portal.invoice.read")) return <p className="text-sm text-[#6b6985]">{m.common.noAccess}</p>;
  const total = (rows ?? []).filter((r) => picked.includes(r.id)).reduce((s, r) => s + Number(r.balance_due), 0);
  const canPay = can("portal.payment.create");

  // Opens the payment provider's own page; the invoice changes only once the provider confirms.
  const pay = () => {
    setBusy(true);
    setError(null);
    setMessage(p.paying);
    api<{ data: { checkout_url: string } }>("/parent/checkout", { method: "POST", body: JSON.stringify({ invoice_ids: picked }) })
      .then((r) => { window.location.href = r.data.checkout_url; })
      .catch((e) => { setMessage(null); setError(errorText(e, m.common.failed)); setBusy(false); });
  };

  return (
    <div>
      <PortalNav />
      <PageHeader title={p.invoices} lead={p.invoicesLead} />
      {rows === null && <p className="text-sm text-[#8a88a6]">{t.loading}</p>}
      {rows?.length === 0 && <p className="rounded-[14px] bg-[#f7f6fc] p-4 text-sm text-[#6b6985]">{p.noInvoices}</p>}
      <div className="flex flex-col gap-3">
        {rows?.map((r) => {
          const open = OPEN.includes(r.status) && Number(r.balance_due) > 0;
          return (
            <article key={r.id} className="rounded-2xl border border-[#f0eff6] p-4">
              <div className="flex flex-wrap items-center gap-3">
                {canPay && open && (
                  <input type="checkbox" aria-label={r.invoice_no} checked={picked.includes(r.id)} onChange={(e) => setPicked(e.target.checked ? [...picked, r.id] : picked.filter((x) => x !== r.id))} className="size-5 accent-[#6c5ce7]" />
                )}
                <div className="flex-1">
                  <div className="font-semibold"><span dir="ltr">{r.invoice_no}</span>{r.installment_label && <> · <bdi>{r.installment_label}</bdi></>}</div>
                  <div className="text-xs text-[#8a88a6]"><bdi>{r.student ? f.name(r.student.first_name_en, r.student.first_name_ar) : ""}</bdi> · {fe.dueDate} {f.date(r.due_date)}</div>
                </div>
                <div className="text-end">
                  <div className="font-semibold tabular-nums">{f.money(r.balance_due, r.currency)}</div>
                  <div className="text-xs text-[#8a88a6]">{fe.total} {f.money(r.total, r.currency)}</div>
                </div>
                <Pill label={fe.statuses[r.status] ?? r.status} tone={INVOICE_TONE[r.status]} />
              </div>
              {r.lines && r.lines.length > 0 && (
                <ul className="mt-2 flex flex-col gap-0.5 border-t border-[#f3f2f8] pt-2 text-xs text-[#6b6985]">
                  {r.lines.map((l) => <li key={l.id} className="flex gap-2"><bdi className="flex-1">{l.description}</bdi><span className="tabular-nums">{f.money(l.line_total, r.currency)}</span></li>)}
                </ul>
              )}
            </article>
          );
        })}
      </div>
      {canPay && rows?.some((r) => OPEN.includes(r.status) && Number(r.balance_due) > 0) && (
        <div className="sticky bottom-0 mt-4 flex flex-wrap items-center gap-3 rounded-2xl bg-white/95 py-3">
          <p className="flex-1 text-xs text-[#6b6985]">{picked.length ? p.officeOnly : p.choose}</p>
          <button type="button" onClick={pay} disabled={busy || picked.length === 0} className={primary}>{picked.length ? fill(p.payFor, { total: f.money(total) }) : p.pay}</button>
        </div>
      )}
      <div className="mt-3"><Notice error={error} message={message} /></div>
    </div>
  );
}
