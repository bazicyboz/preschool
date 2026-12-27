"use client";

import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { AddButton, Card, Drawer, errorText, field, Label, Notice, PageHeader, Pill, primary, secondary, Table, Tabs, useFormat } from "@/components/kit";
import { fill, Picker } from "@/components/pickers";
import { Expiry } from "@/components/staff";
import { api } from "@/lib/api";
import { useLookup, type Year } from "@/lib/lookups";
import type { Rider, Route, StaffMember, Student, Vehicle } from "@/lib/models";

export default function TransportPage() {
  const { t, can } = useSession();
  const m = t.m;
  const tr = m.transport;
  const [tab, setTab] = useState<"routes" | "vehicles">("routes");
  const [routes, setRoutes] = useState<Route[] | null>(null);
  const [vehicles, setVehicles] = useState<Vehicle[] | null>(null);
  const [panel, setPanel] = useState<"" | "route" | "vehicle" | "assign">("");
  const [open, setOpen] = useState<Route | null>(null);
  const [reload, setReload] = useState(0);
  const [message, setMessage] = useState<string | null>(null);

  useEffect(() => {
    api<{ data: Route[] }>("/routes").then((r) => setRoutes(r.data)).catch(() => setRoutes([]));
    api<{ data: Vehicle[] }>("/vehicles").then((r) => setVehicles(r.data)).catch(() => setVehicles([]));
  }, [reload]);

  if (!can("transport.route.read")) return <p className="text-sm text-[#6b6985]">{m.common.noAccess}</p>;
  const person = (p?: { first_name_en: string; last_name_en: string | null } | null) => (p ? `${p.first_name_en} ${p.last_name_en ?? ""}`.trim() : "");

  return (
    <div>
      <PageHeader
        title={tr.title}
        lead={tr.lead}
        action={
          <div className="flex flex-wrap gap-2">
            {can("transport.route.update") && <button type="button" onClick={() => setPanel("assign")} className={secondary}>{tr.assign}</button>}
            {can("transport.route.create") && <AddButton label={tab === "routes" ? tr.newRoute : tr.newVehicle} onClick={() => setPanel(tab === "routes" ? "route" : "vehicle")} />}
          </div>
        }
      />
      <Tabs value={tab} onChange={setTab} tabs={[{ value: "routes", label: tr.routes }, { value: "vehicles", label: tr.vehicles }]} />
      <div className="mb-3"><Notice message={message} /></div>
      {tab === "routes" ? (
        routes === null ? <p className="text-sm text-[#8a88a6]">{t.loading}</p>
          : routes.length === 0 ? <p className="rounded-[14px] bg-[#f7f6fc] p-4 text-sm text-[#6b6985]">{tr.noRoutes}</p>
          : (
            <div className="grid gap-4 md:grid-cols-2">
              {routes.map((r) => (
                <button key={r.id} type="button" onClick={() => setOpen(r)} className="block w-full self-start text-start">
                  <Card title={r.name} action={<Pill label={r.code} tone={r.is_active ? "purple" : "grey"} />}>
                    <dl className="mb-3 grid grid-cols-2 gap-2 text-sm">
                      <div><dt className="text-xs text-[#8a88a6]">{tr.vehicle}</dt><dd dir="ltr" className="text-start">{r.vehicle?.plate_no ?? "—"}</dd></div>
                      <div><dt className="text-xs text-[#8a88a6]">{tr.driver}</dt><dd><bdi>{person(r.driver) || "—"}</bdi></dd></div>
                    </dl>
                    <ol className="flex flex-col gap-1 text-[13px]">
                      {r.stops.map((s) => (
                        <li key={s.id} className="flex items-center gap-2">
                          <span className="flex size-5 items-center justify-center rounded-full bg-[#f1effe] text-[11px] font-semibold text-brand">{s.sequence}</span>
                          <bdi className="flex-1">{s.name}</bdi>
                          <span className="tabular-nums text-xs text-[#8a88a6]" dir="ltr">{[s.pickup_time, s.drop_time].filter(Boolean).join(" · ")}</span>
                        </li>
                      ))}
                    </ol>
                  </Card>
                </button>
              ))}
            </div>
          )
      ) : (
        <Table rows={vehicles} rowKey={(r) => r.id} empty={tr.noVehicles} columns={[
          { label: tr.plate, cell: (r) => <span dir="ltr" className="font-semibold">{r.plate_no}</span> },
          { label: tr.model, cell: (r) => <bdi>{r.model}</bdi> },
          { label: tr.capacity, cell: (r) => r.capacity },
          { label: tr.registration, cell: (r) => <Expiry date={r.registration_expiry} /> },
          { label: tr.insurance, cell: (r) => <Expiry date={r.insurance_expiry} /> },
        ]} />
      )}
      {open && <Manifest route={open} onClose={() => setOpen(null)} />}
      {panel === "vehicle" && <AddVehicle onClose={() => setPanel("")} onSaved={() => { setPanel(""); setReload((n) => n + 1); }} />}
      {panel === "route" && <AddRoute vehicles={vehicles ?? []} onClose={() => setPanel("")} onSaved={() => { setPanel(""); setReload((n) => n + 1); }} />}
      {panel === "assign" && <Assign routes={routes ?? []} onClose={() => setPanel("")} onSaved={() => { setPanel(""); setMessage(tr.assigned); setReload((n) => n + 1); }} />}
    </div>
  );
}

