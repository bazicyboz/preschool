"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useCallback, useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { Card, errorText, Facts, field, Label, Notice, PageHeader, Pill, primary, secondary, textarea, useFormat } from "@/components/kit";
import { OnlineAnswers } from "@/components/registration";
import { api, fetchBlob, openPage } from "@/lib/api";
import { classesPath, type ClassSection, useLookup } from "@/lib/lookups";
import { APPLICATION_TONE, type Application } from "@/lib/models";

/** Where an application can go next, as the server allows it. */
const NEXT: Record<string, string[]> = {
  DRAFT: ["SUBMITTED", "WITHDRAWN"],
  SUBMITTED: ["UNDER_REVIEW", "ASSESSMENT_SCHEDULED", "OFFERED", "WAITLISTED", "REJECTED", "WITHDRAWN"],
  UNDER_REVIEW: ["ASSESSMENT_SCHEDULED", "OFFERED", "WAITLISTED", "REJECTED", "WITHDRAWN"],
  ASSESSMENT_SCHEDULED: ["UNDER_REVIEW", "OFFERED", "WAITLISTED", "REJECTED", "WITHDRAWN"],
  WAITLISTED: ["OFFERED", "REJECTED", "WITHDRAWN"],
  OFFERED: ["ACCEPTED", "REJECTED", "WITHDRAWN"],
  ACCEPTED: ["WITHDRAWN"],
};
const DECISIONS = ["OFFERED", "WAITLISTED", "REJECTED"];

