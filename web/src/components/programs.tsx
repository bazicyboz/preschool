"use client";

import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { AddButton, Drawer, errorText, field, Label, Notice, Pill, primary, quiet, secondary, Table, useFormat } from "@/components/kit";
import { api } from "@/lib/api";

type ProgramRow = { id: string; code: string; name_en: string; name_ar: string | null; min_age_months: number | null; max_age_months: number | null; age_cutoff_date: string | null; sequence: number; is_active: boolean; classes_count: number; applications_count: number };

/** Classes › Programs: the nursery's programs, their ages and order, with how many classes and applications use each. */
export function ProgramsTab() {
  const { t, can } = useSession();
  const p = t.m.programs;
  const f = useFormat();
  const [rows, setRows] = useState<ProgramRow[] | null>(null);
  const [editing, setEditing] = useState<ProgramRow | "new" | null>(null);
  const [reload, setReload] = useState(0);
  const [error, setError] = useState<string | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const remove = (r: ProgramRow) => {
    if (!window.confirm(p.deleteConfirm.replace("{name}", f.name(r.name_en, r.name_ar)))) return;
    setError(null);
    setMessage(null);
    api(`/programs/${r.id}`, { method: "DELETE" }).then(() => { setMessage(p.deleted.replace("{name}", f.name(r.name_en, r.name_ar))); setReload((n) => n + 1); }).catch((e) => setError(errorText(e, t.m.common.failed)));
  };
  const turnOff = (r: ProgramRow) => {
    setError(null);
    setMessage(null);
    api(`/programs/${r.id}`, { method: "PATCH", body: JSON.stringify({ is_active: false }) }).then(() => setReload((n) => n + 1)).catch((e) => setError(errorText(e, t.m.common.failed)));
  };
  useEffect(() => {
    api<{ data: ProgramRow[] }>("/programs").then((r) => setRows(r.data)).catch(() => setRows([]));
  }, [reload]);
  const ages = (r: ProgramRow) => {
    const y = (n: number) => (n % 12 === 0 ? p.years.replace("{n}", String(n / 12)) : p.months.replace("{n}", String(n)));
    if (r.min_age_months === null && r.max_age_months === null) return "";
    if (r.max_age_months === null) return p.from.replace("{a}", y(r.min_age_months ?? 0));
    return `${y(r.min_age_months ?? 0)} – ${y(r.max_age_months)}`;
  };
  return (
    <div>
      {can("academics.program.create") && <div className="mb-3 flex justify-end"><AddButton label={p.add} onClick={() => setEditing("new")} /></div>}
      <div className="mb-3"><Notice error={error} message={message} /></div>
      <Table<ProgramRow>
        rows={rows}
        rowKey={(r) => r.id}
        empty={p.none}
        onRow={can("academics.program.update") ? (r) => setEditing(r) : undefined}
        columns={[
          { label: p.order, cell: (r) => <span className="tabular-nums text-[#8a88a6]">{r.sequence}</span> },
          { label: p.name, cell: (r) => <div><span className="font-semibold">{f.name(r.name_en, r.name_ar)}</span><div className="text-xs text-[#8a88a6]" dir="ltr">{r.code}</div></div> },
          { label: p.ages, cell: (r) => ages(r) },
          { label: p.classes, className: "text-end", cell: (r) => <span className="tabular-nums">{r.classes_count}</span> },
          { label: p.applications, className: "text-end", cell: (r) => <span className="tabular-nums">{r.applications_count}</span> },
          { label: t.m.common.status, cell: (r) => <Pill label={r.is_active ? p.on : p.off} tone={r.is_active ? "green" : "grey"} /> },
          { label: "", className: "text-end", cell: (r) => {
            const used = r.classes_count + r.applications_count > 0;
            if (!used && can("academics.program.delete")) return <button type="button" onClick={(e) => { e.stopPropagation(); remove(r); }} className="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-[#c0264a] hover:bg-[#fdecef]">{p.delete}</button>;
            if (used && r.is_active && can("academics.program.update")) return <button type="button" title={p.inUseHint} onClick={(e) => { e.stopPropagation(); turnOff(r); }} className="rounded-lg px-2.5 py-1.5 text-xs font-semibold text-[#5d5b78] hover:bg-[#f4f4f9]">{p.turnOff}</button>;
            return used ? <span title={p.inUseHint} className="text-xs text-[#8a88a6]">{p.inUseShort}</span> : null;
          } },
        ]}
      />
      <p className="mt-2 text-xs text-[#8a88a6]">{p.usedBy}</p>
      {editing && <ProgramForm row={editing === "new" ? null : editing} next={(rows ?? []).reduce((m, r) => Math.max(m, r.sequence), 0) + 1} onClose={() => setEditing(null)} onSaved={() => { setEditing(null); setReload((n) => n + 1); }} />}
    </div>
  );
}

