"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useCallback, useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { dayText, hhmm } from "@/components/daycare";
import { StudentServices } from "@/components/servicefees";
import { Card, errorText, Facts, field, Label, Notice, PageHeader, Pill, primary, quiet, secondary, Tabs, textarea, useFormat } from "@/components/kit";
import { api, download } from "@/lib/api";
import { classesPath, type ClassSection, useLookup } from "@/lib/lookups";
import { type DocumentRow, STUDENT_TONE, type Student } from "@/lib/models";

type Medical = {
  profile: { blood_group: string | null; conditions: string | null; medications: string | null; dietary_needs: string | null; special_needs: string | null; doctor_name: string | null; doctor_phone: string | null; insurance_provider: string | null; insurance_policy_no: string | null; vaccination_up_to_date: boolean | null } | null;
  allergies: NonNullable<Student["allergies"]>;
};
type Tab = "profile" | "guardians" | "fees" | "medical" | "documents" | "history";
const SEVERITY_TONE = { MILD: "grey", MODERATE: "orange", SEVERE: "red", LIFE_THREATENING: "red" } as const;

export default function StudentPage() {
  const id = useSearchParams().get("id") ?? "";
  const { t, can, locale } = useSession();
  const m = t.m;
  const s = m.students;
  const f = useFormat();
  const [student, setStudent] = useState<Student | null>(null);
  const [missing, setMissing] = useState(false);
  const [tab, setTab] = useState<Tab>("profile");
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const load = useCallback(() => {
    api<{ data: Student }>(`/students/${id}`).then((r) => setStudent(r.data)).catch(() => setMissing(true));
  }, [id]);
  useEffect(load, [load]);

  const run = async (fn: () => Promise<unknown>, message = m.common.saved) => {
    setBusy(true);
    setError(null);
    setNotice(null);
    try {
      await fn();
      setNotice(message);
      load();
      return true;
    } catch (e) {
      setError(errorText(e, t.m.common.failed));
      return false;
    } finally {
      setBusy(false);
    }
  };

  if (missing) return <p className="text-sm text-[#6b6985]">{m.common.notFound}</p>;
  if (!student) return <p className="text-sm text-[#8a88a6]">{t.loading}</p>;

  const fullName = f.name([student.first_name_en, student.middle_name_en, student.last_name_en].filter(Boolean).join(" "), [student.first_name_ar, student.last_name_ar].filter(Boolean).join(" "));
  const tabs: { value: Tab; label: string }[] = [
    { value: "profile", label: s.profile },
    { value: "guardians", label: s.guardians },
    ...(can("finance.fee_structure.read") ? [{ value: "fees" as Tab, label: m.svc.fees }] : []),
    ...(can("students.medical.read") ? [{ value: "medical" as Tab, label: s.medical }] : []),
    ...(can("students.document.read") ? [{ value: "documents" as Tab, label: s.documents }] : []),
    { value: "history", label: s.history },
  ];
  const severe = (student.allergies ?? []).filter((a) => a.severity === "SEVERE" || a.severity === "LIFE_THREATENING");

  return (
    <div className="flex flex-col gap-4">
      <PageHeader
        title={fullName}
        lead={[student.student_no, student.active_enrollment?.class_section?.name, student.family?.name].filter(Boolean).join(" · ")}
        back={{ href: "/students", label: s.title }}
        action={<Pill label={s.statuses[student.status] ?? student.status} tone={STUDENT_TONE[student.status]} />}
      />
      {severe.length > 0 && (
        <Card tone="red">
          <p className="text-sm font-semibold text-[#c0264a]">{s.allergies}: {severe.map((a) => `${a.allergen} (${s.severities[a.severity]})`).join(" · ")}</p>
        </Card>
      )}
      <Notice error={error} message={notice} />
      <Tabs tabs={tabs} value={tab} onChange={(v) => { setTab(v); setNotice(null); setError(null); }} />

      {tab === "profile" && <Profile student={student} run={run} busy={busy} />}
      {tab === "guardians" && <Guardians student={student} run={run} busy={busy} />}
      {tab === "fees" && <StudentServices studentId={student.id} schoolId={student.school_id} />}
      {tab === "medical" && <MedicalTab student={student} run={run} busy={busy} />}
      {tab === "documents" && <Documents student={student} run={run} busy={busy} />}
      {tab === "history" && (
        <Card title={s.history}>
          {(student.status_changes ?? []).length === 0 ? <p className="text-sm text-[#6b6985]">—</p> : (
            <ol className="flex flex-col gap-2 text-sm">
              {student.status_changes!.map((c) => (
                <li key={c.id}>
                  <span className="text-[#8a88a6]"><bdi>{f.date(c.effective_date)}</bdi></span> · <span className="font-medium">{c.type}</span>
                  {c.reason && <span className="block text-xs text-[#6b6985]">{c.reason}</span>}
                </li>
              ))}
            </ol>
          )}
          {student.family && can("students.family.read") && (
            <Link href={`/${locale}/families/view?id=${student.family.id}`} className={`${secondary} mt-3`}>{s.family}: {student.family.name}</Link>
          )}
        </Card>
      )}
    </div>
  );
}

