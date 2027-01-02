"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { dayText, type Enrolment, hhmm, type Pkg } from "@/components/daycare";
import { DaycareToday, GivePlaces } from "@/components/daycareplaces";
import { Chips, Drawer, errorText, Facts, field, Label, Notice, Pager, PageHeader, Pill, primary, SearchBox, secondary, Table, Tabs, useFormat } from "@/components/kit";
import { api, type Paginated } from "@/lib/api";

type Summary = { children: number; places_left: number; billed_this_month: string; to_collect: string; billed_month: boolean };
type Settings = { registration_fee: string; deposit: string; late_pickup_fee: string; late_pickup_block_minutes: number; late_pickup_grace_minutes: number; extra_day_fee: string; invoice_due_days: number };
type Detail = Enrolment & { visits: { id: string; date: string; hours: string | null }[]; invoices: { id: string; invoice_no: string; installment_label: string | null; issue_date: string; total: string; balance_due: string; status: string }[] };

export default function DaycarePage() {
  const { t, can, me, locale } = useSession();
  const d = t.m.daycare;
  const f = useFormat();
  const router = useRouter();
  const schoolId = me?.schools[0]?.id ?? "";
  const params = useSearchParams();
  type TabKey = "today" | "enrolments" | "place" | "packages";
  const [tab, setTab] = useState<TabKey>((params.get("tab") as TabKey) || "enrolments");
  const [unplaced, setUnplaced] = useState(0);
  const [summary, setSummary] = useState<Summary | null>(null);
  const [rows, setRows] = useState<Paginated<Enrolment> | null>(null);
  const [state, setState] = useState("current");
  const [search, setSearch] = useState("");
  const [page, setPage] = useState(1);
  const [open, setOpen] = useState<string | null>(null);
  const [reload, setReload] = useState(0);
  const [notice, setNotice] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    api<{ data: Summary }>("/daycare/summary").then((r) => setSummary(r.data)).catch(() => undefined);
  }, [reload]);
  useEffect(() => {
    if (!schoolId || !can("daycare.enrolment.create")) return;
    api<{ data: unknown[] }>(`/daycare/unplaced?school_id=${schoolId}`).then((r) => setUnplaced(r.data.length)).catch(() => undefined);
  }, [schoolId, reload, can]);
  useEffect(() => {
    api<Paginated<Enrolment>>(`/daycare/enrolments?per_page=25&page=${page}&state=${state}&search=${encodeURIComponent(search)}`).then(setRows).catch(() => setRows({ data: [], meta: { current_page: 1, last_page: 1, total: 0, per_page: 25 } } as unknown as Paginated<Enrolment>));
  }, [page, state, search, reload]);

  if (!can("daycare.enrolment.read")) return <p className="text-sm text-[#6b6985]">{t.m.common.noAccess}</p>;
  const month = new Intl.DateTimeFormat(locale === "ar" ? "ar-AE" : "en-GB", { month: "long", year: "numeric", timeZone: "Asia/Dubai" }).format(new Date());
  const bill = () => {
    setError(null);
    const period = new Intl.DateTimeFormat("en-CA", { year: "numeric", month: "2-digit", timeZone: "Asia/Dubai" }).format(new Date()).slice(0, 7);
    api<{ data: { created: number; total: string } }>("/daycare/billing-run", { method: "POST", body: JSON.stringify({ period }) })
      .then((r) => { setNotice(r.data.created ? d.billed.replace("{n}", String(r.data.created)).replace("{month}", month).replace("{total}", f.money(r.data.total)) : d.billedNone.replace("{month}", month)); setReload((x) => x + 1); })
      .catch((e) => setError(errorText(e, t.m.common.failed)));
  };

  return (
    <div>
      <PageHeader title={d.title} lead={d.lead} action={
        <div className="flex flex-wrap gap-2">
          {can("daycare.billing.run") && can("finance.invoice.create") && <button type="button" onClick={bill} className={secondary}>{d.billMonth}</button>}
          {can("daycare.enrolment.create") && can("finance.invoice.create") && <Link href={`/${locale}/daycare/new`} className={primary}>+ {d.newEnrol}</Link>}
        </div>
      } />
      <div className="mb-3"><Notice error={error} message={notice} /></div>
      <div className="mb-5 grid grid-cols-2 gap-3 md:grid-cols-4">
        {([["children", summary?.children], ["places", summary?.places_left], ["billed", summary ? f.money(summary.billed_this_month) : null], ["toCollect", summary ? f.money(summary.to_collect) : null]] as const).map(([k, v]) => (
          <div key={k} className="rounded-2xl border border-[#eceaf5] bg-white p-3.5"><div className={`text-xl font-bold tabular-nums ${k === "toCollect" ? "text-[#c0264a]" : ""}`}>{v ?? "…"}</div><div className="text-xs text-[#6b6985]">{d.tiles[k]}</div></div>
        ))}
      </div>
      <div className="mb-4"><Tabs<TabKey> tabs={[
        { value: "today", label: t.m.care.tabs.today },
        { value: "enrolments", label: d.tabs.enrolments },
        ...(can("daycare.enrolment.create") && (unplaced > 0 || tab === "place") ? [{ value: "place" as TabKey, label: `${t.m.care.tabs.place}${unplaced ? ` (${unplaced})` : ""}` }] : []),
        { value: "packages", label: d.tabs.packages },
      ]} value={tab} onChange={setTab} /></div>

      {tab === "enrolments" && (
        <>
          <div className="mb-3 flex flex-wrap items-center gap-3">
            <Chips options={[{ value: "current", label: d.current }, { value: "ended", label: d.ended }]} value={state} onChange={(v) => { setState(v); setPage(1); }} />
            <SearchBox value={search} onChange={(v) => { setSearch(v); setPage(1); }} placeholder={d.search} />
          </div>
          <Table
            rows={rows?.data ?? null}
            rowKey={(r) => r.id}
            empty={d.none}
            onRow={(r) => setOpen(r.id)}
            columns={[
              { label: d.child, cell: (r) => <span><bdi className="font-semibold">{f.name(`${r.student?.first_name_en ?? ""} ${r.student?.last_name_en ?? ""}`.trim(), r.student?.first_name_ar ? `${r.student.first_name_ar} ${r.student.last_name_ar ?? ""}`.trim() : null)}</bdi><span className="block text-xs text-[#8a88a6]" dir="ltr">{r.student?.student_no}</span></span> },
              { label: d.package, cell: (r) => f.name(r.package?.name_en, r.package?.name_ar) },
              { label: d.days, cell: (r) => <span className="text-[13px]">{dayText(r.weekdays, d.weekdays, d.everyDay, d.asBooked)}</span> },
              { label: d.room, cell: (r) => f.name(r.room?.name_en, r.room?.name_ar) },
              { label: d.start, cell: (r) => <span className="text-[13px]">{f.date(r.start_date)}{r.end_date && <span className="block text-xs text-[#8a88a6]">{d.endedOn.replace("{date}", f.date(r.end_date))}</span>}</span> },
              { label: d.balance, cell: (r) => Number(r.balance_due ?? 0) > 0 ? <Pill label={f.money(r.balance_due)} tone="red" /> : <Pill label={d.paid} tone="green" /> },
            ]}
          />
          {rows && rows.meta.last_page > 1 && <Pager page={page} last={rows.meta.last_page} onPage={setPage} />}
        </>
      )}
      {tab === "packages" && schoolId && <Packages schoolId={schoolId} />}
      {tab === "today" && schoolId && <DaycareToday schoolId={schoolId} />}
      {tab === "place" && schoolId && <GivePlaces schoolId={schoolId} onDone={() => setReload((x) => x + 1)} />}
      {open && <EnrolmentDrawer id={open} onClose={() => setOpen(null)} onChange={() => setReload((x) => x + 1)} onInvoice={(id) => router.push(`/${locale}/invoices/view?id=${id}`)} />}
    </div>
  );
}

