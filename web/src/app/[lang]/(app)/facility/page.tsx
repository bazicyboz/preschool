"use client";

import { useSearchParams } from "next/navigation";
import { useCallback, useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { AddButton, Card, Chips, Drawer, errorText, Facts, field, Label, Notice, Pager, PageHeader, Pill, primary, quiet, secondary, Table, Tabs, textarea, useFormat } from "@/components/kit";
import { Picker } from "@/components/pickers";
import { api, type Paginated } from "@/lib/api";
import { classesPath, useLookup, type ClassSection } from "@/lib/lookups";
import type { StaffMember, Student } from "@/lib/models";

type Person = { id: string; first_name_en: string; last_name_en: string | null; first_name_ar?: string | null; last_name_ar?: string | null };
type UserRef = { id: string; first_name: string | null; last_name: string | null } | null;
type Room = { id: string; school_id: string; class_section_id: string | null; name_en: string; name_ar: string | null; age_group: string | null; children_per_staff: number; capacity: number | null; is_active: boolean; class_section: { id: string; name: string } | null; children: number; staff: number; staff_needed: number; short: boolean; staff_in: (Person & { session_id: string; started_at: string })[] };
type Entry = { id: string; kind: string; occurred_at: string; note: string | null; created_at: string };
type RoomChild = { student: Person; in_room: boolean; attendance_status: string | null; asleep: boolean; allergies: { id: string; allergen: string; severity: string }[]; entries: Entry[] };
type Incident = { id: string; school_id: string; student_id: string; kind: string; occurred_at: string; location: string | null; description: string; injury: string | null; first_aid: string | null; witness: string | null; parent_notified_at: string | null; parent_notified_how: string | null; parent_acknowledged_at: string | null; status: string; review_note: string | null; reviewed_at: string | null; student?: Person; room?: { id: string; name_en: string; name_ar: string | null } | null; reported_by?: UserRef; reviewed_by?: UserRef };
type Check = { id: string; kind: string; title: string; check_date: string; items: { label: string; done: boolean }[] | null; drill_type: string | null; duration_seconds: number | null; people_count: number | null; notes: string | null; completed_at: string | null; room?: { name_en: string; name_ar: string | null } | null; done_by?: UserRef };
type Repair = { id: string; title: string; details: string | null; priority: string; status: string; created_at: string; fixed_at: string | null; resolution: string | null; room?: { name_en: string; name_ar: string | null } | null; reported_by?: UserRef };
type Item = { id: string; school_id: string; room_id: string | null; name: string; quantity: number; last_service_on: string | null; next_service_on: string | null; status: string; notes: string | null; room?: { name_en: string; name_ar: string | null } | null };
type Summary = { rooms: number; rooms_short: number; children_in: number; staff_in: number; incidents_open: number; repairs_open: number; equipment_due: number; last_fire_drill: string | null };
type TabKey = "rooms" | "care" | "incidents" | "safety" | "repairs";

const page = <T,>(): Paginated<T> => ({ data: [], meta: { current_page: 1, last_page: 1, total: 0, per_page: 25 } });
const person = (p?: Person | null) => (p ? `${p.first_name_en} ${p.last_name_en ?? ""}`.trim() : "");
const userName = (u?: UserRef) => (u ? `${u.first_name ?? ""} ${u.last_name ?? ""}`.trim() : "");
const toUtc = (local: string) => (local ? new Date(`${local}:00+04:00`).toISOString() : null);
const localNow = () => new Intl.DateTimeFormat("sv-SE", { timeZone: "Asia/Dubai", year: "numeric", month: "2-digit", day: "2-digit", hour: "2-digit", minute: "2-digit" }).format(new Date()).replace(" ", "T");
const PRIORITY_TONE = { LOW: "grey", MEDIUM: "blue", HIGH: "orange", URGENT: "red" } as const;
const REPAIR_TONE = { REPORTED: "orange", IN_PROGRESS: "blue", FIXED: "green" } as const;

export default function FacilityPage() {
  const { t, can } = useSession();
  const m = t.m;
  const x = m.facility;
  const params = useSearchParams();
  const [tab, setTab] = useState<TabKey>((params.get("tab") as TabKey) || "rooms");
  const [rooms, setRooms] = useState<Room[] | null>(null);
  const [summary, setSummary] = useState<Summary | null>(null);
  const [reload, setReload] = useState(0);
  const schools = useLookup<{ id: string; name_en: string }>(can("tenancy.school.read") ? "/schools?per_page=100" : null);
  const refresh = useCallback(() => setReload((n) => n + 1), []);

  useEffect(() => {
    api<{ data: Room[] }>("/facility/rooms?all=1").then((r) => setRooms(r.data)).catch(() => setRooms([]));
    api<{ data: Summary }>("/facility/summary").then((r) => setSummary(r.data)).catch(() => setSummary(null));
  }, [reload]);

  if (!can("facility.room.read")) return <p className="text-sm text-[#6b6985]">{m.common.noAccess}</p>;
  const schoolId = rooms?.[0]?.school_id ?? schools[0]?.id ?? "";
  const tabs: { value: TabKey; label: string; show: boolean }[] = [
    { value: "rooms", label: x.tabs.rooms, show: true },
    { value: "care", label: x.tabs.care, show: can("facility.care.read") },
    { value: "incidents", label: x.tabs.incidents, show: can("facility.incident.read") },
    { value: "safety", label: x.tabs.safety, show: can("facility.safety.read") },
    { value: "repairs", label: x.tabs.repairs, show: can("facility.maintenance.read") || can("facility.equipment.read") },
  ];
  const tiles: [string, number | undefined, boolean][] = [
    [x.sum.childrenIn, summary?.children_in, false],
    [x.sum.staffIn, summary?.staff_in, false],
    [x.sum.short, summary?.rooms_short, (summary?.rooms_short ?? 0) > 0],
    [x.sum.incidentsOpen, summary?.incidents_open, (summary?.incidents_open ?? 0) > 0],
    [x.sum.repairsOpen, summary?.repairs_open, false],
    [x.sum.equipmentDue, summary?.equipment_due, (summary?.equipment_due ?? 0) > 0],
  ];

  return (
    <div>
      <PageHeader title={x.title} lead={x.lead} />
      <div className="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
        {tiles.map(([label, value, warn]) => (
          <div key={label} className={`rounded-2xl border p-3.5 ${warn ? "border-[#ffd8cc] bg-[#fff5f1]" : "border-[#eceaf5] bg-white"}`}>
            <div className={`text-2xl font-bold tabular-nums ${warn ? "text-[#d9480f]" : "text-[#1f1d3a]"}`}>{value ?? "–"}</div>
            <div className="mt-0.5 text-xs text-[#6b6985]">{label}</div>
          </div>
        ))}
      </div>
      <Tabs value={tab} onChange={setTab} tabs={tabs.filter((v) => v.show)} />
      {tab === "rooms" && <RoomsTab rooms={rooms} schoolId={schoolId} schools={schools} onChange={refresh} />}
      {tab === "care" && <CareTab rooms={(rooms ?? []).filter((r) => r.is_active)} />}
      {tab === "incidents" && <IncidentsTab rooms={rooms ?? []} onChange={refresh} />}
      {tab === "safety" && <SafetyTab schoolId={schoolId} rooms={rooms ?? []} lastFire={summary?.last_fire_drill ?? null} onChange={refresh} />}
      {tab === "repairs" && <RepairsTab schoolId={schoolId} rooms={rooms ?? []} onChange={refresh} />}
    </div>
  );
}

// ---- Rooms and ratios --------------------------------------------------

function RoomsTab({ rooms, schoolId, schools, onChange }: { rooms: Room[] | null; schoolId: string; schools: { id: string; name_en: string }[]; onChange: () => void }) {
  const { t, can } = useSession();
  const x = t.m.facility;
  const f = useFormat();
  const [edit, setEdit] = useState<Room | "new" | null>(null);
  const [joining, setJoining] = useState<Room | null>(null);
  const [error, setError] = useState<string | null>(null);
  const leave = (room: Room, staffId: string) => {
    setError(null);
    api(`/facility/rooms/${room.id}/staff`, { method: "POST", body: JSON.stringify({ staff_id: staffId, action: "OUT" }) }).then(onChange).catch((e) => setError(errorText(e, t.m.common.failed)));
  };
  if (rooms === null) return <p className="text-sm text-[#8a88a6]">{t.loading}</p>;
  return (
    <div>
      <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
        <p className="text-sm text-[#6b6985]">{x.ratioHint}</p>
        {can("facility.room.create") && <AddButton label={x.addRoom} onClick={() => setEdit("new")} />}
      </div>
      <Notice error={error} />
      {rooms.length === 0 ? <p className="rounded-2xl border border-dashed border-[#e4e3ee] p-6 text-center text-sm text-[#6b6985]">{x.noRooms}</p> : (
        <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
          {rooms.map((r) => (
            <div key={r.id} className={`rounded-2xl border bg-white p-4 ${r.short ? "border-[#ffc9b8]" : "border-[#eceaf5]"} ${r.is_active ? "" : "opacity-60"}`}>
              <div className="flex items-start justify-between gap-2">
                <div>
                  <bdi className="block font-semibold text-[#1f1d3a]">{f.name(r.name_en, r.name_ar)}</bdi>
                  <span className="text-xs text-[#8a88a6]"><bdi>{[r.age_group, r.class_section?.name].filter(Boolean).join(" · ")}</bdi></span>
                </div>
                {!r.is_active ? <Pill label={x.inactive} /> : r.children === 0 ? <Pill label={x.empty} /> : r.short ? <Pill label={x.shortPill} tone="red" /> : <Pill label={x.metPill} tone="green" />}
              </div>
              <div className="my-3 grid grid-cols-3 gap-2 text-center">
                {[[x.children, r.children], [x.staff, r.staff], [x.needed, r.staff_needed]].map(([label, n]) => (
                  <div key={label as string} className="rounded-xl bg-[#f7f6fc] py-2"><div className="text-lg font-bold tabular-nums">{n}</div><div className="text-[11px] text-[#6b6985]">{label}</div></div>
                ))}
              </div>
              <p className="mb-2 text-xs text-[#6b6985]">{x.ratio} <bdi dir="ltr" className="font-semibold text-[#1f1d3a]">1:{r.children_per_staff}</bdi>{r.capacity ? <> · {x.capacity} {r.capacity}</> : null}</p>
              <div className="flex flex-col gap-1.5">
                {r.staff_in.length === 0 ? <span className="text-xs text-[#8a88a6]">{x.nobodyIn}</span> : r.staff_in.map((s) => (
                  <div key={s.session_id} className="flex items-center justify-between gap-2 text-sm">
                    <span><bdi>{f.name(person(s), `${s.first_name_ar ?? ""} ${s.last_name_ar ?? ""}`.trim())}</bdi> <span className="text-xs text-[#8a88a6]">{f.time(s.started_at)}</span></span>
                    {can("facility.room.staff") && <button type="button" onClick={() => leave(r, s.id)} className="text-xs text-[#6b6985] hover:text-brand">{x.goOut}</button>}
                  </div>
                ))}
              </div>
              <div className="mt-3 flex flex-wrap gap-2">
                {can("facility.room.staff") && r.is_active && <button type="button" onClick={() => setJoining(r)} className={secondary}>{x.goIn}</button>}
                {can("facility.room.update") && <button type="button" onClick={() => setEdit(r)} className={quiet}>{x.editRoom}</button>}
              </div>
            </div>
          ))}
        </div>
      )}
      {edit && <RoomForm room={edit === "new" ? null : edit} schoolId={schoolId} schools={schools} onClose={() => setEdit(null)} onSaved={() => { setEdit(null); onChange(); }} />}
      {joining && <JoinRoom room={joining} onClose={() => setJoining(null)} onSaved={() => { setJoining(null); onChange(); }} />}
    </div>
  );
}

function JoinRoom({ room, onClose, onSaved }: { room: Room; onClose: () => void; onSaved: () => void }) {
  const { t } = useSession();
  const x = t.m.facility;
  const f = useFormat();
  const [staffId, setStaffId] = useState("");
  const [error, setError] = useState<string | null>(null);
  const save = () => api(`/facility/rooms/${room.id}/staff`, { method: "POST", body: JSON.stringify({ staff_id: staffId, action: "IN" }) }).then(onSaved).catch((e) => setError(errorText(e, t.m.common.failed)));
  return (
    <Drawer title={`${x.goIn}: ${f.name(room.name_en, room.name_ar)}`} onClose={onClose}>
      <Picker<StaffMember> label={x.pickStaff} placeholder={t.m.staff.search} path="/staff?filter[status]=ACTIVE" value={staffId} onPick={(s) => setStaffId(s.id)}
        render={(s) => <><bdi className="flex-1">{`${s.first_name_en} ${s.last_name_en ?? ""}`}</bdi><span className="text-xs text-[#8a88a6]"><bdi>{s.designation}</bdi></span></>} />
      <Notice error={error} />
      <button type="button" onClick={save} disabled={!staffId} className={primary}>{x.goIn}</button>
    </Drawer>
  );
}

function RoomForm({ room, schoolId, schools, onClose, onSaved }: { room: Room | null; schoolId: string; schools: { id: string; name_en: string }[]; onClose: () => void; onSaved: () => void }) {
  const { t, can } = useSession();
  const m = t.m;
  const x = m.facility;
  const classes = useLookup<ClassSection>(classesPath);
  const [form, setForm] = useState({ school_id: room?.school_id ?? schoolId, name_en: room?.name_en ?? "", name_ar: room?.name_ar ?? "", age_group: room?.age_group ?? "", children_per_staff: String(room?.children_per_staff ?? 5), capacity: room?.capacity ? String(room.capacity) : "", class_section_id: room?.class_section_id ?? "", is_active: room?.is_active ?? true });
  const [error, setError] = useState<string | null>(null);
  const set = (k: keyof typeof form, v: string | boolean) => setForm((s) => ({ ...s, [k]: v }));
  const save = () => {
    setError(null);
    const body = { ...form, name_ar: form.name_ar || null, age_group: form.age_group || null, class_section_id: form.class_section_id || null, children_per_staff: Number(form.children_per_staff), capacity: form.capacity ? Number(form.capacity) : null };
    api(room ? `/facility/rooms/${room.id}` : "/facility/rooms", { method: room ? "PATCH" : "POST", body: JSON.stringify(body) }).then(onSaved).catch((e) => setError(errorText(e, m.common.failed)));
  };
  const remove = () => room && api(`/facility/rooms/${room.id}`, { method: "DELETE" }).then(onSaved).catch((e) => setError(errorText(e, m.common.failed)));
  return (
    <Drawer title={room ? x.editRoom : x.addRoom} onClose={onClose}>
      {!room && schools.length > 1 && (
        <Label text={x.school}><select value={form.school_id} onChange={(e) => set("school_id", e.target.value)} className={field}>{schools.map((s) => <option key={s.id} value={s.id}>{s.name_en}</option>)}</select></Label>
      )}
      <Label text={x.roomName}><input value={form.name_en} onChange={(e) => set("name_en", e.target.value)} className={field} /></Label>
      <Label text={x.roomNameAr}><input dir="rtl" value={form.name_ar} onChange={(e) => set("name_ar", e.target.value)} className={field} /></Label>
      <Label text={x.ageGroup}><input value={form.age_group} onChange={(e) => set("age_group", e.target.value)} className={field} /></Label>
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={`${x.ratio} (1:n)`}><input inputMode="numeric" dir="ltr" value={form.children_per_staff} onChange={(e) => set("children_per_staff", e.target.value.replace(/\D/g, ""))} className={field} /></Label>
        <Label text={x.capacity}><input inputMode="numeric" dir="ltr" value={form.capacity} onChange={(e) => set("capacity", e.target.value.replace(/\D/g, ""))} className={field} /></Label>
      </div>
      <p className="text-xs text-[#8a88a6]">{x.ratioHint}</p>
      <Label text={x.linkedClass}>
        <select value={form.class_section_id} onChange={(e) => set("class_section_id", e.target.value)} className={field}>
          <option value="">{x.noClass}</option>
          {classes.filter((c) => !form.school_id || c.school_id === form.school_id).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
        </select>
      </Label>
      {room && <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.is_active} onChange={(e) => set("is_active", e.target.checked)} className="accent-[#6c5ce7]" />{x.active}</label>}
      <Notice error={error} />
      <div className="flex gap-2">
        <button type="button" onClick={save} disabled={!form.name_en || !form.children_per_staff || !form.school_id} className={primary}>{m.common.save}</button>
        {room && can("facility.room.delete") && <button type="button" onClick={remove} className={quiet}>{m.common.remove}</button>}
      </div>
    </Drawer>
  );
}

// ---- Care log ----------------------------------------------------------

const CARE_BUTTONS = ["NAPPY_WET", "NAPPY_DIRTY", "NAPPY_DRY", "POTTY", "SLEEP_CHECK"];

function CareTab({ rooms }: { rooms: Room[] }) {
  const { t, can } = useSession();
  const x = t.m.facility;
  const f = useFormat();
  const [roomId, setRoomId] = useState(rooms[0]?.id ?? "");
  const [kids, setKids] = useState<RoomChild[] | null>(null);
  const [reload, setReload] = useState(0);
  const [busy, setBusy] = useState("");
  const [error, setError] = useState<string | null>(null);
  const room = roomId || rooms[0]?.id || "";

  useEffect(() => {
    if (!room) return;
    api<{ data: RoomChild[] }>(`/facility/rooms/${room}/children`).then((r) => setKids(r.data)).catch(() => setKids([]));
  }, [room, reload]);

  const log = (studentId: string, kind: string) => {
    setBusy(`${studentId}${kind}`);
    setError(null);
    api("/care-entries", { method: "POST", body: JSON.stringify({ student_id: studentId, room_id: room, kind }) })
      .then(() => setReload((n) => n + 1)).catch((e) => setError(errorText(e, t.m.common.failed))).finally(() => setBusy(""));
  };
  const undo = (id: string) => api(`/care-entries/${id}`, { method: "DELETE" }).then(() => setReload((n) => n + 1)).catch((e) => setError(errorText(e, t.m.common.failed)));

  if (rooms.length === 0) return <p className="text-sm text-[#6b6985]">{x.noRooms}</p>;
  return (
    <div>
      <div className="mb-4 max-w-xs">
        <Label text={x.room}><select value={room} onChange={(e) => { setRoomId(e.target.value); setKids(null); }} className={field}>{rooms.map((r) => <option key={r.id} value={r.id}>{f.name(r.name_en, r.name_ar)}</option>)}</select></Label>
      </div>
      <Notice error={error} />
      {kids === null ? <p className="text-sm text-[#8a88a6]">{t.loading}</p> : kids.length === 0 ? <p className="text-sm text-[#6b6985]">{x.noChildren}</p> : (
        <div className="grid gap-3 lg:grid-cols-2">
          {kids.map((k) => (
            <div key={k.student.id} className={`rounded-2xl border border-[#eceaf5] bg-white p-4 ${k.in_room ? "" : "opacity-60"}`}>
              <div className="mb-2 flex flex-wrap items-center gap-2">
                <bdi className="font-semibold">{f.name(person(k.student), `${k.student.first_name_ar ?? ""} ${k.student.last_name_ar ?? ""}`.trim())}</bdi>
                {!k.in_room && <Pill label={x.notIn} />}
                {k.asleep && <Pill label={x.asleep} tone="blue" />}
                {k.allergies.map((a) => <Pill key={a.id} label={`${x.allergy}: ${a.allergen}`} tone={a.severity === "SEVERE" || a.severity === "LIFE_THREATENING" ? "red" : "orange"} />)}
              </div>
              {can("facility.care.create") && (
                <div className="mb-3 flex flex-wrap gap-1.5">
                  {[...CARE_BUTTONS, k.asleep ? "SLEEP_END" : "SLEEP_START"].map((kind) => (
                    <button key={kind} type="button" disabled={busy === `${k.student.id}${kind}`} onClick={() => log(k.student.id, kind)} className="h-8 rounded-lg bg-[#f1effe] px-2.5 text-xs font-semibold text-brand hover:bg-[#e7e3fd] disabled:opacity-50">{x.kinds[kind]}</button>
                  ))}
                </div>
              )}
              {k.entries.length === 0 ? <p className="text-xs text-[#8a88a6]">{x.noEntries}</p> : (
                <ul className="flex flex-col gap-1 text-sm">
                  {k.entries.map((e) => (
                    <li key={e.id} className="flex items-center justify-between gap-2">
                      <span><span className="me-2 tabular-nums text-[#8a88a6]">{f.time(e.occurred_at)}</span>{x.kinds[e.kind] ?? e.kind}</span>
                      {can("facility.care.delete") && <button type="button" onClick={() => undo(e.id)} className="text-xs text-[#8a88a6] hover:text-brand">{x.undo}</button>}
                    </li>
                  ))}
                </ul>
              )}
            </div>
          ))}
        </div>
      )}
    </div>
  );
}

// ---- Incidents ---------------------------------------------------------

function IncidentsTab({ rooms, onChange }: { rooms: Room[]; onChange: () => void }) {
  const { t, can } = useSession();
  const m = t.m;
  const x = m.facility;
  const f = useFormat();
  const [status, setStatus] = useState("");
  const [pageNo, setPageNo] = useState(1);
  const [result, setResult] = useState<Paginated<Incident> | null>(null);
  const [open, setOpen] = useState<Incident | "new" | null>(null);
  const [reload, setReload] = useState(0);
  const [message, setMessage] = useState<string | null>(null);

  useEffect(() => {
    const q = new URLSearchParams({ page: String(pageNo), per_page: "25" });
    if (status) q.set("filter[status]", status);
    api<Paginated<Incident>>(`/incidents?${q}`).then(setResult).catch(() => setResult(page<Incident>()));
  }, [status, pageNo, reload]);
  const done = (text: string) => { setOpen(null); setMessage(text); setReload((n) => n + 1); onChange(); };

  return (
    <div>
      <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
        <Chips value={status} onChange={(v) => { setStatus(v); setPageNo(1); }} options={[{ value: "", label: m.common.all }, ...Object.keys(x.incidentStatus).map((k) => ({ value: k, label: x.incidentStatus[k] }))]} />
        {can("facility.incident.create") && <AddButton label={x.report} onClick={() => setOpen("new")} />}
      </div>
      <div className="mb-3"><Notice message={message} /></div>
      <Table
        rows={result?.data ?? null}
        rowKey={(r) => r.id}
        empty={x.noIncidents}
        minWidth={860}
        onRow={(r) => setOpen(r)}
        columns={[
          { label: x.child, cell: (r) => <bdi className="font-semibold">{f.name(person(r.student), `${r.student?.first_name_ar ?? ""} ${r.student?.last_name_ar ?? ""}`.trim())}</bdi> },
          { label: x.what, cell: (r) => <span className="flex items-center gap-2"><Pill label={x.incidentKinds[r.kind] ?? r.kind} tone={r.kind === "ACCIDENT" ? "orange" : r.kind === "ILLNESS" ? "blue" : "grey"} /><bdi className="line-clamp-1 text-[#6b6985]">{r.description}</bdi></span> },
          { label: x.when, cell: (r) => <span className="whitespace-nowrap">{f.dateTime(r.occurred_at)}</span> },
          { label: x.parentTold, cell: (r) => <span className="text-xs">{r.parent_acknowledged_at ? <Pill label={x.parentRead} tone="green" /> : r.parent_notified_at ? <Pill label={x.parentNotRead} tone="orange" /> : <Pill label={x.notTold} tone="red" />}</span> },
          { label: m.common.status, cell: (r) => <Pill label={x.incidentStatus[r.status] ?? r.status} tone={r.status === "REVIEWED" ? "green" : "orange"} /> },
        ]}
      />
      <Pager page={pageNo} last={result?.meta.last_page ?? 1} onPage={setPageNo} />
      {open === "new" && <ReportIncident rooms={rooms} onClose={() => setOpen(null)} onSaved={() => done(x.saved)} />}
      {open && open !== "new" && <IncidentPanel incident={open} onClose={() => setOpen(null)} onSaved={() => done(x.saved)} />}
    </div>
  );
}

function ReportIncident({ rooms, onClose, onSaved }: { rooms: Room[]; onClose: () => void; onSaved: () => void }) {
  const { t } = useSession();
  const m = t.m;
  const x = m.facility;
  const f = useFormat();
  const [form, setForm] = useState({ student_id: "", room_id: "", kind: "ACCIDENT", occurred_at: localNow(), location: "", description: "", injury: "", first_aid: "", witness: "", told: false, parent_notified_how: "PHONE" });
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const set = (k: keyof typeof form, v: string | boolean) => setForm((s) => ({ ...s, [k]: v }));
  const save = () => {
    setBusy(true);
    setError(null);
    const { told, ...rest } = form;
    const body = { ...rest, occurred_at: toUtc(form.occurred_at), room_id: form.room_id || null, location: form.location || null, injury: form.injury || null, first_aid: form.first_aid || null, witness: form.witness || null, parent_notified_at: told ? new Date().toISOString() : null, parent_notified_how: told ? form.parent_notified_how : null };
    api("/incidents", { method: "POST", body: JSON.stringify(body) }).then(onSaved).catch((e) => setError(errorText(e, m.common.failed))).finally(() => setBusy(false));
  };
  return (
    <Drawer title={x.report} onClose={onClose}>
      <Picker<Student> label={x.child} placeholder={m.students.search} path="/students?filter[status]=ACTIVE" value={form.student_id} onPick={(s) => set("student_id", s.id)}
        render={(s) => <><bdi className="flex-1">{`${s.first_name_en} ${s.last_name_en ?? ""}`}</bdi><span className="text-xs text-[#8a88a6]">{s.student_no}</span></>} />
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={x.what}><select value={form.kind} onChange={(e) => set("kind", e.target.value)} className={field}>{Object.keys(x.incidentKinds).map((k) => <option key={k} value={k}>{x.incidentKinds[k]}</option>)}</select></Label>
        <Label text={x.when}><input type="datetime-local" dir="ltr" value={form.occurred_at} onChange={(e) => set("occurred_at", e.target.value)} className={field} /></Label>
      </div>
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={x.room}><select value={form.room_id} onChange={(e) => set("room_id", e.target.value)} className={field}><option value="">–</option>{rooms.map((r) => <option key={r.id} value={r.id}>{f.name(r.name_en, r.name_ar)}</option>)}</select></Label>
        <Label text={x.where}><input value={form.location} onChange={(e) => set("location", e.target.value)} className={field} /></Label>
      </div>
      <Label text={x.what}><textarea value={form.description} onChange={(e) => set("description", e.target.value)} className={textarea} /></Label>
      <Label text={x.injury}><input value={form.injury} onChange={(e) => set("injury", e.target.value)} className={field} /></Label>
      <Label text={x.firstAid}><textarea value={form.first_aid} onChange={(e) => set("first_aid", e.target.value)} className={textarea} /></Label>
      <Label text={x.witness}><input value={form.witness} onChange={(e) => set("witness", e.target.value)} className={field} /></Label>
      <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.told} onChange={(e) => set("told", e.target.checked)} className="accent-[#6c5ce7]" />{x.parentTold}</label>
      {form.told && <select value={form.parent_notified_how} onChange={(e) => set("parent_notified_how", e.target.value)} className={field}>{Object.keys(x.parentHow).map((k) => <option key={k} value={k}>{x.parentHow[k]}</option>)}</select>}
      <Notice error={error} />
      <button type="button" onClick={save} disabled={busy || !form.student_id || !form.description} className={primary}>{x.report}</button>
    </Drawer>
  );
}

