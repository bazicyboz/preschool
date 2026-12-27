"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useCallback, useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { Card, Drawer, errorText, Facts, field, Label, Notice, PageHeader, Pill, primary, secondary, useFormat } from "@/components/kit";
import { api } from "@/lib/api";
import { type Family, type GuardianLite, STUDENT_TONE } from "@/lib/models";

type Guardian = GuardianLite & { occupation: string | null; employer: string | null; nationality: string | null; alt_phone: string | null };
type FamilyDetail = Omit<Family, "guardians"> & { guardians?: Guardian[] };
const blank = { first_name_en: "", last_name_en: "", first_name_ar: "", last_name_ar: "", email: "", phone: "", nationality: "", occupation: "", employer: "", preferred_locale: "en" };

export default function FamilyPage() {
  const id = useSearchParams().get("id") ?? "";
  const { t, can, locale } = useSession();
  const m = t.m;
  const fm = m.families;
  const f = useFormat();
  const [family, setFamily] = useState<FamilyDetail | null>(null);
  const [missing, setMissing] = useState(false);
  const [editing, setEditing] = useState<{ id: string | null; form: typeof blank } | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  const load = useCallback(() => {
    api<{ data: FamilyDetail }>(`/families/${id}`).then((r) => setFamily(r.data)).catch(() => setMissing(true));
  }, [id]);
  useEffect(load, [load]);

  if (missing) return <p className="text-sm text-[#6b6985]">{m.common.notFound}</p>;
  if (!family) return <p className="text-sm text-[#8a88a6]">{t.loading}</p>;

  const saveGuardian = () => {
    if (!editing) return;
    setError(null);
    const body = Object.fromEntries(Object.entries(editing.form).map(([k, v]) => [k, v === "" ? null : v]));
    const req = editing.id
      ? api(`/guardians/${editing.id}`, { method: "PATCH", body: JSON.stringify(body) })
      : api(`/families/${family.id}/guardians`, { method: "POST", body: JSON.stringify(body) });
    req.then(() => { setEditing(null); setNotice(m.common.saved); load(); }).catch((e) => setError(errorText(e, t.m.common.failed)));
  };
  const portal = (g: Guardian) => {
    setError(null);
    api(`/guardians/${g.id}/portal-access`, { method: "POST" }).then(() => { setNotice(m.students.portalSent); load(); }).catch((e) => setError(errorText(e, t.m.common.failed)));
  };

  return (
    <div className="flex flex-col gap-4">
      <PageHeader title={family.name} lead={family.family_no} back={{ href: "/families", label: fm.title }} />
      <Notice error={error} message={notice} />
      <div className="grid grid-cols-1 gap-4 xl:grid-cols-2">
        <Card title={m.students.guardians} action={can("students.family.update") ? <button type="button" onClick={() => setEditing({ id: null, form: { ...blank } })} className="text-sm font-semibold text-brand">+ {fm.addGuardian}</button> : undefined}>
          {(family.guardians ?? []).length === 0 ? <p className="text-sm text-[#6b6985]">{m.students.noGuardians}</p> : (
            <ul className="flex flex-col gap-2.5">
              {family.guardians!.map((g) => (
                <li key={g.id} className="rounded-xl bg-[#f7f6fc] p-3 text-sm">
                  <div className="flex flex-wrap items-center gap-2">
                    <bdi className="font-semibold">{f.name(`${g.first_name_en} ${g.last_name_en ?? ""}`.trim(), [g.first_name_ar, g.last_name_ar].filter(Boolean).join(" "))}</bdi>
                    {g.user_id && <Pill label={t.users.status.ACTIVE} tone="green" />}
                    <span className="ms-auto flex gap-3">
                      {can("students.family.update") && (
                        <button type="button" onClick={() => setEditing({ id: g.id, form: Object.fromEntries(Object.keys(blank).map((k) => [k, ((g as Record<string, unknown>)[k] as string) ?? ""])) as typeof blank })} className="text-xs font-semibold text-brand">{t.users.edit}</button>
                      )}
                      {!g.user_id && can("iam.user.create") && <button type="button" onClick={() => portal(g)} className="text-xs font-semibold text-brand">{m.students.portalAccess}</button>}
                    </span>
                  </div>
                  <div className="mt-1 text-xs text-[#6b6985]" dir="ltr">{[g.phone, g.email].filter(Boolean).join(" · ")}</div>
                  {(g.occupation || g.employer) && <div className="mt-1 text-xs text-[#8a88a6]">{[g.occupation, g.employer].filter(Boolean).join(" · ")}</div>}
                </li>
              ))}
            </ul>
          )}
        </Card>
        <div className="flex flex-col gap-4">
          <Card title={fm.children}>
            <ul className="flex flex-col gap-2">
              {(family.students ?? []).map((s) => (
                <li key={s.id}>
                  <Link href={`/${locale}/students/view?id=${s.id}`} className="flex items-center gap-2 rounded-xl bg-[#f7f6fc] p-3 text-sm hover:bg-[#f1effe]">
                    <bdi className="flex-1 font-semibold">{`${s.first_name_en} ${s.last_name_en ?? ""}`}</bdi>
                    <span className="text-xs text-[#8a88a6]" dir="ltr">{s.student_no}</span>
                    <Pill label={m.students.statuses[s.status] ?? s.status} tone={STUDENT_TONE[s.status]} />
                  </Link>
                </li>
              ))}
            </ul>
          </Card>
          <Card title={fm.address}>
            <Facts items={[[fm.address, family.address_line], [fm.area, family.area], [fm.city, family.city], [fm.emirate, family.emirate]]} />
          </Card>
        </div>
      </div>
      {editing && (
        <Drawer title={editing.id ? t.users.edit : fm.addGuardian} onClose={() => setEditing(null)}>
          <div className="grid grid-cols-2 gap-2.5">
            {(["first_name_en", "last_name_en", "first_name_ar", "last_name_ar"] as const).map((k) => (
              <Label key={k} text={{ first_name_en: t.users.firstName, last_name_en: t.users.lastName, first_name_ar: m.admissions.firstNameAr, last_name_ar: m.admissions.lastNameAr }[k]}>
                <input dir={k.endsWith("_ar") ? "rtl" : undefined} value={editing.form[k]} onChange={(e) => setEditing({ ...editing, form: { ...editing.form, [k]: e.target.value } })} className={field} />
              </Label>
            ))}
            <Label text={m.common.phone}><input type="tel" dir="ltr" value={editing.form.phone} onChange={(e) => setEditing({ ...editing, form: { ...editing.form, phone: e.target.value } })} className={field} /></Label>
            <Label text={m.common.email}><input type="email" dir="ltr" value={editing.form.email} onChange={(e) => setEditing({ ...editing, form: { ...editing.form, email: e.target.value } })} className={field} /></Label>
            <Label text={fm.occupation}><input value={editing.form.occupation} onChange={(e) => setEditing({ ...editing, form: { ...editing.form, occupation: e.target.value } })} className={field} /></Label>
            <Label text={fm.employer}><input value={editing.form.employer} onChange={(e) => setEditing({ ...editing, form: { ...editing.form, employer: e.target.value } })} className={field} /></Label>
            <Label text={m.common.nationality}><input maxLength={2} dir="ltr" value={editing.form.nationality} onChange={(e) => setEditing({ ...editing, form: { ...editing.form, nationality: e.target.value.toUpperCase() } })} className={field} /></Label>
            <Label text={fm.language}>
              <select value={editing.form.preferred_locale} onChange={(e) => setEditing({ ...editing, form: { ...editing.form, preferred_locale: e.target.value } })} className={field}>
                <option value="en">English</option>
                <option value="ar">العربية</option>
              </select>
            </Label>
          </div>
          <Notice error={error} />
          <div className="flex gap-2">
            <button type="button" onClick={saveGuardian} disabled={!editing.form.first_name_en || !editing.form.phone} className={primary}>{m.common.save}</button>
            <button type="button" onClick={() => setEditing(null)} className={secondary}>{t.cancel}</button>
          </div>
        </Drawer>
      )}
    </div>
  );
}