function Manifest({ route, onClose }: { route: Route; onClose: () => void }) {
  const { t } = useSession();
  const tr = t.m.transport;
  const f = useFormat();
  const [riders, setRiders] = useState<Rider[] | null>(null);
  useEffect(() => {
    api<{ data: Rider[] }>(`/routes/${route.id}/students`).then((r) => setRiders(r.data)).catch(() => setRiders([]));
  }, [route.id]);
  return (
    <Drawer title={`${route.code} · ${route.name}`} onClose={onClose}>
      {route.vehicle && <p className="text-sm text-[#6b6985]">{fill(tr.seatsUsed, { n: riders?.length ?? "…", cap: route.vehicle.capacity })}</p>}
      <h3 className="text-sm font-semibold">{tr.riders}</h3>
      {riders === null && <p className="text-sm text-[#8a88a6]">{t.loading}</p>}
      {riders?.length === 0 && <p className="text-sm text-[#6b6985]">{tr.noRiders}</p>}
      <ul className="flex flex-col gap-1.5">
        {riders?.map((r, i) => (
          <li key={r.student?.id ?? i} className="rounded-xl bg-white px-3 py-2 text-[13px]">
            <div className="flex items-center gap-2">
              <bdi className="flex-1 font-semibold">{r.student ? f.name(`${r.student.first_name_en} ${r.student.last_name_en ?? ""}`, r.student.first_name_ar) : ""}</bdi>
              <Pill label={tr.directions[r.direction]} tone="blue" />
            </div>
            <div className="mt-0.5 flex items-center gap-2 text-xs text-[#8a88a6]">
              <bdi className="flex-1">{r.stop?.sequence}. {r.stop?.name}</bdi>
              {r.guardian_phone && <a href={`tel:${r.guardian_phone}`} dir="ltr" className="text-brand">{r.guardian_phone}</a>}
            </div>
          </li>
        ))}
      </ul>
    </Drawer>
  );
}