function IncidentPanel({ incident, onClose, onSaved }: { incident: Incident; onClose: () => void; onSaved: () => void }) {
  const { t, can } = useSession();
  const m = t.m;
  const x = m.facility;
  const f = useFormat();
  const [how, setHow] = useState("PHONE");
  const [note, setNote] = useState("");
  const [error, setError] = useState<string | null>(null);
  const call = (path: string, method: string, body: object) => api(path, { method, body: JSON.stringify(body) }).then(onSaved).catch((e) => setError(errorText(e, m.common.failed)));
  const i = incident;
  return (
    <Drawer title={`${x.incidentKinds[i.kind] ?? i.kind}: ${person(i.student)}`} onClose={onClose}>
      <Facts items={[
        [x.when, f.dateTime(i.occurred_at)],
        [x.room, i.room ? f.name(i.room.name_en, i.room.name_ar) : "–"],
        [x.where, <bdi key="w">{i.location || "–"}</bdi>],
        [x.what, <bdi key="d" className="whitespace-pre-line">{i.description}</bdi>],
        [x.injury, <bdi key="i">{i.injury || "–"}</bdi>],
        [x.firstAid, <bdi key="a" className="whitespace-pre-line">{i.first_aid || "–"}</bdi>],
        [x.witness, <bdi key="x">{i.witness || "–"}</bdi>],
        [x.reportedBy, <bdi key="r">{userName(i.reported_by) || "–"}</bdi>],
        [x.parentTold, i.parent_notified_at ? `${f.dateTime(i.parent_notified_at)}${i.parent_notified_how ? ` · ${x.parentHow[i.parent_notified_how] ?? ""}` : ""}` : x.notTold],
        [x.parentRead, i.parent_acknowledged_at ? f.dateTime(i.parent_acknowledged_at) : x.parentNotRead],
        ...(i.status === "REVIEWED" ? [[x.reviewedBy, <bdi key="v">{`${userName(i.reviewed_by)} · ${f.dateTime(i.reviewed_at)}${i.review_note ? ` · ${i.review_note}` : ""}`}</bdi>] as [string, React.ReactNode]] : []),
      ]} />
      <Notice error={error} />
      {i.status === "OPEN" && !i.parent_notified_at && can("facility.incident.update") && (
        <div className="flex gap-2">
          <select value={how} onChange={(e) => setHow(e.target.value)} className={field}>{Object.keys(x.parentHow).map((k) => <option key={k} value={k}>{x.parentHow[k]}</option>)}</select>
          <button type="button" onClick={() => call(`/incidents/${i.id}`, "PATCH", { parent_notified_at: new Date().toISOString(), parent_notified_how: how })} className={secondary}>{x.markTold}</button>
        </div>
      )}
      {i.status === "OPEN" && can("facility.incident.approve") && (
        <>
          <Label text={x.reviewNote}><textarea value={note} onChange={(e) => setNote(e.target.value)} className={textarea} /></Label>
          <button type="button" onClick={() => call(`/incidents/${i.id}/review`, "POST", { review_note: note || null })} className={primary}>{x.review}</button>
        </>
      )}
    </Drawer>
  );
}

