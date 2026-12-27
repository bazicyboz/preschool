"use client";

import { useCallback, useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { errorText, Notice, PageHeader, Pill, primary, secondary, textarea, useFormat } from "@/components/kit";
import { api } from "@/lib/api";
import { type Trip, TRIP_TONE } from "@/lib/models";

export default function DriverPage() {
  const { t, can } = useSession();
  const m = t.m;
  const d = m.driver;
  const [trips, setTrips] = useState<Trip[] | null>(null);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback(() => api<{ data: Trip[] }>("/driver/trips/today").then((r) => setTrips(r.data)).catch((e) => { setTrips([]); setError(errorText(e, d.notDriver)); }), [d.notDriver]);
  useEffect(() => { load(); }, [load]);

  if (!can("transport.trip.read")) return <p className="text-sm text-[#6b6985]">{m.common.noAccess}</p>;

  return (
    <div className="mx-auto max-w-3xl">
      <PageHeader title={d.title} lead={d.lead} />
      <div className="mb-3"><Notice error={error} /></div>
      {trips === null && <p className="text-sm text-[#8a88a6]">{t.loading}</p>}
      {trips?.length === 0 && !error && <p className="rounded-[14px] bg-[#f7f6fc] p-4 text-sm text-[#6b6985]">{d.noTrips}</p>}
      <div className="flex flex-col gap-5">
        {trips?.map((trip) => <TripCard key={trip.id} trip={trip} onChanged={load} />)}
      </div>
    </div>
  );
}

function TripCard({ trip, onChanged }: { trip: Trip; onChanged: () => void }) {
  const { t, can } = useSession();
  const m = t.m;
  const d = m.driver;
  const f = useFormat();
  const [busy, setBusy] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const [incident, setIncident] = useState("");
  const [reporting, setReporting] = useState(false);
  const canAct = can("transport.trip.update");
  const live = trip.status === "IN_PROGRESS";
  const last: Record<string, string> = {};
  for (const e of trip.events) if (e.student_id) last[e.student_id] = e.type;

  const post = (path: string, body: object, key: string, done?: string) => {
    setBusy(key);
    setError(null);
    setMessage(null);
    api(path, { method: "POST", body: JSON.stringify(body) })
      .then(() => { if (done) setMessage(done); onChanged(); })
      .catch((e) => setError(errorText(e, m.common.failed)))
      .finally(() => setBusy(""));
  };
  const mark = (studentId: string, stopId: string | undefined, type: string) => post(`/trips/${trip.id}/events`, { type, student_id: studentId, stop_id: stopId ?? null }, `${studentId}${type}`);
  const pickup = trip.direction === "PICKUP";

  return (
    <section className="rounded-2xl border border-[#f0eff6] p-4">
      <div className="mb-3 flex flex-wrap items-center gap-2">
        <h2 className="flex-1 text-lg font-semibold"><bdi>{`${trip.route.code} · ${m.transport.directions[trip.direction]}`}</bdi></h2>
        <Pill label={d.statuses[trip.status] ?? trip.status} tone={TRIP_TONE[trip.status]} />
      </div>
      {canAct && trip.status === "SCHEDULED" && <button type="button" disabled={busy === "start"} onClick={() => post(`/trips/${trip.id}/start`, {}, "start")} className={`${primary} mb-3 w-full`}>{d.start}</button>}
      <ul className="flex flex-col gap-2">
        {trip.riders.map((r) => {
          if (!r.student) return null;
          const state = last[r.student.id];
          const time = pickup ? r.stop?.pickup_time : r.stop?.drop_time;
          return (
            <li key={r.student.id} className="rounded-xl bg-[#f7f6fc] p-3">
              <div className="flex flex-wrap items-center gap-2">
                <div className="flex-1">
                  <bdi className="font-semibold">{f.name(`${r.student.first_name_en} ${r.student.last_name_en ?? ""}`, r.student.first_name_ar)}</bdi>
                  <div className="text-xs text-[#8a88a6]"><bdi>{r.stop?.sequence}. {r.stop?.name}</bdi>{time && <span dir="ltr"> · {time}</span>}</div>
                </div>
                {state === "BOARDED" && <Pill label={d.boarded} tone="blue" />}
                {state === "DROPPED" && <Pill label={d.dropped} tone="green" />}
                {state === "ABSENT" && <Pill label={d.absent} tone="grey" />}
                {r.guardian_phone && <a href={`tel:${r.guardian_phone}`} className="text-sm font-semibold text-brand">{d.call}</a>}
              </div>
              {canAct && live && (
                <div className="mt-2 grid grid-cols-3 gap-1.5">
                  <button type="button" disabled={!!busy || state === "BOARDED" || state === "DROPPED"} onClick={() => mark(r.student!.id, r.stop?.id, "BOARDED")} className={`${secondary} h-11`}>{d.boarded}</button>
                  <button type="button" disabled={!!busy || state !== "BOARDED"} onClick={() => mark(r.student!.id, r.stop?.id, "DROPPED")} className={`${secondary} h-11`}>{d.dropped}</button>
                  <button type="button" disabled={!!busy || !!state} onClick={() => mark(r.student!.id, r.stop?.id, "ABSENT")} className="inline-flex h-11 items-center justify-center rounded-xl bg-white px-3 text-sm font-semibold text-[#6b6985] disabled:opacity-50">{d.absent}</button>
                </div>
              )}
            </li>
          );
        })}
      </ul>
      {canAct && live && (
        <div className="mt-3 flex flex-col gap-2">
          {reporting ? (
            <>
              <label className="flex flex-col gap-1.5 text-xs text-[#6b6985]">{d.incidentNote}<textarea value={incident} onChange={(e) => setIncident(e.target.value)} className={textarea} /></label>
              <button type="button" disabled={!incident.trim() || busy === "incident"} onClick={() => { post(`/trips/${trip.id}/events`, { type: "INCIDENT", note: incident }, "incident", d.sent); setIncident(""); setReporting(false); }} className={secondary}>{d.send}</button>
            </>
          ) : <button type="button" onClick={() => setReporting(true)} className="text-start text-sm font-semibold text-[#c85a26]">{d.incident}</button>}
          <button type="button" disabled={busy === "end"} onClick={() => post(`/trips/${trip.id}/end`, {}, "end")} className={primary}>{d.end}</button>
        </div>
      )}
      <div className="mt-2"><Notice error={error} message={message} /></div>
    </section>
  );
}