function AddVehicle({ onClose, onSaved }: { onClose: () => void; onSaved: () => void }) {
  const { t, me } = useSession();
  const m = t.m;
  const tr = m.transport;
  const [form, setForm] = useState({ school_id: me?.schools[0]?.id ?? "", plate_no: "", model: "", capacity: "", registration_expiry: "", insurance_expiry: "" });
  const [error, setError] = useState<string | null>(null);
  const set = (k: keyof typeof form, v: string) => setForm((x) => ({ ...x, [k]: v }));
  const save = () => {
    setError(null);
    const body = { ...Object.fromEntries(Object.entries(form).map(([k, v]) => [k, v === "" ? null : v])), capacity: Number(form.capacity) };
    api("/vehicles", { method: "POST", body: JSON.stringify(body) }).then(onSaved).catch((e) => setError(errorText(e, m.common.failed)));
  };
  return (
    <Drawer title={tr.newVehicle} onClose={onClose}>
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={tr.plate}><input dir="ltr" value={form.plate_no} onChange={(e) => set("plate_no", e.target.value)} className={field} /></Label>
        <Label text={tr.capacity}><input inputMode="numeric" dir="ltr" value={form.capacity} onChange={(e) => set("capacity", e.target.value)} className={field} /></Label>
        <Label text={tr.model} className="col-span-2"><input value={form.model} onChange={(e) => set("model", e.target.value)} className={field} /></Label>
        <Label text={tr.registration}><input type="date" value={form.registration_expiry} onChange={(e) => set("registration_expiry", e.target.value)} className={field} /></Label>
        <Label text={tr.insurance}><input type="date" value={form.insurance_expiry} onChange={(e) => set("insurance_expiry", e.target.value)} className={field} /></Label>
      </div>
      <Notice error={error} />
      <button type="button" onClick={save} disabled={!form.plate_no || !form.capacity} className={primary}>{m.common.save}</button>
    </Drawer>
  );
}

function AddRoute({ vehicles, onClose, onSaved }: { vehicles: Vehicle[]; onClose: () => void; onSaved: () => void }) {
  const { t, me } = useSession();
  const m = t.m;
  const tr = m.transport;
  const [form, setForm] = useState({ school_id: me?.schools[0]?.id ?? "", code: "", name: "", vehicle_id: "", driver_id: "", supervisor_id: "" });
  const [stops, setStops] = useState<{ name: string; pickup_time: string; drop_time: string }[]>([{ name: "", pickup_time: "", drop_time: "" }]);
  const [error, setError] = useState<string | null>(null);
  const set = (k: keyof typeof form, v: string) => setForm((x) => ({ ...x, [k]: v }));
  const setStop = (i: number, k: "name" | "pickup_time" | "drop_time", v: string) => setStops((rows) => rows.map((r, j) => (j === i ? { ...r, [k]: v } : r)));
  const save = () => {
    setError(null);
    const body = { ...Object.fromEntries(Object.entries(form).map(([k, v]) => [k, v === "" ? null : v])), stops: stops.map((s) => ({ name: s.name, pickup_time: s.pickup_time || null, drop_time: s.drop_time || null })) };
    api("/routes", { method: "POST", body: JSON.stringify(body) }).then(onSaved).catch((e) => setError(errorText(e, m.common.failed)));
  };
  const staffPick = (key: "driver_id" | "supervisor_id", label: string) => (
    <Picker<StaffMember>
      label={label}
      placeholder={m.staff.search}
      path="/staff?filter[status]=ACTIVE"
      value={form[key]}
      onPick={(s) => set(key, s.id)}
      render={(s) => <><bdi className="flex-1">{`${s.first_name_en} ${s.last_name_en ?? ""}`}</bdi><span className="text-xs text-[#8a88a6]"><bdi>{s.designation}</bdi></span></>}
    />
  );
  return (
    <Drawer title={tr.newRoute} onClose={onClose}>
      <div className="grid grid-cols-[110px_1fr] gap-2.5">
        <Label text={tr.code}><input dir="ltr" value={form.code} onChange={(e) => set("code", e.target.value)} className={field} /></Label>
        <Label text={tr.name}><input value={form.name} onChange={(e) => set("name", e.target.value)} className={field} /></Label>
      </div>
      <Label text={tr.vehicle}>
        <select value={form.vehicle_id} onChange={(e) => set("vehicle_id", e.target.value)} className={field}>
          <option value="">{m.common.none}</option>
          {vehicles.filter((v) => v.school_id === form.school_id).map((v) => <option key={v.id} value={v.id}>{`${v.plate_no} (${v.capacity})`}</option>)}
        </select>
      </Label>
      {staffPick("driver_id", tr.driver)}
      {staffPick("supervisor_id", tr.supervisor)}
      <h3 className="text-sm font-semibold">{tr.stops}</h3>
      {stops.map((s, i) => (
        <div key={i} className="grid grid-cols-2 gap-2 rounded-xl bg-white p-2.5">
          <Label text={`${tr.stop} ${i + 1}`} className="col-span-2"><input value={s.name} onChange={(e) => setStop(i, "name", e.target.value)} className={field} /></Label>
          <Label text={tr.pickupTime}><input type="time" value={s.pickup_time} onChange={(e) => setStop(i, "pickup_time", e.target.value)} className={field} /></Label>
          <Label text={tr.dropTime}><input type="time" value={s.drop_time} onChange={(e) => setStop(i, "drop_time", e.target.value)} className={field} /></Label>
          {stops.length > 1 && <button type="button" onClick={() => setStops(stops.filter((_, j) => j !== i))} className="text-start text-xs text-[#c0264a]">{m.common.remove}</button>}
        </div>
      ))}
      <button type="button" onClick={() => setStops([...stops, { name: "", pickup_time: "", drop_time: "" }])} className={secondary}>{tr.addStop}</button>
      <Notice error={error} />
      <button type="button" onClick={save} disabled={!form.code || !form.name || stops.some((s) => !s.name)} className={primary}>{m.common.save}</button>
    </Drawer>
  );
}