// ---- Safety checks -----------------------------------------------------

function SafetyTab({ schoolId, rooms, lastFire, onChange }: { schoolId: string; rooms: Room[]; lastFire: string | null; onChange: () => void }) {
  const { t, can } = useSession();
  const m = t.m;
  const x = m.facility;
  const f = useFormat();
  const [opening, setOpening] = useState<Check | null | undefined>(undefined);
  const [drills, setDrills] = useState<Check[] | null>(null);
  const [cleaning, setCleaning] = useState<Check[] | null>(null);
  const [panel, setPanel] = useState<"" | "DRILL" | "CLEANING">("");
  const [reload, setReload] = useState(0);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    api<Paginated<Check>>(`/safety-checks?filter[kind]=OPENING&date=${f.today}&per_page=1`).then((r) => setOpening(r.data[0] ?? null)).catch(() => setOpening(null));
    api<Paginated<Check>>("/safety-checks?filter[kind]=DRILL&per_page=10").then((r) => setDrills(r.data)).catch(() => setDrills([]));
    api<Paginated<Check>>("/safety-checks?filter[kind]=CLEANING&per_page=10").then((r) => setCleaning(r.data)).catch(() => setCleaning([]));
  }, [reload, f.today]);

  const after = () => { setReload((n) => n + 1); onChange(); };
  const fail = (e: unknown) => setError(errorText(e, m.common.failed));
  const start = () => api("/safety-checks", { method: "POST", body: JSON.stringify({ school_id: schoolId, kind: "OPENING", title: x.openingTitle, check_date: f.today, items: x.openingItems.map((label) => ({ label, done: false })) }) }).then(after).catch(fail);
  const tick = (c: Check, idx: number) => {
    const items = (c.items ?? []).map((it, n) => (n === idx ? { ...it, done: !it.done } : it));
    setOpening({ ...c, items });
    api(`/safety-checks/${c.id}`, { method: "PATCH", body: JSON.stringify({ items }) }).catch(fail);
  };
  const finish = (c: Check) => api(`/safety-checks/${c.id}`, { method: "PATCH", body: JSON.stringify({ items: c.items, completed: true }) }).then(after).catch(fail);
  const edit = can("facility.safety.update");

  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <Card title={x.openingTitle} action={opening?.completed_at ? <Pill label={x.openingDone} tone="green" /> : opening ? <Pill label={x.notDone} tone="orange" /> : null}>
        <Notice error={error} />
        {opening === undefined ? <p className="text-sm text-[#8a88a6]">{t.loading}</p> : opening === null ? (
          can("facility.safety.create") && schoolId ? <button type="button" onClick={start} className={primary}>{x.startOpening}</button> : <p className="text-sm text-[#6b6985]">{x.notDone}</p>
        ) : (
          <div className="flex flex-col gap-2">
            {(opening.items ?? []).map((it, n) => (
              <label key={it.label} className="flex items-center gap-2 text-sm">
                <input type="checkbox" checked={it.done} disabled={!edit || !!opening.completed_at} onChange={() => tick(opening, n)} className="size-4 accent-[#6c5ce7]" /><bdi>{it.label}</bdi>
              </label>
            ))}
            {opening.completed_at ? <p className="text-xs text-[#8a88a6]">{x.doneBy} <bdi>{userName(opening.done_by)}</bdi> · {f.time(opening.completed_at)}</p> : edit && (
              <button type="button" onClick={() => finish(opening)} disabled={(opening.items ?? []).some((it) => !it.done)} className={`${primary} mt-1 self-start`}>{x.finish}</button>
            )}
          </div>
        )}
      </Card>
      <Card title={x.drills} action={can("facility.safety.create") && schoolId ? <button type="button" onClick={() => setPanel("DRILL")} className={secondary}>{x.logDrill}</button> : null}>
        <p className="mb-2 text-xs text-[#6b6985]">{x.lastFire}: <span className="font-semibold text-[#1f1d3a]">{lastFire ? f.date(lastFire) : "–"}</span></p>
        {drills === null ? <p className="text-sm text-[#8a88a6]">{t.loading}</p> : drills.length === 0 ? <p className="text-sm text-[#6b6985]">{x.noDrills}</p> : (
          <ul className="flex flex-col divide-y divide-[#f0eff6] text-sm">
            {drills.map((d) => (
              <li key={d.id} className="flex items-center justify-between gap-2 py-2">
                <span><span className="font-semibold">{x.drillTypes[d.drill_type ?? "OTHER"]}</span> <span className="text-[#8a88a6]">{f.date(d.check_date)}</span></span>
                <span className="text-xs text-[#6b6985]">{d.duration_seconds ? `${Math.round(d.duration_seconds / 60)} min` : ""}{d.people_count ? ` · ${d.people_count}` : ""}</span>
              </li>
            ))}
          </ul>
        )}
      </Card>
      <Card title={x.cleaning} action={can("facility.safety.create") && schoolId ? <button type="button" onClick={() => setPanel("CLEANING")} className={secondary}>{x.logCleaning}</button> : null}>
        {cleaning === null ? <p className="text-sm text-[#8a88a6]">{t.loading}</p> : cleaning.length === 0 ? <p className="text-sm text-[#6b6985]">{x.noCleaning}</p> : (
          <ul className="flex flex-col divide-y divide-[#f0eff6] text-sm">
            {cleaning.map((c) => (
              <li key={c.id} className="flex items-center justify-between gap-2 py-2">
                <span><bdi className="font-semibold">{c.title}</bdi>{c.room && <span className="text-[#8a88a6]"> · <bdi>{f.name(c.room.name_en, c.room.name_ar)}</bdi></span>}</span>
                <span className="text-xs text-[#6b6985]">{f.date(c.check_date)} · <bdi>{userName(c.done_by)}</bdi></span>
              </li>
            ))}
          </ul>
        )}
      </Card>
      {panel && <LogCheck kind={panel} schoolId={schoolId} rooms={rooms} onClose={() => setPanel("")} onSaved={() => { setPanel(""); after(); }} />}
    </div>
  );
}