function EnrolmentDrawer({ id, onClose, onChange, onInvoice }: { id: string; onClose: () => void; onChange: () => void; onInvoice: (id: string) => void }) {
  const { t, can } = useSession();
  const d = t.m.daycare;
  const f = useFormat();
  const [e, setE] = useState<Detail | null>(null);
  const [visitDate, setVisitDate] = useState("");
  const [hours, setHours] = useState("3");
  const [endDate, setEndDate] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [n, setN] = useState(0);
  useEffect(() => {
    api<{ data: Detail }>(`/daycare/enrolments/${id}`).then((r) => setE(r.data)).catch((x) => setError(errorText(x, t.m.common.failed)));
  }, [id, n, t.m.common.failed]);
  const act = (p: Promise<unknown>) => { setError(null); p.then(() => { setN((x) => x + 1); onChange(); }).catch((x) => setError(errorText(x, t.m.common.failed))); };
  const name = e?.student ? f.name(`${e.student.first_name_en} ${e.student.last_name_en ?? ""}`.trim(), e.student.first_name_ar) : "…";
  const visits = e?.package && e.package.billing !== "MONTHLY";

  return (
    <Drawer title={name} onClose={onClose}>
      <Notice error={error} />
      {e && (
        <>
          <Facts items={[
            [d.package, f.name(e.package?.name_en, e.package?.name_ar)],
            [d.days, dayText(e.weekdays, d.weekdays, d.everyDay, d.asBooked)],
            [d.times, <span key="t" dir="ltr">{hhmm(e.drop_off)} – {hhmm(e.pick_up)}</span>],
            [d.room, f.name(e.room?.name_en, e.room?.name_ar)],
            [d.start, f.date(e.start_date)],
            ...(e.end_date ? [[d.endDate, f.date(e.end_date)] as [string, string]] : []),
          ]} />
          <h3 className="mt-2 text-sm font-semibold">{d.invoices}</h3>
          <ul className="flex flex-col gap-1.5">
            {e.invoices.map((i) => (
              <li key={i.id} className="flex items-center gap-2 rounded-xl border border-[#f0eff6] px-3 py-2 text-sm">
                <span className="me-auto"><span className="font-semibold" dir="ltr">{i.invoice_no}</span><span className="block text-xs text-[#8a88a6]">{i.installment_label} · {f.date(i.issue_date)}</span></span>
                <span className="tabular-nums">{f.money(i.total)}</span>
                <Pill label={t.m.fees.statuses[i.status] ?? i.status} tone={i.status === "PAID" ? "green" : i.status === "VOID" ? "grey" : "orange"} />
                {can("finance.invoice.read") && <button type="button" onClick={() => onInvoice(i.id)} className="text-xs font-semibold text-brand">{d.openInvoice}</button>}
              </li>
            ))}
          </ul>
          {visits && can("daycare.enrolment.update") && can("finance.invoice.create") && (
            <div className="mt-2 rounded-2xl border border-[#f0eff6] p-3">
              <h3 className="mb-2 text-sm font-semibold">{d.bookVisit}</h3>
              <div className="flex flex-wrap items-end gap-2">
                <Label text={d.date}><input type="date" value={visitDate} onChange={(x) => setVisitDate(x.target.value)} className={field} /></Label>
                {e.package?.billing === "PER_HOUR" && <Label text={d.hours}><input type="number" min="0.5" step="0.5" value={hours} onChange={(x) => setHours(x.target.value)} className={`${field} w-24`} /></Label>}
                <button type="button" disabled={!visitDate} onClick={() => act(api(`/daycare/enrolments/${id}/visits`, { method: "POST", body: JSON.stringify({ date: visitDate, hours: e.package?.billing === "PER_HOUR" ? Number(hours) : undefined }) }))} className={primary}>{d.book}</button>
              </div>
              {e.visits.length > 0 && <p className="mt-2 text-xs text-[#6b6985]">{d.visits}: {e.visits.map((v) => f.date(v.date)).join(", ")}</p>}
            </div>
          )}
          {!e.end_date && can("daycare.enrolment.update") && (
            <div className="mt-2 flex flex-wrap items-end gap-2 rounded-2xl border border-[#f0eff6] p-3">
              <Label text={`${d.endEnrol}: ${d.endDate}`}><input type="date" value={endDate} min={e.start_date} onChange={(x) => setEndDate(x.target.value)} className={field} /></Label>
              <button type="button" disabled={!endDate} onClick={() => act(api(`/daycare/enrolments/${id}`, { method: "PATCH", body: JSON.stringify({ end_date: endDate }) }))} className={secondary}>{d.end}</button>
            </div>
          )}
        </>
      )}
    </Drawer>
  );
}