function Assign({ routes, onClose, onSaved }: { routes: Route[]; onClose: () => void; onSaved: () => void }) {
  const { t } = useSession();
  const m = t.m;
  const tr = m.transport;
  const f = useFormat();
  const years = useLookup<Year>("/academic-years");
  const [studentId, setStudentId] = useState("");
  const [form, setForm] = useState({ route_id: routes[0]?.id ?? "", stop_id: "", direction: "BOTH", start_date: f.today });
  const [error, setError] = useState<string | null>(null);
  const route = routes.find((r) => r.id === form.route_id);
  const yearId = years.find((y) => y.is_current)?.id ?? years[0]?.id ?? "";
  const save = () => {
    setError(null);
    api(`/students/${studentId}/transport`, { method: "PUT", body: JSON.stringify({ ...form, stop_id: form.stop_id || route?.stops[0]?.id, academic_year_id: yearId }) })
      .then(onSaved)
      .catch((e) => setError(errorText(e, m.common.failed)));
  };
  return (
    <Drawer title={tr.assign} onClose={onClose}>
      <Picker<Student>
        label={m.fees.student}
        placeholder={m.students.search}
        path="/students?filter[status]=ACTIVE"
        value={studentId}
        onPick={(s) => setStudentId(s.id)}
        render={(s) => <><bdi className="flex-1">{f.name(`${s.first_name_en} ${s.last_name_en ?? ""}`, s.first_name_ar)}</bdi><span className="text-xs text-[#8a88a6]">{s.active_enrollment?.class_section?.name}</span></>}
      />
      <Label text={tr.routes}>
        <select value={form.route_id} onChange={(e) => setForm({ ...form, route_id: e.target.value, stop_id: "" })} className={field}>
          {routes.map((r) => <option key={r.id} value={r.id}>{`${r.code} · ${r.name}`}</option>)}
        </select>
      </Label>
      <Label text={tr.stop}>
        <select value={form.stop_id || route?.stops[0]?.id || ""} onChange={(e) => setForm({ ...form, stop_id: e.target.value })} className={field}>
          {route?.stops.map((s) => <option key={s.id} value={s.id}>{`${s.sequence}. ${s.name}`}</option>)}
        </select>
      </Label>
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={tr.direction}>
          <select value={form.direction} onChange={(e) => setForm({ ...form, direction: e.target.value })} className={field}>
            {Object.keys(tr.directions).map((k) => <option key={k} value={k}>{tr.directions[k]}</option>)}
          </select>
        </Label>
        <Label text={tr.startDate}><input type="date" value={form.start_date} onChange={(e) => setForm({ ...form, start_date: e.target.value })} className={field} /></Label>
      </div>
      <Notice error={error} />
      <button type="button" onClick={save} disabled={!studentId || !route || !yearId} className={primary}>{m.common.save}</button>
    </Drawer>
  );
}