function LogCheck({ kind, schoolId, rooms, onClose, onSaved }: { kind: "DRILL" | "CLEANING"; schoolId: string; rooms: Room[]; onClose: () => void; onSaved: () => void }) {
  const { t } = useSession();
  const m = t.m;
  const x = m.facility;
  const f = useFormat();
  const [form, setForm] = useState({ drill_type: "FIRE", title: "", room_id: "", check_date: f.today, minutes: "", people_count: "", notes: "" });
  const [error, setError] = useState<string | null>(null);
  const set = (k: keyof typeof form, v: string) => setForm((s) => ({ ...s, [k]: v }));
  const save = () => {
    setError(null);
    const body = kind === "DRILL"
      ? { school_id: schoolId, kind, drill_type: form.drill_type, title: x.drillTypes[form.drill_type], check_date: form.check_date, duration_seconds: form.minutes ? Math.round(Number(form.minutes) * 60) : null, people_count: form.people_count ? Number(form.people_count) : null, notes: form.notes || null, completed: true }
      : { school_id: schoolId, kind, title: form.title, room_id: form.room_id || null, check_date: form.check_date, notes: form.notes || null, completed: true };
    api("/safety-checks", { method: "POST", body: JSON.stringify(body) }).then(onSaved).catch((e) => setError(errorText(e, m.common.failed)));
  };
  return (
    <Drawer title={kind === "DRILL" ? x.logDrill : x.logCleaning} onClose={onClose}>
      {kind === "DRILL" ? (
        <>
          <Label text={x.drills}><select value={form.drill_type} onChange={(e) => set("drill_type", e.target.value)} className={field}>{Object.keys(x.drillTypes).map((k) => <option key={k} value={k}>{x.drillTypes[k]}</option>)}</select></Label>
          <div className="grid grid-cols-2 gap-2.5">
            <Label text={x.duration}><input inputMode="decimal" dir="ltr" value={form.minutes} onChange={(e) => set("minutes", e.target.value.replace(/[^\d.]/g, ""))} className={field} /></Label>
            <Label text={x.people}><input inputMode="numeric" dir="ltr" value={form.people_count} onChange={(e) => set("people_count", e.target.value.replace(/\D/g, ""))} className={field} /></Label>
          </div>
        </>
      ) : (
        <>
          <Label text={x.cleaningTitle}><input value={form.title} onChange={(e) => set("title", e.target.value)} className={field} /></Label>
          <Label text={x.room}><select value={form.room_id} onChange={(e) => set("room_id", e.target.value)} className={field}><option value="">–</option>{rooms.map((r) => <option key={r.id} value={r.id}>{f.name(r.name_en, r.name_ar)}</option>)}</select></Label>
        </>
      )}
      <Label text={m.common.date}><input type="date" dir="ltr" max={f.today} value={form.check_date} onChange={(e) => set("check_date", e.target.value)} className={field} /></Label>
      <Label text={x.notes}><textarea value={form.notes} onChange={(e) => set("notes", e.target.value)} className={textarea} /></Label>
      <Notice error={error} />
      <button type="button" onClick={save} disabled={kind === "CLEANING" && !form.title} className={primary}>{m.common.save}</button>
    </Drawer>
  );
}

