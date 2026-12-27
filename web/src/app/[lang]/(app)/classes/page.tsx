"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { AddButton, Drawer, errorText, field, Label, Notice, PageHeader, Pill, primary, Table, useFormat } from "@/components/kit";
import { api, type Paginated } from "@/lib/api";
import { type ClassSection, type Program, useLookup, type Year } from "@/lib/lookups";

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
  const [reload, setReload] = useState(0);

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
      <PageHeader title={c.title} lead={c.lead} action={can("academics.class.create") ? <AddButton label={`${m.common.add} ${m.common.class.toLowerCase()}`} onClick={() => setAdding(true)} /> : undefined} />
      <Table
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
      />
      {open && (
        <Drawer title={open.name} onClose={() => setOpen(null)}>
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
    </div>
  );
}

function AddClass({ onClose, onAdded }: { onClose: () => void; onAdded: () => void }) {
  const { t, me } = useSession();
  const m = t.m;
  const f = useFormat();
  const programs = useLookup<Program>("/programs");
  const years = useLookup<Year>("/academic-years?sort=-start_date");
  const [form, setForm] = useState({ school_id: me?.schools[0]?.id ?? "", academic_year_id: "", program_id: "", name: "", room: "", capacity: "20", session_type: "FULL_DAY" });
  const [error, setError] = useState<string | null>(null);
  const year = form.academic_year_id || years.find((y) => y.is_current)?.id || years[0]?.id || "";
  const save = () => {
    setError(null);
    api("/class-sections", { method: "POST", body: JSON.stringify({ ...form, academic_year_id: year, capacity: Number(form.capacity), room: form.room || null }) })
      .then(onAdded)
      .catch((e) => setError(errorText(e, t.m.common.failed)));
  };
  return (
    <Drawer title={`${m.common.add} ${m.common.class.toLowerCase()}`} onClose={onClose}>
      <Label text={m.common.name}><input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} placeholder="FS1 A" className={field} /></Label>
      {(me?.schools.length ?? 0) > 1 && (
        <Label text={m.common.branch}>
          <select value={form.school_id} onChange={(e) => setForm({ ...form, school_id: e.target.value })} className={field}>
            {me!.schools.map((s) => <option key={s.id} value={s.id}>{f.name(s.name_en, s.name_ar)}</option>)}
          </select>
        </Label>
      )}
      <Label text={m.common.year}>
        <select value={year} onChange={(e) => setForm({ ...form, academic_year_id: e.target.value })} className={field}>
          {years.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}
        </select>
      </Label>
      <Label text={m.common.program}>
        <select value={form.program_id} onChange={(e) => setForm({ ...form, program_id: e.target.value })} className={field}>
          <option value="">{m.common.choose}</option>
          {programs.map((p) => <option key={p.id} value={p.id}>{f.name(p.name_en, p.name_ar)}</option>)}
        </select>
      </Label>
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={m.classes.capacity}><input type="number" min={1} max={200} value={form.capacity} onChange={(e) => setForm({ ...form, capacity: e.target.value })} className={field} /></Label>
        <Label text={m.classes.room}><input value={form.room} onChange={(e) => setForm({ ...form, room: e.target.value })} className={field} /></Label>
      </div>
      <Notice error={error} />
      <button type="button" onClick={save} disabled={!form.name || !form.program_id || !year} className={primary}>{m.common.save}</button>
    </Drawer>
  );
}
