"use client";

import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { errorText, field, Label, Notice, PageHeader, Pill, primary, secondary, textarea, useFormat } from "@/components/kit";
import { fill } from "@/components/pickers";
import { ClassroomNav } from "@/components/SubNav";
import { api } from "@/lib/api";
import { classesPath, type ClassSection, useLookup } from "@/lib/lookups";
import type { DailyLog } from "@/lib/models";

type Kid = { id: string; student_no: string; first_name_en: string; last_name_en: string | null; first_name_ar: string | null; last_name_ar: string | null };
type Row = { student: Kid; log: DailyLog | null };
const MEALS = ["BREAKFAST", "SNACK", "LUNCH", "AFTERNOON_SNACK"];

export default function DailyLogsPage() {
  const { t, can } = useSession();
  const m = t.m;
  const c = m.classroom;
  const f = useFormat();
  const classes = useLookup<ClassSection>(classesPath);
  const [picked, setPicked] = useState("");
  const [date, setDate] = useState(f.today);
  const [rows, setRows] = useState<Row[] | null>(null);
  const [reload, setReload] = useState(0);
  const [message, setMessage] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const classId = picked || classes[0]?.id || "";

  useEffect(() => {
    if (!classId) return;
    api<{ data: Row[] }>(`/daily-logs?class_section_id=${classId}&date=${date}`).then((r) => setRows(r.data)).catch((e) => { setRows([]); setError(errorText(e, m.common.failed)); });
  }, [classId, date, reload, m.common.failed]);

  if (!can("academics.daily_log.read")) return <p className="text-sm text-[#6b6985]">{m.common.noAccess}</p>;
  const canWrite = can("academics.daily_log.update");
  const unsent = rows?.filter((r) => r.log && !r.log.published_at).length ?? 0;

  const publish = () => {
    setError(null);
    api<{ data: { published: number } }>("/daily-logs/publish", { method: "POST", body: JSON.stringify({ class_section_id: classId, date }) })
      .then((r) => { setMessage(fill(c.publishedCount, { n: r.data.published })); setReload((n) => n + 1); })
      .catch((e) => setError(errorText(e, m.common.failed)));
  };

  return (
    <div>
      <ClassroomNav />
      <PageHeader title={c.dailyLogs} lead={c.logsLead} action={canWrite && unsent > 0 ? <button type="button" onClick={publish} className={primary}>{c.publish} ({unsent})</button> : undefined} />
      <div className="mb-4 flex flex-wrap gap-2.5">
        <select aria-label={m.common.class} value={classId} onChange={(e) => { setPicked(e.target.value); setRows(null); }} className={field}>
          {classes.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}
        </select>
        <input type="date" aria-label={m.common.date} max={f.today} value={date} onChange={(e) => { setDate(e.target.value || f.today); setRows(null); }} className={field} />
      </div>
      <div className="mb-3"><Notice error={error} message={message} /></div>
      {rows === null ? <p className="text-sm text-[#8a88a6]">{t.loading}</p> : (
        <div className="grid gap-3 lg:grid-cols-2">
          {rows.map((r) => <LogCard key={`${r.student.id}-${date}`} row={r} date={date} canWrite={canWrite} onSaved={() => setReload((n) => n + 1)} />)}
        </div>
      )}
    </div>
  );
}

/** Dubai wall-clock HH:MM for a stored time, and back. */
const toClock = (iso: string | null) => (iso ? new Intl.DateTimeFormat("en-GB", { hour: "2-digit", minute: "2-digit", hour12: false, timeZone: "Asia/Dubai" }).format(new Date(iso)) : "");
const fromClock = (date: string, clock: string) => (clock ? `${date}T${clock}:00+04:00` : null);

function LogCard({ row, date, canWrite, onSaved }: { row: Row; date: string; canWrite: boolean; onSaved: () => void }) {
  const { t } = useSession();
  const m = t.m;
  const c = m.classroom;
  const f = useFormat();
  const log = row.log;
  const [mood, setMood] = useState(log?.mood ?? "");
  const [meals, setMeals] = useState<Record<string, string>>(Object.fromEntries((log?.meals ?? []).map((x) => [x.meal, x.amount])));
  const [nap, setNap] = useState({ from: toClock(log?.nap_start ?? null), to: toClock(log?.nap_end ?? null) });
  const [activities, setActivities] = useState(log?.activities ?? "");
  const [note, setNote] = useState(log?.teacher_note ?? "");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [saved, setSaved] = useState(false);
  const k = row.student;

  const save = () => {
    setBusy(true);
    setError(null);
    setSaved(false);
    const body = {
      student_id: k.id,
      log_date: date,
      mood: mood || null,
      meals: Object.entries(meals).filter(([, v]) => v).map(([meal, amount]) => ({ meal, amount })),
      nap_start: fromClock(date, nap.from),
      nap_end: fromClock(date, nap.to),
      activities: activities || null,
      teacher_note: note || null,
    };
    api("/daily-logs", { method: "PUT", body: JSON.stringify(body) })
      .then(() => { setSaved(true); onSaved(); })
      .catch((e) => setError(errorText(e, m.common.failed)))
      .finally(() => setBusy(false));
  };

  return (
    <section className="flex flex-col gap-3 rounded-2xl border border-[#f0eff6] p-4">
      <div className="flex items-center gap-2">
        <bdi className="flex-1 font-semibold">{f.name(`${k.first_name_en} ${k.last_name_en ?? ""}`, [k.first_name_ar, k.last_name_ar].filter(Boolean).join(" "))}</bdi>
        {log?.published_at ? <Pill label={c.published} tone="green" /> : log ? <Pill label={m.fees.statuses.DRAFT} tone="grey" /> : <Pill label={c.notStarted} tone="grey" />}
      </div>
      <fieldset disabled={!canWrite} className="flex flex-col gap-3">
        <div className="flex flex-wrap gap-1.5" role="group" aria-label={c.mood}>
          {Object.keys(c.moods).map((x) => (
            <button key={x} type="button" aria-pressed={mood === x} onClick={() => setMood(mood === x ? "" : x)} className={`h-8 rounded-lg px-2.5 text-xs font-semibold ${mood === x ? "bg-brand text-white" : "bg-[#f4f4f9] text-[#4b4966]"}`}>{c.moods[x]}</button>
          ))}
        </div>
        <div className="grid grid-cols-2 gap-2">
          {MEALS.map((meal) => (
            <Label key={meal} text={c.meals[meal]}>
              <select value={meals[meal] ?? ""} onChange={(e) => setMeals({ ...meals, [meal]: e.target.value })} className={field}>
                <option value="">—</option>
                {Object.keys(c.amounts).map((a) => <option key={a} value={a}>{c.amounts[a]}</option>)}
              </select>
            </Label>
          ))}
          <Label text={c.napFrom}><input type="time" value={nap.from} onChange={(e) => setNap({ ...nap, from: e.target.value })} className={field} /></Label>
          <Label text={c.napTo}><input type="time" value={nap.to} onChange={(e) => setNap({ ...nap, to: e.target.value })} className={field} /></Label>
        </div>
        <Label text={c.activities}><textarea value={activities} onChange={(e) => setActivities(e.target.value)} className={textarea} /></Label>
        <Label text={c.teacherNote}><textarea value={note} onChange={(e) => setNote(e.target.value)} className={textarea} /></Label>
      </fieldset>
      <Notice error={error} message={saved ? m.common.saved : null} />
      {canWrite && <button type="button" onClick={save} disabled={busy} className={secondary}>{c.saveLog}</button>}
    </section>
  );
}
