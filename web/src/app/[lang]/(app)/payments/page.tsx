"use client";

import { useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { FeesNav } from "@/components/FeesNav";
import { AddButton, Chips, Notice, Pager, PageHeader, Pill, SearchBox, Table, useFormat } from "@/components/kit";
import { PaymentPanel, RecordPayment } from "@/components/payments";
import { api, type Paginated } from "@/lib/api";
import { PAYMENT_TONE, type Payment } from "@/lib/models";

const empty: Paginated<Payment> = { data: [], meta: { current_page: 1, last_page: 1, total: 0, per_page: 25 } };

export default function PaymentsPage() {
  const { t, can } = useSession();
  const m = t.m;
  const fe = m.fees;
  const f = useFormat();
  const params = useSearchParams();
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState(params.get("status") ?? "");
  const [method, setMethod] = useState("");
  const [page, setPage] = useState(1);
  const [result, setResult] = useState<Paginated<Payment> | null>(null);
  const [openId, setOpenId] = useState(params.get("id") ?? "");
  const [adding, setAdding] = useState(false);
  const [message, setMessage] = useState<string | null>(null);
  const [reload, setReload] = useState(0);

  useEffect(() => {
    const q = new URLSearchParams({ page: String(page), per_page: "25" });
    if (search) q.set("search", search);
    if (status) q.set("filter[status]", status);
    if (method) q.set("filter[method]", method);
    const timer = setTimeout(() => api<Paginated<Payment>>(`/payments?${q}`).then(setResult).catch(() => setResult(empty)), 250);
    return () => clearTimeout(timer);
  }, [search, status, method, page, reload]);

  if (!can("finance.payment.read")) return <p className="text-sm text-[#6b6985]">{m.common.noAccess}</p>;

  return (
    <div>
      <FeesNav />
      <PageHeader title={fe.payments} lead={fe.paymentsLead} action={can("finance.payment.create") ? <AddButton label={fe.recordPayment} onClick={() => setAdding(true)} /> : undefined} />
      <div className="mb-3 flex flex-wrap gap-2.5">
        <SearchBox value={search} onChange={(v) => { setSearch(v); setPage(1); }} placeholder={fe.searchPayments} />
      </div>
      <div className="mb-2"><Chips value={status} onChange={(v) => { setStatus(v); setPage(1); }} options={[{ value: "", label: m.common.all }, ...Object.keys(fe.paymentStatuses).map((k) => ({ value: k, label: fe.paymentStatuses[k] }))]} /></div>
      <div className="mb-4"><Chips value={method} onChange={(v) => { setMethod(v); setPage(1); }} options={[{ value: "", label: fe.anyMethod }, ...Object.keys(fe.methods).map((k) => ({ value: k, label: fe.methods[k] }))]} /></div>
      <div className="mb-3"><Notice message={message} /></div>
      <Table
        rows={result?.data ?? null}
        rowKey={(r) => r.id}
        empty={fe.noPayments}
        onRow={(r) => setOpenId(r.id)}
        columns={[
          { label: fe.receiptNo, cell: (r) => <span className="font-semibold" dir="ltr">{r.receipt_no ?? "—"}</span> },
          { label: fe.family, cell: (r) => <bdi>{r.family?.name ?? ""}</bdi> },
          { label: fe.paidAt, cell: (r) => f.dateTime(r.paid_at) },
          { label: fe.method, cell: (r) => <div>{fe.methods[r.method] ?? r.method}{r.reference && <div className="text-xs text-[#8a88a6]" dir="ltr">{r.reference}</div>}</div> },
          { label: fe.amount, cell: (r) => <span className="font-semibold tabular-nums">{f.money(r.amount, r.currency)}</span>, className: "text-end" },
          { label: m.common.status, cell: (r) => <Pill label={fe.paymentStatuses[r.status] ?? r.status} tone={PAYMENT_TONE[r.status]} /> },
        ]}
      />
      <Pager page={page} last={result?.meta.last_page ?? 1} onPage={setPage} />
      {openId && <PaymentPanel id={openId} onClose={() => setOpenId("")} onChanged={() => setReload((n) => n + 1)} />}
      {adding && <RecordPayment onClose={() => setAdding(false)} onSaved={(p) => { setAdding(false); setMessage(fe.recorded); setReload((n) => n + 1); setOpenId(p.id); }} />}
    </div>
  );
}
