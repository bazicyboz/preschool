"use client";

import { useSearchParams } from "next/navigation";
import { useCallback, useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { Card, errorText, field, Label, Notice, PageHeader, Pill, primary, Tabs, useFormat } from "@/components/kit";
import { ATTENDANCE_TONE } from "@/components/portal";
import { api } from "@/lib/api";
import { type DailyLog, type Observation, RATING_TONE } from "@/lib/models";

type Child = {
  id: string; first_name_en: string; last_name_en: string | null; first_name_ar: string | null; last_name_ar: string | null; preferred_name: string | null;
  active_enrollment?: { class_section?: { name: string } | null } | null;
  allergies?: { id: string; allergen: string; reaction: string | null; severity: string; action_plan: string | null }[];
  emergency_contacts?: { id: string; name: string; relation: string; phone: string; can_pickup: boolean }[];
};
type Day = { date: string; status: string; check_in_at: string | null; check_out_at: string | null; picked_up_by: string | null; absence_reason: string | null };
type TabKey = "day" | "care" | "attendance" | "progress" | "details";
type Care = { id: string; kind: string; occurred_at: string; note: string | null };
type Report = { id: string; kind: string; occurred_at: string; location: string | null; description: string; injury: string | null; first_aid: string | null; parent_acknowledged_at: string | null; status: string };

export default function PortalChildPage() {
  const id = useSearchParams().get("id") ?? "";
  const { t, can } = useSession();
  const m = t.m;
  const p = m.portal;
  const c = m.classroom;
  const f = useFormat();
  const [tab, setTab] = useState<TabKey>("day");
  const [child, setChild] = useState<Child | null>(null);
  const [missing, setMissing] = useState(false);
  const [logs, setLogs] = useState<DailyLog[] | null>(null);
  const [days, setDays] = useState<Day[] | null>(null);
  const [notes, setNotes] = useState<Observation[] | null>(null);
  const [care, setCare] = useState<Care[] | null>(null);
  const [reports, setReports] = useState<Report[] | null>(null);
  const [readTick, setReadTick] = useState(0);
  const [contact, setContact] = useState({ name: "", relation: "", phone: "", can_pickup: false });
  const [error, setError] = useState<string | null>(null);
  const [message, setMessage] = useState<string | null>(null);

  const load = useCallback(() => api<{ data: Child }>(`/parent/children/${id}`).then((r) => setChild(r.data)).catch(() => setMissing(true)), [id]);
  useEffect(() => { load(); }, [load]);
  useEffect(() => {
    api<{ data: DailyLog[] }>(`/parent/children/${id}/daily-logs`).then((r) => setLogs(r.data)).catch(() => setLogs([]));
    api<{ data: Day[] }>(`/parent/children/${id}/attendance`).then((r) => setDays(r.data)).catch(() => setDays([]));
    api<{ data: Observation[] }>(`/parent/children/${id}/observations`).then((r) => setNotes(r.data)).catch(() => setNotes([]));
    api<{ data: Care[] }>(`/parent/children/${id}/care`).then((r) => setCare(r.data)).catch(() => setCare([]));
  }, [id]);
  useEffect(() => {
    api<{ data: Report[] }>(`/parent/children/${id}/incidents`).then((r) => setReports(r.data)).catch(() => setReports([]));
  }, [id, readTick]);

  if (!can("portal.child.read")) return <p className="text-sm text-[#6b6985]">{m.common.noAccess}</p>;
  if (missing) return <p className="text-sm text-[#6b6985]">{m.common.notFound}</p>;
  if (!child) return <p className="text-sm text-[#8a88a6]">{t.loading}</p>;

  const addContact = () => {
    setError(null);
    setMessage(null);
    api(`/parent/children/${id}/emergency-contacts`, { method: "POST", body: JSON.stringify(contact) })
      .then(() => { setMessage(p.contactAdded); setContact({ name: "", relation: "", phone: "", can_pickup: false }); return load(); })
      .catch((e) => setError(errorText(e, m.common.failed)));
  };
  const empty = (text: string) => <p className="rounded-[14px] bg-[#f7f6fc] p-4 text-sm text-[#6b6985]">{text}</p>;

  return (
    <div>
      <PageHeader
        title={f.name(`${child.first_name_en} ${child.last_name_en ?? ""}`.trim(), [child.first_name_ar, child.last_name_ar].filter(Boolean).join(" "))}
        lead={child.active_enrollment?.class_section?.name}
        back={{ href: "/portal", label: p.title }}
      />
      <Tabs value={tab} onChange={setTab} tabs={(Object.keys(p.tabs) as TabKey[]).map((k) => ({ value: k, label: p.tabs[k] }))} />
      {tab === "day" && (logs === null ? <p className="text-sm text-[#8a88a6]">{t.loading}</p> : logs.length === 0 ? empty(p.noLogs) : (
        <div className="flex flex-col gap-3">
          {logs.map((l) => (
            <Card key={l.id} title={f.date(l.log_date)} action={l.mood ? <Pill label={c.moods[l.mood] ?? l.mood} tone="purple" /> : undefined}>
              <div className="flex flex-col gap-2 text-sm">
                {l.meals && l.meals.length > 0 && (
                  <p>{l.meals.map((x) => `${c.meals[x.meal] ?? x.meal}: ${c.amounts[x.amount] ?? x.amount}`).join(" · ")}</p>
                )}
                {l.nap_start && <p>{c.nap}: <bdi dir="ltr">{f.time(l.nap_start)}{l.nap_end && ` – ${f.time(l.nap_end)}`}</bdi></p>}
                {l.activities && <p className="whitespace-pre-line"><bdi>{l.activities}</bdi></p>}
                {l.teacher_note && <p className="rounded-xl bg-[#f1effe] p-3 text-[#4b3fc0]"><bdi>{l.teacher_note}</bdi></p>}
              </div>
            </Card>
          ))}
        </div>
      ))}
      {tab === "care" && (
        <div className="flex flex-col gap-5">
          <section>
            <h2 className="mb-2 text-sm font-semibold">{p.careToday}</h2>
            {care === null ? <p className="text-sm text-[#8a88a6]">{t.loading}</p> : care.length === 0 ? empty(p.noCare) : (
              <ul className="flex flex-col divide-y divide-[#f0eff6] rounded-2xl border border-[#f0eff6] px-4 text-sm">
                {care.map((e) => <li key={e.id} className="flex gap-3 py-2"><span className="tabular-nums text-[#8a88a6]">{f.time(e.occurred_at)}</span><span>{m.facility.kinds[e.kind] ?? e.kind}</span>{e.note && <bdi className="text-[#6b6985]">{e.note}</bdi>}</li>)}
              </ul>
            )}
          </section>
          <section>
            <h2 className="mb-2 text-sm font-semibold">{p.incidents}</h2>
            {reports === null ? <p className="text-sm text-[#8a88a6]">{t.loading}</p> : reports.length === 0 ? empty(p.noIncidents) : (
              <div className="flex flex-col gap-3">
                {reports.map((r) => (
                  <article key={r.id} className="rounded-2xl border border-[#f0eff6] p-4">
                    <div className="mb-1.5 flex flex-wrap items-center gap-2">
                      <Pill label={m.facility.incidentKinds[r.kind] ?? r.kind} tone={r.kind === "ACCIDENT" ? "orange" : "blue"} />
                      <span className="text-xs text-[#8a88a6]">{f.dateTime(r.occurred_at)}{r.location ? ` · ${r.location}` : ""}</span>
                    </div>
                    <p className="whitespace-pre-line text-sm"><bdi>{r.description}</bdi></p>
                    {r.injury && <p className="mt-1 text-sm"><span className="text-[#6b6985]">{m.facility.injury}: </span><bdi>{r.injury}</bdi></p>}
                    {r.first_aid && <p className="mt-1 text-sm"><span className="text-[#6b6985]">{m.facility.firstAid}: </span><bdi>{r.first_aid}</bdi></p>}
                    <div className="mt-3">
                      {r.parent_acknowledged_at ? <span className="text-xs text-[#177a70]">{p.youRead.replace("{date}", f.dateTime(r.parent_acknowledged_at))}</span> : (
                        <button type="button" onClick={() => api(`/parent/incidents/${r.id}/acknowledge`, { method: "POST" }).then(() => setReadTick((n) => n + 1)).catch((e) => setError(errorText(e, m.common.failed)))} className={primary}>{p.readIt}</button>
                      )}
                    </div>
                  </article>
                ))}
              </div>
            )}
          </section>
        </div>
      )}
      {tab === "attendance" && (days === null ? <p className="text-sm text-[#8a88a6]">{t.loading}</p> : days.length === 0 ? empty(p.noAttendance) : (
        <ul className="flex flex-col gap-1.5 text-sm">
          {days.map((d) => (
            <li key={d.date} className="flex flex-wrap items-center gap-3 rounded-xl bg-[#f7f6fc] px-3 py-2.5">
              <span className="w-32 font-semibold">{f.date(d.date)}</span>
              <Pill label={m.attendance.statuses[d.status] ?? d.status} tone={ATTENDANCE_TONE[d.status]} />
              <bdi className="flex-1 text-xs text-[#6b6985]" dir="ltr">{[d.check_in_at && f.time(d.check_in_at), d.check_out_at && f.time(d.check_out_at)].filter(Boolean).join(" – ")}</bdi>
              {d.absence_reason && <bdi className="text-xs text-[#6b6985]">{d.absence_reason}</bdi>}
            </li>
          ))}
        </ul>
      ))}
      {tab === "progress" && (notes === null ? <p className="text-sm text-[#8a88a6]">{t.loading}</p> : notes.length === 0 ? empty(p.noProgress) : (
        <div className="flex flex-col gap-3">
          {notes.map((o) => (
            <article key={o.id} className="rounded-2xl border border-[#f0eff6] p-4">
              <div className="mb-1.5 flex flex-wrap items-center gap-2">
                <bdi className="flex-1 font-semibold">{f.name(o.domain?.name_en, o.domain?.name_ar)}</bdi>
                {o.rating && <Pill label={c.ratings[o.rating]} tone={RATING_TONE[o.rating]} />}
                <span className="text-xs text-[#8a88a6]">{f.date(o.observed_on)}</span>
              </div>
              {o.milestone && <p className="text-xs font-semibold text-[#6b6985]"><bdi>{o.milestone}</bdi></p>}
              <p className="mt-1 whitespace-pre-line text-sm"><bdi>{o.note}</bdi></p>
            </article>
          ))}
        </div>
      ))}
      {tab === "details" && (
        <div className="grid gap-4 lg:grid-cols-2">
          <Card title={p.allergies} tone={child.allergies?.length ? "red" : undefined}>
            {child.allergies?.length ? (
              <ul className="flex flex-col gap-2 text-sm">
                {child.allergies.map((a) => (
                  <li key={a.id}>
                    <bdi className="font-semibold">{a.allergen}</bdi> · {m.students.severities[a.severity] ?? a.severity}
                    {a.action_plan && <div className="text-xs"><bdi>{a.action_plan}</bdi></div>}
                  </li>
                ))}
              </ul>
            ) : <p className="text-sm text-[#6b6985]">{p.noAllergies}</p>}
          </Card>
          <Card title={p.contacts}>
            <ul className="mb-3 flex flex-col gap-1.5 text-sm">
              {child.emergency_contacts?.map((e) => (
                <li key={e.id} className="flex flex-wrap items-center gap-2 rounded-xl bg-[#f7f6fc] px-3 py-2">
                  <bdi className="flex-1 font-semibold">{e.name}</bdi>
                  <bdi className="text-xs text-[#6b6985]">{e.relation}</bdi>
                  <a href={`tel:${e.phone}`} dir="ltr" className="text-brand">{e.phone}</a>
                  {e.can_pickup && <Pill label={p.canPickup} tone="green" />}
                </li>
              ))}
            </ul>
            <div className="grid grid-cols-2 gap-2">
              <Label text={m.common.name}><input value={contact.name} onChange={(e) => setContact({ ...contact, name: e.target.value })} className={field} /></Label>
              <Label text={m.common.relation}><input value={contact.relation} onChange={(e) => setContact({ ...contact, relation: e.target.value })} className={field} /></Label>
              <Label text={m.common.phone} className="col-span-2"><input type="tel" dir="ltr" value={contact.phone} onChange={(e) => setContact({ ...contact, phone: e.target.value })} className={field} /></Label>
            </div>
            <label className="mt-2 flex items-center gap-2 text-sm"><input type="checkbox" checked={contact.can_pickup} onChange={(e) => setContact({ ...contact, can_pickup: e.target.checked })} className="accent-[#6c5ce7]" />{p.canPickup}</label>
            <div className="mt-2"><Notice error={error} message={message} /></div>
            <button type="button" onClick={addContact} disabled={!contact.name || !contact.relation || !contact.phone} className={`${primary} mt-2 w-full`}>{p.addContact}</button>
          </Card>
        </div>
      )}
    </div>
  );
}
