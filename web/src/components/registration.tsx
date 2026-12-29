"use client";

import { useCallback, useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { Drawer, errorText, field, Label, Notice, Pill, primary, quiet, secondary, useFormat } from "@/components/kit";
import { api, fetchBlob } from "@/lib/api";
import { useLookup, type Year } from "@/lib/lookups";
import type { Application } from "@/lib/models";

type Form = { id: string; school_id: string; academic_year_id: string; public_key: string; is_active: boolean; submissions: number; school?: { name_en: string; name_ar: string | null }; academic_year?: { name: string } };

const linkFor = (locale: string, key: string) => `${window.location.origin}/${locale}/register/?form=${key}`;

/** Drawer on the Admissions page: the public registration forms, their links, and opening or closing them. */
export function RegistrationForms({ onClose }: { onClose: () => void }) {
  const { t, locale, can, me } = useSession();
  const o = t.m.onlineForm;
  const f = useFormat();
  const [forms, setForms] = useState<Form[] | null>(null);
  const [adding, setAdding] = useState(false);
  const [form, setForm] = useState({ school_id: "", academic_year_id: "" });
  const [error, setError] = useState<string | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const years = useLookup<Year>(can("tenancy.academic_year.read") ? "/academic-years" : null);
  const schools = me?.schools ?? [];
  const edit = can("admissions.registration_form.update");
  const load = useCallback(() => api<{ data: Form[] }>("/registration-forms").then((r) => setForms(r.data)).catch(() => setForms([])), []);
  useEffect(() => { load(); }, [load]);

  const fail = (e: unknown) => setError(errorText(e, t.m.common.failed));
  const add = () => {
    setError(null);
    const body = { school_id: form.school_id || schools[0]?.id, academic_year_id: form.academic_year_id || years.find((y) => y.is_current)?.id || years[0]?.id };
    api("/registration-forms", { method: "POST", body: JSON.stringify(body) }).then(() => { setAdding(false); return load(); }).catch(fail);
  };
  const toggle = (x: Form) => api(`/registration-forms/${x.id}`, { method: "PATCH", body: JSON.stringify({ is_active: !x.is_active }) }).then(load).catch(fail);
  const copy = (x: Form, lang: string) => navigator.clipboard.writeText(linkFor(lang, x.public_key)).then(() => setMessage(o.copied)).catch(() => setMessage(linkFor(lang, x.public_key)));

  return (
    <Drawer title={o.title} onClose={onClose}>
      <p className="text-sm text-[#6b6985]">{o.lead}</p>
      <Notice error={error} message={message} />
      {forms === null ? <p className="text-sm text-[#8a88a6]">{t.loading}</p> : forms.length === 0 && !adding ? <p className="rounded-xl bg-[#f7f6fc] p-3 text-sm text-[#6b6985]">{o.none}</p> : forms.map((x) => (
        <div key={x.id} className="rounded-2xl border border-[#eceaf5] p-3.5">
          <div className="mb-1 flex flex-wrap items-center gap-2">
            <bdi className="flex-1 font-semibold">{f.name(x.school?.name_en, x.school?.name_ar)}</bdi>
            <Pill label={x.is_active ? o.on : o.off} tone={x.is_active ? "green" : "grey"} />
          </div>
          <p className="mb-2 text-xs text-[#8a88a6]">{x.academic_year?.name} · {o.submissions.replace("{n}", String(x.submissions))}</p>
          <code dir="ltr" className="mb-2.5 block break-all rounded-lg bg-[#f7f6fc] px-2.5 py-1.5 text-xs text-[#3b3957]">{linkFor(locale, x.public_key)}</code>
          <div className="flex flex-wrap gap-2">
            <button type="button" onClick={() => copy(x, locale)} className={secondary}>{o.copy}</button>
            <button type="button" onClick={() => navigator.clipboard.writeText(`${linkFor(locale, x.public_key)}&source=instagram`).then(() => setMessage(o.copied)).catch(() => setMessage(`${linkFor(locale, x.public_key)}&source=instagram`))} className={quiet}>{o.copyInstagram}</button>
            <a href={linkFor(locale, x.public_key)} target="_blank" rel="noreferrer" className={quiet}>{o.open}</a>
            {edit && <button type="button" onClick={() => toggle(x)} className={quiet}>{x.is_active ? o.close : o.reopen}</button>}
          </div>
        </div>
      ))}
      {edit && (adding ? (
        <div className="flex flex-col gap-2.5 rounded-2xl border border-dashed border-[#d9d5f5] p-3.5">
          {schools.length > 1 && (
            <Label text={o.branch}><select value={form.school_id} onChange={(e) => setForm({ ...form, school_id: e.target.value })} className={field}>{schools.map((s) => <option key={s.id} value={s.id}>{f.name(s.name_en, s.name_ar)}</option>)}</select></Label>
          )}
          <Label text={o.year}>
            <select value={form.academic_year_id || years.find((y) => y.is_current)?.id || ""} onChange={(e) => setForm({ ...form, academic_year_id: e.target.value })} className={field}>
              {years.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}
            </select>
          </Label>
          <button type="button" onClick={add} disabled={years.length === 0 || schools.length === 0} className={primary}>{o.add}</button>
        </div>
      ) : <button type="button" onClick={() => setAdding(true)} className={`${secondary} self-start`}>{o.add}</button>)}
    </Drawer>
  );
}

/** Card on an application's page: what the parent wrote on the online form. */
export function OnlineAnswers({ app }: { app: Application }) {
  const { t, locale } = useSession();
  const o = t.m.onlineForm;
  const r = t.m.register;
  const f = useFormat();
  const [photo, setPhoto] = useState<string | null>(null);
  const d = app.form_data ?? {};
  const hasPhoto = !!d.child?.photo_path;

  useEffect(() => {
    if (!hasPhoto) return;
    let url = "";
    fetchBlob(`/applications/${app.id}/photo`).then((blob) => { url = URL.createObjectURL(blob); setPhoto(url); }).catch(() => setPhoto(null));
    return () => { if (url) URL.revokeObjectURL(url); };
  }, [app.id, hasPhoto]);

  const regions = new Intl.DisplayNames([locale], { type: "region" });
  const country = (code?: string | null) => (code ? regions.of(code) ?? code : "");
  const parent = (p?: { name: string; nationality?: string; occupation?: string; phone?: string; email?: string } | null) => (p ? [p.name, p.occupation, country(p.nationality), p.phone, p.email].filter(Boolean).join(" · ") : "–");
  const rows: [string, React.ReactNode][][] = [
    [
      [o.fullNameAr, <bdi key="n" dir="rtl">{d.child?.full_name_ar || "–"}</bdi>],
      [o.religion, d.child?.religion ? r.religions[d.child.religion] ?? d.child.religion : "–"],
      [o.motherTongue, <bdi key="m">{d.child?.mother_tongue || "–"}</bdi>],
      [o.otherLanguages, <bdi key="l">{d.child?.other_languages || "–"}</bdi>],
      [o.emiratesId, app.emirates_id_last_4 ? <span key="e" dir="ltr">•••• {app.emirates_id_last_4}</span> : "–"],
      [o.passport, d.child?.passport_last_4 ? <span key="p" dir="ltr">•••• {d.child.passport_last_4}</span> : "–"],
      [o.position, d.child?.position_in_family ? `${r.positions[d.child.position_in_family] ?? d.child.position_in_family}${d.child.position_other ? ` (${d.child.position_other})` : ""}` : "–"],
    ],
    [[o.father, <bdi key="f">{parent(d.father)}</bdi>], [o.mother, <bdi key="mo">{parent(d.mother)}</bdi>], [o.address, <bdi key="a">{d.home_address || "–"}</bdi>], ...(d.home_phone ? [[t.m.admissions.homePhone, <span key="hp" dir="ltr">{d.home_phone}</span>] as [string, React.ReactNode]] : [])],
    (d.emergency_contacts ?? []).map((c, i) => [`${i + 1}`, <bdi key={i}>{`${c.name} (${c.relation}) · `}<span dir="ltr">{c.phone}</span></bdi>]),
    [
      [o.allergies, <bdi key="al">{d.health?.allergies || "–"}</bdi>],
      [o.declaration, <bdi key="de">{d.health?.declaration === "CONDITION" ? `${o.condition}: ${d.health.details ?? ""}` : o.fit}</bdi>],
      [r.daysNeeded, (d.days_needed ?? []).length ? (d.days_needed ?? []).map((n) => r.weekdays[n - 1]).join(locale === "ar" ? "، " : ", ") : "–"],
      ...(!d.confirmation && d.acknowledgement?.name ? [[o.ackName, <bdi key="k">{d.acknowledgement.name}</bdi>] as [string, React.ReactNode]] : []),
      ...(d.confirmation ? [[o.confirmedBy, <bdi key="c">{[d.confirmation.name, f.dateTime(d.confirmation.at)].filter(Boolean).join(" · ")}</bdi>] as [string, React.ReactNode]] : []),
    ],
  ];
  const titles = [o.child, o.parents, o.emergency, o.healthConfirm];
  return (
    <div className="rounded-[18px] border border-[#eceaf5] bg-white p-5">
      <div className="mb-3 flex flex-wrap items-center gap-3">
        <h2 className="flex-1 text-base font-semibold">{app.source === "ONLINE_FORM" ? o.answers : t.m.admissions.formAnswers}</h2>
        {app.source === "ONLINE_FORM" && <Pill label={o.badge} tone="blue" />}
      </div>
      {hasPhoto && photo && (
        // eslint-disable-next-line @next/next/no-img-element
        <img src={photo} alt={o.photo} className="mb-3 size-24 rounded-2xl object-cover" />
      )}
      {rows.map((items, i) => (
        <section key={titles[i]} className="mb-3">
          <h3 className="mb-1.5 text-[13px] font-bold text-[#5a4bd6]">{titles[i]}</h3>
          <dl className="grid grid-cols-1 gap-x-4 gap-y-2 sm:grid-cols-2">
            {items.map(([k, val]) => <div key={k}><dt className="text-xs text-[#8a88a6]">{k}</dt><dd className="text-sm">{val}</dd></div>)}
          </dl>
        </section>
      ))}
      {(d.father || d.mother) && <p className="mt-2 text-xs text-[#6b6985]">{o.enrollNote}</p>}
    </div>
  );
}
