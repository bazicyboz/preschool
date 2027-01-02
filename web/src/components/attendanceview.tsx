"use client";

import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { Chips, errorText, field, Label, Notice, secondary, Table, useFormat } from "@/components/kit";
import { api, download } from "@/lib/api";
import { classesPath, type ClassSection, pickablePrograms, type Program, programsPath, useLookup } from "@/lib/lookups";

type Line = { date: string; student_no: string; name: string; class: string; status: string; status_code: string; vacation: string | null; in: string | null; out: string | null; collected_by: string | null; reason: string | null };
const KEY = "attendance.daily";

/** Attendance over any dates, by class, program or status, with totals and an Excel or PDF copy of what is shown. */
export function AttendanceView() {
  const { t, locale } = useSession();
  const v = t.m.attView;
  const at = t.m.attendance;
  const f = useFormat();
  const classes = useLookup<ClassSection>(classesPath);
  const programs = useLookup<Program>(programsPath);
  const monthStart = `${f.today.slice(0, 8)}01`;
  const [q, setQ] = useState({ from: monthStart, to: f.today, class_section_id: "", program_id: "", status: "" });
  const [search, setSearch] = useState("");
  const [rows, setRows] = useState<Line[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  const params = () => Object.fromEntries(Object.entries(q).filter(([, x]) => x));
  useEffect(() => {
    const p = new URLSearchParams(Object.fromEntries(Object.entries(q).filter(([, x]) => x)));
    api<{ data: { rows: Line[] } }>(`/reports/${KEY}?${p}`).then((r) => { setRows(r.data.rows); setError(null); }).catch((e) => { setRows([]); setError(errorText(e, t.m.common.failed)); });
  }, [q, locale, t.m.common.failed]);

  const shown = (rows ?? []).filter((r) => !search || `${r.name} ${r.student_no}`.toLowerCase().includes(search.toLowerCase()));
  const count = (code: string) => shown.filter((r) => r.status_code === code).length;
  const totals: [string, number][] = [
    [v.days, shown.length],
    [at.statuses.PRESENT, count("PRESENT") + count("HALF_DAY")],
    [at.statuses.LATE, count("LATE")],
    [at.statuses.ABSENT, count("ABSENT")],
    [v.vacation, shown.filter((r) => r.vacation).length],
  ];

  const exportAs = (format: "xlsx" | "pdf") => {
    setError(null);
    setNotice(null);
    api<{ data: { id: string; status: string } }>(`/reports/${KEY}/exports`, { method: "POST", body: JSON.stringify({ format, ...params() }) })
      .then((r) => (r.data.status === "DONE" ? download(`/exports/${r.data.id}/download`, `attendance.${format}`) : setNotice(v.preparing)))
      .catch((e) => setError(errorText(e, t.m.common.failed)));
  };

  return (
    <div className="flex flex-col gap-3">
      <div className="flex flex-wrap items-end gap-2.5">
        <Label text={v.from}><input type="date" value={q.from} max={q.to} onChange={(e) => setQ({ ...q, from: e.target.value })} className={`${field} w-auto`} /></Label>
        <Label text={v.to}><input type="date" value={q.to} min={q.from} max={f.today} onChange={(e) => setQ({ ...q, to: e.target.value })} className={`${field} w-auto`} /></Label>
        <Label text={t.m.common.program}>
          <select value={q.program_id} onChange={(e) => setQ({ ...q, program_id: e.target.value, class_section_id: "" })} className={`${field} w-auto`}>
            <option value="">{t.m.common.all}</option>
            {pickablePrograms(programs, q.program_id).map((p) => <option key={p.id} value={p.id}>{f.name(p.name_en, p.name_ar)}</option>)}
          </select>
        </Label>
        <Label text={t.m.common.class}>
          <select value={q.class_section_id} onChange={(e) => setQ({ ...q, class_section_id: e.target.value })} className={`${field} w-auto`}>
            <option value="">{t.m.common.all}</option>
            {classes.filter((c) => !q.program_id || c.program_id === q.program_id).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
          </select>
        </Label>
        <Label text={v.child}><input type="search" value={search} onChange={(e) => setSearch(e.target.value)} placeholder={v.childHint} className={`${field} w-48`} /></Label>
        <div className="ms-auto flex gap-2">
          <button type="button" onClick={() => exportAs("xlsx")} className={secondary}>{v.excel}</button>
          <button type="button" onClick={() => exportAs("pdf")} className={secondary}>{v.pdf}</button>
        </div>
      </div>
      <Chips value={q.status} onChange={(s) => setQ({ ...q, status: s })} options={[{ value: "", label: t.m.common.all }, ...["PRESENT", "LATE", "ABSENT", "EXCUSED", "HALF_DAY", "ON_LEAVE"].map((s) => ({ value: s, label: at.statuses[s] })), { value: "VACATION", label: v.vacation }]} />
      <Notice error={error} message={notice} />
      <div className="grid grid-cols-2 gap-3 md:grid-cols-5">
        {totals.map(([label, n]) => <div key={label} className="rounded-2xl border border-[#eceaf5] bg-white p-3"><div className="text-xl font-bold tabular-nums">{rows ? n : "…"}</div><div className="text-xs text-[#6b6985]">{label}</div></div>)}
      </div>
      {search && <p className="text-xs text-[#8a88a6]">{v.searchNote}</p>}
      <Table
        rows={rows ? shown : null}
        rowKey={(r) => `${r.date}-${r.student_no}`}
        empty={v.none}
        columns={[
          { label: t.m.common.date, cell: (r) => f.date(r.date) },
          { label: v.child, cell: (r) => <span><bdi className="font-semibold">{r.name}</bdi><span className="block text-xs text-[#8a88a6]" dir="ltr">{r.student_no}</span></span> },
          { label: t.m.common.class, cell: (r) => r.class },
          { label: t.m.common.status, cell: (r) => <span>{r.status}{r.vacation && <span className="block text-xs text-[#1f5fc0]">{v.vacation}</span>}</span> },
          { label: v.in, cell: (r) => <span dir="ltr">{r.in ?? ""}</span> },
          { label: v.out, cell: (r) => <span dir="ltr">{r.out ?? ""}</span> },
          { label: v.collectedBy, cell: (r) => <bdi>{r.collected_by ?? ""}</bdi> },
          { label: v.reason, cell: (r) => r.reason ?? "" },
        ]}
      />
    </div>
  );
}
