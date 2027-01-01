"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { Suspense, useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { API_URL, ApiError, api } from "@/lib/api";

type Program = { id: string; code: string; name_en: string; name_ar: string | null };
type Info = { name: string; school: { name_en: string; name_ar: string | null } | null; organisation: { name: string; name_ar: string | null } | null; has_logo: boolean; consent_text: string; consent_version: string; programs: Program[] };

const SOURCES = ["instagram", "facebook", "whatsapp", "tiktok", "qr", "website"];
const field = "h-11 w-full rounded-xl border border-[#e4e3ee] bg-white px-3 text-sm text-[#1f1d3a] outline-none focus:border-brand focus:ring-2 focus:ring-[#ece9fd]";

function EnquiryForm() {
  const { t, locale } = useSession();
  const e = t.m.enq;
  const ar = locale === "ar";
  const params = useSearchParams();
  const key = params.get("form") ?? "";
  const source = SOURCES.includes(params.get("source") ?? "") ? params.get("source") : null;
  const qs = `form=${encodeURIComponent(key)}${source ? `&source=${source}` : ""}`;
  const today = new Intl.DateTimeFormat("en-CA", { timeZone: "Asia/Dubai" }).format(new Date());
  const [info, setInfo] = useState<Info | null>(null);
  const [missing, setMissing] = useState(false);
  const blank = { name: "", phone: "", child: "", dob: "", start: "ASAP", message: "", consent: false, website: "" };
  const [v, setV] = useState(blank);
  const [picked, setPicked] = useState<string[]>([]);
  const [tried, setTried] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [done, setDone] = useState(false);

  useEffect(() => {
    if (key) api<{ data: Info }>(`/public/enquiries/${encodeURIComponent(key)}`).then((r) => setInfo(r.data)).catch(() => setMissing(true));
  }, [key]);

  const name = (en?: string | null, a?: string | null) => (ar && a) || en || a || "";
  const school = info ? name(info.school?.name_en ?? info.organisation?.name, info.school?.name_ar ?? info.organisation?.name_ar) : "";
  const toggle = (k: string) => setPicked((p) => (p.includes(k) ? p.filter((x) => x !== k) : [...p, k]));
  const ok = v.name.trim() && v.phone.replace(/\D/g, "").length >= 7 && v.consent;

  const send = () => {
    setTried(true);
    if (!ok || !info) return;
    setBusy(true);
    setError(null);
    const [first, ...rest] = v.name.trim().split(/\s+/);
    const programs = picked.filter((k) => k !== "DAYCARE");
    const labels = picked.map((k) => (k === "DAYCARE" ? "Daycare" : info.programs.find((p) => p.code === k)?.name_en ?? k));
    api("/public/enquiries/" + encodeURIComponent(key), {
      method: "POST",
      body: JSON.stringify({
        parent_first_name: first, parent_last_name: rest.join(" ") || null, phone: v.phone, preferred_locale: locale, whatsapp_opt_in: true,
        children: v.child.trim() ? [{ first_name: v.child.trim(), date_of_birth: v.dob || null, program_code: programs[0] ?? null }] : [],
        interests: labels, start: v.start, message: v.message.trim() || null, consent: true, consent_version: info.consent_version, source, website: v.website || undefined,
      }),
    })
      .then(() => setDone(true))
      .catch((x) => setError(x instanceof ApiError && x.status !== 422 ? e.failed : (x instanceof ApiError ? Object.values(x.errors)[0]?.[0] ?? e.failed : e.failed)))
      .finally(() => setBusy(false));
  };

  const shell = (children: React.ReactNode) => (
    <main dir={ar ? "rtl" : "ltr"} className="theme-light min-h-screen bg-gradient-to-b from-[#f3f1ff] via-[#eeedf7] to-[#e9e8f3] px-4 py-6 text-[#1f1d3a]">
      <div className="mx-auto max-w-[460px]">
        <header className="mb-4 flex items-center gap-3">
          {info?.has_logo ? (
            // eslint-disable-next-line @next/next/no-img-element
            <img src={`${API_URL}/public/enquiries/${encodeURIComponent(key)}/logo`} alt="" className="size-12 rounded-2xl bg-white object-contain" />
          ) : <span className="flex size-12 items-center justify-center rounded-2xl bg-brand text-white"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M12 3l9 5-9 5-9-5 9-5zM5 10.5V16c0 1.5 3 3 7 3s7-1.5 7-3v-5.5" /></svg></span>}
          <div className="me-auto min-w-0">
            <div className="truncate text-[17px] font-bold"><bdi>{info ? name(info.organisation?.name, info.organisation?.name_ar) || school : e.title}</bdi></div>
            {info?.school && <div className="truncate text-[13px] text-[#6b6985]"><bdi>{school}</bdi></div>}
          </div>
          <nav aria-label="Language" className="flex shrink-0 rounded-xl bg-white p-1 text-[13px] shadow-sm">
            <Link href={`/en/enquire/?${qs}`} className={`rounded-lg px-3 py-1 ${ar ? "text-[#8a88a6]" : "bg-[#f1effe] text-[#5a4bd6]"}`}>EN</Link>
            <Link href={`/ar/enquire/?${qs}`} className={`rounded-lg px-3 py-1 ${ar ? "bg-[#f1effe] text-[#5a4bd6]" : "text-[#8a88a6]"}`}>عربي</Link>
          </nav>
        </header>
        {children}
        <p className="mt-5 text-center text-xs text-[#8a88a6]">{e.privacy}</p>
      </div>
    </main>
  );

  if (!key || missing) return shell(<section className="rounded-[24px] bg-white p-8 text-center text-[15px] text-[#6b6985] shadow-sm">{e.closed}</section>);
  if (!info) return shell(<p className="text-sm text-[#8a88a6]">{t.loading}</p>);
  if (done) {
    const first = v.name.trim().split(/\s+/)[0];
    return shell(
      <section className="rounded-[24px] bg-white px-6 py-10 text-center shadow-[0_40px_80px_-40px_rgba(60,50,140,0.35)]">
        <span className="mx-auto mb-5 flex size-16 items-center justify-center rounded-full bg-[#e8f7f4] text-[#177a70]"><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M5 12l5 5 9-10" /></svg></span>
        <h1 className="mb-2 text-xl font-semibold"><bdi>{e.thanks.replace("{name}", first)}</bdi></h1>
        <p className="text-[15px] leading-relaxed text-[#6b6985]"><bdi>{(v.child.trim() ? e.thanksText.replace("{child}", v.child.trim()) : e.thanksNoChild).replace("{school}", school)}</bdi></p>
        <button type="button" onClick={() => { setDone(false); setV(blank); setPicked([]); setTried(false); }} className="mt-6 h-11 rounded-xl bg-[#f1effe] px-5 text-sm font-semibold text-[#5a4bd6]">{e.again}</button>
      </section>,
    );
  }

  const err = (bad: boolean) => (tried && bad ? <span role="alert" className="text-xs text-[#c0264a]">{e.required}</span> : null);
  const chip = (k: string, label: string) => (
    <button key={k} type="button" aria-pressed={picked.includes(k)} onClick={() => toggle(k)} className={`min-h-10 rounded-xl border px-3.5 text-sm font-semibold ${picked.includes(k) ? "border-brand bg-[#f1effe] text-[#5a4bd6]" : "border-[#e4e3ee] bg-white text-[#3b3957]"}`}>{label}</button>
  );
  return shell(
    <section className="rounded-[24px] bg-white p-5 shadow-[0_40px_80px_-40px_rgba(60,50,140,0.35)]">
      <h1 className="mb-1 text-[21px] font-semibold">{e.title}</h1>
      <p className="mb-4 text-sm text-[#6b6985]">{e.lead}</p>
      <input type="text" name="website" tabIndex={-1} autoComplete="off" aria-hidden="true" className="hidden" value={v.website} onChange={(x) => setV({ ...v, website: x.target.value })} />
      <div className="flex flex-col gap-3.5">
        <label className="flex flex-col gap-1.5 text-[13px] font-semibold text-[#3b3957]">{e.name} <span className="sr-only">*</span><input autoComplete="name" value={v.name} onChange={(x) => setV({ ...v, name: x.target.value })} className={field} />{err(!v.name.trim())}</label>
        <label className="flex flex-col gap-1.5 text-[13px] font-semibold text-[#3b3957]">{e.phone}<input type="tel" dir="ltr" autoComplete="tel" inputMode="tel" placeholder="050 123 4567" value={v.phone} onChange={(x) => setV({ ...v, phone: x.target.value })} className={field} />{err(v.phone.replace(/\D/g, "").length < 7)}</label>
        <div className="grid grid-cols-2 gap-2.5">
          <label className="flex flex-col gap-1.5 text-[13px] font-semibold text-[#3b3957]">{e.child}<input value={v.child} onChange={(x) => setV({ ...v, child: x.target.value })} className={field} /></label>
          <label className="flex flex-col gap-1.5 text-[13px] font-semibold text-[#3b3957]">{e.dob}<input type="date" max={today} value={v.dob} onChange={(x) => setV({ ...v, dob: x.target.value })} className={field} /></label>
        </div>
        <div className="flex flex-col gap-1.5">
          <span className="text-[13px] font-semibold text-[#3b3957]">{e.interest}</span>
          <div className="flex flex-wrap gap-2">{info.programs.map((p) => chip(p.code, name(p.name_en, p.name_ar)))}{chip("DAYCARE", e.daycare)}</div>
        </div>
        <label className="flex flex-col gap-1.5 text-[13px] font-semibold text-[#3b3957]">{e.start}
          <select value={v.start} onChange={(x) => setV({ ...v, start: x.target.value })} className={field}>{Object.entries(e.starts).map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select>
        </label>
        <label className="flex flex-col gap-1.5 text-[13px] font-semibold text-[#3b3957]">{e.message}<textarea value={v.message} onChange={(x) => setV({ ...v, message: x.target.value })} className="min-h-20 w-full rounded-xl border border-[#e4e3ee] bg-white px-3 py-2 text-sm outline-none focus:border-brand" /></label>
        <label className={`flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 ${tried && !v.consent ? "border-[#e8879d]" : "border-[#e4e3ee]"}`}>
          <input type="checkbox" checked={v.consent} onChange={(x) => setV({ ...v, consent: x.target.checked })} className="mt-0.5 size-[18px] shrink-0 accent-[#6c5ce7]" />
          <span className="text-sm leading-relaxed text-[#3b3957]"><bdi>{info.consent_text}</bdi></span>
        </label>
        {tried && !v.consent && <span role="alert" className="-mt-2 text-xs text-[#c0264a]">{e.consentNeeded}</span>}
        {error && <p role="alert" className="rounded-xl bg-[#fdecef] px-3.5 py-2.5 text-sm text-[#c0264a]">{error}</p>}
        <button type="button" onClick={send} disabled={busy} className="h-12 w-full rounded-xl bg-brand text-[15px] font-semibold text-white disabled:opacity-60">{busy ? e.sending : e.send}</button>
      </div>
    </section>,
  );
}

export default function EnquirePage() {
  return <Suspense><EnquiryForm /></Suspense>;
}
