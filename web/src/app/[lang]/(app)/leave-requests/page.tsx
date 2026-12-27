"use client";

import { useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { AddButton, Chips, Drawer, errorText, field, Label, Notice, Pager, PageHeader, Pill, primary, quiet, secondary, Table, Tabs, textarea, useFormat } from "@/components/kit";
import { Picker } from "@/components/pickers";
import { StaffNav } from "@/components/SubNav";
import { api, type Paginated } from "@/lib/api";
import { LEAVE_TONE, type LeaveRequest, type LeaveType, type StaffMember } from "@/lib/models";

const empty: Paginated<LeaveRequest> = { data: [], meta: { current_page: 1, last_page: 1, total: 0, per_page: 25 } };

export default function LeavePage() {
  const { t, can } = useSession();
  const m = t.m;
  const l = m.leave;
  const f = useFormat();
  const [tab, setTab] = useState<"requests" | "types">("requests");
  const [status, setStatus] = useState(useSearchParams().get("status") ?? "");
  const [page, setPage] = useState(1);
  const [result, setResult] = useState<Paginated<LeaveRequest> | null>(null);
  const [types, setTypes] = useState<LeaveType[] | null>(null);
  const [panel, setPanel] = useState<"" | "ask" | "type">("");
  const [reload, setReload] = useState(0);
  const [busy, setBusy] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const approver = can("staff.leave.approve");

  useEffect(() => {
    const q = new URLSearchParams({ page: String(page), per_page: "25" });
    if (status) q.set("filter[status]", status);
    api<Paginated<LeaveRequest>>(`/leave-requests?${q}`).then(setResult).catch((e) => { setResult(empty); setError(errorText(e, "")); });
  }, [status, page, reload]);
  useEffect(() => {
    api<{ data: LeaveType[] }>("/leave-types").then((r) => setTypes(r.data)).catch(() => setTypes([]));
  }, [reload]);

  if (!can("staff.leave.read")) return <p className="text-sm text-[#6b6985]">{m.common.noAccess}</p>;

  const act = (r: LeaveRequest, path: string, body: object, done: string) => {
    setBusy(r.id);
    setError(null);
    setMessage(null);
    api(path, { method: "POST", body: JSON.stringify(body) })
      .then(() => { setMessage(done); setReload((n) => n + 1); })
      .catch((e) => setError(errorText(e, m.common.failed)))
      .finally(() => setBusy(""));
  };

  return (
    <div>
      <StaffNav />
      <PageHeader
        title={l.title}
        lead={l.lead}
        action={
          <div className="flex flex-wrap gap-2">
            {tab === "types" && approver && <button type="button" onClick={() => setPanel("type")} className={secondary}>{l.newType}</button>}
            {can("staff.leave.create") && <AddButton label={l.ask} onClick={() => setPanel("ask")} />}
          </div>
        }
      />
      <Tabs value={tab} onChange={setTab} tabs={[{ value: "requests", label: l.requests }, { value: "types", label: l.types }]} />
      <div className="mb-3"><Notice error={error} message={message} /></div>
      {tab === "requests" ? (
        <>
          <div className="mb-4"><Chips value={status} onChange={(v) => { setStatus(v); setPage(1); }} options={[{ value: "", label: m.common.all }, ...Object.keys(l.statuses).map((k) => ({ value: k, label: l.statuses[k] }))]} /></div>
          <Table
            rows={result?.data ?? null}
            rowKey={(r) => r.id}
            empty={l.noRequests}
            minWidth={820}
            columns={[
              { label: m.common.name, cell: (r) => <bdi className="font-semibold">{r.staff ? `${r.staff.first_name_en} ${r.staff.last_name_en ?? ""}` : ""}</bdi> },
              { label: l.type, cell: (r) => <bdi>{r.leave_type?.name}</bdi> },
              { label: m.common.date, cell: (r) => <span>{f.date(r.start_date)}{r.end_date !== r.start_date && <> – {f.date(r.end_date)}</>}</span> },
              { label: l.days, cell: (r) => <span className="tabular-nums">{Number(r.days)}</span> },
              { label: m.common.reason, cell: (r) => <bdi className="line-clamp-2 text-[#6b6985]">{r.reason}</bdi> },
              { label: m.common.status, cell: (r) => <Pill label={l.statuses[r.status] ?? r.status} tone={LEAVE_TONE[r.status]} /> },
              { label: "", className: "text-end", cell: (r) => (
                <div className="flex justify-end gap-1.5">
                  {r.status === "PENDING" && approver && (
                    <>
                      <button type="button" disabled={busy === r.id} onClick={() => act(r, `/leave-requests/${r.id}/decision`, { decision: "APPROVED" }, l.statuses.APPROVED)} className={secondary}>{l.approve}</button>
                      <button type="button" disabled={busy === r.id} onClick={() => act(r, `/leave-requests/${r.id}/decision`, { decision: "REJECTED" }, l.statuses.REJECTED)} className={quiet}>{l.reject}</button>
                    </>
                  )}
                  {r.status === "PENDING" && !approver && (
                    <button type="button" disabled={busy === r.id} onClick={() => act(r, `/leave-requests/${r.id}/cancel`, {}, l.statuses.CANCELLED)} className={quiet}>{l.cancel}</button>
                  )}
                </div>
              ) },
            ]}
          />
          <Pager page={page} last={result?.meta.last_page ?? 1} onPage={setPage} />
        </>
      ) : (
        <Table rows={types} rowKey={(r) => r.id} empty={l.noTypes} minWidth={420} columns={[
          { label: m.common.name, cell: (r) => <bdi className="font-semibold">{r.name}</bdi> },
          { label: l.daysPerYear, cell: (r) => r.days_per_year ?? "—" },
          { label: l.paid, cell: (r) => (r.is_paid ? m.common.yes : m.common.no) },
        ]} />
      )}
      {panel === "ask" && <AskLeave types={types ?? []} onClose={() => setPanel("")} onSaved={() => { setPanel(""); setMessage(l.sent); setReload((n) => n + 1); }} />}
      {panel === "type" && <AddType onClose={() => setPanel("")} onSaved={() => { setPanel(""); setReload((n) => n + 1); }} />}
    </div>
  );
}

function AskLeave({ types, onClose, onSaved }: { types: LeaveType[]; onClose: () => void; onSaved: () => void }) {
  const { t, can } = useSession();
  const m = t.m;
  const l = m.leave;
  const f = useFormat();
  const [form, setForm] = useState({ staff_id: "", leave_type_id: types[0]?.id ?? "", start_date: f.today, end_date: f.today, reason: "" });
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const set = (k: keyof typeof form, v: string) => setForm((x) => ({ ...x, [k]: v }));
  const save = () => {
    setBusy(true);
    setError(null);
    api("/leave-requests", { method: "POST", body: JSON.stringify({ ...form, staff_id: form.staff_id || null, reason: form.reason || null }) })
      .then(onSaved)
      .catch((e) => setError(errorText(e, m.common.failed)))
      .finally(() => setBusy(false));
  };
  return (
    <Drawer title={l.ask} onClose={onClose}>
      {can("staff.leave.approve") && can("staff.staff.read") && (
        <>
          <label className="flex items-center gap-2 text-sm"><input type="radio" checked={!form.staff_id} onChange={() => set("staff_id", "")} className="accent-[#6c5ce7]" />{l.me}</label>
          <Picker<StaffMember>
            label={l.forWhom}
            placeholder={m.staff.search}
            path="/staff?filter[status]=ACTIVE"
            value={form.staff_id}
            onPick={(s) => set("staff_id", s.id)}
            render={(s) => <><bdi className="flex-1">{`${s.first_name_en} ${s.last_name_en ?? ""}`}</bdi><span className="text-xs text-[#8a88a6]"><bdi>{s.designation}</bdi></span></>}
          />
        </>
      )}
      <Label text={l.type}>
        <select value={form.leave_type_id} onChange={(e) => set("leave_type_id", e.target.value)} className={field}>
          {types.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}
        </select>
      </Label>
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={m.common.from}><input type="date" value={form.start_date} onChange={(e) => set("start_date", e.target.value)} className={field} /></Label>
        <Label text={m.common.to}><input type="date" value={form.end_date} onChange={(e) => set("end_date", e.target.value)} className={field} /></Label>
      </div>
      <Label text={m.common.reason}><textarea value={form.reason} onChange={(e) => set("reason", e.target.value)} className={textarea} /></Label>
      <Notice error={error} />
      <button type="button" onClick={save} disabled={busy || !form.leave_type_id} className={primary}>{l.ask}</button>
    </Drawer>
  );
}

function AddType({ onClose, onSaved }: { onClose: () => void; onSaved: () => void }) {
  const { t } = useSession();
  const m = t.m;
  const l = m.leave;
  const [form, setForm] = useState({ name: "", days_per_year: "", is_paid: true });
  const [error, setError] = useState<string | null>(null);
  const save = () => {
    setError(null);
    api("/leave-types", { method: "POST", body: JSON.stringify({ ...form, days_per_year: form.days_per_year ? Number(form.days_per_year) : null }) })
      .then(onSaved)
      .catch((e) => setError(errorText(e, m.common.failed)));
  };
  return (
    <Drawer title={l.newType} onClose={onClose}>
      <Label text={m.common.name}><input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} className={field} /></Label>
      <Label text={l.daysPerYear}><input inputMode="numeric" dir="ltr" value={form.days_per_year} onChange={(e) => setForm({ ...form, days_per_year: e.target.value })} className={field} /></Label>
      <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.is_paid} onChange={(e) => setForm({ ...form, is_paid: e.target.checked })} className="accent-[#6c5ce7]" />{l.paid}</label>
      <Notice error={error} />
      <button type="button" onClick={save} disabled={!form.name} className={primary}>{m.common.save}</button>
    </Drawer>
  );
}