// ---- Repairs and equipment ---------------------------------------------

function RepairsTab({ schoolId, rooms, onChange }: { schoolId: string; rooms: Room[]; onChange: () => void }) {
  const { t, can } = useSession();
  const m = t.m;
  const x = m.facility;
  const f = useFormat();
  const [status, setStatus] = useState("open");
  const [repairs, setRepairs] = useState<Repair[] | null>(null);
  const [items, setItems] = useState<Item[] | null>(null);
  const [panel, setPanel] = useState<"" | "repair" | "item">("");
  const [editItem, setEditItem] = useState<Item | null>(null);
  const [reload, setReload] = useState(0);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (can("facility.maintenance.read")) api<Paginated<Repair>>(`/maintenance-requests?per_page=50${status === "open" ? "&open=1" : status ? `&filter[status]=${status}` : ""}`).then((r) => setRepairs(r.data)).catch(() => setRepairs([]));
    if (can("facility.equipment.read")) api<Paginated<Item>>("/equipment?per_page=100").then((r) => setItems(r.data)).catch(() => setItems([]));
  }, [status, reload, can]);
  const after = () => { setPanel(""); setEditItem(null); setReload((n) => n + 1); onChange(); };
  const move = (r: Repair, next: string) => api(`/maintenance-requests/${r.id}`, { method: "PATCH", body: JSON.stringify({ status: next }) }).then(after).catch((e) => setError(errorText(e, m.common.failed)));
  const soon = new Date(Date.parse(`${f.today}T12:00:00+04:00`) + 30 * 86400000).toISOString().slice(0, 10);

  return (
    <div className="flex flex-col gap-6">
      {can("facility.maintenance.read") && (
        <section>
          <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h2 className="text-base font-semibold">{x.repairs}</h2>
            <div className="flex flex-wrap items-center gap-2">
              <Chips value={status} onChange={setStatus} options={[{ value: "open", label: x.sum.repairsOpen }, { value: "FIXED", label: x.repairStatus.FIXED }, { value: "", label: m.common.all }]} />
              {can("facility.maintenance.create") && schoolId && <AddButton label={x.reportRepair} onClick={() => setPanel("repair")} />}
            </div>
          </div>
          <Notice error={error} />
          <Table rows={repairs} rowKey={(r) => r.id} empty={x.noRepairs} minWidth={760} columns={[
            { label: x.issue, cell: (r) => <div><bdi className="font-semibold">{r.title}</bdi>{r.details && <bdi className="block text-xs text-[#8a88a6] line-clamp-1">{r.details}</bdi>}</div> },
            { label: x.room, cell: (r) => <bdi>{r.room ? f.name(r.room.name_en, r.room.name_ar) : "–"}</bdi> },
            { label: x.priority, cell: (r) => <Pill label={x.priorities[r.priority] ?? r.priority} tone={PRIORITY_TONE[r.priority as keyof typeof PRIORITY_TONE]} /> },
            { label: m.common.date, cell: (r) => <span className="whitespace-nowrap">{f.date(r.created_at)}</span> },
            { label: m.common.status, cell: (r) => <Pill label={x.repairStatus[r.status] ?? r.status} tone={REPAIR_TONE[r.status as keyof typeof REPAIR_TONE]} /> },
            { label: "", className: "text-end", cell: (r) => can("facility.maintenance.update") && (
              <div className="flex justify-end gap-1.5">
                {r.status === "REPORTED" && <button type="button" onClick={() => move(r, "IN_PROGRESS")} className={quiet}>{x.start}</button>}
                {r.status !== "FIXED" && <button type="button" onClick={() => move(r, "FIXED")} className={secondary}>{x.fixed}</button>}
              </div>
            ) },
          ]} />
        </section>
      )}
      {can("facility.equipment.read") && (
        <section>
          <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
            <h2 className="text-base font-semibold">{x.equipment}</h2>
            {can("facility.equipment.create") && schoolId && <AddButton label={x.addEquipment} onClick={() => setPanel("item")} />}
          </div>
          <Table rows={items} rowKey={(r) => r.id} empty={x.noEquipment} minWidth={720} onRow={can("facility.equipment.update") ? (r) => setEditItem(r) : undefined} columns={[
            { label: x.item, cell: (r) => <bdi className="font-semibold">{r.name}</bdi> },
            { label: x.room, cell: (r) => <bdi>{r.room ? f.name(r.room.name_en, r.room.name_ar) : "–"}</bdi> },
            { label: x.quantity, cell: (r) => <span className="tabular-nums">{r.quantity}</span> },
            { label: x.lastService, cell: (r) => f.date(r.last_service_on) || "–" },
            { label: x.nextService, cell: (r) => <span className="flex items-center gap-2 whitespace-nowrap">{f.date(r.next_service_on) || "–"}{r.next_service_on && r.next_service_on < f.today ? <Pill label={x.overdue} tone="red" /> : r.next_service_on && r.next_service_on <= soon ? <Pill label={x.dueSoon} tone="orange" /> : null}</span> },
            { label: m.common.status, cell: (r) => <Pill label={x.equipmentStatus[r.status] ?? r.status} tone={r.status === "OK" ? "green" : r.status === "OUT_OF_ORDER" ? "red" : "orange"} /> },
          ]} />
        </section>
      )}
      {panel === "repair" && <RepairForm schoolId={schoolId} rooms={rooms} onClose={() => setPanel("")} onSaved={after} />}
      {(panel === "item" || editItem) && <ItemForm item={editItem} schoolId={schoolId} rooms={rooms} onClose={() => { setPanel(""); setEditItem(null); }} onSaved={after} />}
    </div>
  );
}

