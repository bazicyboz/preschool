"use client";

import Link from "next/link";
import { useState } from "react";
import { useSession } from "@/components/AppProviders";
import { errorText, field, Label, Notice, PageHeader, Pill, primary, quiet, secondary, useFormat } from "@/components/kit";
import { api, fetchBlob } from "@/lib/api";
import { useLookup, type Year } from "@/lib/lookups";

type Row = { row: number; status: "READY" | "JOINS_FAMILY" | "DUPLICATE" | "ERROR"; errors: string[]; note: string | null; child: string; child_ar: string | null; class: string; parent: string; parent_mobile: string | null };
type Check = { token: string; summary: { total: number; ready: number; duplicate: number; error: number }; unreadable: boolean; rows: Row[] };
const TONE = { READY: "green", JOINS_FAMILY: "blue", DUPLICATE: "orange", ERROR: "red" } as const;

export default function StudentImportPage() {
  const { t, locale, can } = useSession();
  const x = t.m.studentImport;
  const f = useFormat();
  const years = useLookup<Year>("/academic-years");
  const [yearId, setYearId] = useState("");
  const [check, setCheck] = useState<Check | null>(null);
  const [done, setDone] = useState<{ students: number; families: number } | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const year = yearId || years.find((y) => y.is_current)?.id || years[0]?.id || "";
  if (!can("students.student.create")) return <p className="text-sm text-[#6b6985]">{t.m.common.noAccess}</p>;

  const template = () => fetchBlob(`/students/import/template?academic_year_id=${year}`).then((b) => save(b, "students-import-template.xlsx")).catch((e) => setError(errorText(e, t.m.common.failed)));
  const upload = (file: File) => {
    setBusy(true);
    setError(null);
    const body = new FormData();
    body.append("academic_year_id", year);
    body.append("file", file);
    api<{ data: Check }>("/students/import/check", { method: "POST", body })
      .then((r) => (r.data.unreadable ? setError(x.unreadable) : setCheck(r.data)))
      .catch((e) => setError(errorText(e, t.m.common.failed)))
      .finally(() => setBusy(false));
  };
  const run = () => {
    if (!check) return;
    setBusy(true);
    setError(null);
    api<{ data: { students: number; families: number } }>("/students/import/run", { method: "POST", body: JSON.stringify({ token: check.token }) })
      .then((r) => { setDone(r.data); setCheck(null); })
      .catch((e) => setError(errorText(e, t.m.common.failed)))
      .finally(() => setBusy(false));
  };
  const message = (r: Row) => {
    if (r.status === "ERROR") return r.errors.map((e) => x.errors[e] ?? e).join(" ");
    if (r.status === "DUPLICATE") return r.note?.startsWith("row ") ? x.dupRow.replace("{row}", `${x.row} ${r.note.slice(4)}`) : x.dupOf.replace("{no}", r.note ?? "");
    if (r.status === "JOINS_FAMILY") return r.note === "existing" ? x.joinsExisting : x.joinsRow.replace("{row}", `${x.row} ${r.note?.slice(4) ?? ""}`);
    return "";
  };
  const skipped = () => {
    if (!check) return;
    const lines = [[x.row, x.child, x.cls, x.parent, x.check].join(","), ...check.rows.filter((r) => r.status === "ERROR" || r.status === "DUPLICATE").map((r) => [r.row, r.child, r.class, r.parent, message(r)].map((c) => `"${String(c).replace(/"/g, '""')}"`).join(","))];
    save(new Blob(["\ufeff" + lines.join("\n")], { type: "text/csv" }), "skipped-rows.csv");
  };
  const at = done ? 3 : check ? 2 : 0;

  return (
    <div>
      <PageHeader title={x.title} lead={x.lead} back={{ href: "/students", label: t.m.students.title }} />
      <ol className="mb-5 flex flex-wrap gap-2">
        {x.steps.map((label, i) => (
          <li key={label} className={`flex items-center gap-2 rounded-full px-3.5 py-2 text-[13px] font-semibold ${i === at ? "bg-[#f1effe] text-[#5a4bd6]" : "bg-[#f7f6fc] text-[#6b6985]"}`}>
            <span className={`flex size-[22px] items-center justify-center rounded-full text-xs ${i < at ? "bg-[#e8f7f4] text-[#177a70]" : i === at ? "bg-brand text-white" : "bg-white text-[#8a88a6]"}`}>{i < at ? "✓" : i + 1}</span>{label}
          </li>
        ))}
      </ol>
      <div className="mb-3"><Notice error={error} /></div>

      {!check && !done && (
        years.length === 0 ? <p className="text-sm text-[#6b6985]">{x.noYear}</p> : (
          <div className="flex flex-wrap gap-4">
            <section className="min-w-0 flex-1 basis-[320px] rounded-[18px] border border-[#eceaf5] bg-white p-5">
              <h2 className="mb-1.5 text-[17px] font-semibold">{x.templateTitle}</h2>
              <p className="mb-3 text-sm leading-relaxed text-[#6b6985]">{x.templateLead}</p>
              <ul className="mb-4 list-disc ps-5 text-[13px] leading-7 text-[#3b3957]">{x.columns.map(([g, c]) => <li key={g}><strong>{g}:</strong> {c}</li>)}</ul>
              <Label text={x.year}><select value={year} onChange={(e) => setYearId(e.target.value)} className={field}>{years.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}</select></Label>
              <button type="button" onClick={template} disabled={!year} className={`${secondary} mt-3`}>{x.download}</button>
            </section>
            <section className="flex min-w-0 flex-1 basis-[320px] flex-col items-center justify-center gap-3 rounded-[18px] border-2 border-dashed border-[#d9d5f5] bg-[#fbfaff] p-5 text-center">
              <span className="flex size-14 items-center justify-center rounded-2xl bg-[#e8f7f4] text-sm font-bold text-[#177a70]">XLSX</span>
              <h2 className="text-[17px] font-semibold">{x.uploadTitle}</h2>
              <p className="text-[13px] text-[#6b6985]">{x.uploadLead}</p>
              <label className={`${primary} cursor-pointer ${busy ? "pointer-events-none opacity-60" : ""}`}>
                {busy ? x.checking : x.choose}
                <input type="file" accept=".xlsx,.xls,.csv" className="sr-only" disabled={busy || !year} onChange={(e) => { const file = e.target.files?.[0]; if (file) upload(file); e.target.value = ""; }} />
              </label>
            </section>
          </div>
        )
      )}

      {check && (
        <div>
          <div className="mb-4 grid grid-cols-2 gap-3 md:grid-cols-4">
            {([["total", "border-[#eceaf5] bg-white text-[#1f1d3a]"], ["ready", "border-[#bfe7df] bg-[#f6fcfa] text-[#177a70]"], ["duplicate", "border-[#ffd8cc] bg-[#fff8f4] text-[#c85a26]"], ["error", "border-[#f6c7d2] bg-[#fffafb] text-[#c0264a]"]] as const).map(([k, cls]) => (
              <div key={k} className={`rounded-2xl border p-3.5 ${cls}`}><div className="text-2xl font-bold tabular-nums">{check.summary[k]}</div><div className="text-xs text-[#6b6985]">{x.tiles[k]}</div></div>
            ))}
          </div>
          <div className="overflow-x-auto rounded-[18px] border border-[#eceaf5] bg-white">
            <table className="w-full min-w-[760px] text-sm">
              <thead className="bg-[#f7f6fc] text-xs text-[#8a88a6]"><tr>{[x.row, x.child, x.cls, x.parent, x.check].map((h) => <th key={h} className="px-4 py-2.5 text-start font-semibold">{h}</th>)}</tr></thead>
              <tbody>
                {check.rows.map((r) => (
                  <tr key={r.row} className={`border-t border-[#f0eff6] ${r.status === "ERROR" ? "bg-[#fffafb]" : ""}`}>
                    <td className="px-4 py-3 text-[#8a88a6] tabular-nums">{r.row}</td>
                    <td className="px-4 py-3 font-semibold"><bdi>{f.name(r.child, r.child_ar)}</bdi></td>
                    <td className="px-4 py-3"><bdi>{r.class || "–"}</bdi></td>
                    <td className="px-4 py-3"><bdi>{r.parent || "–"}</bdi>{r.parent_mobile && <span dir="ltr" className="block text-xs text-[#8a88a6]">{r.parent_mobile}</span>}</td>
                    <td className="px-4 py-3"><Pill label={x.statuses[r.status]} tone={TONE[r.status]} />{message(r) && <p className={`mt-1 text-xs ${r.status === "ERROR" ? "text-[#c0264a]" : "text-[#6b6985]"}`}>{message(r)}</p>}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <div className="mt-4 flex flex-wrap items-center gap-2.5">
            <button type="button" onClick={run} disabled={busy || check.summary.ready === 0} className={primary}>{x.importN.replace("{n}", String(check.summary.ready))}</button>
            <button type="button" onClick={() => setCheck(null)} className={secondary}>{x.fix}</button>
            {check.summary.error + check.summary.duplicate > 0 && <button type="button" onClick={skipped} className={quiet}>{x.downloadSkipped}</button>}
            <span className="text-[13px] text-[#6b6985]">{x.skipNote}</span>
          </div>
        </div>
      )}

      {done && (
        <section className="rounded-[18px] border border-[#bfe7df] bg-[#f6fcfa] p-6">
          <h2 className="mb-2 text-[19px] font-semibold text-[#177a70]">{x.doneTitle.replace("{n}", String(done.students))}</h2>
          <p className="mb-4 text-sm text-[#3b3957]">{x.doneLead.replace("{f}", String(done.families))}</p>
          <div className="flex flex-wrap gap-2.5">
            <Link href={`/${locale}/students`} className={primary}>{x.toStudents}</Link>
            <button type="button" onClick={() => setDone(null)} className={secondary}>{x.another}</button>
          </div>
        </section>
      )}
    </div>
  );
}

function save(blob: Blob, name: string) {
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download = name;
  a.click();
  setTimeout(() => URL.revokeObjectURL(url), 30000);
}
