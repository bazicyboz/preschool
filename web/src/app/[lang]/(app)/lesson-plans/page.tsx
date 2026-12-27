"use client";

import { useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { AddButton, Chips, Drawer, errorText, field, Label, Notice, Pager, PageHeader, Pill, primary, secondary, Table, textarea, useFormat } from "@/components/kit";
import { ClassroomNav } from "@/components/SubNav";
import { api, type Paginated } from "@/lib/api";
import { classesPath, type ClassSection, useLookup } from "@/lib/lookups";
import { type LessonPlan, PLAN_TONE } from "@/lib/models";

type Area = { id: string; code: string; name_en: string; name_ar: string | null };
const DAYS = ["MON", "TUE", "WED", "THU", "FRI"];
const empty: Paginated<LessonPlan> = { data: [], meta: { current_page: 1, last_page: 1, total: 0, per_page: 25 } };

/** The Monday of the week a date falls in, as YYYY-MM-DD. */
function monday(date: string) {
  const d = new Date(`${date}T12:00:00Z`);
  d.setUTCDate(d.getUTCDate() - ((d.getUTCDay() + 6) % 7));
  return d.toISOString().slice(0, 10);
}

export default function LessonPlansPage() {
  const { t, can } = useSession();
  const m = t.m;
  const c = m.classroom;
  const f = useFormat();
  const classes = useLookup<ClassSection>(classesPath);
  const [classId, setClassId] = useState("");
  const [status, setStatus] = useState(useSearchParams().get("status") ?? "");
  const [page, setPage] = useState(1);
  const [result, setResult] = useState<Paginated<LessonPlan> | null>(null);
  const [open, setOpen] = useState<LessonPlan | "new" | null>(null);
  const [reload, setReload] = useState(0);

  useEffect(() => {
    const q = new URLSearchParams({ page: String(page), per_page: "25" });
    if (classId) q.set("filter[class_section_id]", classId);
    if (status) q.set("filter[status]", status);
    api<Paginated<LessonPlan>>(`/lesson-plans?${q}`).then(setResult).catch(() => setResult(empty));
  }, [classId, status, page, reload]);

  if (!can("academics.lesson_plan.read")) return <p className="text-sm text-[#6b6985]">{m.common.noAccess}</p>;

  return (
    <div>
      <ClassroomNav />
      <PageHeader title={c.lessonPlans} lead={c.plansLead} action={can("academics.lesson_plan.create") ? <AddButton label={c.newPlan} onClick={() => setOpen("new")} /> : undefined} />
      <div className="mb-3 flex flex-wrap gap-2.5">
        <select aria-label={m.common.class} value={classId} onChange={(e) => { setClassId(e.target.value); setPage(1); }} className={field}>
          <option value="">{m.common.all}</option>
          {classes.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}
        </select>
      </div>
      <div className="mb-4"><Chips value={status} onChange={(v) => { setStatus(v); setPage(1); }} options={[{ value: "", label: m.common.all }, ...Object.keys(c.planStatuses).map((k) => ({ value: k, label: c.planStatuses[k] }))]} /></div>
      <Table
        rows={result?.data ?? null}
        rowKey={(r) => r.id}
        empty={c.noPlans}
        onRow={(r) => setOpen(r)}
        columns={[
          { label: c.week, cell: (r) => f.date(r.week_start) },
          { label: c.planTitle, cell: (r) => <div><bdi className="font-semibold">{r.title}</bdi>{r.learning_area && <div className="text-xs text-[#8a88a6]"><bdi>{f.name(r.learning_area.name_en, r.learning_area.name_ar)}</bdi></div>}</div> },
          { label: m.common.class, cell: (r) => r.class_section?.name ?? "" },
          { label: c.by, cell: (r) => <bdi>{r.author ? `${r.author.first_name} ${r.author.last_name ?? ""}` : ""}</bdi> },
          { label: m.common.status, cell: (r) => <Pill label={c.planStatuses[r.status] ?? r.status} tone={PLAN_TONE[r.status]} /> },
        ]}
      />
      <Pager page={page} last={result?.meta.last_page ?? 1} onPage={setPage} />
      {open && <PlanForm plan={open === "new" ? null : open} classes={classes} onClose={() => setOpen(null)} onSaved={() => { setOpen(null); setReload((n) => n + 1); }} />}
    </div>
  );
}

function PlanForm({ plan, classes, onClose, onSaved }: { plan: LessonPlan | null; classes: ClassSection[]; onClose: () => void; onSaved: () => void }) {
  const { t, can } = useSession();
  const m = t.m;
  const c = m.classroom;
  const f = useFormat();
  const areas = useLookup<Area>("/learning-areas");
  const locked = plan?.status === "APPROVED" || (plan !== null && !can("academics.lesson_plan.update"));
  const [form, setForm] = useState({
    class_section_id: plan?.class_section_id ?? classes[0]?.id ?? "",
    learning_area_id: plan?.learning_area_id ?? "",
    week_start: plan?.week_start ?? monday(f.today),
    title: plan?.title ?? "",
    objectives: plan?.objectives ?? "",
    resources: plan?.resources ?? "",
  });
  const [content, setContent] = useState<Record<string, string>>(plan?.content ?? {});
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const set = (k: keyof typeof form, v: string) => setForm((x) => ({ ...x, [k]: v }));

  const send = (method: string, path: string, body: object | null) => {
    setBusy(true);
    setError(null);
    return api(path, { method, body: body ? JSON.stringify(body) : undefined })
      .then(onSaved)
      .catch((e) => setError(errorText(e, m.common.failed)))
      .finally(() => setBusy(false));
  };
  const save = (submit: boolean) => {
    const body = { ...form, learning_area_id: form.learning_area_id || null, objectives: form.objectives || null, resources: form.resources || null, content, ...(plan ? { status: submit ? "SUBMITTED" : "DRAFT" } : {}) };
    if (plan) return send("PATCH", `/lesson-plans/${plan.id}`, body);
    // A new plan starts as a draft; sending it for approval is a second step.
    setBusy(true);
    setError(null);
    api<{ data: LessonPlan }>("/lesson-plans", { method: "POST", body: JSON.stringify(body) })
      .then((r) => (submit ? api(`/lesson-plans/${r.data.id}`, { method: "PATCH", body: JSON.stringify({ status: "SUBMITTED" }) }) : null))
      .then(onSaved)
      .catch((e) => setError(errorText(e, m.common.failed)))
      .finally(() => setBusy(false));
  };

  return (
    <Drawer title={plan ? plan.title : c.newPlan} onClose={onClose}>
      {plan && <Pill label={c.planStatuses[plan.status] ?? plan.status} tone={PLAN_TONE[plan.status]} />}
      <fieldset disabled={locked} className="flex flex-col gap-3">
        <Label text={c.planTitle}><input value={form.title} onChange={(e) => set("title", e.target.value)} className={field} /></Label>
        <div className="grid grid-cols-2 gap-2.5">
          <Label text={m.common.class}>
            <select value={form.class_section_id} onChange={(e) => set("class_section_id", e.target.value)} className={field}>
              {classes.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}
            </select>
          </Label>
          <Label text={c.week}><input type="date" value={form.week_start} onChange={(e) => set("week_start", monday(e.target.value || f.today))} className={field} /></Label>
        </div>
        <Label text={c.area}>
          <select value={form.learning_area_id} onChange={(e) => set("learning_area_id", e.target.value)} className={field}>
            <option value="">{m.common.none}</option>
            {areas.map((a) => <option key={a.id} value={a.id}>{f.name(a.name_en, a.name_ar)}</option>)}
          </select>
        </Label>
        <Label text={c.objectives}><textarea value={form.objectives} onChange={(e) => set("objectives", e.target.value)} className={textarea} /></Label>
        {DAYS.map((d) => (
          <Label key={d} text={c.days[d]}><textarea value={content[d] ?? ""} onChange={(e) => setContent({ ...content, [d]: e.target.value })} className={textarea} /></Label>
        ))}
        <Label text={c.resources}><textarea value={form.resources} onChange={(e) => set("resources", e.target.value)} className={textarea} /></Label>
      </fieldset>
      <Notice error={error} />
      <div className="flex flex-wrap gap-2">
        {!locked && (
          <>
            <button type="button" onClick={() => save(false)} disabled={busy || !form.title || !form.class_section_id} className={secondary}>{c.saveDraft}</button>
            <button type="button" onClick={() => save(true)} disabled={busy || !form.title || !form.class_section_id} className={primary}>{c.submit}</button>
          </>
        )}
        {plan?.status === "SUBMITTED" && can("academics.lesson_plan.approve") && (
          <button type="button" onClick={() => send("POST", `/lesson-plans/${plan.id}/approve`, {})} disabled={busy} className={primary}>{c.approve}</button>
        )}
        {plan && plan.status !== "APPROVED" && can("academics.lesson_plan.delete") && (
          <button type="button" onClick={() => window.confirm(`${c.remove}?`) && send("DELETE", `/lesson-plans/${plan.id}`, null)} disabled={busy} className="inline-flex h-10 items-center rounded-xl px-3 text-sm font-semibold text-[#c0264a] hover:bg-[#fdecef]">{c.remove}</button>
        )}
      </div>
    </Drawer>
  );
}