function RepairForm({ schoolId, rooms, onClose, onSaved }: { schoolId: string; rooms: Room[]; onClose: () => void; onSaved: () => void }) {
  const { t } = useSession();
  const m = t.m;
  const x = m.facility;
  const f = useFormat();
  const [form, setForm] = useState({ title: "", details: "", room_id: "", priority: "MEDIUM" });
  const [error, setError] = useState<string | null>(null);
  const set = (k: keyof typeof form, v: string) => setForm((s) => ({ ...s, [k]: v }));
  const save = () => api("/maintenance-requests", { method: "POST", body: JSON.stringify({ ...form, school_id: schoolId, details: form.details || null, room_id: form.room_id || null }) }).then(onSaved).catch((e) => setError(errorText(e, m.common.failed)));
  return (
    <Drawer title={x.reportRepair} onClose={onClose}>
      <Label text={x.issue}><input value={form.title} onChange={(e) => set("title", e.target.value)} className={field} /></Label>
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={x.room}><select value={form.room_id} onChange={(e) => set("room_id", e.target.value)} className={field}><option value="">–</option>{rooms.map((r) => <option key={r.id} value={r.id}>{f.name(r.name_en, r.name_ar)}</option>)}</select></Label>
        <Label text={x.priority}><select value={form.priority} onChange={(e) => set("priority", e.target.value)} className={field}>{Object.keys(x.priorities).map((k) => <option key={k} value={k}>{x.priorities[k]}</option>)}</select></Label>
      </div>
      <Label text={x.details}><textarea value={form.details} onChange={(e) => set("details", e.target.value)} className={textarea} /></Label>
      <Notice error={error} />
      <button type="button" onClick={save} disabled={!form.title} className={primary}>{x.reportRepair}</button>
    </Drawer>
  );
}

