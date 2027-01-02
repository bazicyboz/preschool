"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { type DaycareRoom, hhmm, type Pkg } from "@/components/daycare";
import { Card, errorText, field, Notice, Pill, primary, secondary, Table, useFormat } from "@/components/kit";
import { api } from "@/lib/api";
import type { Student } from "@/lib/models";

type Kid = { id: string; student_no: string; first_name_en: string; last_name_en: string | null; first_name_ar: string | null; last_name_ar: string | null };
type Unplaced = { student_service_id: string; student: Kid; class: string | null; plan: "MONTHLY" | "YEARLY"; amount: string; start_date: string | null };
type Pick = { on: boolean; package_id: string; room_id: string; weekdays: number[]; start_date: string };
type Row = { enrolment_id: string; student: Kid; class: string | null; package: { id: string; name_en: string; name_ar: string | null } | null; room: { id: string; name_en: string; name_ar: string | null } | null; drop_off: string | null; pick_up: string | null; status: string | null; check_in_at: string | null; check_out_at: string | null; picked_up_by: string | null };

const kidName = (f: ReturnType<typeof useFormat>, k?: Kid | null) => k ? f.name(`${k.first_name_en} ${k.last_name_en ?? ""}`.trim(), k.first_name_ar ? `${k.first_name_ar} ${k.last_name_ar ?? ""}`.trim() : null) : "";