type Run = (fn: () => Promise<unknown>, message?: string) => Promise<boolean>;

function Profile({ student, run, busy }: { student: Student; run: Run; busy: boolean }) {
  const { t, can } = useSession();
  const m = t.m;
  const s = m.students;
  const f = useFormat();
  const classes = useLookup<ClassSection>(can("academics.class.read") ? classesPath : null);
  const [move, setMove] = useState({ class_section_id: "", effective_date: f.today, reason: "" });
  const [leave, setLeave] = useState({ effective_date: f.today, reason: "", destination_school: "" });
  const editable = can("students.student.update") && student.status === "ACTIVE";

  return (
    <div className="grid grid-cols-1 gap-4 xl:grid-cols-[minmax(0,1fr)_360px]">
      <div className="flex flex-col gap-4">
      <Card title={s.profile}>
        <Facts items={[
          [m.common.dob, f.date(student.date_of_birth)],
          [m.common.gender, m.common.genders[student.gender]],
          [s.preferredName, student.preferred_name],
          [m.common.nationality.split(" (")[0], student.nationality],
          [s.homeLanguage, student.home_language],
          [s.admission, f.date(student.admission_date)],
          [m.common.class, student.active_enrollment?.class_section?.name],
          [s.family, student.family?.name],
        ]} />
      </Card>
      <DaycareCard student={student} />
      <VacationCard student={student} />
      </div>
      {editable && (
        <div className="flex flex-col gap-4">
          <Card title={s.transfer}>
            <div className="flex flex-col gap-2.5">
              <select aria-label={m.common.class} value={move.class_section_id} onChange={(e) => setMove({ ...move, class_section_id: e.target.value })} className={field}>
                <option value="">{m.common.choose}</option>
                {classes.filter((c) => c.school_id === student.school_id && c.id !== student.active_enrollment?.class_section_id).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
              </select>
              <Label text={s.effectiveDate}><input type="date" value={move.effective_date} onChange={(e) => setMove({ ...move, effective_date: e.target.value })} className={field} /></Label>
              <Label text={m.common.reason}><input value={move.reason} onChange={(e) => setMove({ ...move, reason: e.target.value })} className={field} /></Label>
              <button type="button" disabled={busy || !move.class_section_id} onClick={() => run(() => api(`/students/${student.id}/transfer`, { method: "POST", body: JSON.stringify({ ...move, reason: move.reason || null }) }))} className={secondary}>{s.transfer}</button>
            </div>
          </Card>
          <Card title={s.withdraw}>
            <div className="flex flex-col gap-2.5">
              <Label text={s.effectiveDate}><input type="date" value={leave.effective_date} onChange={(e) => setLeave({ ...leave, effective_date: e.target.value })} className={field} /></Label>
              <Label text={m.common.reason}><input value={leave.reason} onChange={(e) => setLeave({ ...leave, reason: e.target.value })} className={field} /></Label>
              <Label text={s.destination}><input value={leave.destination_school} onChange={(e) => setLeave({ ...leave, destination_school: e.target.value })} className={field} /></Label>
              <button
                type="button"
                disabled={busy || !leave.reason}
                onClick={() => window.confirm(s.confirmWithdraw) && run(() => api(`/students/${student.id}/withdraw`, { method: "POST", body: JSON.stringify({ ...leave, destination_school: leave.destination_school || null }) }))}
                className="inline-flex h-10 items-center justify-center rounded-xl bg-[#fdecef] px-4 text-sm font-semibold text-[#c0264a] disabled:opacity-60"
              >
                {s.withdraw}
              </button>
            </div>
          </Card>
        </div>
      )}
    </div>
  );
}

function Guardians({ student, run, busy }: { student: Student; run: Run; busy: boolean }) {
  const { t, can } = useSession();
  const m = t.m;
  const s = m.students;
  const f = useFormat();
  const [contact, setContact] = useState({ name: "", relation: "", phone: "", can_pickup: true });
  const editable = can("students.student.update");

  return (
    <div className="grid grid-cols-1 gap-4 xl:grid-cols-2">
      <Card title={s.guardians}>
        {(student.guardians ?? []).length === 0 ? <p className="text-sm text-[#6b6985]">{s.noGuardians}</p> : (
          <ul className="flex flex-col gap-2.5">
            {student.guardians!.map((g) => (
              <li key={g.id} className="rounded-xl bg-[#f7f6fc] p-3 text-sm">
                <div className="flex flex-wrap items-center gap-2">
                  <bdi className="font-semibold">{f.name(`${g.guardian?.first_name_en ?? ""} ${g.guardian?.last_name_en ?? ""}`.trim(), [g.guardian?.first_name_ar, g.guardian?.last_name_ar].filter(Boolean).join(" "))}</bdi>
                  <span className="text-xs text-[#8a88a6]">{m.common.relations[g.relation] ?? g.relation}</span>
                  <span className="ms-auto"><Pill label={g.can_pickup ? s.canPickup : s.cannotPickup} tone={g.can_pickup ? "green" : "red"} /></span>
                </div>
                <div className="mt-1 text-xs text-[#6b6985]" dir="ltr">{[g.guardian?.phone, g.guardian?.email].filter(Boolean).join(" · ")}</div>
                <div className="mt-1 flex flex-wrap gap-1.5 text-xs text-[#6b6985]">
                  {g.is_primary && <span>{s.primary}</span>}
                  {g.is_billing_contact && <span>· {s.billing}</span>}
                </div>
                {editable && (
                  <button
                    type="button"
                    disabled={busy}
                    onClick={() => run(() => api(`/students/${student.id}/guardians/${g.guardian_id}`, { method: "PUT", body: JSON.stringify({ relation: g.relation, can_pickup: !g.can_pickup }) }))}
                    className="mt-2 text-xs font-semibold text-brand"
                  >
                    {g.can_pickup ? s.cannotPickup : s.canPickup}
                  </button>
                )}
              </li>
            ))}
          </ul>
        )}
      </Card>
      <Card title={s.emergency}>
        {(student.emergency_contacts ?? []).length === 0 ? <p className="text-sm text-[#6b6985]">{s.noContacts}</p> : (
          <ul className="flex flex-col gap-2">
            {student.emergency_contacts!.map((c) => (
              <li key={c.id} className="flex flex-wrap items-center gap-2 rounded-xl bg-[#f7f6fc] p-3 text-sm">
                <bdi className="font-semibold">{c.name}</bdi>
                <span className="text-xs text-[#8a88a6]">{c.relation}</span>
                <span className="text-xs text-[#6b6985]" dir="ltr">{c.phone}</span>
                <span className="ms-auto"><Pill label={c.can_pickup ? s.canPickup : s.cannotPickup} tone={c.can_pickup ? "green" : "grey"} /></span>
                {editable && <button type="button" disabled={busy} onClick={() => run(() => api(`/students/${student.id}/emergency-contacts/${c.id}`, { method: "DELETE" }))} className="text-xs text-[#c0264a]">{m.common.remove}</button>}
              </li>
            ))}
          </ul>
        )}
        {editable && (
          <div className="mt-3 grid grid-cols-1 gap-2.5 sm:grid-cols-2">
            <Label text={m.common.name}><input value={contact.name} onChange={(e) => setContact({ ...contact, name: e.target.value })} className={field} /></Label>
            <Label text={m.common.relation}><input value={contact.relation} onChange={(e) => setContact({ ...contact, relation: e.target.value })} className={field} /></Label>
            <Label text={m.common.phone}><input type="tel" dir="ltr" value={contact.phone} onChange={(e) => setContact({ ...contact, phone: e.target.value })} className={field} /></Label>
            <label className="flex items-center gap-2 self-end pb-2 text-[13px]"><input type="checkbox" checked={contact.can_pickup} onChange={(e) => setContact({ ...contact, can_pickup: e.target.checked })} className="size-4 accent-[#6c5ce7]" />{s.canPickup}</label>
            <button
              type="button"
              disabled={busy || !contact.name || !contact.phone || !contact.relation}
              onClick={async () => { if (await run(() => api(`/students/${student.id}/emergency-contacts`, { method: "POST", body: JSON.stringify(contact) }))) setContact({ name: "", relation: "", phone: "", can_pickup: true }); }}
              className={`${secondary} sm:col-span-2`}
            >
              {s.addContact}
            </button>
          </div>
        )}
      </Card>
    </div>
  );
}

function MedicalTab({ student, run, busy }: { student: Student; run: Run; busy: boolean }) {
  const { t, can } = useSession();
  const s = t.m.students;
  const [medical, setMedical] = useState<Medical | null>(null);
  const [profile, setProfile] = useState<Record<string, string | boolean | null>>({});
  const [allergy, setAllergy] = useState({ allergen: "", reaction: "", severity: "MILD", action_plan: "" });
  const editable = can("students.medical.update");

  const load = useCallback(() => {
    api<{ data: Medical }>(`/students/${student.id}/medical`).then((r) => {
      setMedical(r.data);
      setProfile({ ...(r.data.profile ?? {}) });
    }).catch(() => setMedical({ profile: null, allergies: [] }));
  }, [student.id]);
  useEffect(load, [load]);

  if (!medical) return <p className="text-sm text-[#8a88a6]">{t.loading}</p>;
  const text = (key: string, label: string, multi = false) => (
    <Label text={label} className={multi ? "sm:col-span-2" : ""}>
      {multi
        ? <textarea disabled={!editable} value={(profile[key] as string) ?? ""} onChange={(e) => setProfile({ ...profile, [key]: e.target.value })} className={textarea} />
        : <input disabled={!editable} value={(profile[key] as string) ?? ""} onChange={(e) => setProfile({ ...profile, [key]: e.target.value })} className={field} />}
    </Label>
  );
  const keys = ["blood_group", "conditions", "medications", "dietary_needs", "special_needs", "doctor_name", "doctor_phone", "insurance_provider", "insurance_policy_no", "vaccination_up_to_date"];

  return (
    <div className="grid grid-cols-1 gap-4 xl:grid-cols-2">
      <Card title={s.allergies}>
        {medical.allergies.length === 0 ? <p className="text-sm text-[#6b6985]">{s.noAllergies}</p> : (
          <ul className="flex flex-col gap-2">
            {medical.allergies.map((a) => (
              <li key={a.id} className="rounded-xl bg-[#f7f6fc] p-3 text-sm">
                <div className="flex flex-wrap items-center gap-2">
                  <span className="font-semibold">{a.allergen}</span>
                  <Pill label={s.severities[a.severity] ?? a.severity} tone={SEVERITY_TONE[a.severity as keyof typeof SEVERITY_TONE] ?? "grey"} />
                  {editable && <button type="button" disabled={busy} onClick={() => run(async () => { await api(`/students/${student.id}/allergies/${a.id}`, { method: "DELETE" }); load(); })} className="ms-auto text-xs text-[#c0264a]">{t.m.common.remove}</button>}
                </div>
                {a.reaction && <p className="mt-1 text-xs text-[#6b6985]">{a.reaction}</p>}
                {a.action_plan && <p className="mt-1 text-xs text-[#1f1d3a]">{s.actionPlan}: {a.action_plan}</p>}
              </li>
            ))}
          </ul>
        )}
        {editable && (
          <div className="mt-3 grid grid-cols-1 gap-2.5 sm:grid-cols-2">
            <Label text={s.allergen}><input value={allergy.allergen} onChange={(e) => setAllergy({ ...allergy, allergen: e.target.value })} className={field} /></Label>
            <Label text={s.severity}>
              <select value={allergy.severity} onChange={(e) => setAllergy({ ...allergy, severity: e.target.value })} className={field}>
                {Object.entries(s.severities).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
              </select>
            </Label>
            <Label text={s.reaction}><input value={allergy.reaction} onChange={(e) => setAllergy({ ...allergy, reaction: e.target.value })} className={field} /></Label>
            <Label text={s.actionPlan}><input value={allergy.action_plan} onChange={(e) => setAllergy({ ...allergy, action_plan: e.target.value })} className={field} /></Label>
            <button
              type="button"
              disabled={busy || !allergy.allergen}
              onClick={() => run(async () => {
                await api(`/students/${student.id}/allergies`, { method: "POST", body: JSON.stringify({ ...allergy, reaction: allergy.reaction || null, action_plan: allergy.action_plan || null }) });
                setAllergy({ allergen: "", reaction: "", severity: "MILD", action_plan: "" });
                load();
              })}
              className={`${secondary} sm:col-span-2`}
            >
              {s.addAllergy}
            </button>
          </div>
        )}
      </Card>
      <Card title={s.medical}>
        <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
          <Label text={s.bloodGroup}>
            <select disabled={!editable} value={(profile.blood_group as string) ?? ""} onChange={(e) => setProfile({ ...profile, blood_group: e.target.value || null })} className={field}>
              <option value="">—</option>
              {["A+", "A-", "B+", "B-", "AB+", "AB-", "O+", "O-"].map((b) => <option key={b} value={b}>{b}</option>)}
            </select>
          </Label>
          <label className="flex items-center gap-2 self-end pb-2 text-[13px]">
            <input type="checkbox" disabled={!editable} checked={!!profile.vaccination_up_to_date} onChange={(e) => setProfile({ ...profile, vaccination_up_to_date: e.target.checked })} className="size-4 accent-[#6c5ce7]" />
            {s.vaccinations}
          </label>
          {text("conditions", s.conditions, true)}
          {text("medications", s.medications, true)}
          {text("dietary_needs", s.dietary)}
          {text("special_needs", s.special)}
          {text("doctor_name", s.doctor)}
          {text("doctor_phone", s.doctorPhone)}
          {text("insurance_provider", s.insurer)}
          {text("insurance_policy_no", s.policy)}
        </div>
        {editable && (
          <button
            type="button"
            disabled={busy}
            onClick={() => run(async () => {
              const body = Object.fromEntries(keys.map((k) => [k, profile[k] === "" ? null : profile[k] ?? null]));
              await api(`/students/${student.id}/medical`, { method: "PUT", body: JSON.stringify(body) });
              load();
            })}
            className={`${primary} mt-3`}
          >
            {t.m.common.save}
          </button>
        )}
      </Card>
    </div>
  );
}

function Documents({ student, run, busy }: { student: Student; run: Run; busy: boolean }) {
  const { t, can } = useSession();
  const s = t.m.students;
  const f = useFormat();
  const [docs, setDocs] = useState<DocumentRow[] | null>(null);
  const [file, setFile] = useState<File | null>(null);
  const [category, setCategory] = useState("birth_certificate");

  const load = useCallback(() => {
    api<{ data: DocumentRow[] }>(`/documents?owner_type=STUDENT&owner_id=${student.id}`).then((r) => setDocs(r.data)).catch(() => setDocs([]));
  }, [student.id]);
  useEffect(load, [load]);

  const categories = ["birth_certificate", "passport", "emirates_id", "vaccination_record", "medical_report", "photo", "other"];
  return (
    <Card title={s.documents}>
      {docs && docs.length === 0 && <p className="text-sm text-[#6b6985]">{s.noDocuments}</p>}
      <ul className="flex flex-col gap-2">
        {docs?.map((d) => (
          <li key={d.id} className="flex flex-wrap items-center gap-2 rounded-xl bg-[#f7f6fc] p-3 text-sm">
            <span className="font-medium">{d.category.replace(/_/g, " ")}</span>
            <bdi className="text-xs text-[#6b6985]">{d.file_name}</bdi>
            <span className="text-xs text-[#8a88a6]">{f.date(d.created_at)}</span>
            <button type="button" onClick={() => download(`/documents/${d.id}/download`, d.file_name)} className="ms-auto text-xs font-semibold text-brand">{s.download}</button>
          </li>
        ))}
      </ul>
      {can("students.document.create") && (
        <div className="mt-3 flex flex-wrap items-end gap-2.5">
          <select aria-label={t.m.common.choose} value={category} onChange={(e) => setCategory(e.target.value)} className={`${field} w-auto`}>
            {categories.map((c) => <option key={c} value={c}>{c.replace(/_/g, " ")}</option>)}
          </select>
          <input type="file" accept=".pdf,.jpg,.jpeg,.png,.heic,.webp,.docx" onChange={(e) => setFile(e.target.files?.[0] ?? null)} className="text-sm" />
          <button
            type="button"
            disabled={busy || !file}
            onClick={() => run(async () => {
              const body = new FormData();
              body.append("owner_type", "STUDENT");
              body.append("owner_id", student.id);
              body.append("category", category);
              body.append("file", file!);
              await api("/documents", { method: "POST", body });
              setFile(null);
              load();
            })}
            className={secondary}
          >
            {s.upload}
          </button>
          <button type="button" onClick={load} className={quiet}>↻</button>
        </div>
      )}
    </Card>
  );
}

/** The child's daycare place on top of their class, or the daycare fee that still needs a place. */
function DaycareCard({ student }: { student: Student }) {
  const { t, can, locale } = useSession();
  const c = t.m.care;
  const d = t.m.daycare;
  const f = useFormat();
  const p = student.daycare_place;
  if (!p && !student.daycare_fee) return null;
  const fee = student.daycare_fee;
  return (
    <Card title={c.daycareCard}>
      {p ? (
        <Facts items={[
          [d.package, f.name(p.package?.name_en, p.package?.name_ar)],
          [c.days, dayText(p.weekdays, d.weekdays, d.everyDay, d.asBooked)],
          [c.teacherTimes, <span key="t" dir="ltr">{hhmm(p.drop_off ?? p.package?.start_time)} – {hhmm(p.pick_up ?? p.package?.end_time)}</span>],
          [c.room, f.name(p.room?.name_en, p.room?.name_ar)],
          [c.since, f.date(p.start_date)],
          [c.fee, fee && p.student_service_id === fee.id ? c.ownFee.replace("{amount}", f.money(fee.amount)).replace("{plan}", c.plan[fee.plan] ?? "") : p.package?.price ? c.packagePrice.replace("{amount}", f.money(p.package.price)) : null],
        ]} />
      ) : (
        <p className="text-sm text-[#6b6985]">{c.feeNoPlace}</p>
      )}
      {can("daycare.enrolment.read") && <Link href={`/${locale}/daycare${p ? "" : "?tab=place"}`} className={`${secondary} mt-3 w-fit`}>{p ? c.openDaycare : c.givePlace}</Link>}
    </Card>
  );
}

type Vacation = { id: string; from_date: string; return_date: string; note: string | null };

/** The child's vacations: away from the first day, back by themselves on the return date. */
function VacationCard({ student }: { student: Student }) {
  const { t, can } = useSession();
  const v = t.m.vac;
  const f = useFormat();
  const [rows, setRows] = useState<Vacation[] | null>(null);
  const [form, setForm] = useState<{ from_date: string; return_date: string; note: string } | null>(null);
  const [n, setN] = useState(0);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  useEffect(() => {
    api<{ data: Vacation[] }>(`/students/${student.id}/vacations`).then((r) => setRows(r.data)).catch(() => setRows([]));
  }, [student.id, n]);
  const edit = can("students.student.update") && student.status === "ACTIVE";
  const act = (p: Promise<unknown>, msg: string) => {
    setBusy(true);
    setError(null);
    p.then(() => { setNotice(msg); setForm(null); setN((x) => x + 1); }).catch((e) => setError(errorText(e, t.m.common.failed))).finally(() => setBusy(false));
  };
  const when = (r: Vacation) => (r.return_date <= f.today ? v.past : r.from_date <= f.today ? v.now : v.upcoming);

  return (
    <Card title={v.title} action={edit && !form ? <button type="button" onClick={() => setForm({ from_date: f.today, return_date: "", note: "" })} className={quiet}>+ {v.add}</button> : undefined}>
      <Notice error={error} message={notice} />
      {rows && rows.length === 0 && !form && <p className="text-sm text-[#6b6985]">{v.none}</p>}
      {rows && rows.length > 0 && (
        <ul className="flex flex-col gap-2 text-sm">
          {rows.map((r) => (
            <li key={r.id} className="flex flex-wrap items-center gap-2 rounded-xl border border-[#f0eff6] p-2.5">
              <span className="flex-1"><bdi>{f.date(r.from_date)}</bdi> → <bdi>{f.date(r.return_date)}</bdi>{r.note && <span className="block text-xs text-[#6b6985]">{r.note}</span>}</span>
              <Pill label={when(r)} tone={when(r) === v.now ? "blue" : "grey"} />
              {edit && when(r) === v.now && <button type="button" disabled={busy} onClick={() => act(api(`/vacations/${r.id}`, { method: "PATCH", body: JSON.stringify({ return_date: f.today }) }), v.saved)} className={quiet}>{v.endToday}</button>}
              {edit && when(r) !== v.past && <button type="button" disabled={busy} onClick={() => act(api(`/vacations/${r.id}`, { method: "DELETE" }), v.removed)} className={quiet}>{v.remove}</button>}
            </li>
          ))}
        </ul>
      )}
      {form && (
        <div className="mt-2 flex flex-col gap-2.5">
          <div className="grid grid-cols-2 gap-2.5">
            <Label text={v.from}><input type="date" value={form.from_date} onChange={(e) => setForm({ ...form, from_date: e.target.value })} className={field} /></Label>
            <Label text={v.back}><input type="date" value={form.return_date} min={form.from_date} onChange={(e) => setForm({ ...form, return_date: e.target.value })} className={field} /></Label>
          </div>
          <Label text={v.note}><input value={form.note} maxLength={255} onChange={(e) => setForm({ ...form, note: e.target.value })} className={field} /></Label>
          <p className="text-xs text-[#8a88a6]">{v.help}</p>
          <div className="flex gap-2">
            <button type="button" disabled={busy || !form.from_date || !form.return_date} onClick={() => act(api(`/students/${student.id}/vacations`, { method: "POST", body: JSON.stringify({ ...form, note: form.note || null }) }), v.saved)} className={primary}>{v.save}</button>
            <button type="button" onClick={() => setForm(null)} className={secondary}>{t.cancel}</button>
          </div>
        </div>
      )}
    </Card>
  );
}