function ItemForm({ item, schoolId, rooms, onClose, onSaved }: { item: Item | null; schoolId: string; rooms: Room[]; onClose: () => void; onSaved: () => void }) {
  const { t, can } = useSession();
  const m = t.m;
  const x = m.facility;
  const f = useFormat();
  const [form, setForm] = useState({ name: item?.name ?? "", room_id: item?.room_id ?? "", quantity: String(item?.quantity ?? 1), last_service_on: item?.last_service_on ?? "", next_service_on: item?.next_service_on ?? "", status: item?.status ?? "OK", notes: item?.notes ?? "" });
  const [error, setError] = useState<string | null>(null);
  const set = (k: keyof typeof form, v: string) => setForm((s) => ({ ...s, [k]: v }));
  const save = () => {
    const body = { ...form, school_id: item?.school_id ?? schoolId, room_id: form.room_id || null, quantity: Number(form.quantity || 1), last_service_on: form.last_service_on || null, next_service_on: form.next_service_on || null, notes: form.notes || null };
    api(item ? `/equipment/${item.id}` : "/equipment", { method: item ? "PATCH" : "POST", body: JSON.stringify(body) }).then(onSaved).catch((e) => setError(errorText(e, m.common.failed)));
  };
  const remove = () => item && api(`/equipment/${item.id}`, { method: "DELETE" }).then(onSaved).catch((e) => setError(errorText(e, m.common.failed)));
  return (
    <Drawer title={item ? item.name : x.addEquipment} onClose={onClose}>
      <Label text={x.item}><input value={form.name} onChange={(e) => set("name", e.target.value)} className={field} /></Label>
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={x.room}><select value={form.room_id} onChange={(e) => set("room_id", e.target.value)} className={field}><option value="">–</option>{rooms.map((r) => <option key={r.id} value={r.id}>{f.name(r.name_en, r.name_ar)}</option>)}</select></Label>
        <Label text={x.quantity}><input inputMode="numeric" dir="ltr" value={form.quantity} onChange={(e) => set("quantity", e.target.value.replace(/\D/g, ""))} className={field} /></Label>
      </div>
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={x.lastService}><input type="date" dir="ltr" value={form.last_service_on} onChange={(e) => set("last_service_on", e.target.value)} className={field} /></Label>
        <Label text={x.nextService}><input type="date" dir="ltr" value={form.next_service_on} onChange={(e) => set("next_service_on", e.target.value)} className={field} /></Label>
      </div>
      <Label text={m.common.status}><select value={form.status} onChange={(e) => set("status", e.target.value)} className={field}>{Object.keys(x.equipmentStatus).map((k) => <option key={k} value={k}>{x.equipmentStatus[k]}</option>)}</select></Label>
      <Label text={x.notes}><input value={form.notes} onChange={(e) => set("notes", e.target.value)} className={field} /></Label>
      <Notice error={error} />
      <div className="flex gap-2">
        <button type="button" onClick={save} disabled={!form.name} className={primary}>{m.common.save}</button>
        {item && can("facility.equipment.delete") && <button type="button" onClick={remove} className={quiet}>{m.common.remove}</button>}
      </div>
    </Drawer>
  );
}
