"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { Suspense, useEffect, useMemo, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { API_URL, ApiError, api } from "@/lib/api";

type Program = { id: string; code: string; name_en: string; name_ar: string | null; min_age_months: number | null; max_age_months: number | null };
type FormInfo = { school: { id: string; name_en: string; name_ar: string | null }; year: { id: string; name: string } | null; has_logo?: boolean; organisation?: { name: string; name_ar: string | null } | null; intro_en: string | null; intro_ar: string | null; consent_version: string; programs: Program[] };
type Values = Record<string, string | boolean>;
type Field = { k: string; label: string; kind?: "text" | "select" | "choice" | "check" | "photo" | "textarea" | "days"; type?: string; req?: boolean; dir?: "ltr" | "rtl"; ph?: string; hint?: string; wide?: boolean; options?: [string, string][] };

// ISO 3166 codes; names come from the browser in the reader's language.
const COUNTRIES = "AE SA KW QA BH OM EG JO LB SY IQ YE PS SD MA DZ TN LY MR SO DJ KM IN PK BD LK NP AF IR PH ID MY SG TH VN CN JP KR GB IE US CA AU NZ FR DE IT ES PT NL BE CH AT SE NO DK FI PL RO BG GR TR RU UA KZ UZ AZ GE AM NG GH KE ET UG TZ ZA ZW CM SN CI BR AR CO MX VE PE CL";
const fieldClass = "h-11 w-full rounded-xl border bg-white px-3 text-sm text-[#1f1d3a] outline-none focus:border-brand focus:ring-2 focus:ring-[#ece9fd]";

