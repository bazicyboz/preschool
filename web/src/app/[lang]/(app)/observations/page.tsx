"use client";

import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { Card, errorText, field, Label, Notice, PageHeader, Pill, primary, textarea, useFormat } from "@/components/kit";
import { ClassroomNav } from "@/components/SubNav";
import { api, type Paginated } from "@/lib/api";
import { classesPath, type ClassSection, useLookup } from "@/lib/lookups";
import { type Observation, RATING_TONE } from "@/lib/models";

type Kid = { id: string; first_name_en: string; last_name_en: string | null; first_name_ar: string | null; last_name_ar?: string | null };
type Domain = { id: string; key: string; name_en: string; name_ar: string | null; sequence: number };

export default function ObservationsPage() {
  const { t, can } = useSession();
  const m = t.m;
  const c = m.classroom;
  const f = useFormat();
  const classes = useLookup<ClassSection>(classesPath);
  const domains = useLookup<Domain>("/development-domains");
  const [picked, setPicked] = useState("");
  const [roster, setRoster] = useState<Kid[]>([]);
  const [childId, setChildId] = useState("");
  const [rows, setRows] = useState<Observation[] | null>(null);
  const [reload, setReload] = useState(0);
  const [form, setForm] = useState({ domain_id: "", rating: "", milestone: "", note: "", observed_on: f.today, shared_with_parent: false });
  const [error, setError] = useState<string | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const classId = picked || classes[0]?.id || "";

  useEffect(() => {
    if (!classId) return;
    api<{ data: Kid[] }>(`/class-sections/${classId}/roster`).then((r) => setRoster(r.data)).catch(() => setRoster([]));
  }, [classId]);
  useEffect(() => {
    if (!childId) return;
    api<Paginated<Observation>>(`/observations?per_page=50&filter[student_id]=${childId}`).then((r) => setRows(r.data)).catch(() => setRows([]));
  }, [childId, reload]);

  if (!can("academics.observation.read")) return <p className="text-sm text-[#6b6985]">{m.common.noAccess}</p>;
  const kidName = (k: Kid) => f.name(`${k.first_name_en} ${k.last_name_en ?? ""}`, [k.first_name_ar, k.last_name_ar].filter(Boolean).join(" "));
  const domainId = form.domain_id || domains[0]?.id || "";

  const add = () => {
    setBusy(true);
    setError(null);
    setMessage(null);
    api("/observations", { method: "POST", body: JSON.stringify({ ...form, domain_id: domainId, student_id: childId, rating: form.rating || null, milestone: form.milestone || null }) })
      .then(() => { setMessage(m.common.saved); setForm({ ...form, note: "", milestone: "", rating: "" }); setReload((n) => n + 1); })
      .catch((e) => setError(errorText(e, m.common.failed)))
      .finally(() => setBusy(false));
  };
  const toggleShare = (o: Observation) => {
    api(`/observations/${o.id}`, { method: "PATCH", body: JSON.stringify({ shared_with_parent: !o.shared_with_parent }) })
      .then(() => setReload((n) => n + 1))
      .catch((e) => setError(errorText(e, m.common.failed)));
  };

  return (
    <div>
      <ClassroomNav />
      <PageHeader title={c.observations} lead={c.obsLead} />
      <div className="mb-4 flex flex-wrap gap-2.5">
        <select aria-label={m.common.class} value={classId} onChange={(e) => { setPicked(e.target.value); setChildId(""); setRows(null); }} className={field}>
          {classes.map((x) => <option key={x.id} value={x.id}>{x.name}</option>)}
        </select>
      </div>
      <div className="grid gap-4 lg:grid-cols-[240px_1fr]">
        <nav aria-label={c.child} className="flex flex-row flex-wrap gap-1.5 lg:flex-col">
          {roster.map((k) => (
            <button key={k.id} type="button" aria-pressed={childId === k.id} onClick={() => { setChildId(k.id); setRows(null); }} className={`rounded-xl px-3 py-2 text-start text-sm ${childId === k.id ? "bg-brand font-semibold text-white" : "bg-[#f4f4f9] text-[#1f1d3a] hover:bg-[#ecebf5]"}`}>
              <bdi>{kidName(k)}</bdi>
            </button>
          ))}
        </nav>
        {!childId ? <p className="rounded-[14px] bg-[#f7f6fc] p-4 text-sm text-[#6b6985]">{c.pickChild}</p> : (
          <div className="grid gap-4 xl:grid-cols-[1fr_340px]">
            <div className="flex flex-col gap-2.5">
              {rows === null && <p className="text-sm text-[#8a88a6]">{t.loading}</p>}
              {rows?.length === 0 && <p className="rounded-[14px] bg-[#f7f6fc] p-4 text-sm text-[#6b6985]">{c.noObservations}</p>}
              {rows?.map((o) => (
                <article key={o.id} className="rounded-2xl border border-[#f0eff6] p-4">
                  <div className="mb-1.5 flex flex-wrap items-center gap-2">
                    <bdi className="flex-1 font-semibold">{f.name(o.domain?.name_en, o.domain?.name_ar)}</bdi>
                    {o.rating && <Pill label={c.ratings[o.rating]} tone={RATING_TONE[o.rating]} />}
                    <span className="text-xs text-[#8a88a6]">{f.date(o.observed_on)}</span>
                  </div>
                  {o.milestone && <p className="text-xs font-semibold text-[#6b6985]"><bdi>{o.milestone}</bdi></p>}
                  <p className="mt-1 whitespace-pre-line text-sm"><bdi>{o.note}</bdi></p>
                  <div className="mt-2 flex items-center gap-2 text-xs text-[#8a88a6]">
                    <span className="flex-1"><bdi>{o.observer ? `${o.observer.first_name} ${o.observer.last_name ?? ""}` : ""}</bdi></span>
                    {can("academics.observation.update") ? (
                      <label className="flex items-center gap-1.5"><input type="checkbox" checked={o.shared_with_parent} onChange={() => toggleShare(o)} className="accent-[#6c5ce7]" />{c.share}</label>
                    ) : <span>{o.shared_with_parent ? c.shared : c.notShared}</span>}
                  </div>
                </article>
              ))}
            </div>
            {can("academics.observation.create") && (
              <Card title={c.addObservation}>
                <div className="flex flex-col gap-2.5">
                  <Label text={c.domain}>
                    <select value={domainId} onChange={(e) => setForm({ ...form, domain_id: e.target.value })} className={field}>
                      {domains.map((d) => <option key={d.id} value={d.id}>{f.name(d.name_en, d.name_ar)}</option>)}
                    </select>
                  </Label>
                  <div className="grid grid-cols-2 gap-2">
                    <Label text={c.rating}>
                      <select value={form.rating} onChange={(e) => setForm({ ...form, rating: e.target.value })} className={field}>
                        <option value="">—</option>
                        {Object.keys(c.ratings).map((r) => <option key={r} value={r}>{c.ratings[r]}</option>)}
                      </select>
                    </Label>
                    <Label text={c.observedOn}><input type="date" max={f.today} value={form.observed_on} onChange={(e) => setForm({ ...form, observed_on: e.target.value })} className={field} /></Label>
                  </div>
                  <Label text={c.milestone}><input value={form.milestone} onChange={(e) => setForm({ ...form, milestone: e.target.value })} className={field} /></Label>
                  <Label text={c.note}><textarea value={form.note} onChange={(e) => setForm({ ...form, note: e.target.value })} className={textarea} /></Label>
                  <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.shared_with_parent} onChange={(e) => setForm({ ...form, shared_with_parent: e.target.checked })} className="accent-[#6c5ce7]" />{c.share}</label>
                  <Notice error={error} message={message} />
                  <button type="button" onClick={add} disabled={busy || !form.note.trim() || !domainId} className={primary}>{c.addObservation}</button>
                </div>
              </Card>
            )}
          </div>
        )}
      </div>
    </div>
  );
}
