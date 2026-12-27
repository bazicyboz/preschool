"use client";

import { useSearchParams } from "next/navigation";
import { useCallback, useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { Card, Facts, PageHeader, Pill, secondary, useFormat } from "@/components/kit";
import { Expiry, StaffForm } from "@/components/staff";
import { api, type Paginated } from "@/lib/api";
import { LEAVE_TONE, type LeaveRequest, STAFF_TONE, type StaffMember } from "@/lib/models";

export default function StaffMemberPage() {
  const id = useSearchParams().get("id") ?? "";
  const { t, can } = useSession();
  const m = t.m;
  const s = m.staff;
  const f = useFormat();
  const [staff, setStaff] = useState<StaffMember | null>(null);
  const [missing, setMissing] = useState(false);
  const [leave, setLeave] = useState<LeaveRequest[]>([]);
  const [editing, setEditing] = useState(false);

  const load = useCallback(() => api<{ data: StaffMember }>(`/staff/${id}`).then((r) => setStaff(r.data)).catch(() => setMissing(true)), [id]);
  useEffect(() => { load(); }, [load]);
  useEffect(() => {
    if (!can("staff.leave.approve")) return;
    api<Paginated<LeaveRequest>>(`/leave-requests?per_page=20&filter[staff_id]=${id}`).then((r) => setLeave(r.data)).catch(() => setLeave([]));
  }, [id, can]);

  if (!can("staff.staff.read")) return <p className="text-sm text-[#6b6985]">{m.common.noAccess}</p>;
  if (missing) return <p className="text-sm text-[#6b6985]">{m.common.notFound}</p>;
  if (!staff) return <p className="text-sm text-[#8a88a6]">{t.loading}</p>;

  const name = f.name(`${staff.first_name_en} ${staff.last_name_en ?? ""}`.trim(), [staff.first_name_ar, staff.last_name_ar].filter(Boolean).join(" "));

  return (
    <div>
      <PageHeader
        title={name}
        lead={[staff.employee_no, staff.designation, staff.department?.name].filter(Boolean).join(" · ")}
        back={{ href: "/staff", label: s.title }}
        action={<Pill label={s.statuses[staff.status] ?? staff.status} tone={STAFF_TONE[staff.status]} />}
      />
      <div className="grid gap-4 lg:grid-cols-[1fr_360px]">
        <div className="flex flex-col gap-4">
          <Card title={m.students.profile} action={can("staff.staff.update") ? <button type="button" onClick={() => setEditing(true)} className={secondary}>{s.edit}</button> : undefined}>
            <Facts items={[
              [m.common.phone, staff.phone && <span dir="ltr">{staff.phone}</span>],
              [m.common.email, staff.email && <span dir="ltr">{staff.email}</span>],
              [m.common.dob, f.date(staff.date_of_birth)],
              [m.common.gender, staff.gender ? m.common.adultGenders[staff.gender] : ""],
              [s.employment, staff.employment_type ? s.employmentTypes[staff.employment_type] : ""],
              [s.joinDate, f.date(staff.join_date)],
              [s.leaveDate, f.date(staff.leave_date)],
              [s.login, staff.user ? <span dir="ltr">{staff.user.email}</span> : s.noLogin],
            ]} />
          </Card>
          {leave.length > 0 && (
            <Card title={m.leave.title}>
              <ul className="flex flex-col gap-1.5 text-sm">
                {leave.map((l) => (
                  <li key={l.id} className="flex flex-wrap items-center gap-2 rounded-xl bg-[#f7f6fc] px-3 py-2">
                    <bdi className="flex-1">{l.leave_type?.name}</bdi>
                    <span className="text-xs text-[#6b6985]">{f.date(l.start_date)} – {f.date(l.end_date)}</span>
                    <span className="tabular-nums">{Number(l.days)}</span>
                    <Pill label={m.leave.statuses[l.status] ?? l.status} tone={LEAVE_TONE[l.status]} />
                  </li>
                ))}
              </ul>
            </Card>
          )}
        </div>
        <Card title={s.documents}>
          <Facts items={[
            [s.emiratesId, staff.emirates_id_last_4 ? <span dir="ltr">•••• {staff.emirates_id_last_4}</span> : ""],
            [s.visaExpiry, staff.visa_expiry ? <Expiry date={staff.visa_expiry} /> : ""],
            [s.licenceNo, staff.teaching_license_no ? <span dir="ltr">{staff.teaching_license_no}</span> : ""],
            [s.licenceExpiry, staff.license_expiry ? <Expiry date={staff.license_expiry} /> : ""],
            [s.drivingExpiry, staff.driving_license_expiry ? <Expiry date={staff.driving_license_expiry} /> : ""],
          ]} />
        </Card>
      </div>
      {editing && <StaffForm staff={staff} onClose={() => setEditing(false)} onSaved={(x) => { setEditing(false); setStaff({ ...staff, ...x }); load(); }} />}
    </div>
  );
}