function Packages({ schoolId }: { schoolId: string }) {
  const { t, can } = useSession();
  const d = t.m.daycare;
  const f = useFormat();
  const [list, setList] = useState<Pkg[] | null>(null);
  const [edit, setEdit] = useState<Partial<Pkg> | null>(null);
  const [settings, setSettings] = useState<Settings | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [saved, setSaved] = useState<string | null>(null);
  const [n, setN] = useState(0);
  const canEdit = can("daycare.package.update");
  useEffect(() => {
    api<{ data: Pkg[] }>(`/daycare/packages?school_id=${schoolId}`).then((r) => setList(r.data)).catch(() => setList([]));
    api<{ data: Settings }>(`/daycare/settings?school_id=${schoolId}`).then((r) => setSettings(r.data)).catch(() => undefined);
  }, [schoolId, n]);
  const savePackage = () => {
    if (!edit) return;
    setError(null);
    const body = { name_en: edit.name_en, name_ar: edit.name_ar || null, billing: edit.billing, days_per_week: edit.billing === "MONTHLY" ? Number(edit.days_per_week ?? 5) : null, start_time: hhmm(edit.start_time), end_time: hhmm(edit.end_time), price: edit.price, min_hours: edit.billing === "PER_HOUR" ? Number(edit.min_hours ?? 1) : null, is_active: edit.is_active ?? true };
    (edit.id ? api(`/daycare/packages/${edit.id}`, { method: "PATCH", body: JSON.stringify(body) }) : api("/daycare/packages", { method: "POST", body: JSON.stringify({ ...body, school_id: schoolId }) }))
      .then(() => { setEdit(null); setN((x) => x + 1); }).catch((e) => setError(errorText(e, t.m.common.failed)));
  };
  const saveSettings = () => {
    if (!settings) return;
    setError(null);
    api("/daycare/settings", { method: "PATCH", body: JSON.stringify({ ...settings, school_id: schoolId }) }).then(() => setSaved(d.saved)).catch((e) => setError(errorText(e, t.m.common.failed)));
  };
  const set = (k: keyof Settings) => (e: React.ChangeEvent<HTMLInputElement>) => { setSaved(null); setSettings((s) => (s ? { ...s, [k]: e.target.value } : s)); };

  return (
    <div className="flex flex-col gap-4">
      <p className="text-sm text-[#6b6985]">{d.packLead}</p>
      <Notice error={error} message={saved} />
      <div className="grid gap-3 [grid-template-columns:repeat(auto-fill,minmax(230px,1fr))]">
        {list?.length === 0 && <p className="text-sm text-[#6b6985]">{d.noPackages}</p>}
        {list?.map((p) => (
          <button key={p.id} type="button" disabled={!canEdit} onClick={() => setEdit(p)} className="rounded-2xl border border-[#f0eff6] bg-white p-4 text-start disabled:cursor-default">
            <span className="flex items-center gap-2"><span className="me-auto font-semibold">{f.name(p.name_en, p.name_ar)}</span>{!p.is_active && <Pill label={t.users.status.DISABLED} tone="grey" />}</span>
            <span className="my-1 block text-[13px] text-[#6b6985]" dir="ltr">{hhmm(p.start_time)} – {hhmm(p.end_time)}{p.billing === "MONTHLY" && p.days_per_week && p.days_per_week < 5 ? ` · ${p.days_per_week} ${d.days.toLowerCase()}` : ""}</span>
            <span className="text-lg font-bold">{f.money(p.price)}</span> <span className="text-xs text-[#8a88a6]">{d.per[p.billing]}</span>
          </button>
        ))}
        {canEdit && <button type="button" onClick={() => setEdit({ billing: "MONTHLY", days_per_week: 5, start_time: "07:30", end_time: "17:30", is_active: true })} className="rounded-2xl border-2 border-dashed border-[#d9d5f5] p-4 text-sm font-semibold text-brand">+ {d.addPackage}</button>}
      </div>

      {settings && (
        <section className="rounded-2xl border border-[#f0eff6] bg-white p-4">
          <h2 className="mb-3 text-[15px] font-semibold">{d.feesTitle}</h2>
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <Label text={d.registration}><input inputMode="decimal" value={settings.registration_fee} onChange={set("registration_fee")} disabled={!canEdit} className={field} /></Label>
            <Label text={d.deposit}><input inputMode="decimal" value={settings.deposit} onChange={set("deposit")} disabled={!canEdit} className={field} /></Label>
            <Label text={d.dueDays}><input type="number" value={settings.invoice_due_days} onChange={set("invoice_due_days")} disabled={!canEdit} className={field} /></Label>
            <Label text={d.lateFee}><input inputMode="decimal" value={settings.late_pickup_fee} onChange={set("late_pickup_fee")} disabled={!canEdit} className={field} /></Label>
            <Label text={d.lateBlock}><input type="number" value={settings.late_pickup_block_minutes} onChange={set("late_pickup_block_minutes")} disabled={!canEdit} className={field} /></Label>
            <Label text={d.grace}><input type="number" value={settings.late_pickup_grace_minutes} onChange={set("late_pickup_grace_minutes")} disabled={!canEdit} className={field} /></Label>
            <Label text={d.extraDay}><input inputMode="decimal" value={settings.extra_day_fee} onChange={set("extra_day_fee")} disabled={!canEdit} className={field} /></Label>
          </div>
          <p className="mt-2 text-xs text-[#6b6985]">{d.extrasNote}</p>
          {canEdit && <button type="button" onClick={saveSettings} className={`${primary} mt-3`}>{d.save}</button>}
        </section>
      )}

      {edit && (
        <Drawer title={edit.id ? d.editPackage : d.addPackage} onClose={() => setEdit(null)}>
          <Notice error={error} />
          <Label text={d.nameEn}><input value={edit.name_en ?? ""} onChange={(e) => setEdit({ ...edit, name_en: e.target.value })} className={field} /></Label>
          <Label text={d.nameAr}><input dir="rtl" value={edit.name_ar ?? ""} onChange={(e) => setEdit({ ...edit, name_ar: e.target.value })} className={field} /></Label>
          <Label text={d.billingLabel}>
            <select value={edit.billing} onChange={(e) => setEdit({ ...edit, billing: e.target.value as Pkg["billing"] })} className={field}>{(["MONTHLY", "PER_DAY", "PER_HOUR"] as const).map((b) => <option key={b} value={b}>{d.billing[b]}</option>)}</select>
          </Label>
          {edit.billing === "MONTHLY" && <Label text={d.daysPerWeek}><select value={edit.days_per_week ?? 5} onChange={(e) => setEdit({ ...edit, days_per_week: Number(e.target.value) })} className={field}>{[5, 4, 3, 2, 1].map((x) => <option key={x} value={x}>{x}</option>)}</select></Label>}
          {edit.billing === "PER_HOUR" && <Label text={d.minHours}><input type="number" min={1} value={edit.min_hours ?? 1} onChange={(e) => setEdit({ ...edit, min_hours: Number(e.target.value) })} className={field} /></Label>}
          <div className="flex gap-3">
            <Label text={d.from}><input type="time" value={hhmm(edit.start_time)} onChange={(e) => setEdit({ ...edit, start_time: e.target.value })} className={field} /></Label>
            <Label text={d.to}><input type="time" value={hhmm(edit.end_time)} onChange={(e) => setEdit({ ...edit, end_time: e.target.value })} className={field} /></Label>
          </div>
          <Label text={d.price}><input inputMode="decimal" value={edit.price ?? ""} onChange={(e) => setEdit({ ...edit, price: e.target.value })} className={field} /></Label>
          <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={edit.is_active ?? true} onChange={(e) => setEdit({ ...edit, is_active: e.target.checked })} />{d.active}</label>
          <button type="button" onClick={savePackage} className={primary}>{d.save}</button>
        </Drawer>
      )}
    </div>
  );
}