/** Give daycare places to children who already pay a daycare fee. */
export function GivePlaces({ schoolId, onDone }: { schoolId: string; onDone: () => void }) {
  const { t, locale } = useSession();
  const c = t.m.care;
  const d = t.m.daycare;
  const f = useFormat();
  const [rows, setRows] = useState<Unplaced[] | null>(null);
  const [pkgs, setPkgs] = useState<Pkg[] | null>(null);
  const [rooms, setRooms] = useState<DaycareRoom[] | null>(null);
  const [picks, setPicks] = useState<Record<string, Pick>>({});
  const [n, setN] = useState(0);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  useEffect(() => {
    api<{ data: Unplaced[] }>(`/daycare/unplaced?school_id=${schoolId}`).then((r) => setRows(r.data)).catch(() => setRows([]));
    api<{ data: Pkg[] }>(`/daycare/packages?school_id=${schoolId}`).then((r) => setPkgs(r.data.filter((p) => p.is_active))).catch(() => setPkgs([]));
    api<{ data: DaycareRoom[] }>(`/daycare/rooms?school_id=${schoolId}`).then((r) => setRooms(r.data)).catch(() => setRooms([]));
  }, [schoolId, n]);

  const pick = (id: string): Pick => picks[id] ?? { on: true, package_id: "", room_id: rooms?.length === 1 ? rooms[0].id : "", weekdays: [], start_date: f.today };
  const set = (id: string, v: Partial<Pick>) => setPicks({ ...picks, [id]: { ...pick(id), ...v } });
  const pkgOf = (id: string) => pkgs?.find((p) => p.id === id);
  const chosen = (rows ?? []).filter((r) => pick(r.student_service_id).on);
  const ready = chosen.length > 0 && chosen.every((r) => {
    const p = pick(r.student_service_id);
    const pk = pkgOf(p.package_id);
    return pk && p.room_id && (pk.billing !== "MONTHLY" || !pk.days_per_week || pk.days_per_week >= 5 || p.weekdays.length === pk.days_per_week);
  });

  const save = () => {
    setBusy(true);
    setError(null);
    const items = chosen.map((r) => {
      const p = pick(r.student_service_id);
      const pk = pkgOf(p.package_id);
      return { student_service_id: r.student_service_id, package_id: p.package_id, room_id: p.room_id, start_date: p.start_date, weekdays: pk?.days_per_week && pk.days_per_week < 5 ? p.weekdays : [] };
    });
    api<{ data: { placed: number } }>("/daycare/places", { method: "POST", body: JSON.stringify({ items }) })
      .then((r) => { setNotice(c.placed.replace("{n}", String(r.data.placed))); setPicks({}); setN((x) => x + 1); onDone(); })
      .catch((e) => setError(errorText(e, t.m.common.failed)))
      .finally(() => setBusy(false));
  };

  if (!rows || !pkgs || !rooms) return <p className="text-sm text-[#8a88a6]">{t.loading}</p>;
  return (
    <div className="flex flex-col gap-3">
      <div><h2 className="text-base font-semibold">{c.placeTitle}</h2><p className="text-sm text-[#6b6985]">{c.placeLead}</p></div>
      <Notice error={error} message={notice} />
      {rows.length === 0 ? <Card><p className="text-sm text-[#6b6985]">{c.placeNone}</p></Card> : (
        <>
          {pkgs.length === 0 && <Card tone="orange"><p className="text-sm">{c.needPackages}</p></Card>}
          {rooms.length === 0 && <Card tone="orange"><p className="text-sm">{c.needRoom}</p><Link href={`/${locale}/facility?tab=rooms`} className={`${secondary} mt-2 w-fit`}>{c.openRooms}</Link></Card>}
          <Table
            rows={rows}
            rowKey={(r) => r.student_service_id}
            empty={c.placeNone}
            columns={[
              { label: "", cell: (r) => <input type="checkbox" aria-label={kidName(f, r.student)} checked={pick(r.student_service_id).on} onChange={(e) => set(r.student_service_id, { on: e.target.checked })} /> },
              { label: c.child, cell: (r) => <span><bdi className="font-semibold">{kidName(f, r.student)}</bdi><span className="block text-xs text-[#8a88a6]" dir="ltr">{r.student.student_no}</span></span> },
              { label: c.classCol, cell: (r) => r.class ?? "" },
              { label: c.feeNow, cell: (r) => <span className="tabular-nums">{f.money(r.amount)} <span className="text-xs text-[#8a88a6]">/ {c.plan[r.plan]}</span></span> },
              { label: c.package, cell: (r) => {
                const p = pick(r.student_service_id);
                const pk = pkgOf(p.package_id);
                const differs = pk && pk.billing === "MONTHLY" && r.plan === "MONTHLY" && Number(pk.price) !== Number(r.amount);
                return (
                  <div className="flex min-w-[220px] flex-col gap-1.5">
                    <select aria-label={c.package} value={p.package_id} onChange={(e) => set(r.student_service_id, { package_id: e.target.value, weekdays: [] })} className={`${field} h-9`}>
                      <option value="">{c.pick}</option>
                      {pkgs.map((x) => <option key={x.id} value={x.id}>{f.name(x.name_en, x.name_ar)} · {hhmm(x.start_time)}–{hhmm(x.end_time)}</option>)}
                    </select>
                    {pk?.billing === "MONTHLY" && pk.days_per_week && pk.days_per_week < 5 && (
                      <div className="flex flex-wrap gap-1">
                        {d.weekdays.map((w, i) => {
                          const on = p.weekdays.includes(i + 1);
                          return <button key={w} type="button" aria-pressed={on} onClick={() => set(r.student_service_id, { weekdays: on ? p.weekdays.filter((x) => x !== i + 1) : [...p.weekdays, i + 1].sort() })} className={`h-7 rounded-lg border px-2 text-xs font-semibold ${on ? "border-brand bg-brand text-white" : "border-[#e4e3ee] bg-white text-[#6b6985]"}`}>{w}</button>;
                        })}
                      </div>
                    )}
                    {differs && <span className="text-xs text-[#c85a26]">{c.differs.replace("{price}", f.money(pk.price)).replace("{fee}", f.money(r.amount))}</span>}
                  </div>
                );
              } },
              { label: c.room, cell: (r) => (
                <select aria-label={c.room} value={pick(r.student_service_id).room_id} onChange={(e) => set(r.student_service_id, { room_id: e.target.value })} className={`${field} h-9 min-w-[140px]`}>
                  <option value="">{c.pick}</option>
                  {rooms.map((x) => <option key={x.id} value={x.id}>{f.name(x.name_en, x.name_ar)}</option>)}
                </select>
              ) },
              { label: c.start, cell: (r) => <input type="date" aria-label={c.start} value={pick(r.student_service_id).start_date} onChange={(e) => set(r.student_service_id, { start_date: e.target.value })} className={`${field} h-9`} /> },
            ]}
          />
          {!ready && chosen.length > 0 && <p className="text-xs text-[#8a88a6]">{c.pickAll}</p>}
          <button type="button" disabled={busy || !ready} onClick={save} className={`${primary} w-fit`}>{chosen.length === 1 ? c.placeOne : c.placeButton.replace("{n}", String(chosen.length))}</button>
        </>
      )}
    </div>
  );
}

