"use client";

import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useMemo, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { errorText, field, Notice, PageHeader, primary, secondary, textarea } from "@/components/kit";
import { api, ApiError } from "@/lib/api";
import { pickablePrograms, type Program, useLookup, type Year } from "@/lib/lookups";
import type { Application } from "@/lib/models";

type V = Record<string, string>;
const COUNTRIES = "AE SA KW QA BH OM EG JO LB SY IQ YE PS SD MA DZ TN LY MR SO DJ KM IN PK BD LK NP AF IR PH ID MY SG TH VN CN JP KR GB IE US CA AU NZ FR DE IT ES PT NL BE CH AT SE NO DK FI PL RO BG GR TR RU UA KZ UZ AZ GE AM NG GH KE ET UG TZ ZA ZW CM SN CI BR AR CO MX VE PE CL";

/** Staff add or edit an application with every field of the school's registration form. */
export default function ApplicationFormPage() {
  const id = useSearchParams().get("id") ?? "";
  const { t, can, me, locale } = useSession();
  const a = t.m.admissions;
  const r = t.m.register;
  const router = useRouter();
  const programs = useLookup<Program>("/programs");
  const years = useLookup<Year>("/academic-years?sort=-start_date");
  const [app, setApp] = useState<Application | null>(null);
  const [v, setV] = useState<V>({});
  const [photo, setPhoto] = useState<File | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const today = new Intl.DateTimeFormat("en-CA", { timeZone: "Asia/Dubai" }).format(new Date());

  useEffect(() => {
    if (!id) return;
    api<{ data: Application }>(`/applications/${id}`).then((res) => {
      const x = res.data;
      const d = x.form_data ?? {};
      const full = (first?: string | null, last?: string | null) => [first, last].filter(Boolean).join(" ");
      setApp(x);
      setV(Object.fromEntries(Object.entries({
        "child.full_name_en": d.child?.full_name_en ?? full(x.child_first_name_en, x.child_last_name_en),
        "child.full_name_ar": d.child?.full_name_ar ?? full(x.child_first_name_ar, x.child_last_name_ar),
        "child.date_of_birth": x.date_of_birth?.slice(0, 10), "child.gender": x.gender, "child.nationality": d.child?.nationality_other ? "OT" : x.nationality,
        "child.religion": d.child?.religion, "child.mother_tongue": d.child?.mother_tongue, "child.other_languages": d.child?.other_languages,
        "child.position": d.child?.position_in_family, "child.position_other": d.child?.position_other,
        program_id: x.program_id, preferred_start_date: x.preferred_start_date?.slice(0, 10),
        ...Object.fromEntries((["father", "mother"] as const).flatMap((who) => (["name", "nationality", "occupation", "phone", "email"] as const).map((k) => [`${who}.${k}`, d[who]?.[k]]))),
        home_address: d.home_address, home_phone: d.home_phone,
        ...Object.fromEntries([0, 1].flatMap((n) => (["name", "phone", "relation"] as const).map((k) => [`emergency.${n}.${k}`, d.emergency_contacts?.[n]?.[k]]))),
        acknowledgement_name: d.acknowledgement?.name ?? d.confirmation?.name,
        enrol_services: (x.enrol_services ?? (x.enrol_route ? [x.enrol_route] : [])).join(","),
        allergies: d.health?.allergies, health: d.health?.declaration, health_details: d.health?.details, days_needed: (d.days_needed ?? []).join(","),
      }).filter(([, val]) => val !== undefined && val !== null).map(([k, val]) => [k, String(val)])));
    }).catch(() => setError(t.m.common.notFound));
  }, [id, t.m.common.notFound]);

  const countries = useMemo(() => {
    const names = new Intl.DisplayNames([locale], { type: "region" });
    const list = COUNTRIES.split(" ").map((c) => [c, names.of(c) ?? c] as [string, string]);
    const [uae, ...rest] = list;
    return [uae, ...rest.sort((x, y) => x[1].localeCompare(y[1], locale)), ["OT", r.other] as [string, string]];
  }, [locale, r.other]);

  if (!can(id ? "admissions.application.update" : "admissions.application.create")) return <p className="text-sm text-[#6b6985]">{t.m.common.noAccess}</p>;
  const set = (k: string, val: string) => { setV((x) => ({ ...x, [k]: val })); setErrors((e) => Object.fromEntries(Object.entries(e).filter(([key]) => key !== k))); };
  const name = (en?: string | null, ar?: string | null) => (locale === "ar" && ar) || en || ar || "";
  const age = (() => {
    const dob = v["child.date_of_birth"];
    if (!dob) return "";
    const d = new Date(`${dob}T12:00:00`);
    const now = new Date(`${today}T12:00:00`);
    let months = (now.getFullYear() - d.getFullYear()) * 12 + now.getMonth() - d.getMonth();
    if (now.getDate() < d.getDate()) months -= 1;
    return Number.isNaN(months) || months < 0 ? "" : r.age.replace("{y}", String(Math.floor(months / 12))).replace("{m}", String(months % 12));
  })();

  const input = (k: string, label: string, opts: { type?: string; dir?: "ltr" | "rtl"; req?: boolean; ph?: string; hint?: string; wide?: boolean } = {}) => (
    <label key={k} className={`flex flex-col gap-1.5 text-[13px] font-semibold text-[#3b3957] ${opts.wide ? "sm:col-span-2" : ""}`}>
      <span>{label} {opts.req && <span className="text-[#c0264a]">*</span>}</span>
      <input type={opts.type ?? "text"} dir={opts.dir} value={v[k] ?? ""} placeholder={opts.ph} max={k === "child.date_of_birth" ? today : undefined} onChange={(e) => set(k, e.target.value)} className={`${field} w-full ${errors[k] ? "border-[#e8879d]" : ""}`} />
      {opts.hint && <span className="text-xs font-normal text-[#8a88a6]">{opts.hint}</span>}
      {errors[k] && <span role="alert" className="text-xs font-normal text-[#c0264a]">{errors[k]}</span>}
    </label>
  );
  const select = (k: string, label: string, options: [string, string][], req = false) => (
    <label key={k} className="flex flex-col gap-1.5 text-[13px] font-semibold text-[#3b3957]">
      <span>{label} {req && <span className="text-[#c0264a]">*</span>}</span>
      <select value={v[k] ?? ""} onChange={(e) => set(k, e.target.value)} className={`${field} w-full ${errors[k] ? "border-[#e8879d]" : ""}`}>
        <option value="">{r.select}</option>
        {options.map(([ov, ol]) => <option key={ov} value={ov}>{ol}</option>)}
      </select>
      {errors[k] && <span role="alert" className="text-xs font-normal text-[#c0264a]">{errors[k]}</span>}
    </label>
  );
  const section = (title: string, children: React.ReactNode) => (
    <section className="rounded-[18px] border border-[#eceaf5] bg-white">
      <h2 className="rounded-t-[18px] bg-[#fff9c9] px-5 py-2.5 text-center text-[13px] font-bold tracking-wide text-[#5b5320]">{title}</h2>
      <div className="grid grid-cols-1 gap-x-4 gap-y-3.5 p-5 sm:grid-cols-2">{children}</div>
    </section>
  );
  const picked = (v.days_needed ?? "").split(",").filter(Boolean);
  const year = years.find((y) => y.is_current)?.id ?? years[0]?.id ?? "";

  const save = async (status?: "DRAFT" | "SUBMITTED") => {
    setBusy(true);
    setError(null);
    const body = new FormData();
    for (const [k, value] of Object.entries(v)) {
      if (k === "days_needed") { value.split(",").filter(Boolean).forEach((d) => body.append("days_needed[]", d)); continue; }
      if (k === "enrol_services") { value.split(",").filter(Boolean).forEach((sv) => body.append("enrol_services[]", sv)); continue; }
      if (value === "") continue;
      const [head, ...rest] = k.split(".");
      body.append(head + rest.map((p) => `[${p}]`).join(""), value);
    }
    if (photo) body.append("photo", photo);
    if (!id) {
      body.append("school_id", me?.schools[0]?.id ?? "");
      body.append("academic_year_id", year);
      body.append("status", status ?? "SUBMITTED");
    }
    try {
      const res = await api<{ data: Application }>(id ? `/applications/${id}/full` : "/applications/full", { method: "POST", body });
      router.push(`/${locale}/applications/view?id=${res.data.id}`);
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) {
        setErrors(Object.fromEntries(Object.entries(e.errors).map(([k, msgs]) => [k, msgs[0] ?? r.required])));
        setError(r.fix);
      } else setError(errorText(e, t.m.common.failed));
      window.scrollTo({ top: 0 });
    } finally {
      setBusy(false);
    }
  };

  const title = id ? a.editApplication : a.newApplication;
  return (
    <div className="flex flex-col gap-4">
      <PageHeader title={title} lead={app ? app.application_no : undefined} back={id ? { href: `/applications/view?id=${id}`, label: app?.application_no ?? a.title } : { href: "/applications", label: a.title }} />
      <Notice error={error} />
      {section(a.childData, <>
        {input("child.full_name_en", r.fullName, { req: true, wide: true })}
        {input("child.full_name_ar", r.fullNameAr, { dir: "rtl", wide: true })}
        {select("program_id", r.program, pickablePrograms(programs, String(v.program_id ?? "")).map((p) => [p.id, name(p.name_en, p.name_ar)]), true)}
        {input("preferred_start_date", r.startDate, { type: "date", dir: "ltr" })}
        {input("child.date_of_birth", r.dob, { type: "date", dir: "ltr", req: true, hint: age })}
        {select("child.gender", r.gender, [["MALE", r.boy], ["FEMALE", r.girl]], true)}
        {select("child.nationality", r.nationality, countries)}
        <div />
        {input("child.emirates_id", r.emiratesId, { dir: "ltr", ph: "784-XXXX-XXXXXXX-X", hint: app?.emirates_id_last_4 ? a.keepSaved.replace("{n}", app.emirates_id_last_4) : undefined })}
        {input("child.passport_no", r.passport, { dir: "ltr", hint: app?.form_data?.child?.passport_last_4 ? a.keepSaved.replace("{n}", app.form_data.child.passport_last_4) : undefined })}
        {input("child.mother_tongue", r.motherTongue)}
        {input("child.other_languages", r.otherLanguages)}
        {select("child.religion", r.religion, Object.entries(r.religions))}
        {select("child.position", r.position, Object.entries(r.positions))}
        {v["child.position"] === "OTHER" && input("child.position_other", r.positionOther, { wide: true })}
        {input("allergies", r.allergies, { ph: r.allergiesHint, wide: true })}
        {select("health", r.declaration, [["FIT", r.fit], ["CONDITION", r.condition]])}
        {v.health === "CONDITION" ? (
          <label className="flex flex-col gap-1.5 text-[13px] font-semibold text-[#3b3957]">{r.details}<textarea value={v.health_details ?? ""} onChange={(e) => set("health_details", e.target.value)} className={textarea} /></label>
        ) : <div />}
        <label className="flex flex-col gap-1.5 text-[13px] font-semibold text-[#3b3957] sm:col-span-2">
          {r.photo}
          <input type="file" accept="image/jpeg,image/png" onChange={(e) => { const file = e.target.files?.[0] ?? null; setPhoto(file && file.size <= 2 * 1024 * 1024 ? file : null); }} className="text-sm font-normal" />
          <span className="text-xs font-normal text-[#8a88a6]">{r.photoHint}</span>
        </label>
      </>)}
      {section(a.familyData, <>
        {(["father", "mother"] as const).map((who) => (
          <div key={who} className="flex flex-col gap-3">
            <h3 className="text-sm font-bold text-[#5a4bd6]">{r[who]}</h3>
            {input(`${who}.name`, r.name)}
            {select(`${who}.nationality`, r.nationality, countries.filter(([c]) => c !== "OT"))}
            {input(`${who}.occupation`, r.occupation)}
            {input(`${who}.phone`, r.mobile, { type: "tel", dir: "ltr", ph: "05X XXX XXXX" })}
            {input(`${who}.email`, r.email, { type: "email", dir: "ltr" })}
          </div>
        ))}
        {input("home_address", r.address, { wide: true })}
        {input("home_phone", t.m.admissions.homePhone, { type: "tel", dir: "ltr" })}
      </>)}
      {section(a.emergencyData, <>
        {[0, 1].map((n) => (
          <div key={n} className="flex flex-col gap-3">
            <h3 className="text-sm font-bold text-[#5a4bd6]">{n === 0 ? r.contact1 : r.contact2}</h3>
            {input(`emergency.${n}.name`, r.name)}
            {input(`emergency.${n}.phone`, r.mobile, { type: "tel", dir: "ltr" })}
            {input(`emergency.${n}.relation`, r.relation)}
          </div>
        ))}
        <div className="flex flex-col gap-1.5 sm:col-span-2">
          <span className="text-[13px] font-semibold text-[#3b3957]">{r.daysNeeded}</span>
          <div className="flex flex-wrap gap-2">
            {r.weekdays.map((day, i) => {
              const on = picked.includes(String(i + 1));
              return <button key={day} type="button" aria-pressed={on} onClick={() => set("days_needed", (on ? picked.filter((x) => x !== String(i + 1)) : [...picked, String(i + 1)]).sort().join(","))} className={`h-10 rounded-xl border px-3 text-sm font-semibold ${on ? "border-brand bg-brand text-white" : "border-[#e4e3ee] bg-white text-[#6b6985]"}`}>{day}</button>;
            })}
          </div>
        </div>
      </>)}
      {section(a.routeTitle, <>
        <div className="flex flex-col gap-1.5 sm:col-span-2">
          <span className="text-xs font-normal text-[#8a88a6]">{a.routeLead}</span>
          <div className="flex flex-wrap gap-2">
            {(["CLASS", "DAYCARE", "TRANSPORT"] as const).map((sv) => {
              const chosen = (v.enrol_services ?? "").split(",").filter(Boolean);
              const on = chosen.includes(sv);
              return <button key={sv} type="button" role="checkbox" aria-checked={on} onClick={() => set("enrol_services", (on ? chosen.filter((x) => x !== sv) : [...chosen, sv]).join(","))} className={`h-10 rounded-xl border px-3 text-sm font-semibold ${on ? "border-brand bg-brand text-white" : "border-[#e4e3ee] bg-white text-[#6b6985]"}`}>{on ? "✓ " : ""}{sv === "CLASS" ? a.routeClass : sv === "DAYCARE" ? a.routeDaycare : a.routeTransport}</button>;
            })}
          </div>
          {errors.enrol_services && <span className="text-xs text-[#c0264a]">{a.routeNeedOne}</span>}
        </div>
      </>)}
      {section(a.ackData, <>
        {input("acknowledgement_name", r.signedName, { hint: a.ackHint })}
      </>)}
      <div className="flex flex-wrap gap-2.5">
        <button type="button" disabled={busy} onClick={() => save("SUBMITTED")} className={primary}>{id ? a.saveChanges : a.submitApp}</button>
        {!id && <button type="button" disabled={busy} onClick={() => save("DRAFT")} className={secondary}>{a.saveDraft}</button>}
      </div>
    </div>
  );
}