export default function ApplicationPage() {
  const id = useSearchParams().get("id") ?? "";
  const { t, can, locale } = useSession();
  const m = t.m;
  const a = m.admissions;
  const f = useFormat();
  const [app, setApp] = useState<Application | null>(null);
  const [missing, setMissing] = useState(false);
  const [move, setMove] = useState({ status: "", note: "", rejection_reason: "", offer_expires_at: "" });
  const [assessment, setAssessment] = useState({ scheduled_at: "", notes: "" });
  const [enroll, setEnroll] = useState({ class_section_id: "", start_date: "" });
  const [enrolledStudent, setEnrolledStudent] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const classes = useLookup<ClassSection>(can("academics.class.read") ? classesPath : null);

  const load = useCallback(() => {
    api<{ data: Application }>(`/applications/${id}`).then((r) => setApp(r.data)).catch(() => setMissing(true));
  }, [id]);
  useEffect(load, [load]);

  const run = async (fn: () => Promise<unknown>, message: string) => {
    setBusy(true);
    setError(null);
    setNotice(null);
    try {
      await fn();
      setNotice(message);
      load();
    } catch (e) {
      setError(errorText(e, t.m.common.failed));
    } finally {
      setBusy(false);
    }
  };

  if (missing) return <p className="text-sm text-[#6b6985]">{m.common.notFound}</p>;
  if (!app) return <p className="text-sm text-[#8a88a6]">{t.loading}</p>;

  const child = f.name(`${app.child_first_name_en ?? ""} ${app.child_last_name_en ?? ""}`.trim(), [app.child_first_name_ar, app.child_last_name_ar].filter(Boolean).join(" ")) || app.application_no;
  const next = (NEXT[app.status] ?? []).filter((s) => !DECISIONS.includes(s) || can("admissions.application.approve"));
  const canEnroll = app.status === "ACCEPTED" && can("admissions.application.approve");
  const open = !["ENROLLED", "REJECTED", "WITHDRAWN"].includes(app.status);
  const daycare = app.enrol_route === "DAYCARE";
  const setRoute = (route: "CLASS" | "DAYCARE") => run(() => api(`/applications/${app.id}/route`, { method: "POST", body: JSON.stringify({ route }) }), a.routeSaved);
  const schoolClasses = classes.filter((c) => c.school_id === app.school_id);

  return (
    <div className="flex flex-col gap-5">
      <PageHeader
        title={child}
        lead={`${app.application_no} · ${app.school ? f.name(app.school.name_en, app.school.name_ar) : ""}`}
        back={{ href: "/applications", label: a.title }}
        action={
          <div className="flex flex-wrap items-center gap-2">
            {can("admissions.application.update") && !["ENROLLED", "REJECTED", "WITHDRAWN"].includes(app.status) && (
              <Link href={`/${locale}/applications/form?id=${app.id}`} className={secondary}>{a.edit}</Link>
            )}
            {app.form_data?.child && (
              <>
                <button type="button" onClick={() => openPage(`/applications/${app.id}/form?lang=${locale}`).catch((e) => setError(errorText(e, t.m.common.failed)))} className={secondary}>{a.viewForm}</button>
                <button type="button" onClick={() => fetchBlob(`/applications/${app.id}/form?format=pdf&lang=${locale}`).then((b) => {
                  const url = URL.createObjectURL(b);
                  const link = document.createElement("a");
                  link.href = url;
                  link.download = `application-${app.application_no}.pdf`;
                  link.click();
                  setTimeout(() => URL.revokeObjectURL(url), 30000);
                }).catch((e) => setError(errorText(e, t.m.common.failed)))} className={secondary}>{a.downloadPdf}</button>
              </>
            )}
            <Pill label={a.statuses[app.status] ?? app.status} tone={APPLICATION_TONE[app.status]} />
          </div>
        }
      />
      <Notice error={error} message={notice} />
      {enrolledStudent && (
        <Link href={`/${locale}/students/view?id=${enrolledStudent}`} className={`${secondary} w-fit`}>{a.viewStudent}</Link>
      )}
      <div className="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1fr)_380px]">
        <div className="flex flex-col gap-4">
          <Card title={a.child}>
            <Facts items={[
              [m.common.dob, f.date(app.date_of_birth)],
              [m.common.gender, app.gender ? m.common.genders[app.gender] : ""],
              [m.common.nationality.split(" (")[0], app.nationality],
              [m.common.program, app.program ? f.name(app.program.name_en, app.program.name_ar) : ""],
              [a.startDate, f.date(app.preferred_start_date)],
              [a.applied, f.date(app.submitted_at ?? app.created_at)],
              [a.route, app.enrol_route ? (app.enrol_route === "DAYCARE" ? a.routeDaycare : a.routeClass) : ""],
              [a.offerExpires, app.offer_expires_at ? f.date(app.offer_expires_at) : ""],
              [a.rejection, app.rejection_reason],
            ]} />
          </Card>
          {app.form_data?.child && <OnlineAnswers app={app} />}

          <Card title={a.assessments}>
            {(app.assessments ?? []).length === 0 ? (
              <p className="text-sm text-[#6b6985]">{a.noAssessments}</p>
            ) : (
              <ul className="flex flex-col gap-2">
                {app.assessments!.map((s) => (
                  <li key={s.id} className="flex flex-wrap items-center gap-2 rounded-xl bg-[#f7f6fc] px-3 py-2.5 text-sm">
                    <span className="font-medium"><bdi>{f.dateTime(s.scheduled_at)}</bdi></span>
                    {can("admissions.assessment.update") ? (
                      <select aria-label={a.result} value={s.result} onChange={(e) => run(() => api(`/assessments/${s.id}`, { method: "PATCH", body: JSON.stringify({ result: e.target.value }) }), m.common.saved)} className="ms-auto h-8 rounded-lg border border-[#e4e3ee] bg-white px-2 text-xs">
                        {Object.entries(a.results).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                      </select>
                    ) : (
                      <span className="ms-auto text-xs text-[#6b6985]">{a.results[s.result] ?? s.result}</span>
                    )}
                    {s.notes && <p className="w-full text-xs text-[#6b6985]">{s.notes}</p>}
                  </li>
                ))}
              </ul>
            )}
            {can("admissions.assessment.create") && !["REJECTED", "WITHDRAWN", "ENROLLED"].includes(app.status) && (
              <div className="mt-3 grid grid-cols-1 gap-2.5 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                <Label text={a.scheduledAt}><input type="datetime-local" value={assessment.scheduled_at} onChange={(e) => setAssessment({ ...assessment, scheduled_at: e.target.value })} className={field} /></Label>
                <Label text={m.common.note}><input value={assessment.notes} onChange={(e) => setAssessment({ ...assessment, notes: e.target.value })} className={field} /></Label>
                <button
                  type="button"
                  disabled={busy || !assessment.scheduled_at}
                  onClick={() => run(async () => {
                    await api(`/applications/${app.id}/assessments`, { method: "POST", body: JSON.stringify({ scheduled_at: new Date(assessment.scheduled_at).toISOString(), notes: assessment.notes || null }) });
                    setAssessment({ scheduled_at: "", notes: "" });
                  }, m.common.saved)}
                  className={secondary}
                >
                  {a.addAssessment}
                </button>
              </div>
            )}
          </Card>

          <Card title={m.students.history}>
            <ol className="flex flex-col gap-2 text-sm">
              {(app.status_history ?? []).slice().reverse().map((h) => (
                <li key={h.id} className="flex flex-wrap gap-x-2">
                  <span className="text-[#8a88a6]"><bdi>{f.dateTime(h.created_at)}</bdi></span>
                  <span className="font-medium">{a.statuses[h.to_status] ?? h.to_status}</span>
                  {h.note && <span className="w-full text-xs text-[#6b6985]">{h.note}</span>}
                </li>
              ))}
            </ol>
          </Card>
        </div>

        <div className="flex flex-col gap-4">
          {can("admissions.application.update") && next.length > 0 && (
            <Card title={a.moveTo}>
              <div className="flex flex-col gap-2.5">
                <select aria-label={a.moveTo} value={move.status} onChange={(e) => setMove({ ...move, status: e.target.value })} className={field}>
                  <option value="">{m.common.choose}</option>
                  {next.map((s) => <option key={s} value={s}>{a.statuses[s]}</option>)}
                </select>
                {move.status === "REJECTED" && <Label text={a.rejection}><textarea value={move.rejection_reason} onChange={(e) => setMove({ ...move, rejection_reason: e.target.value })} className={textarea} /></Label>}
                {move.status === "OFFERED" && <Label text={a.offerExpires}><input type="date" value={move.offer_expires_at} onChange={(e) => setMove({ ...move, offer_expires_at: e.target.value })} className={field} /></Label>}
                <Label text={m.common.note}><input value={move.note} onChange={(e) => setMove({ ...move, note: e.target.value })} className={field} /></Label>
                <button
                  type="button"
                  disabled={busy || !move.status}
                  onClick={() => run(async () => {
                    await api(`/applications/${app.id}/status`, { method: "POST", body: JSON.stringify({ status: move.status, note: move.note || null, rejection_reason: move.rejection_reason || null, offer_expires_at: move.offer_expires_at ? `${move.offer_expires_at}T23:59:00+04:00` : null }) });
                    setMove({ status: "", note: "", rejection_reason: "", offer_expires_at: "" });
                  }, m.common.saved)}
                  className={primary}
                >
                  {m.common.save}
                </button>
                {!can("admissions.application.approve") && <p className="text-xs text-[#8a88a6]">{a.moveHelp}</p>}
              </div>
            </Card>
          )}
          {open && can("admissions.application.update") && (
            <Card title={a.routeTitle}>
              <p className="mb-3 text-[13px] text-[#6b6985]">{a.routeLead}</p>
              <div className="flex flex-col gap-2">
                {(["CLASS", "DAYCARE"] as const).map((r) => (
                  <button key={r} type="button" disabled={busy} onClick={() => setRoute(r)} aria-pressed={app.enrol_route === r} className={`rounded-2xl border-2 p-3 text-start ${app.enrol_route === r ? "border-brand bg-[#fbfaff]" : "border-[#f0eff6] bg-white"}`}>
                    <span className="block text-sm font-semibold">{r === "CLASS" ? a.routeClass : a.routeDaycare}</span>
                    <span className="block text-xs text-[#6b6985]">{r === "CLASS" ? a.routeClassSub : a.routeDaycareSub}</span>
                  </button>
                ))}
              </div>
            </Card>
          )}
          {app.daycare_enrolment && (
            <Card title={a.enrolledDaycare} tone="green">
              <p className="text-sm text-[#177a70]">{[f.name(app.daycare_enrolment.package?.name_en, app.daycare_enrolment.package?.name_ar), f.name(app.daycare_enrolment.room?.name_en, app.daycare_enrolment.room?.name_ar), f.date(app.daycare_enrolment.start_date)].filter(Boolean).join(" · ")}</p>
              {can("daycare.enrolment.read") && <Link href={`/${locale}/daycare`} className={`${secondary} mt-3 w-fit`}>{a.openDaycare}</Link>}
            </Card>
          )}
          {canEnroll && daycare && can("daycare.enrolment.create") && can("finance.invoice.create") && (
            <Card title={a.enrolDaycare} tone="green">
              <p className="mb-3 text-sm text-[#177a70]">{a.enrolDaycareHelp}</p>
              <Link href={`/${locale}/daycare/new?application=${app.id}`} className={primary}>{a.enrolDaycare}</Link>
            </Card>
          )}
          {canEnroll && !daycare && (
            <Card title={a.enroll} tone="green">
              <p className="mb-3 text-sm text-[#177a70]">{a.enrollHelp}</p>
              <div className="flex flex-col gap-2.5">
                <select aria-label={m.common.class} value={enroll.class_section_id} onChange={(e) => setEnroll({ ...enroll, class_section_id: e.target.value })} className={field}>
                  <option value="">{m.common.class}</option>
                  {schoolClasses.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                </select>
                <Label text={m.students.effectiveDate}><input type="date" value={enroll.start_date} onChange={(e) => setEnroll({ ...enroll, start_date: e.target.value })} className={field} /></Label>
                <button
                  type="button"
                  disabled={busy || !enroll.class_section_id || !enroll.start_date}
                  onClick={() => run(async () => {
                    const r = await api<{ data: { student: { id: string } } }>(`/applications/${app.id}/enroll`, { method: "POST", body: JSON.stringify(enroll) });
                    setEnrolledStudent(r.data.student.id);
                  }, a.enrolled)}
                  className={primary}
                >
                  {a.enroll}
                </button>
              </div>
            </Card>
          )}
        </div>
      </div>
    </div>
  );
}
