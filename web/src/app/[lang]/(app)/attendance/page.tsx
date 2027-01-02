"use client";

import { useCallback, useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { Card, errorText, field, Notice, PageHeader, Pill, primary, secondary, Tabs, type Tone, useFormat } from "@/components/kit";
import { AttendanceView } from "@/components/attendanceview";
import { api } from "@/lib/api";
import { classesPath, type ClassSection, useLookup } from "@/lib/lookups";
import type { Student } from "@/lib/models";

type Mark = { id: string; status: string; absence_reason: string | null; check_in_at: string | null; check_out_at: string | null; dropped_off_by: string | null; picked_up_by: string | null };
type Row = { student: { id: string; student_no: string; first_name_en: string; last_name_en: string | null; first_name_ar: string | null; last_name_ar: string | null }; attendance: Mark | null; vacation?: { from_date: string; return_date: string; note: string | null } | null };
type StaffRow = { staff: { id: string; first_name_en: string; last_name_en: string | null; designation: string | null }; attendance: { status: string; note: string | null } | null };
type Tab = "register" | "desk" | "view" | "staff";
const STATUSES = ["PRESENT", "ABSENT", "LATE", "EXCUSED", "HALF_DAY", "ON_LEAVE"];
const TONE: Record<string, Tone> = { PRESENT: "green", LATE: "orange", ABSENT: "red", EXCUSED: "blue", HALF_DAY: "purple", ON_LEAVE: "grey" };

export default function AttendancePage() {
  const { t, can } = useSession();
  const m = t.m;
  const at = m.attendance;
  const [tab, setTab] = useState<Tab>("register");
  if (!can("attendance.student.read") && !can("attendance.staff.read")) return <p className="text-sm text-[#6b6985]">{m.common.noAccess}</p>;
  const tabs: { value: Tab; label: string }[] = [
    ...(can("attendance.student.read") ? [{ value: "register" as Tab, label: at.register }, { value: "desk" as Tab, label: at.frontDesk }] : []),
    ...(can("attendance.student.read") && can("reports.report.read") ? [{ value: "view" as Tab, label: m.attView.tab }] : []),
    ...(can("attendance.staff.read") ? [{ value: "staff" as Tab, label: at.staffTab }] : []),
  ];
  const current = tabs.some((x) => x.value === tab) ? tab : tabs[0].value;
  return (
    <div>
      <PageHeader title={at.title} lead={at.lead} />
      <Tabs tabs={tabs} value={current} onChange={setTab} />
      {current === "register" && <Register desk={false} />}
      {current === "desk" && <Register desk />}
      {current === "view" && <AttendanceView />}
      {current === "staff" && <StaffDay />}
    </div>
  );
}

function Register({ desk }: { desk: boolean }) {
  const { t, can } = useSession();
  const m = t.m;
  const at = m.attendance;
  const f = useFormat();
  const classes = useLookup<ClassSection>(classesPath);
  const [classId, setClassId] = useState("");
  const [date, setDate] = useState(f.today);
  const [rows, setRows] = useState<Row[] | null>(null);
  const [draft, setDraft] = useState<Record<string, { status: string; absence_reason: string }>>({});
  const [pickup, setPickup] = useState<{ row: Row; student: Student | null } | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const cls = classId || classes[0]?.id || "";
  const day = desk ? f.today : date;

  const load = useCallback(() => {
    if (!cls) return;
    api<{ data: Row[] }>(`/attendance/students?class_section_id=${cls}&date=${day}`).then((r) => {
      setRows(r.data);
      // A child on vacation starts as on leave, with the reason filled in.
      setDraft(Object.fromEntries(r.data.map((x) => [x.student.id, { status: x.attendance?.status ?? (x.vacation ? "ON_LEAVE" : ""), absence_reason: x.attendance?.absence_reason ?? (x.vacation ? t.m.vac.reason : "") }])));
    }).catch(() => setRows([]));
  }, [cls, day, t.m.vac.reason]);
  useEffect(load, [load]);

  const name = (s: Row["student"]) => f.name(`${s.first_name_en} ${s.last_name_en ?? ""}`.trim(), [s.first_name_ar, s.last_name_ar].filter(Boolean).join(" "));
  const run = async (fn: () => Promise<unknown>) => {
    setBusy(true);
    setError(null);
    setNotice(null);
    try {
      await fn();
      setNotice(m.common.saved);
      load();
    } catch (e) {
      setError(errorText(e, t.m.common.failed));
    } finally {
      setBusy(false);
    }
  };
  const saveRegister = () => {
    const records = Object.entries(draft).filter(([, v]) => v.status).map(([student_id, v]) => ({ student_id, status: v.status, absence_reason: v.absence_reason || null }));
    if (records.length) run(() => api("/attendance/students", { method: "PUT", body: JSON.stringify({ class_section_id: cls, date: day, records }) }));
  };
  const openPickup = (row: Row) => {
    setPickup({ row, student: null });
    api<{ data: Student }>(`/students/${row.student.id}`).then((r) => setPickup({ row, student: r.data })).catch(() => setPickup(null));
  };

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-end gap-2.5">
        <select aria-label={at.pickClass} value={cls} onChange={(e) => setClassId(e.target.value)} className={`${field} w-auto min-w-48`}>
          {classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
        </select>
        {!desk && <input type="date" aria-label={m.common.date} value={date} max={f.today} onChange={(e) => setDate(e.target.value)} className={`${field} w-auto`} />}
        {!desk && can("attendance.student.update") && (
          <button type="button" onClick={() => setDraft((d) => Object.fromEntries(Object.entries(d).map(([k, v]) => [k, { ...v, status: v.status || "PRESENT" }])))} className={secondary}>{at.markAll}</button>
        )}
      </div>
      <Notice error={error} message={notice} />
      {rows && rows.length === 0 && <p className="rounded-[14px] bg-[#f7f6fc] p-4 text-sm text-[#6b6985]">{at.noChildren}</p>}
      {!rows && <p className="text-sm text-[#8a88a6]">{t.loading}</p>}
      <ul className="grid grid-cols-1 gap-2 lg:grid-cols-2">
        {rows?.map((row) => {
          const mark = row.attendance;
          const d = draft[row.student.id] ?? { status: "", absence_reason: "" };
          return (
            <li key={row.student.id} className="flex flex-wrap items-center gap-2 rounded-xl border border-[#f0eff6] p-3 text-sm">
              <bdi className="min-w-40 flex-1 font-semibold">{name(row.student)}{row.vacation && <span className="ms-2 align-middle"><Pill label={m.vac.backOn.replace("{date}", f.date(row.vacation.return_date))} tone="blue" /></span>}</bdi>
              {desk ? (
                <>
                  {mark?.check_in_at ? <span className="text-xs text-[#6b6985]">{at.checkedIn} <bdi>{f.time(mark.check_in_at)}</bdi></span> : <span className="text-xs text-[#8a88a6]">{at.notHere}</span>}
                  {mark?.check_out_at && <span className="text-xs text-[#6b6985]">· {at.checkedOut} <bdi>{f.time(mark.check_out_at)}</bdi>{mark.picked_up_by ? ` · ${mark.picked_up_by}` : ""}</span>}
                  {mark && <Pill label={at.statuses[mark.status] ?? mark.status} tone={TONE[mark.status]} />}
                  {!mark?.check_in_at && can("attendance.student.create") && <button type="button" disabled={busy} onClick={() => run(() => api("/attendance/check-in", { method: "POST", body: JSON.stringify({ student_id: row.student.id }) }))} className={`${primary} h-9`}>{at.checkIn}</button>}
                  {mark?.check_in_at && !mark.check_out_at && can("attendance.student.update") && <button type="button" disabled={busy} onClick={() => openPickup(row)} className={`${secondary} h-9`}>{at.checkOut}</button>}
                </>
              ) : (
                <>
                  <div className="flex flex-wrap gap-1">
                    {STATUSES.map((s) => (
                      <button
                        key={s}
                        type="button"
                        disabled={!can("attendance.student.update")}
                        aria-pressed={d.status === s}
                        onClick={() => setDraft({ ...draft, [row.student.id]: { ...d, status: s } })}
                        className={`h-8 rounded-lg px-2.5 text-xs font-semibold ${d.status === s ? "text-white" : "bg-[#f4f4f9] text-[#4b4966]"}`}
                        style={d.status === s ? { background: { green: "#177a70", orange: "#c85a26", red: "#c0264a", blue: "#1f5fc0", purple: "#5a4bd6", grey: "#5d5b78" }[TONE[s]] } : undefined}
                      >
                        {at.statuses[s]}
                      </button>
                    ))}
                  </div>
                  {["ABSENT", "EXCUSED", "ON_LEAVE"].includes(d.status) && (
                    <input aria-label={at.absenceReason} placeholder={at.absenceReason} value={d.absence_reason} onChange={(e) => setDraft({ ...draft, [row.student.id]: { ...d, absence_reason: e.target.value } })} className={`${field} h-8 w-full`} />
                  )}
                </>
              )}
            </li>
          );
        })}
      </ul>
      {!desk && can("attendance.student.update") && rows && rows.length > 0 && (
        <button type="button" disabled={busy} onClick={saveRegister} className={`${primary} w-fit`}>{at.saveRegister}</button>
      )}
      {pickup && (
        <Card title={`${at.whoCollects} · ${name(pickup.row.student)}`}>
          {!pickup.student ? <p className="text-sm text-[#8a88a6]">{t.loading}</p> : (
            <div className="flex flex-col gap-2">
              {(pickup.student.guardians ?? []).map((g) => (
                <button
                  key={g.id}
                  type="button"
                  disabled={busy || !g.can_pickup}
                  onClick={() => run(async () => { await api("/attendance/check-out", { method: "POST", body: JSON.stringify({ student_id: pickup.row.student.id, guardian_id: g.guardian_id }) }); setPickup(null); })}
                  className="flex items-center gap-2 rounded-xl border border-[#ecebf3] bg-white px-3 py-2.5 text-start text-sm disabled:opacity-60"
                >
                  <bdi className="flex-1 font-medium">{`${g.guardian?.first_name_en ?? ""} ${g.guardian?.last_name_en ?? ""}`}</bdi>
                  <span className="text-xs text-[#8a88a6]">{m.common.relations[g.relation] ?? g.relation}</span>
                  {!g.can_pickup && <Pill label={at.notAllowed} tone="red" />}
                </button>
              ))}
              {(pickup.student.emergency_contacts ?? []).filter((c) => c.can_pickup).map((c) => (
                <button
                  key={c.id}
                  type="button"
                  disabled={busy}
                  onClick={() => run(async () => { await api("/attendance/check-out", { method: "POST", body: JSON.stringify({ student_id: pickup.row.student.id, emergency_contact_id: c.id }) }); setPickup(null); })}
                  className="flex items-center gap-2 rounded-xl border border-[#ecebf3] bg-white px-3 py-2.5 text-start text-sm"
                >
                  <bdi className="flex-1 font-medium">{c.name}</bdi>
                  <span className="text-xs text-[#8a88a6]">{c.relation}</span>
                </button>
              ))}
              <button type="button" onClick={() => setPickup(null)} className="text-sm text-[#6b6985]">{t.cancel}</button>
            </div>
          )}
        </Card>
      )}
    </div>
  );
}

function StaffDay() {
  const { t, me, can } = useSession();
  const m = t.m;
  const at = m.attendance;
  const f = useFormat();
  const [school, setSchool] = useState(me?.schools[0]?.id ?? "");
  const [date, setDate] = useState(f.today);
  const [rows, setRows] = useState<StaffRow[] | null>(null);
  const [draft, setDraft] = useState<Record<string, string>>({});
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  const load = useCallback(() => {
    if (!school) return;
    api<{ data: StaffRow[] }>(`/attendance/staff?school_id=${school}&date=${date}`).then((r) => {
      setRows(r.data);
      setDraft(Object.fromEntries(r.data.map((x) => [x.staff.id, x.attendance?.status ?? ""])));
    }).catch(() => setRows([]));
  }, [school, date]);
  useEffect(load, [load]);

  const save = () => {
    setError(null);
    const records = Object.entries(draft).filter(([, v]) => v).map(([staff_id, status]) => ({ staff_id, status }));
    api("/attendance/staff", { method: "PUT", body: JSON.stringify({ school_id: school, date, records }) })
      .then(() => { setNotice(m.common.saved); load(); })
      .catch((e) => setError(errorText(e, t.m.common.failed)));
  };

  return (
    <div className="flex flex-col gap-4">
      <p className="text-sm text-[#6b6985]">{at.staffLead}</p>
      <div className="flex flex-wrap gap-2.5">
        {(me?.schools.length ?? 0) > 1 && (
          <select aria-label={m.common.branch} value={school} onChange={(e) => setSchool(e.target.value)} className={`${field} w-auto`}>
            {me!.schools.map((s) => <option key={s.id} value={s.id}>{f.name(s.name_en, s.name_ar)}</option>)}
          </select>
        )}
        <input type="date" aria-label={m.common.date} value={date} max={f.today} onChange={(e) => setDate(e.target.value)} className={`${field} w-auto`} />
      </div>
      <Notice error={error} message={notice} />
      <ul className="grid grid-cols-1 gap-2 lg:grid-cols-2">
        {rows?.map((r) => (
          <li key={r.staff.id} className="flex flex-wrap items-center gap-2 rounded-xl border border-[#f0eff6] p-3 text-sm">
            <div className="min-w-40 flex-1">
              <bdi className="font-semibold">{`${r.staff.first_name_en} ${r.staff.last_name_en ?? ""}`}</bdi>
              {r.staff.designation && <div className="text-xs text-[#8a88a6]">{r.staff.designation}</div>}
            </div>
            <select aria-label={m.common.status} disabled={!can("attendance.staff.update")} value={draft[r.staff.id] ?? ""} onChange={(e) => setDraft({ ...draft, [r.staff.id]: e.target.value })} className={`${field} h-9 w-auto`}>
              <option value="">—</option>
              {STATUSES.map((s) => <option key={s} value={s}>{at.statuses[s]}</option>)}
            </select>
          </li>
        ))}
      </ul>
      {!rows && <p className="text-sm text-[#8a88a6]">{t.loading}</p>}
      {can("attendance.staff.update") && rows && rows.length > 0 && <button type="button" onClick={save} className={`${primary} w-fit`}>{m.common.save}</button>}
    </div>
  );
}
