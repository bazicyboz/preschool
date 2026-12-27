"use client";

import { useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { FeesNav } from "@/components/FeesNav";
import { Chips, errorText, field, Notice, Pager, PageHeader, Pill, primary, quiet, secondary, Table, useFormat } from "@/components/kit";
import { PaymentPanel } from "@/components/payments";
import { api, type Paginated } from "@/lib/api";
import { REFUND_TONE, type Refund } from "@/lib/models";

const empty: Paginated<Refund> = { data: [], meta: { current_page: 1, last_page: 1, total: 0, per_page: 25 } };

export default function RefundsPage() {
  const { t, can } = useSession();
  const m = t.m;
  const fe = m.fees;
  const f = useFormat();
  const [status, setStatus] = useState(useSearchParams().get("status") ?? "REQUESTED");
  const [page, setPage] = useState(1);
  const [result, setResult] = useState<Paginated<Refund> | null>(null);
  const [reload, setReload] = useState(0);
  const [paymentId, setPaymentId] = useState("");
  const [refs, setRefs] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [message, setMessage] = useState<string | null>(null);

  useEffect(() => {
    const q = new URLSearchParams({ page: String(page), per_page: "25", sort: "-created_at" });
    if (status) q.set("filter[status]", status);
    api<Paginated<Refund>>(`/refunds?${q}`).then(setResult).catch(() => setResult(empty));
  }, [status, page, reload]);

  if (!can("finance.refund.read")) return <p className="text-sm text-[#6b6985]">{m.common.noAccess}</p>;

  const act = (r: Refund, path: string, body: object, done: string) => {
    setBusy(r.id);
    setError(null);
    setMessage(null);
    api(path, { method: "POST", body: JSON.stringify(body) })
      .then(() => { setMessage(done); setReload((n) => n + 1); })
      .catch((e) => setError(errorText(e, t.dash.saveFailed)))
      .finally(() => setBusy(""));
  };

  return (
    <div>
      <FeesNav />
      <PageHeader title={fe.refunds} lead={fe.refundsLead} />
      <div className="mb-4"><Chips value={status} onChange={(v) => { setStatus(v); setPage(1); }} options={[{ value: "", label: m.common.all }, ...Object.keys(fe.refundStatuses).map((k) => ({ value: k, label: fe.refundStatuses[k] }))]} /></div>
      <div className="mb-3"><Notice error={error} message={message} /></div>
      <Table
        rows={result?.data ?? null}
        rowKey={(r) => r.id}
        empty={fe.noRefunds}
        minWidth={860}
        columns={[
          { label: fe.refundNo, cell: (r) => (
            <div>
              <span className="font-semibold" dir="ltr">{r.refund_no}</span>
              <div><button type="button" onClick={() => setPaymentId(r.payment_id)} className="text-xs text-brand hover:underline">{fe.payment}</button></div>
            </div>
          ) },
          { label: fe.requested, cell: (r) => f.date(r.created_at) },
          { label: m.common.reason, cell: (r) => <bdi className="line-clamp-2">{r.reason}</bdi> },
          { label: fe.amount, cell: (r) => <span className="font-semibold tabular-nums">{f.money(r.amount)}</span>, className: "text-end" },
          { label: m.common.status, cell: (r) => <Pill label={fe.refundStatuses[r.status] ?? r.status} tone={REFUND_TONE[r.status]} /> },
          { label: "", cell: (r) => (
            <div className="flex flex-wrap justify-end gap-1.5">
              {r.status === "REQUESTED" && can("finance.refund.approve") && (
                <>
                  <button type="button" disabled={busy === r.id} onClick={() => act(r, `/refunds/${r.id}/approve`, { approve: true }, fe.refundStatuses.APPROVED)} className={secondary}>{fe.approve}</button>
                  <button type="button" disabled={busy === r.id} onClick={() => act(r, `/refunds/${r.id}/approve`, { approve: false }, fe.refundStatuses.REJECTED)} className={quiet}>{fe.reject}</button>
                </>
              )}
              {r.status === "APPROVED" && can("finance.refund.create") && (
                <>
                  <input dir="ltr" placeholder={fe.reference} aria-label={fe.reference} value={refs[r.id] ?? ""} onChange={(e) => setRefs({ ...refs, [r.id]: e.target.value })} className={`${field} w-36`} />
                  <button type="button" disabled={busy === r.id} onClick={() => act(r, `/refunds/${r.id}/process`, { reference: refs[r.id] || null }, fe.paidOut)} className={primary}>{fe.markPaid}</button>
                </>
              )}
            </div>
          ), className: "text-end" },
        ]}
      />
      <Pager page={page} last={result?.meta.last_page ?? 1} onPage={setPage} />
      {paymentId && <PaymentPanel id={paymentId} onClose={() => setPaymentId("")} onChanged={() => setReload((n) => n + 1)} />}
    </div>
  );
}
