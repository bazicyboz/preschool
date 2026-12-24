"use client";

import { useSearchParams } from "next/navigation";
import { useCallback, useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { buttonClass, Field, inputClass } from "@/components/ui";
import { api, ApiError } from "@/lib/api";
import { formatDate, localized } from "@/lib/i18n";
import type { Lead, Stage } from "@/lib/types";

const ACTIVITY_TYPES = ["CALL", "WHATSAPP", "EMAIL", "VISIT", "MEETING", "NOTE"] as const;

export default function LeadPage() {
  const id = useSearchParams().get("id") ?? "";
  const { locale, t, can } = useSession();
  const [lead, setLead] = useState<Lead | null>(null);
  const [stages, setStages] = useState<Stage[]>([]);
  const [note, setNote] = useState({ type: "CALL", body: "", outcome: "" });
  const [lostReason, setLostReason] = useState("");
  const [pendingStage, setPendingStage] = useState<Stage | null>(null);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(() => {
    api<{ data: Lead }>(`/leads/${id}`).then((r) => setLead(r.data)).catch((e) => setError(e instanceof ApiError ? e.message : String(e)));
  }, [id]);

  useEffect(() => {
    load();
    api<{ data: Stage[] }>("/pipeline-stages").then((r) => setStages(r.data)).catch(() => setStages([]));
  }, [load]);

  async function moveTo(stage: Stage, reason?: string) {
    setError(null);
    try {
      const body = await api<{ data: Lead }>(`/leads/${id}`, {
        method: "PATCH",
        body: JSON.stringify({ stage_id: stage.id, ...(reason ? { lost_reason: reason } : {}) }),
      });
      setLead(body.data);
      setPendingStage(null);
      setLostReason("");
    } catch (e) {
      setError(e instanceof ApiError ? e.message : String(e));
    }
  }

  async function addActivity(event: React.FormEvent) {
    event.preventDefault();
    await api(`/leads/${id}/activities`, { method: "POST", body: JSON.stringify(note) });
    setNote({ ...note, body: "", outcome: "" });
    load();
  }

  if (error && !lead) return <p className="text-red-700">{error}</p>;
  if (!lead) return <p className="text-slate-500">{t.loading}</p>;

  const canEdit = can("crm.lead.update");

  return (
    <section className="grid grid-cols-1 gap-6 xl:grid-cols-3">
      <div className="flex flex-col gap-4 xl:col-span-1">
        <div className="rounded-xl border border-slate-200 bg-surface p-5">
          <p className="font-mono text-xs text-slate-500">{lead.lead_no}</p>
          <h1 className="mt-1 text-xl font-semibold">{lead.parent_first_name} {lead.parent_last_name}</h1>
          <dl className="mt-4 grid grid-cols-3 gap-2 text-sm">
            <dt className="text-slate-500">{t.phone}</dt><dd className="col-span-2" dir="ltr">{lead.phone ?? "—"}</dd>
            <dt className="text-slate-500">{t.email}</dt><dd className="col-span-2 break-all" dir="ltr">{lead.email ?? "—"}</dd>
            <dt className="text-slate-500">{t.source}</dt><dd className="col-span-2">{localized(locale, lead.source?.name_en, lead.source?.name_ar) || "—"}</dd>
            <dt className="text-slate-500">{t.status}</dt><dd className="col-span-2">{lead.status}</dd>
            <dt className="text-slate-500">{t.nextFollowUp}</dt><dd className="col-span-2">{formatDate(locale, lead.next_follow_up_at, true)}</dd>
          </dl>
        </div>
        <div className="rounded-xl border border-slate-200 bg-surface p-5">
          <h2 className="mb-3 font-medium">{t.stage}</h2>
          <div className="flex flex-wrap gap-2">
            {stages.map((stage) => (
              <button
                key={stage.id}
                type="button"
                disabled={!canEdit || stage.id === lead.stage_id}
                onClick={() => (stage.is_lost ? setPendingStage(stage) : moveTo(stage))}
                className={`rounded-full border px-3 py-1 text-xs ${stage.id === lead.stage_id ? "border-teal-700 bg-teal-50 text-teal-800" : "border-slate-300 hover:bg-slate-50"} disabled:cursor-default`}
              >
                {localized(locale, stage.name_en, stage.name_ar)}
              </button>
            ))}
          </div>
          {pendingStage ? (
            <form className="mt-3 flex flex-col gap-2" onSubmit={(e) => { e.preventDefault(); void moveTo(pendingStage, lostReason); }}>
              <Field label={t.lostReason}>
                <input className={inputClass} required value={lostReason} onChange={(e) => setLostReason(e.target.value)} />
              </Field>
              <button className={buttonClass}>{t.save}</button>
            </form>
          ) : null}
          {error ? <p className="mt-2 text-sm text-red-700">{error}</p> : null}
        </div>
        <div className="rounded-xl border border-slate-200 bg-surface p-5">
          <h2 className="mb-3 font-medium">{t.children}</h2>
          <ul className="flex flex-col gap-1 text-sm">
            {(lead.children ?? []).map((c) => (
              <li key={c.id}>{c.first_name} {c.last_name} · {formatDate(locale, c.date_of_birth)}</li>
            ))}
          </ul>
        </div>
      </div>
      <div className="flex flex-col gap-4 xl:col-span-2">
        {canEdit ? (
          <form onSubmit={addActivity} className="flex flex-col gap-3 rounded-xl border border-slate-200 bg-surface p-5">
            <h2 className="font-medium">{t.addNote}</h2>
            <div className="flex flex-wrap gap-3">
              <select className={inputClass} value={note.type} onChange={(e) => setNote({ ...note, type: e.target.value })} aria-label={t.type}>
                {ACTIVITY_TYPES.map((type) => <option key={type} value={type}>{t.activity[type]}</option>)}
              </select>
              <input className={`${inputClass} flex-1`} placeholder={t.outcome} value={note.outcome} onChange={(e) => setNote({ ...note, outcome: e.target.value })} />
            </div>
            <textarea className={inputClass} rows={3} placeholder={t.details} value={note.body} onChange={(e) => setNote({ ...note, body: e.target.value })} />
            <button className={`${buttonClass} self-start`}>{t.save}</button>
          </form>
        ) : null}
        <div className="rounded-xl border border-slate-200 bg-surface p-5">
          <h2 className="mb-3 font-medium">{t.timeline}</h2>
          <ol className="flex flex-col gap-4">
            {(lead.activities ?? []).map((a) => (
              <li key={a.id} className="border-s-2 border-teal-200 ps-4">
                <p className="text-xs text-slate-500">{formatDate(locale, a.occurred_at, true)} · {t.activity[a.type as keyof typeof t.activity] ?? a.type}</p>
                {a.subject ? <p className="text-sm font-medium">{a.subject}</p> : null}
                {a.body ? <p className="whitespace-pre-line text-sm">{a.body}</p> : null}
                {a.outcome ? <p className="text-sm text-slate-600">{t.outcome}: {a.outcome}</p> : null}
              </li>
            ))}
          </ol>
        </div>
      </div>
    </section>
  );
}
