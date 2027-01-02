"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { AddButton, Drawer, errorText, field, Label, Notice, PageHeader, Pill, primary, quiet, secondary, Table, Tabs, useFormat } from "@/components/kit";
import { ProgramsTab } from "@/components/programs";
import { api, type Paginated } from "@/lib/api";
import { type ClassSection, pickablePrograms, type Program, useLookup, type Year } from "@/lib/lookups";

type RosterChild = { id: string; student_no: string; first_name_en: string; last_name_en: string | null; first_name_ar: string | null; date_of_birth: string; gender: string; allergies?: { id: string; allergen: string; severity: string }[] };

export default function ClassesPage() {
  const { t, can, locale } = useSession();
  const m = t.m;
  const c = m.classes;
  const f = useFormat();
  const [rows, setRows] = useState<ClassSection[] | null>(null);
  const [counts, setCounts] = useState<Record<string, number>>({});
  const [open, setOpen] = useState<ClassSection | null>(null);
  const [roster, setRoster] = useState<RosterChild[] | null>(null);
  const [adding, setAdding] = useState(false);
  const [editing, setEditing] = useState<ClassSection | null>(null);
  const [drawerError, setDrawerError] = useState<string | null>(null);
  const remove = (cls: ClassSection) => {
    if (!window.confirm(c.deleteConfirm.replace("{name}", cls.name))) return;
    setDrawerError(null);
    api(`/class-sections/${cls.id}`, { method: "DELETE" }).then(() => { setOpen(null); setReload((n) => n + 1); }).catch((e) => setDrawerError(errorText(e, m.common.failed)));
  };
  const [reload, setReload] = useState(0);
  const [tab, setTab] = useState<"classes" | "programs">("classes");

  useEffect(() => {
    api<Paginated<ClassSection>>("/class-sections?per_page=100&sort=name").then((r) => {
      setRows(r.data);
      // Places taken: one roster read per class keeps this page simple; schools have a handful of classes.
      r.data.forEach((cls) => api<{ data: RosterChild[] }>(`/class-sections/${cls.id}/roster`).then((x) => setCounts((prev) => ({ ...prev, [cls.id]: x.data.length }))).catch(() => undefined));
    }).catch(() => setRows([]));
  }, [reload]);

  useEffect(() => {
    if (!open) return;
    api<{ data: RosterChild[] }>(`/class-sections/${open.id}/roster`).then((r) => setRoster(r.data)).catch(() => setRoster([]));
  }, [open]);

  if (!can("academics.class.read")) return <p className="text-sm text-[#6b6985]">{m.common.noAccess}</p>;
  const teacherNames = (cls: ClassSection) => (cls.teachers ?? []).map((x) => x.staff ? `${x.staff.first_name_en} ${x.staff.last_name_en ?? ""}`.trim() : "").filter(Boolean).join(", ");

  return (
    <div>
      <PageHeader title={c.title} lead={c.lead} action={tab === "classes" && can("academics.class.create") ? <AddButton label={`${m.common.add} ${m.common.class.toLowerCase()}`} onClick={() => setAdding(true)} /> : undefined} />
      {can("academics.program.read") && <div className="mb-4"><Tabs<"classes" | "programs"> value={tab} onChange={setTab} tabs={[{ value: "classes", label: m.programs.classesTab }, { value: "programs", label: m.programs.tab }]} /></div>}
      {tab === "programs" ? <ProgramsTab /> : <Table
        rows={rows}
        rowKey={(r) => r.id}
        empty={c.noClasses}
        onRow={(r) => { setRoster(null); setOpen(r); }}
        columns={[
          { label: m.common.class, cell: (r) => <span className="font-semibold">{r.name}</span> },
          { label: m.common.program, cell: (r) => (r.program ? f.name(r.program.name_en, r.program.name_ar) : "") },
          { label: c.teachers, cell: (r) => <bdi>{teacherNames(r)}</bdi> },
          { label: c.capacity, cell: (r) => <span className="tabular-nums" dir="ltr">{counts[r.id] ?? "…"} / {r.capacity}</span> },
          { label: c.room, cell: (r) => r.room ?? "" },
          { label: m.common.status, cell: (r) => <Pill label={r.is_active ? t.users.status.ACTIVE : t.users.status.DISABLED} tone={r.is_active ? "green" : "grey"} /> },
        ]}
      />}
      {open && (
        <Drawer title={open.name} onClose={() => { setOpen(null); setDrawerError(null); }}>
          {(can("academics.class.update") || can("academics.class.delete")) && (
            <div className="flex gap-2">
              {can("academics.class.update") && <button type="button" onClick={() => { setEditing(open); setOpen(null); }} className={secondary}>{c.edit}</button>}
              {can("academics.class.delete") && <button type="button" onClick={() => remove(open)} className={`${quiet} text-[#c0264a]`}>{c.delete}</button>}
            </div>
          )}
          <Notice error={drawerError} />
          <p className="text-sm text-[#6b6985]">{c.roster} · <span dir="ltr">{roster?.length ?? "…"} / {open.capacity}</span></p>
          <ul className="flex flex-col gap-1.5">
            {roster?.map((child) => (
              <li key={child.id}>
                <Link href={`/${locale}/students/view?id=${child.id}`} className="flex items-center gap-2 rounded-xl bg-white px-3 py-2.5 text-sm hover:bg-[#f1effe]">
                  <bdi className="flex-1 font-medium">{f.name(`${child.first_name_en} ${child.last_name_en ?? ""}`.trim(), child.first_name_ar)}</bdi>
                  {(child.allergies ?? []).length > 0 && <Pill label={child.allergies!.map((a) => a.allergen).join(", ")} tone="red" />}
                </Link>
              </li>
            ))}
          </ul>
        </Drawer>
      )}
      {adding && <AddClass onClose={() => setAdding(false)} onAdded={() => { setAdding(false); setReload((n) => n + 1); }} />}
      {editing && <AddClass initial={editing} onClose={() => setEditing(null)} onAdded={() => { setEditing(null); setReload((n) => n + 1); }} />}
    </div>
  );
}

