"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useCallback, useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { Card, errorText, Facts, field, Label, Notice, PageHeader, Pill, primary, secondary, textarea, useFormat } from "@/components/kit";
import { OnlineAnswers } from "@/components/registration";
import { api, fetchBlob, openPage } from "@/lib/api";
import { classesPath, type ClassSection, pickablePrograms, type Program, programsPath, useLookup } from "@/lib/lookups";
import { APPLICATION_TONE, type Application, type FeeOptions, type Plans, type Service, type ServiceFees, serviceTotals } from "@/lib/models";

type BusRoute = { id: string; code: string; name: string; school_id: string; is_active: boolean; stops: { id: string; name: string; sequence: number; pickup_time: string | null }[] };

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
/** Approving from any of these adds the child to Students straight away. */
const APPROVABLE = ["SUBMITTED", "UNDER_REVIEW", "ASSESSMENT_SCHEDULED", "WAITLISTED", "OFFERED", "ACCEPTED"];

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
  const [enroll, setEnroll] = useState({ program_id: "", class_section_id: "", start_date: "" });
  const programs = useLookup<Program>(can("academics.program.read") ? programsPath : null);
  const [enrolledStudent, setEnrolledStudent] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const classes = useLookup<ClassSection>(can("academics.class.read") ? classesPath : null);
  const [fees, setFees] = useState<ServiceFees | null>(null);
  const [routes, setRoutes] = useState<BusRoute[] | null>(null);
  const [ride, setRide] = useState({ route_id: "", stop_id: "", direction: "BOTH", start_date: "" });

  const load = useCallback(() => {
    api<{ data: Application }>(`/applications/${id}`).then((r) => setApp(r.data)).catch(() => setMissing(true));
  }, [id]);
  useEffect(load, [load]);
  useEffect(() => {
    api<{ data: ServiceFees }>(`/applications/${id}/fees`).then((r) => setFees(r.data)).catch(() => setFees(null));
  }, [id]);
  const wantsTransport = !!app?.enrol_services?.includes("TRANSPORT") && app.status === "ENROLLED" && !app.transport;
  useEffect(() => {
    if (!wantsTransport || routes || !can("transport.route.read")) return;
    api<{ data: BusRoute[] }>("/routes").then((r) => setRoutes(r.data)).catch(() => setRoutes([]));
  }, [wantsTransport, routes, can]);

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
  const canEnroll = APPROVABLE.includes(app.status) && can("admissions.application.approve");
  const open = !["ENROLLED", "REJECTED", "WITHDRAWN"].includes(app.status);
  const services: Service[] = app.enrol_services?.length ? app.enrol_services : app.enrol_route ? [app.enrol_route] : [];
  const hasClass = services.length === 0 || services.includes("CLASS");
  const daycare = services.includes("DAYCARE") && !services.includes("CLASS");
  const both = services.includes("CLASS") && services.includes("DAYCARE");
  const plans: Plans = app.enrol_plans ?? {};
  const toggle = (s: Service) => {
    const next = (services.includes(s) ? services.filter((x) => x !== s) : [...services, s]);
    if (!next.includes("CLASS") && !next.includes("DAYCARE")) { setError(a.routeNeedOne); return; }
    run(() => api(`/applications/${app.id}/route`, { method: "POST", body: JSON.stringify({ services: next, plans }) }), a.routeSaved);
  };
  const setPlan = (s: Service, p: "MONTHLY" | "YEARLY") => run(() => api(`/applications/${app.id}/route`, { method: "POST", body: JSON.stringify({ services, plans: { ...plans, [s]: p } }) }), a.routeSaved);
  const opt = (o: FeeOptions) => [o.MONTHLY ? `${f.money(o.MONTHLY, fees?.currency)} ${per("MONTHLY")}` : "", o.YEARLY ? `${f.money(o.YEARLY, fees?.currency)} ${per("ANNUAL")}` : ""].filter(Boolean).join(` ${t.m.svc.or} `);
  const optionsFor = (s: Service): FeeOptions | null => !fees ? null : s === "CLASS" ? (Object.keys(fees.CLASS.options).length ? fees.CLASS.options : null) : fees[s].choices.length === 1 ? fees[s].choices[0].options : null;
  const nm = (x: { name_en: string; name_ar: string | null }) => f.name(x.name_en, x.name_ar);
  const per = (freq: string) => a.per[freq] ?? "";
  const feeText = (s: Service): { lines: string[]; where: string | null } => {
    if (!fees) return { lines: [], where: null };
    const cur = fees.currency;
    const structure = (l: { name_en: string; name_ar: string | null; amount: string; frequency: string }) => `${nm(l)}: ${f.money(l.amount, cur)} ${per(l.frequency)}`;
    if (s === "DAYCARE") {
      const lines = [...fees.DAYCARE.choices.map((p) => `${nm(p)}: ${Object.keys(p.options).length ? opt(p.options) : `${f.money(p.price, cur)} ${per(p.billing ?? "")}`}`), ...fees.DAYCARE.one_off.map(structure)];
      return { lines, where: fees.DAYCARE.choices.length ? null : a.feeWhereDaycare };
    }
    if (s === "CLASS") {
      const lines = Object.keys(fees.CLASS.options).length ? [opt(fees.CLASS.options)] : fees.CLASS.lines.map(structure);
      return { lines, where: lines.length ? null : a.feeWhereClass };
    }
    const lines = fees.TRANSPORT.choices.length ? fees.TRANSPORT.choices.map((r) => `${nm(r)}: ${opt(r.options)}`) : fees.TRANSPORT.lines.map(structure);
    return { lines, where: lines.length ? null : a.feeWhereTransport };
  };
  const totals = fees ? serviceTotals(fees, services, plans) : [];
  const serviceLabel = (s: Service) => (s === "CLASS" ? a.routeClass : s === "DAYCARE" ? a.routeDaycare : a.routeTransport);
  const schoolRoutes = (routes ?? []).filter((r) => r.school_id === app.school_id && r.is_active !== false);
  const stops = schoolRoutes.find((r) => r.id === ride.route_id)?.stops ?? [];
  const schoolClasses = classes.filter((c) => c.school_id === app.school_id);
  // The class for the program the parents chose, when there is only one, and the start date they asked for.
  const enrollProgram = enroll.program_id || app.program_id || "";
  const programClasses = schoolClasses.filter((c) => c.program_id === enrollProgram && (!c.academic_year_id || c.academic_year_id === app.academic_year_id));
  const enrollClass = enroll.class_section_id && programClasses.some((c) => c.id === enroll.class_section_id) ? enroll.class_section_id : programClasses.length === 1 ? programClasses[0].id : "";
  const enrollDate = enroll.start_date || (app.preferred_start_date && app.preferred_start_date > f.today ? app.preferred_start_date : f.today);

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
              [a.route, app.enrol_services?.length || app.enrol_route ? services.map(serviceLabel).join(" · ") : ""],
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
          {(open && can("admissions.application.update")) || services.length > 0 ? (
            <Card title={open && can("admissions.application.update") ? a.routeTitle : a.servicesTitle}>
              {open && can("admissions.application.update") && <p className="mb-3 text-[13px] text-[#6b6985]">{a.routeLead}</p>}
              <div className="flex flex-col gap-2">
                {(["CLASS", "DAYCARE", "TRANSPORT"] as const).filter((r) => (open && can("admissions.application.update")) || services.includes(r)).map((r) => {
                  const on = services.includes(r);
                  const fee = feeText(r);
                  const editable = open && can("admissions.application.update");
                  const o = on ? optionsFor(r) : null;
                  return (
                    <div key={r} className="flex flex-col gap-1.5">
                    <button type="button" role="checkbox" aria-checked={on} disabled={busy || !editable} onClick={() => toggle(r)} className={`flex gap-3 rounded-2xl border-2 p-3 text-start ${on ? "border-brand bg-[#fbfaff]" : "border-[#f0eff6] bg-white"} ${editable ? "" : "cursor-default"}`}>
                      <span aria-hidden className={`mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-md border-2 text-xs font-bold ${on ? "border-brand bg-brand text-white" : "border-[#d9d7e6] bg-white"}`}>{on ? "✓" : ""}</span>
                      <span className="min-w-0">
                        <span className="block text-sm font-semibold">{serviceLabel(r)}</span>
                        <span className="block text-xs text-[#6b6985]">{r === "CLASS" ? a.routeClassSub : r === "DAYCARE" ? a.routeDaycareSub : a.routeTransportSub}</span>
                        {fees && (fee.lines.length ? fee.lines.map((l) => <span key={l} className="mt-1 block text-xs font-semibold text-[#3b3957]"><bdi>{l}</bdi></span>) : <span className="mt-1 block text-xs text-[#c85a26]">{a.feeNone} {fee.where}</span>)}
                      </span>
                    </button>
                    {o && o.MONTHLY && o.YEARLY && (
                      <div className="flex flex-wrap items-center gap-1.5 ps-11">
                        <span className="text-xs text-[#6b6985]">{t.m.svc.planPick}:</span>
                        {(["MONTHLY", "YEARLY"] as const).map((p) => {
                          const chosen = (plans[r] ?? "MONTHLY") === p;
                          return <button key={p} type="button" aria-pressed={chosen} disabled={busy || !editable} onClick={() => setPlan(r, p)} className={`h-8 rounded-lg border px-2.5 text-xs font-semibold ${chosen ? "border-brand bg-brand text-white" : "border-[#e4e3ee] bg-white text-[#6b6985]"}`}>{p === "MONTHLY" ? t.m.svc.monthly : t.m.svc.yearly}</button>;
                        })}
                      </div>
                    )}
                    </div>
                  );
                })}
              </div>
              {fees && totals.length > 0 && (
                <p className="mt-3 border-t border-[#f0eff6] pt-3 text-sm"><span className="text-[#6b6985]">{a.feeTotal}: </span><strong><bdi>{totals.map(([freq, v]) => `${f.money(v, fees.currency)} ${per(freq)}`).join(" + ")}</bdi></strong>{services.includes("DAYCARE") && fees.DAYCARE.choices.length > 1 && <span className="text-[#6b6985]"> {a.feePlusPackage}</span>}</p>
              )}
            </Card>
          ) : null}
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
          {app.status === "ENROLLED" && app.student_id && both && !app.daycare_enrolment && can("daycare.enrolment.create") && can("finance.invoice.create") && (
            <Card title={a.addDaycare} tone="green">
              <p className="mb-3 text-sm text-[#177a70]">{a.addDaycareHelp}</p>
              <Link href={`/${locale}/daycare/new?student=${app.student_id}&application=${app.id}`} className={primary}>{a.addDaycare}</Link>
            </Card>
          )}
          {app.transport && (
            <Card title={a.onTransport} tone="green">
              <p className="text-sm text-[#177a70]"><bdi>{[app.transport.route ? `${app.transport.route.code} · ${app.transport.route.name}` : "", app.transport.stop?.name, a.directions[app.transport.direction], f.date(app.transport.start_date)].filter(Boolean).join(" · ")}</bdi></p>
            </Card>
          )}
          {wantsTransport && app.student_id && can("transport.route.update") && (
            <Card title={a.transportTitle} tone="green">
              <p className="mb-3 text-sm text-[#177a70]">{a.transportHelp}</p>
              {routes && schoolRoutes.length === 0 ? <p className="text-sm text-[#6b6985]">{a.noRoutes}</p> : (
                <div className="flex flex-col gap-2.5">
                  <Label text={a.transportRoute}><select value={ride.route_id} onChange={(e) => setRide({ ...ride, route_id: e.target.value, stop_id: "" })} className={field}><option value="">…</option>{schoolRoutes.map((r) => <option key={r.id} value={r.id}>{r.code} · {r.name}</option>)}</select></Label>
                  <Label text={a.transportStop}><select value={ride.stop_id} onChange={(e) => setRide({ ...ride, stop_id: e.target.value })} disabled={!ride.route_id} className={field}><option value="">…</option>{[...stops].sort((x, y) => x.sequence - y.sequence).map((st) => <option key={st.id} value={st.id}>{st.name}{st.pickup_time ? ` · ${st.pickup_time}` : ""}</option>)}</select></Label>
                  <Label text={a.transportDirection}><select value={ride.direction} onChange={(e) => setRide({ ...ride, direction: e.target.value })} className={field}>{Object.entries(a.directions).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Label>
                  <Label text={m.students.effectiveDate}><input type="date" value={ride.start_date} onChange={(e) => setRide({ ...ride, start_date: e.target.value })} className={field} /></Label>
                  <button type="button" disabled={busy || !ride.route_id || !ride.stop_id || !ride.start_date} onClick={() => run(async () => {
                    await api(`/students/${app.student_id}/transport`, { method: "PUT", body: JSON.stringify({ ...ride, academic_year_id: app.academic_year_id }) });
                    const fee = fees?.TRANSPORT.choices.find((c) => c.id === ride.route_id);
                    if (fee && Object.keys(fee.options).length && can("finance.fee_structure.update")) {
                      const plan = plans.TRANSPORT === "YEARLY" && fee.options.YEARLY ? "YEARLY" : fee.options.MONTHLY ? "MONTHLY" : "YEARLY";
                      await api(`/students/${app.student_id}/services`, { method: "POST", body: JSON.stringify({ service: "TRANSPORT", ref_id: ride.route_id, academic_year_id: app.academic_year_id, plan, start_date: ride.start_date }) });
                    }
                  }, a.transportSaved)} className={primary}>{a.transportSave}</button>
                </div>
              )}
            </Card>
          )}
          {canEnroll && hasClass && (
            <Card title={a.enroll} tone="green">
              <p className="mb-3 text-sm text-[#177a70]">{both || services.includes("TRANSPORT") ? a.bothNote : a.enrollHelp}</p>
              <div className="flex flex-col gap-2.5">
                {programs.length > 0 && (
                  <Label text={m.common.program}>
                    <select value={enrollProgram} onChange={(e) => setEnroll({ ...enroll, program_id: e.target.value, class_section_id: "" })} className={field}>
                      {pickablePrograms(programs, app.program_id).map((p) => <option key={p.id} value={p.id}>{f.name(p.name_en, p.name_ar)}</option>)}
                    </select>
                  </Label>
                )}
                <Label text={m.common.class}>
                  <select value={enrollClass} onChange={(e) => setEnroll({ ...enroll, class_section_id: e.target.value })} className={field}>
                    <option value="">{m.common.choose}</option>
                    {(programs.length > 0 ? programClasses : schoolClasses).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                  </select>
                </Label>
                {programs.length > 0 && programClasses.length === 0 && <p className="text-xs text-[#c85a26]">{a.noClassForProgram}</p>}
                <Label text={m.students.effectiveDate}><input type="date" value={enrollDate} onChange={(e) => setEnroll({ ...enroll, start_date: e.target.value })} className={field} /></Label>
                <button
                  type="button"
                  disabled={busy || !enrollClass || !enrollDate}
                  onClick={() => run(async () => {
                    const r = await api<{ data: { student: { id: string } } }>(`/applications/${app.id}/enroll`, { method: "POST", body: JSON.stringify({ program_id: programs.length > 0 ? enrollProgram : undefined, class_section_id: enrollClass, start_date: enrollDate }) });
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
