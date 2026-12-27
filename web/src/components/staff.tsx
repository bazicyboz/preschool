"use client";

import { useState } from "react";
import { useSession } from "@/components/AppProviders";
import { Drawer, errorText, field, Label, Notice, Pill, primary, useFormat } from "@/components/kit";
import { api } from "@/lib/api";
import { useLookup } from "@/lib/lookups";
import type { StaffMember } from "@/lib/models";

/** A visa or licence date, flagged when it has passed or is within 60 days. */
export function Expiry({ date }: { date: string | null }) {
  const { t } = useSession();
  const f = useFormat();
  if (!date) return null;
  const days = (Date.parse(`${date}T12:00:00Z`) - Date.parse(`${f.today}T12:00:00Z`)) / 86400000;
  return (
    <span className="inline-flex flex-wrap items-center gap-2">
      {f.date(date)}
      {days < 0 ? <Pill label={t.m.staff.expired} tone="red" /> : days < 60 ? <Pill label={t.m.staff.expiresSoon} tone="orange" /> : null}
    </span>
  );
}

const FIELDS = ["employee_no", "first_name_en", "last_name_en", "first_name_ar", "last_name_ar", "designation", "department_id", "gender", "date_of_birth", "nationality", "email", "phone", "emirates_id", "visa_expiry", "teaching_license_no", "license_expiry", "driving_license_expiry", "employment_type", "join_date", "leave_date", "status", "school_id"] as const;
type Key = (typeof FIELDS)[number];

/** Add or edit a staff record. */
export function StaffForm({ staff, onClose, onSaved }: { staff?: StaffMember; onClose: () => void; onSaved: (s: StaffMember) => void }) {
  const { t, me } = useSession();
  const m = t.m;
  const s = m.staff;
  const f = useFormat();
  const departments = useLookup<{ id: string; name: string }>("/departments");
  const start = Object.fromEntries(FIELDS.map((k) => [k, String((staff as Record<string, unknown> | undefined)?.[k] ?? "")])) as Record<Key, string>;
  if (!staff) Object.assign(start, { school_id: me?.schools[0]?.id ?? "", join_date: f.today, employment_type: "FULL_TIME", gender: "FEMALE" });
  const [form, setForm] = useState(start);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const set = (k: Key, v: string) => setForm((x) => ({ ...x, [k]: v }));
  const input = (k: Key, label: string, props: React.InputHTMLAttributes<HTMLInputElement> = {}) => (
    <Label text={label}><input value={form[k]} onChange={(e) => set(k, e.target.value)} className={field} {...props} /></Label>
  );

  const save = () => {
    setBusy(true);
    setError(null);
    const body: Record<string, string | null> = {};
    for (const k of FIELDS) {
      if (staff && form[k] === start[k]) continue;
      body[k] = form[k] === "" ? null : form[k];
    }
    if (staff) delete body.school_id;
    if (!body.emirates_id) delete body.emirates_id;
    api<{ data: StaffMember }>(staff ? `/staff/${staff.id}` : "/staff", { method: staff ? "PATCH" : "POST", body: JSON.stringify(body) })
      .then((r) => onSaved(r.data))
      .catch((e) => setError(errorText(e, m.common.failed)))
      .finally(() => setBusy(false));
  };

  return (
    <Drawer title={staff ? s.edit : s.newStaff} onClose={onClose}>
      <div className="grid grid-cols-2 gap-2.5">
        {input("first_name_en", m.admissions.firstNameEn)}
        {input("last_name_en", m.admissions.lastNameEn)}
        {input("first_name_ar", m.admissions.firstNameAr, { dir: "rtl" })}
        {input("last_name_ar", m.admissions.lastNameAr, { dir: "rtl" })}
        {input("employee_no", s.employeeNo, { dir: "ltr" })}
        {input("designation", s.designation)}
        <Label text={s.department}>
          <select value={form.department_id} onChange={(e) => set("department_id", e.target.value)} className={field}>
            <option value="">{m.common.none}</option>
            {departments.map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
          </select>
        </Label>
        <Label text={s.employment}>
          <select value={form.employment_type} onChange={(e) => set("employment_type", e.target.value)} className={field}>
            {Object.keys(s.employmentTypes).map((k) => <option key={k} value={k}>{s.employmentTypes[k]}</option>)}
          </select>
        </Label>
        <Label text={m.common.gender}>
          <select value={form.gender} onChange={(e) => set("gender", e.target.value)} className={field}>
            <option value="FEMALE">{m.common.adultGenders.FEMALE}</option>
            <option value="MALE">{m.common.adultGenders.MALE}</option>
          </select>
        </Label>
        {input("date_of_birth", m.common.dob, { type: "date" })}
        {input("nationality", m.common.nationality, { maxLength: 2, dir: "ltr" })}
        {input("phone", m.common.phone, { dir: "ltr", type: "tel" })}
        <div className="col-span-2">{input("email", m.common.email, { dir: "ltr", type: "email" })}</div>
        {input("join_date", s.joinDate, { type: "date" })}
        {staff && input("leave_date", s.leaveDate, { type: "date" })}
        {staff && (
          <Label text={m.common.status}>
            <select value={form.status} onChange={(e) => set("status", e.target.value)} className={field}>
              {Object.keys(s.statuses).map((k) => <option key={k} value={k}>{s.statuses[k]}</option>)}
            </select>
          </Label>
        )}
      </div>
      <h3 className="text-sm font-semibold">{s.documents}</h3>
      <div className="grid grid-cols-2 gap-2.5">
        <div className="col-span-2">{input("emirates_id", staff?.emirates_id_last_4 ? `${s.emiratesId} (•••• ${staff.emirates_id_last_4})` : s.emiratesId, { dir: "ltr", placeholder: "784-XXXX-XXXXXXX-X", autoComplete: "off" })}</div>
        {input("visa_expiry", s.visaExpiry, { type: "date" })}
        {input("teaching_license_no", s.licenceNo, { dir: "ltr" })}
        {input("license_expiry", s.licenceExpiry, { type: "date" })}
        {input("driving_license_expiry", s.drivingExpiry, { type: "date" })}
      </div>
      {!staff && (me?.schools.length ?? 0) > 1 && (
        <Label text={m.common.branch}>
          <select value={form.school_id} onChange={(e) => set("school_id", e.target.value)} className={field}>
            {me!.schools.map((b) => <option key={b.id} value={b.id}>{f.name(b.name_en, b.name_ar)}</option>)}
          </select>
        </Label>
      )}
      <Notice error={error} />
      <button type="button" onClick={save} disabled={busy || !form.first_name_en || !form.employee_no || !form.designation || !form.join_date} className={primary}>{m.common.save}</button>
    </Drawer>
  );
}