/** Today's daycare register, with check-in and check-out to an authorised person. */
export function DaycareToday({ schoolId }: { schoolId: string }) {
  const { t, can } = useSession();
  const c = t.m.care;
  const f = useFormat();
  const [rows, setRows] = useState<Row[] | null>(null);
  const [n, setN] = useState(0);
  const [pickup, setPickup] = useState<{ row: Row; student: Student | null } | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  useEffect(() => {
    api<{ data: Row[] }>(`/daycare/today?school_id=${schoolId}`).then((r) => setRows(r.data)).catch(() => setRows([]));
  }, [schoolId, n]);

  const run = (p: Promise<unknown>, msg: string) => {
    setBusy(true);
    setError(null);
    p.then(() => { setNotice(msg); setPickup(null); setN((x) => x + 1); }).catch((e) => setError(errorText(e, t.m.common.failed))).finally(() => setBusy(false));
  };
  const openPickup = (row: Row) => {
    setPickup({ row, student: null });
    api<{ data: Student }>(`/students/${row.student.id}`).then((r) => setPickup({ row, student: r.data })).catch((e) => { setPickup(null); setError(errorText(e, t.m.common.failed)); });
  };
  const canIn = can("attendance.student.create");
  const canOut = can("attendance.student.update");
  const pickers = pickup?.student ? [...(pickup.student.guardians ?? []).filter((g) => g.can_pickup), ...(pickup.student.emergency_contacts ?? []).filter((x) => x.can_pickup)] : [];

  return (
    <div className="flex flex-col gap-3">
      <div><h2 className="text-base font-semibold">{c.todayTitle}</h2><p className="text-sm text-[#6b6985]">{c.todayLead}</p></div>
      <Notice error={error} message={notice} />
      <Table
        rows={rows}
        rowKey={(r) => r.enrolment_id}
        empty={c.todayNone}
        columns={[
          { label: c.child, cell: (r) => <bdi className="font-semibold">{kidName(f, r.student)}</bdi> },
          { label: c.comingFrom, cell: (r) => r.class ?? "" },
          { label: c.package, cell: (r) => <span>{f.name(r.package?.name_en, r.package?.name_ar)}<span className="block text-xs text-[#8a88a6]" dir="ltr">{hhmm(r.drop_off)} – {hhmm(r.pick_up)}</span></span> },
          { label: c.in, cell: (r) => r.check_in_at ? <Pill label={f.time(r.check_in_at)} tone="green" /> : r.status === "ABSENT" ? <Pill label={c.absent} tone="grey" /> : canIn ? <button type="button" disabled={busy} onClick={() => run(api("/attendance/check-in", { method: "POST", body: JSON.stringify({ student_id: r.student.id }) }), c.checkedIn)} className={secondary}>{c.checkIn}</button> : "" },
          { label: c.out, cell: (r) => r.check_out_at ? <span className="text-[13px]"><Pill label={f.time(r.check_out_at)} tone="grey" />{r.picked_up_by && <span className="block text-xs text-[#8a88a6]">{c.collectedBy} <bdi>{r.picked_up_by}</bdi></span>}</span> : r.check_in_at && canOut ? <button type="button" disabled={busy} onClick={() => openPickup(r)} className={secondary}>{c.checkOut}</button> : "" },
        ]}
      />
      {pickup && (
        <Card title={`${c.pickPerson} · ${kidName(f, pickup.row.student)}`}>
          {!pickup.student ? <p className="text-sm text-[#8a88a6]">{t.loading}</p> : pickers.length === 0 ? <p className="text-sm text-[#c0264a]">{c.noPickups}</p> : (
            <div className="flex flex-col gap-2">
              {(pickup.student.guardians ?? []).filter((g) => g.can_pickup).map((g) => (
                <button key={g.id} type="button" disabled={busy} onClick={() => run(api("/attendance/check-out", { method: "POST", body: JSON.stringify({ student_id: pickup.row.student.id, guardian_id: g.guardian_id }) }), c.checkedOut)} className="flex items-center gap-2 rounded-xl border border-[#ecebf3] bg-white px-3 py-2.5 text-start text-sm">
                  <bdi className="flex-1 font-medium">{`${g.guardian?.first_name_en ?? ""} ${g.guardian?.last_name_en ?? ""}`}</bdi>
                  <span className="text-xs text-[#8a88a6]">{t.m.common.relations[g.relation] ?? g.relation}</span>
                </button>
              ))}
              {(pickup.student.emergency_contacts ?? []).filter((x) => x.can_pickup).map((x) => (
                <button key={x.id} type="button" disabled={busy} onClick={() => run(api("/attendance/check-out", { method: "POST", body: JSON.stringify({ student_id: pickup.row.student.id, emergency_contact_id: x.id }) }), c.checkedOut)} className="flex items-center gap-2 rounded-xl border border-[#ecebf3] bg-white px-3 py-2.5 text-start text-sm">
                  <bdi className="flex-1 font-medium">{x.name}</bdi>
                  <span className="text-xs text-[#8a88a6]">{x.relation}</span>
                </button>
              ))}
            </div>
          )}
          <button type="button" onClick={() => setPickup(null)} className="mt-2 text-sm text-[#6b6985]">{t.cancel}</button>
        </Card>
      )}
    </div>
  );
}