type StaffRow = { id: string; first_name_en: string; last_name_en: string | null };
type Fee = { service: string; ref_id: string; monthly: string | null; yearly: string | null };

function AddClass({ onClose, onAdded, initial }: { onClose: () => void; onAdded: () => void; initial?: ClassSection }) {
  const { t, me, can } = useSession();
  const m = t.m;
  const f = useFormat();
  const loaded = useLookup<Program>("/programs");
  const [added, setAdded] = useState<Program[]>([]);
  const programs = [...loaded, ...added.filter((a) => !loaded.some((p) => p.id === a.id))];
  const [newProgram, setNewProgram] = useState<{ code: string; name_en: string; name_ar: string; min_age_months: string; max_age_months: string } | null>(null);
  const years = useLookup<Year>("/academic-years?sort=-start_date");
  const [form, setForm] = useState(initial
    ? { school_id: initial.school_id, academic_year_id: initial.academic_year_id, program_id: initial.program_id, name: initial.name, room: initial.room ?? "", capacity: String(initial.capacity), session_type: initial.session_type ?? "FULL_DAY" }
    : { school_id: me?.schools[0]?.id ?? "", academic_year_id: "", program_id: "", name: "", room: "", capacity: "30", session_type: "FULL_DAY" });
  const [active, setActive] = useState(initial?.is_active ?? true);
  const staff = useLookup<StaffRow>(initial && can("academics.class.update") ? "/staff?filter[status]=ACTIVE&per_page=100" : null);
  const [teachers, setTeachers] = useState<string[]>((initial?.teachers ?? []).map((x) => x.staff_id));
  const [fee, setFee] = useState<{ monthly: string; yearly: string } | null>(null);
  const canFee = can("finance.fee_structure.update");
  const [error, setError] = useState<string | null>(null);
  const year = form.academic_year_id || years.find((y) => y.is_current)?.id || years[0]?.id || "";
  const addProgram = () => {
    if (!newProgram) return;
    setError(null);
    const num = (v: string) => (v === "" ? null : Number(v));
    api<{ data: Program }>("/programs", { method: "POST", body: JSON.stringify({ code: newProgram.code, name_en: newProgram.name_en, name_ar: newProgram.name_ar || null, min_age_months: num(newProgram.min_age_months), max_age_months: num(newProgram.max_age_months) }) })
      .then((r) => { setAdded((a) => [...a, r.data]); setForm((x) => ({ ...x, program_id: r.data.id })); setNewProgram(null); })
      .catch((e) => setError(errorText(e, t.m.common.failed)));
  };
  useEffect(() => {
    if (!initial || !canFee) return;
    api<{ data: { CLASS: Fee[] } }>(`/service-fees?school_id=${initial.school_id}&academic_year_id=${initial.academic_year_id}`)
      .then((r) => { const row = r.data.CLASS.find((x) => x.ref_id === initial.program_id); setFee({ monthly: row?.monthly ? String(Number(row.monthly)) : "", yearly: row?.yearly ? String(Number(row.yearly)) : "" }); })
      .catch(() => setFee(null));
  }, [initial, canFee]);
  const save = async () => {
    setError(null);
    try {
      if (!initial) {
        await api("/class-sections", { method: "POST", body: JSON.stringify({ ...form, academic_year_id: year, capacity: Number(form.capacity), room: form.room || null }) });
      } else {
        await api(`/class-sections/${initial.id}`, { method: "PATCH", body: JSON.stringify({ name: form.name, program_id: form.program_id, capacity: Number(form.capacity), room: form.room || null, session_type: form.session_type, is_active: active }) });
        await api(`/class-sections/${initial.id}/teachers`, { method: "PUT", body: JSON.stringify({ teachers: teachers.map((id, i) => ({ staff_id: id, role: i === 0 ? "LEAD" : "ASSISTANT" })) }) });
        if (fee && canFee) await api("/service-fees", { method: "PUT", body: JSON.stringify({ school_id: initial.school_id, academic_year_id: initial.academic_year_id, fees: [{ service: "CLASS", ref_id: form.program_id, monthly: fee.monthly || null, yearly: fee.yearly || null }] }) });
      }
      onAdded();
    } catch (e) {
      setError(errorText(e, t.m.common.failed));
    }
  };
  return (
    <Drawer title={initial ? m.classes.editTitle.replace("{name}", initial.name) : `${m.common.add} ${m.common.class.toLowerCase()}`} onClose={onClose}>
      <Label text={m.common.name}><input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} placeholder="FS1 A" className={field} /></Label>
      {!initial && (me?.schools.length ?? 0) > 1 && (
        <Label text={m.common.branch}>
          <select value={form.school_id} onChange={(e) => setForm({ ...form, school_id: e.target.value })} className={field}>
            {me!.schools.map((s) => <option key={s.id} value={s.id}>{f.name(s.name_en, s.name_ar)}</option>)}
          </select>
        </Label>
      )}
      {!initial && <Label text={m.common.year}>
        <select value={year} onChange={(e) => setForm({ ...form, academic_year_id: e.target.value })} className={field}>
          {years.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}
        </select>
      </Label>}
      <Label text={m.common.program}>
        <select value={newProgram ? "__new" : form.program_id} onChange={(e) => (e.target.value === "__new" ? setNewProgram({ code: "", name_en: "", name_ar: "", min_age_months: "", max_age_months: "" }) : (setNewProgram(null), setForm({ ...form, program_id: e.target.value })))} className={field}>
          <option value="">{m.common.choose}</option>
          {pickablePrograms(programs, initial?.program_id).map((p) => <option key={p.id} value={p.id}>{f.name(p.name_en, p.name_ar)}</option>)}
          {can("academics.program.create") && <option value="__new">+ {m.classes.newProgram}</option>}
        </select>
      </Label>
      {newProgram && (
        <div className="flex flex-col gap-2.5 rounded-2xl border border-[#d9d5f5] bg-[#fbfaff] p-3.5">
          <p className="text-[13px] font-semibold">{m.classes.newProgram}</p>
          <div className="grid grid-cols-2 gap-2.5">
            <Label text={m.classes.programNameEn}><input value={newProgram.name_en} onChange={(e) => setNewProgram({ ...newProgram, name_en: e.target.value })} placeholder="Foundation Stage 1" className={field} /></Label>
            <Label text={m.classes.programNameAr}><input dir="rtl" value={newProgram.name_ar} onChange={(e) => setNewProgram({ ...newProgram, name_ar: e.target.value })} className={field} /></Label>
            <Label text={m.classes.programCode}><input dir="ltr" value={newProgram.code} onChange={(e) => setNewProgram({ ...newProgram, code: e.target.value.toUpperCase() })} placeholder="FS1" className={field} /></Label>
            <span />
            <Label text={m.classes.ageFrom}><input type="number" min={0} max={120} value={newProgram.min_age_months} onChange={(e) => setNewProgram({ ...newProgram, min_age_months: e.target.value })} className={field} /></Label>
            <Label text={m.classes.ageTo}><input type="number" min={0} max={120} value={newProgram.max_age_months} onChange={(e) => setNewProgram({ ...newProgram, max_age_months: e.target.value })} className={field} /></Label>
          </div>
          <p className="text-xs text-[#6b6985]">{m.classes.programFeeNote}</p>
          <div className="flex gap-2">
            <button type="button" onClick={addProgram} disabled={!newProgram.code || !newProgram.name_en} className={secondary}>{m.classes.addProgram}</button>
            <button type="button" onClick={() => setNewProgram(null)} className={quiet}>{t.cancel}</button>
          </div>
        </div>
      )}
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={m.classes.capacity}><input type="number" min={1} max={200} value={form.capacity} onChange={(e) => setForm({ ...form, capacity: e.target.value })} className={field} /></Label>
        <Label text={m.classes.room}><input value={form.room} onChange={(e) => setForm({ ...form, room: e.target.value })} className={field} /></Label>
      </div>
      {initial && (
        <>
          <Label text={m.classes.teachers}>
            <select multiple value={teachers} onChange={(e) => setTeachers(Array.from(e.target.selectedOptions).map((o) => o.value))} className={`${field} h-32`}>
              {staff.map((p) => <option key={p.id} value={p.id}>{`${p.first_name_en} ${p.last_name_en ?? ""}`.trim()}</option>)}
            </select>
          </Label>
          <p className="-mt-1 text-xs text-[#8a88a6]">{m.classes.teachersHint}</p>
          {fee && (
            <div className="grid grid-cols-2 gap-2.5">
              <Label text={m.classes.feeMonthly}><input type="number" min={0} step="0.01" dir="ltr" value={fee.monthly} onChange={(e) => setFee({ ...fee, monthly: e.target.value })} className={field} /></Label>
              <Label text={m.classes.feeYearly}><input type="number" min={0} step="0.01" dir="ltr" value={fee.yearly} onChange={(e) => setFee({ ...fee, yearly: e.target.value })} className={field} /></Label>
            </div>
          )}
          {fee && <p className="-mt-1 text-xs text-[#8a88a6]">{m.classes.feeShared}</p>}
          <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={active} onChange={(e) => setActive(e.target.checked)} className="accent-[#6c5ce7]" />{m.classes.activeLabel}</label>
        </>
      )}
      <Notice error={error} />
      <button type="button" onClick={save} disabled={!form.name || !form.program_id || (!initial && !year)} className={primary}>{m.common.save}</button>
    </Drawer>
  );
}