function RegisterForm() {
  const { t, locale } = useSession();
  const r = t.m.register;
  const params = useSearchParams();
  const key = params.get("form") ?? "";
  const channel = ["instagram", "facebook", "whatsapp", "website", "google"].includes(params.get("source") ?? "") ? params.get("source") : null;
  const qs = `form=${encodeURIComponent(key)}${channel ? `&source=${channel}` : ""}`;
  const ar = locale === "ar";
  const [info, setInfo] = useState<FormInfo | null>(null);
  const [missing, setMissing] = useState(false);
  const [step, setStep] = useState(0);
  const [v, setV] = useState<Values>({});
  const [photo, setPhoto] = useState<File | null>(null);
  const [tried, setTried] = useState<Record<number, boolean>>({});
  const [serverErrors, setServerErrors] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [done, setDone] = useState<string | null>(null);
  const today = new Intl.DateTimeFormat("en-CA", { timeZone: "Asia/Dubai" }).format(new Date());

  useEffect(() => {
    if (!key) return;
    api<{ data: FormInfo }>(`/public/registration/${encodeURIComponent(key)}`).then((res) => setInfo(res.data)).catch(() => setMissing(true));
  }, [key]);

  const countries = useMemo(() => {
    const names = new Intl.DisplayNames([locale], { type: "region" });
    const list = COUNTRIES.split(" ").map((c) => [c, names.of(c) ?? c] as [string, string]);
    const [uae, ...rest] = list;
    return [uae, ...rest.sort((a, b) => a[1].localeCompare(b[1], locale)), ["OT", r.other] as [string, string]];
  }, [locale, r.other]);

  const name = (en?: string | null, a?: string | null) => (ar && a) || en || a || "";
  const age = (() => {
    const dob = String(v["child.date_of_birth"] ?? "");
    if (!dob) return "";
    const d = new Date(`${dob}T12:00:00`);
    const now = new Date(`${today}T12:00:00`);
    let months = (now.getFullYear() - d.getFullYear()) * 12 + now.getMonth() - d.getMonth();
    if (now.getDate() < d.getDate()) months -= 1;
    return Number.isNaN(months) || months < 0 ? "" : r.age.replace("{y}", String(Math.floor(months / 12))).replace("{m}", String(months % 12));
  })();

  const select = (options: [string, string][]): [string, string][] => [["", r.select], ...options];
  const steps: { groups: { title?: string; fields: Field[] }[] }[] = [
    { groups: [
      { fields: [
        { k: "child.full_name_en", label: r.fullName, req: true }, { k: "child.full_name_ar", label: r.fullNameAr, dir: "rtl" },
        { k: "child.date_of_birth", label: r.dob, type: "date", req: true, dir: "ltr", hint: age },
        { k: "child.gender", label: r.gender, kind: "choice", req: true, options: [["MALE", r.boy], ["FEMALE", r.girl]] },
        { k: "child.nationality", label: r.nationality, kind: "select", req: true, options: select(countries) },
        { k: "child.religion", label: r.religion, kind: "select", req: true, options: select(Object.entries(r.religions)) },
        { k: "child.mother_tongue", label: r.motherTongue, req: true }, { k: "child.other_languages", label: r.otherLanguages },
        { k: "child.emirates_id", label: r.emiratesId, req: true, dir: "ltr", ph: "784-XXXX-XXXXXXX-X" }, { k: "child.passport_no", label: r.passport, req: true, dir: "ltr" },
        { k: "child.position", label: r.position, kind: "select", req: true, options: select(Object.entries(r.positions)) },
        ...(v["child.position"] === "OTHER" ? [{ k: "child.position_other", label: r.positionOther, req: true }] : []),
        { k: "photo", label: r.photo, kind: "photo", hint: r.photoHint },
      ] },
      { title: r.place, fields: [
        { k: "program_id", label: r.program, kind: "select", req: true, options: select((info?.programs ?? []).map((p) => [p.id, name(p.name_en, p.name_ar)])) },
        { k: "preferred_start_date", label: r.startDate, type: "date", req: true, dir: "ltr" },
        { k: "days_needed", label: r.daysNeeded, kind: "days", hint: r.daysHint, wide: true },
      ] },
    ] },
    { groups: (["father", "mother"] as const).map((who): { title?: string; fields: Field[] } => ({ title: r[who], fields: [
      { k: `${who}.name`, label: r.name, req: true },
      { k: `${who}.nationality`, label: r.nationality, kind: "select" as const, req: true, options: select(countries.filter(([c]) => c !== "OT")) },
      { k: `${who}.occupation`, label: r.occupation },
      { k: `${who}.phone`, label: r.mobile, type: "tel", req: true, dir: "ltr" as const, ph: "05X XXX XXXX" },
      { k: `${who}.email`, label: r.email, type: "email", req: true, dir: "ltr" as const },
    ] })).concat([{ title: r.home, fields: [{ k: "home_address", label: r.address, wide: true }, { k: "home_phone", label: r.homePhone, type: "tel", dir: "ltr" as const }] }]) },
    { groups: [0, 1].map((n) => ({ title: n === 0 ? r.contact1 : r.contact2, fields: [
      { k: `emergency.${n}.name`, label: r.name, req: n === 0 || !!v[`emergency.${n}.phone`] },
      { k: `emergency.${n}.phone`, label: r.mobile, type: "tel", dir: "ltr" as const, req: n === 0 || !!v[`emergency.${n}.name`] },
      { k: `emergency.${n}.relation`, label: r.relation, req: n === 0 || !!v[`emergency.${n}.name`] },
    ] })) },
    { groups: [
      { title: r.health, fields: [
        { k: "allergies", label: r.allergies, ph: r.allergiesHint, wide: true },
        { k: "health", label: r.declaration, kind: "choice", req: true, wide: true, options: [["FIT", r.fit], ["CONDITION", r.condition]] },
        ...(v.health === "CONDITION" ? [{ k: "health_details", label: r.details, kind: "textarea" as const, req: true, wide: true }] : []),
      ] },
      { title: r.confirm, fields: [
        { k: "confirm", label: r.agree, kind: "check", req: true, wide: true },
        { k: "signed_name", label: r.signedName, req: true, hint: r.signedHint },
      ] },
    ] },
  ];

  const isMissing = (f: Field) => !!f.req && (f.kind === "check" ? !v[f.k] : !String(v[f.k] ?? "").trim());
  const stepMissing = (i: number) => steps[i].groups.some((g) => g.fields.some(isMissing));
  const set = (k: string, value: string | boolean) => { setV((x) => ({ ...x, [k]: value })); setServerErrors((e) => Object.fromEntries(Object.entries(e).filter(([key]) => key !== k))); };

  const send = async () => {
    setBusy(true);
    setError(null);
    const body = new FormData();
    for (const [k, value] of Object.entries(v)) {
      if (value === "" || value === false) continue;
      if (k === "days_needed") { String(value).split(",").filter(Boolean).forEach((d) => body.append("days_needed[]", d)); continue; }
      const [head, ...rest] = k.split(".");
      body.append(head + rest.map((p) => `[${p}]`).join(""), value === true ? "1" : String(value));
    }
    if (!v["emergency.0.name"]) body.append("emergency[0][name]", "");
    if (photo) body.append("photo", photo);
    body.append("consent_version", info?.consent_version ?? "");
    body.append("locale", locale);
    if (channel) body.append("channel", channel);
    try {
      const res = await api<{ reference: string }>(`/public/registration/${encodeURIComponent(key)}`, { method: "POST", body });
      setDone(res.reference);
      window.scrollTo({ top: 0 });
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) {
        const errs = Object.fromEntries(Object.entries(e.errors).map(([k, msgs]) => [k, msgs[0] ?? r.required]));
        setServerErrors(errs);
        const first = steps.findIndex((s) => s.groups.some((g) => g.fields.some((f) => errs[f.k])));
        if (first >= 0) { setStep(first); setTried((x) => ({ ...x, [first]: true })); }
        setError(r.fix);
      } else if (e instanceof ApiError && e.status === 429) setError(r.tooMany);
      else if (e instanceof ApiError && e.status === 404) setMissing(true);
      else setError(e instanceof ApiError ? e.message : r.fix);
    } finally {
      setBusy(false);
    }
  };

  const forward = () => {
    if (stepMissing(step)) { setTried((x) => ({ ...x, [step]: true })); return; }
    if (step === steps.length - 1) { void send(); return; }
    setStep(step + 1);
    window.scrollTo({ top: 0 });
  };

  const header = (
    <header className="mb-5 flex flex-wrap items-center gap-3">
      {info?.has_logo ? (
        // eslint-disable-next-line @next/next/no-img-element
        <img src={`${API_URL}/public/registration/${encodeURIComponent(key)}/logo`} alt="" className="size-12 rounded-2xl bg-white object-contain" />
      ) : <span className="flex size-12 items-center justify-center rounded-2xl bg-brand text-white">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M12 3l9 5-9 5-9-5 9-5zM5 10.5V16c0 1.5 3 3 7 3s7-1.5 7-3v-5.5" /></svg>
      </span>}
      <div className="me-auto">
        <div className="text-[17px] font-bold"><bdi>{info ? name(info.school.name_en, info.school.name_ar) : r.title}</bdi></div>
        {info?.year && <div className="text-[13px] text-[#6b6985]">{r.yearFor.replace("{year}", info.year.name)}</div>}
      </div>
      <nav aria-label="Language" className="flex rounded-xl bg-white p-1 text-[13px] shadow-sm">
        <Link href={`/en/register/?${qs}`} className={`rounded-lg px-3 py-1 ${ar ? "text-[#8a88a6]" : "bg-[#f1effe] text-[#5a4bd6]"}`}>EN</Link>
        <Link href={`/ar/register/?${qs}`} className={`rounded-lg px-3 py-1 ${ar ? "bg-[#f1effe] text-[#5a4bd6]" : "text-[#8a88a6]"}`}>عربي</Link>
      </nav>
    </header>
  );

  const shell = (children: React.ReactNode) => (
    <main className="theme-light min-h-screen bg-gradient-to-b from-[#f3f1ff] via-[#eeedf7] to-[#e9e8f3] px-4 py-8 text-[#1f1d3a]">
      <div className="mx-auto max-w-[1040px]">{header}{children}<p className="mt-6 text-center text-xs text-[#8a88a6]">{r.privacy}</p></div>
    </main>
  );

  if (!key || missing) return shell(<section className="rounded-[28px] bg-white p-10 text-center text-[15px] text-[#6b6985] shadow-sm">{r.closed}</section>);
  if (!info) return shell(<p className="text-sm text-[#8a88a6]">{t.loading}</p>);

  if (done) {
    const childName = String((ar && v["child.full_name_ar"]) || v["child.full_name_en"] || "").split(" ")[0];
    return shell(
      <section className="rounded-[28px] bg-white px-6 py-12 text-center shadow-[0_40px_80px_-40px_rgba(60,50,140,0.35)]">
        <span className="mx-auto mb-5 flex size-16 items-center justify-center rounded-full bg-[#e8f7f4] text-[#177a70]">
          <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M5 12l5 5 9-10" /></svg>
        </span>
        <h1 className="mb-2 text-2xl font-semibold">{r.thanks}</h1>
        <p className="mx-auto max-w-lg text-[15px] leading-relaxed text-[#6b6985]">{r.thanksText.replace("{name}", childName)}</p>
        <p className="mt-5 text-xs text-[#8a88a6]">{r.reference}</p>
        <div className="mt-1 inline-block rounded-2xl bg-[#f1effe] px-5 py-3 text-lg font-bold text-[#5a4bd6]"><bdi dir="ltr">{done}</bdi></div>
        <ol className="mx-auto mt-6 flex max-w-md flex-col gap-2.5 text-start">
          {r.nextSteps.map((s, i) => <li key={s} className="flex items-start gap-3 text-sm"><span className="flex size-[26px] shrink-0 items-center justify-center rounded-full bg-[#f4f4f9] text-xs font-bold text-[#5d5b78]">{i + 1}</span><span className="pt-0.5">{s}</span></li>)}
        </ol>
        <button type="button" onClick={() => { setDone(null); setV({}); setPhoto(null); setTried({}); setStep(0); }} className="mt-7 h-11 rounded-xl bg-[#f1effe] px-5 text-sm font-semibold text-[#5a4bd6]">{r.another}</button>
      </section>,
    );
  }

  const intro = name(info.intro_en, info.intro_ar);
  const showErrors = tried[step];
  return shell(
    <div className="flex flex-wrap items-start gap-5">
      <aside className="w-full rounded-[22px] bg-white p-5 shadow-sm md:w-[240px]">
        <h1 className="mb-1.5 text-xl font-semibold">{r.title}</h1>
        <p className="mb-4 text-[13px] leading-relaxed text-[#6b6985]"><bdi>{intro || r.lead}</bdi></p>
        <ol className="flex flex-col gap-1.5">
          {r.steps.map((label, i) => {
            const finished = i < step && !stepMissing(i);
            return (
              <li key={label}>
                <button type="button" onClick={() => setStep(i)} aria-current={i === step ? "step" : undefined} className={`flex w-full items-center gap-2.5 rounded-xl p-2.5 text-start ${i === step ? "bg-[#f1effe]" : ""}`}>
                  <span className={`flex size-7 shrink-0 items-center justify-center rounded-full text-[13px] font-bold ${i === step ? "bg-brand text-white" : finished ? "bg-[#e8f7f4] text-[#177a70]" : "bg-[#f4f4f9] text-[#5d5b78]"}`}>{finished ? "✓" : i + 1}</span>
                  <span className={`text-sm font-semibold ${i === step ? "text-[#5a4bd6]" : "text-[#3b3957]"}`}>{label}</span>
                </button>
              </li>
            );
          })}
        </ol>
        <div className="mt-4 h-1.5 overflow-hidden rounded-full bg-[#f0eff6]"><div className="h-full rounded-full bg-brand" style={{ width: `${((step + 1) / steps.length) * 100}%` }} /></div>
        <p className="mt-2 text-xs text-[#8a88a6]">{r.stepOf.replace("{n}", String(step + 1)).replace("{total}", String(steps.length))}</p>
      </aside>
      <section className="min-w-0 flex-1 basis-[520px] rounded-[22px] bg-white p-6 shadow-[0_40px_80px_-40px_rgba(60,50,140,0.35)]">
        <h2 className="mb-1 text-[21px] font-semibold">{r.stepTitles[step]}</h2>
        <p className="mb-5 text-sm text-[#6b6985]">{r.stepLeads[step]}</p>
        <input type="text" name="website" tabIndex={-1} autoComplete="off" aria-hidden="true" className="hidden" value={String(v.website ?? "")} onChange={(e) => set("website", e.target.value)} />
        {steps[step].groups.map((g, gi) => (
          <div key={gi} className="mb-6">
            {g.title && <h3 className="mb-3 text-sm font-bold text-[#5a4bd6]">{g.title}</h3>}
            <div className="grid grid-cols-1 gap-x-4 gap-y-3.5 sm:grid-cols-2">
              {g.fields.map((f) => {
                const err = serverErrors[f.k] ?? (showErrors && isMissing(f) ? r.required : "");
                const border = err ? "border-[#e8879d]" : "border-[#e4e3ee]";
                const value = String(v[f.k] ?? "");
                return (
                  <div key={f.k} className={`flex flex-col gap-1.5 ${f.wide ? "sm:col-span-2" : ""}`}>
                    {f.kind !== "check" && <label htmlFor={f.k} className="text-[13px] font-semibold text-[#3b3957]">{f.label} {f.req && <span className="text-[#c0264a]">*</span>}</label>}
                    {(!f.kind || f.kind === "text") && <input id={f.k} type={f.type ?? "text"} dir={f.dir} min={f.k === "preferred_start_date" ? today : undefined} max={f.k === "child.date_of_birth" ? today : undefined} value={value} placeholder={f.ph} onChange={(e) => set(f.k, e.target.value)} className={`${fieldClass} ${border}`} />}
                    {f.kind === "textarea" && <textarea id={f.k} value={value} onChange={(e) => set(f.k, e.target.value)} className={`min-h-24 w-full rounded-xl border bg-white px-3 py-2 text-sm outline-none focus:border-brand ${border}`} />}
                    {f.kind === "select" && (
                      <select id={f.k} value={value} onChange={(e) => set(f.k, e.target.value)} className={`${fieldClass} ${border}`}>
                        {f.options?.map(([ov, ol]) => <option key={ov || "none"} value={ov}>{ol}</option>)}
                      </select>
                    )}
                    {f.kind === "choice" && (
                      <div id={f.k} role="radiogroup" className="flex flex-wrap gap-2">
                        {f.options?.map(([ov, ol]) => (
                          <button key={ov} type="button" role="radio" aria-checked={value === ov} onClick={() => set(f.k, ov)} className={`min-h-10 rounded-xl border px-3.5 text-start text-sm font-semibold ${value === ov ? "border-brand bg-[#f1effe] text-[#5a4bd6]" : `${err ? "border-[#e8879d]" : "border-[#e4e3ee]"} bg-white text-[#3b3957]`}`}>{ol}</button>
                        ))}
                      </div>
                    )}
                    {f.kind === "days" && (
                      <div id={f.k} className="flex flex-wrap gap-2">
                        {r.weekdays.map((day, i) => {
                          const picked = value.split(",").filter(Boolean);
                          const on = picked.includes(String(i + 1));
                          return <button key={day} type="button" aria-pressed={on} onClick={() => set(f.k, (on ? picked.filter((x) => x !== String(i + 1)) : [...picked, String(i + 1)]).sort().join(","))} className={`min-h-10 rounded-xl border px-3 text-sm font-semibold ${on ? "border-brand bg-[#f1effe] text-[#5a4bd6]" : "border-[#e4e3ee] bg-white text-[#3b3957]"}`}>{day}</button>;
                        })}
                      </div>
                    )}
                    {f.kind === "check" && (
                      <label className={`flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 ${border}`}>
                        <input type="checkbox" checked={!!v[f.k]} onChange={(e) => set(f.k, e.target.checked)} className="mt-0.5 size-[18px] shrink-0 accent-[#6c5ce7]" />
                        <span className="text-sm leading-relaxed text-[#3b3957]">{f.label}</span>
                      </label>
                    )}
                    {f.kind === "photo" && (
                      <div className={`flex items-center gap-3 rounded-xl border border-dashed p-2.5 ${border}`}>
                        {photo ? <PhotoPreview file={photo} /> : <span className="flex size-[52px] items-center justify-center rounded-xl bg-[#f4f4f9] text-[#a4a2bb]"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true"><circle cx="12" cy="9" r="4" /><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6" /></svg></span>}
                        <label className="cursor-pointer rounded-lg bg-[#f1effe] px-3 py-2 text-[13px] font-semibold text-[#5a4bd6]">
                          {r.choosePhoto}
                          <input type="file" accept="image/jpeg,image/png" className="sr-only" onChange={(e) => { const file = e.target.files?.[0] ?? null; setPhoto(file && file.size <= 2 * 1024 * 1024 ? file : null); }} />
                        </label>
                        {photo && <button type="button" onClick={() => setPhoto(null)} className="text-[13px] text-[#6b6985]">{r.removePhoto}</button>}
                      </div>
                    )}
                    {f.hint && <span className="text-xs text-[#8a88a6]">{f.hint}</span>}
                    {err && <span role="alert" className="text-xs text-[#c0264a]">{err}</span>}
                  </div>
                );
              })}
            </div>
          </div>
        ))}
        {(error || (showErrors && stepMissing(step))) && <p role="alert" className="mb-3.5 rounded-xl bg-[#fdecef] px-3.5 py-2.5 text-sm text-[#c0264a]">{error ?? r.fix}</p>}
        <div className="flex flex-wrap justify-between gap-2.5 border-t border-[#f0eff6] pt-4">
          {step > 0 ? <button type="button" onClick={() => setStep(step - 1)} className="h-11 rounded-xl bg-[#f4f4f9] px-5 text-sm font-semibold text-[#3b3957]">{r.back}</button> : <span />}
          <button type="button" onClick={forward} disabled={busy} className="h-11 rounded-xl bg-brand px-6 text-sm font-semibold text-white disabled:opacity-60">{busy ? r.sending : step === steps.length - 1 ? r.send : r.next}</button>
        </div>
      </section>
    </div>,
  );
}

function PhotoPreview({ file }: { file: File }) {
  const [url, setUrl] = useState("");
  useEffect(() => {
    const u = URL.createObjectURL(file);
    const timer = setTimeout(() => setUrl(u), 0);
    return () => { clearTimeout(timer); URL.revokeObjectURL(u); };
  }, [file]);
  // eslint-disable-next-line @next/next/no-img-element
  return url ? <img src={url} alt="" className="size-[52px] rounded-xl object-cover" /> : <span className="size-[52px] rounded-xl bg-[#f4f4f9]" />;
}

export default function RegisterPage() {
  return <Suspense><RegisterForm /></Suspense>;
}