function ProgramForm({ row, next, onClose, onSaved }: { row: ProgramRow | null; next: number; onClose: () => void; onSaved: () => void }) {
  const { t, can } = useSession();
  const p = t.m.programs;
  const [v, setV] = useState({
    name_en: row?.name_en ?? "", name_ar: row?.name_ar ?? "", code: row?.code ?? "",
    min: row?.min_age_months?.toString() ?? "", max: row?.max_age_months?.toString() ?? "", cutoff: row?.age_cutoff_date ?? "",
    sequence: String(row?.sequence ?? next), is_active: row?.is_active ?? true,
  });
  const [error, setError] = useState<string | null>(null);
  const num = (s: string) => (s.trim() === "" ? null : Number(s));
  const code = v.code || v.name_en.toUpperCase().replace(/[^A-Z0-9]+/g, " ").trim().slice(0, 20);
  const save = () => {
    setError(null);
    const body = { name_en: v.name_en, name_ar: v.name_ar || null, code, min_age_months: num(v.min), max_age_months: num(v.max), age_cutoff_date: v.cutoff || null, sequence: num(v.sequence) ?? 0, is_active: v.is_active };
    api(row ? `/programs/${row.id}` : "/programs", { method: row ? "PATCH" : "POST", body: JSON.stringify(body) }).then(onSaved).catch((e) => setError(errorText(e, t.m.common.failed)));
  };
  const remove = () => {
    if (!row || !window.confirm(p.deleteConfirm.replace("{name}", row.name_en))) return;
    api(`/programs/${row.id}`, { method: "DELETE" }).then(onSaved).catch((e) => setError(errorText(e, t.m.common.failed)));
  };
  const used = row ? row.classes_count + row.applications_count > 0 : false;
  return (
    <Drawer title={row ? p.editTitle.replace("{name}", row.name_en) : p.add} onClose={onClose}>
      <Label text={p.nameEn}><input value={v.name_en} onChange={(e) => setV({ ...v, name_en: e.target.value })} placeholder="Tiny Buds" className={field} /></Label>
      <Label text={p.nameAr}><input dir="rtl" value={v.name_ar} onChange={(e) => setV({ ...v, name_ar: e.target.value })} className={field} /></Label>
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={p.code}><input dir="ltr" value={v.code} placeholder={code} onChange={(e) => setV({ ...v, code: e.target.value.toUpperCase() })} className={field} /></Label>
        <Label text={p.order}><input dir="ltr" inputMode="numeric" value={v.sequence} onChange={(e) => setV({ ...v, sequence: e.target.value.replace(/\D/g, "") })} className={field} /></Label>
        <Label text={p.ageFrom}><input dir="ltr" inputMode="numeric" value={v.min} onChange={(e) => setV({ ...v, min: e.target.value.replace(/\D/g, "") })} placeholder="18" className={field} /></Label>
        <Label text={p.ageTo}><input dir="ltr" inputMode="numeric" value={v.max} onChange={(e) => setV({ ...v, max: e.target.value.replace(/\D/g, "") })} placeholder="36" className={field} /></Label>
      </div>
      <p className="text-xs text-[#6b6985]">{p.ageHint}</p>
      <Label text={p.cutoff}><input dir="ltr" value={v.cutoff} onChange={(e) => setV({ ...v, cutoff: e.target.value })} placeholder="08-31" className={field} /></Label>
      <p className="text-xs text-[#6b6985]">{p.cutoffHint}</p>
      <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={v.is_active} onChange={(e) => setV({ ...v, is_active: e.target.checked })} className="accent-[#6c5ce7]" />{p.activeLabel}</label>
      {row && <p className="text-xs text-[#6b6985]">{p.inUse.replace("{c}", String(row.classes_count)).replace("{a}", String(row.applications_count))}{used ? ` ${p.inUseHint}` : ""}</p>}
      <p className="text-xs text-[#6b6985]">{p.feeNote}</p>
      <Notice error={error} />
      <div className="flex flex-wrap gap-2">
        <button type="button" onClick={save} disabled={!v.name_en.trim() || !code || (v.cutoff !== "" && !/^\d{2}-\d{2}$/.test(v.cutoff))} className={primary}>{t.m.common.save}</button>
        <button type="button" onClick={onClose} className={quiet}>{t.cancel}</button>
        {row && can("academics.program.delete") && !used && <button type="button" onClick={remove} className={`${secondary} text-[#c0264a]`}>{p.delete}</button>}
        {row && can("academics.program.delete") && used && <button type="button" disabled title={p.inUseHint} className={`${secondary} opacity-50`}>{p.delete}</button>}
      </div>
    </Drawer>
  );
}
