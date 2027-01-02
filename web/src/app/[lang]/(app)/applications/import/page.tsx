"use client";

import Link from "next/link";
import { useState } from "react";
import { useSession } from "@/components/AppProviders";
import { errorText, field, Label, Notice, PageHeader, Pill, primary, quiet, secondary, useFormat } from "@/components/kit";
import { api, fetchBlob } from "@/lib/api";
import { pickablePrograms, type Program, useLookup, type Year } from "@/lib/lookups";

type Row = { row: number; status: "SUBMITTED" | "DRAFT" | "SKIPPED"; missing: string[]; left_out: string[]; note: string | null; child: string; dob: string | null; class: string; parent: string };
type Check = { token: string; error: string | null; summary: Record<"total" | "submitted" | "draft" | "skipped", number>; classes: { value: string; rows: number; program_id: string | null }[]; rows: Row[] };
const TONE = { SUBMITTED: "green", DRAFT: "orange", SKIPPED: "red" } as const;

export default function ApplicationImportPage() {
  const { t, locale, can, me } = useSession();
  const x = t.m.appImport;
  const f = useFormat();
  const years = useLookup<Year>("/academic-years?sort=-start_date");
  const programs = useLookup<Program>("/programs");
  const [yearId, setYearId] = useState("");
  const [file, setFile] = useState<File | null>(null);
  const [map, setMap] = useState<Record<string, string>>({});
  const [check, setCheck] = useState<Check | null>(null);
  const [done, setDone] = useState<{ submitted: number; draft: number; skipped: number } | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const year = yearId || years.find((y) => y.is_current)?.id || years[0]?.id || "";
  if (!can("admissions.application.create")) return <p className="text-sm text-[#6b6985]">{t.m.common.noAccess}</p>;

  const template = () => fetchBlob("/applications/import/template").then((b) => save(b, "applications-upload-template.xlsx")).catch((e) => setError(errorText(e, t.m.common.failed)));
  const send = (upload: File, classes: Record<string, string>) => {
    setBusy(true);
    setError(null);
    const body = new FormData();
    body.append("school_id", me?.schools[0]?.id ?? "");
    body.append("academic_year_id", year);
    body.append("file", upload);
    Object.entries(classes).forEach(([value, id]) => id && body.append(`classes[${value}]`, id));
    api<{ data: Check }>("/applications/import/check", { method: "POST", body })
      .then((r) => {
        if (r.data.error) {
          setError(r.data.error === "columns" ? x.columns : r.data.error === "too_many" ? x.tooMany : x.unreadable);
          setCheck(null);
        } else setCheck(r.data);
      })
      .catch((e) => setError(errorText(e, t.m.common.failed)))
      .finally(() => setBusy(false));
  };
  const run = () => {
    if (!check) return;
    setBusy(true);
    setError(null);
    api<{ data: { submitted: number; draft: number; skipped: number } }>("/applications/import/run", { method: "POST", body: JSON.stringify({ token: check.token }) })
      .then((r) => { setDone(r.data); setCheck(null); setFile(null); setMap({}); })
      .catch((e) => setError(errorText(e, t.m.common.failed)))
      .finally(() => setBusy(false));
  };
  const message = (r: Row) => {
    const cols = (c: string[]) => c.join(", ");
    const [kind, ref] = (r.note ?? "").split(":");
    if (r.status === "SKIPPED") {
      if (kind === "exists") return x.exists.replace("{no}", ref);
      if (kind === "imported") return x.imported.replace("{no}", ref);
      if (kind === "row") return x.dupRow.replace("{row}", ref);
      if (kind === "missing") return x.needs.replace("{cols}", cols(r.missing));
      return x.bad;
    }
    return [r.missing.length ? x.missing.replace("{cols}", cols(r.missing)) : "", r.left_out.length ? x.leftOut.replace("{cols}", cols(r.left_out)) : ""].filter(Boolean).join(" · ");
  };
  const skipped = () => {
    if (!check) return;
    const lines = [[x.row, x.child, x.dob, x.cls, x.outcome].join(","), ...check.rows.filter((r) => r.status === "SKIPPED").map((r) => [r.row, r.child, r.dob ?? "", r.class, message(r)].map((c) => `"${String(c).replace(/"/g, '""')}"`).join(","))];
    save(new Blob(["\ufeff" + lines.join("\n")], { type: "text/csv" }), "skipped-rows.csv");
  };
  const at = done ? 2 : check ? 1 : 0;
  const adding = check ? check.summary.submitted + check.summary.draft : 0;

  return (
    <div>
      <PageHeader title={x.title} lead={x.lead} back={{ href: "/applications", label: t.m.admissions.title }} />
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
              <ul className="mb-4 list-disc ps-5 text-[13px] leading-7 text-[#3b3957]">{x.rules.map(([g, c]) => <li key={g}><strong>{g}:</strong> {c}</li>)}</ul>
              <Label text={x.year}><select value={year} onChange={(e) => setYearId(e.target.value)} className={field}>{years.map((y) => <option key={y.id} value={y.id}>{y.name}</option>)}</select></Label>
              <button type="button" onClick={template} className={`${secondary} mt-3`}>{x.download}</button>
            </section>
            <section className="flex min-w-0 flex-1 basis-[320px] flex-col items-center justify-center gap-3 rounded-[18px] border-2 border-dashed border-[#d9d5f5] bg-[#fbfaff] p-5 text-center">
              <span className="flex size-14 items-center justify-center rounded-2xl bg-[#f1effe] text-sm font-bold text-[#5a4bd6]">CSV</span>
              <h2 className="text-[17px] font-semibold">{x.uploadTitle}</h2>
              <p className="text-[13px] text-[#6b6985]">{x.uploadLead}</p>
              <label className={`${primary} cursor-pointer ${busy ? "pointer-events-none opacity-60" : ""}`}>
                {busy ? x.checking : x.choose}
                <input type="file" accept=".csv,.xlsx,.xls" className="sr-only" disabled={busy || !year} onChange={(e) => { const picked = e.target.files?.[0]; if (picked) { setFile(picked); setMap({}); send(picked, {}); } e.target.value = ""; }} />
              </label>
            </section>
          </div>
        )
      )}

      {check && (
        <div>
          <div className="mb-4 grid grid-cols-2 gap-3 md:grid-cols-4">
            {([["total", "border-[#eceaf5] bg-white text-[#1f1d3a]"], ["submitted", "border-[#bfe7df] bg-[#f6fcfa] text-[#177a70]"], ["draft", "border-[#ffd8cc] bg-[#fff8f4] text-[#c85a26]"], ["skipped", "border-[#f6c7d2] bg-[#fffafb] text-[#c0264a]"]] as const).map(([k, cls]) => (
              <div key={k} className={`rounded-2xl border p-3.5 ${cls}`}><div className="text-2xl font-bold tabular-nums">{check.summary[k]}</div><div className="text-xs text-[#6b6985]">{x.tiles[k]}</div></div>
            ))}
          </div>
          {check.classes.length > 0 && (
            <section className="mb-4 rounded-[18px] border border-[#eceaf5] bg-white p-5">
              <h2 className="mb-1 text-[15px] font-semibold">{x.classesTitle}</h2>
              <p className="mb-3 text-[13px] text-[#6b6985]">{x.classesLead}</p>
              <div className="grid gap-2.5 sm:grid-cols-2">
                {check.classes.map((c) => (
                  <Label key={c.value} text={`${c.value} · ${x.rowsN.replace("{n}", String(c.rows))}`}>
                    <select value={map[c.value] ?? c.program_id ?? ""} disabled={busy} onChange={(e) => { const next = { ...map, [c.value]: e.target.value }; setMap(next); if (file) send(file, next); }} className={field}>
                      <option value="">{x.noMatch}</option>
                      {pickablePrograms(programs, map[c.value] ?? c.program_id).map((p) => <option key={p.id} value={p.id}>{f.name(p.name_en, p.name_ar)}</option>)}
                    </select>
                  </Label>
                ))}
              </div>
            </section>
          )}
          <div className="overflow-x-auto rounded-[18px] border border-[#eceaf5] bg-white">
            <table className="w-full min-w-[820px] text-sm">
              <thead className="bg-[#f7f6fc] text-xs text-[#8a88a6]"><tr>{[x.row, x.child, x.dob, x.cls, x.parent, x.outcome].map((h) => <th key={h} className="px-4 py-2.5 text-start font-semibold">{h}</th>)}</tr></thead>
              <tbody>
                {check.rows.map((r) => (
                  <tr key={r.row} className={`border-t border-[#f0eff6] ${r.status === "SKIPPED" ? "bg-[#fffafb]" : ""}`}>
                    <td className="px-4 py-3 text-[#8a88a6] tabular-nums">{r.row}</td>
                    <td className="px-4 py-3 font-semibold"><bdi>{r.child || "–"}</bdi></td>
                    <td className="px-4 py-3 tabular-nums">{r.dob && /^\d{4}-\d{2}-\d{2}$/.test(r.dob) ? f.date(r.dob) : (r.dob || "–")}</td>
                    <td className="px-4 py-3"><bdi>{r.class || "–"}</bdi></td>
                    <td className="px-4 py-3"><bdi>{r.parent || "–"}</bdi></td>
                    <td className="px-4 py-3"><Pill label={x.statuses[r.status]} tone={TONE[r.status]} />{message(r) && <p className={`mt-1 text-xs ${r.status === "SKIPPED" ? "text-[#c0264a]" : "text-[#6b6985]"}`}>{message(r)}</p>}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          <div className="mt-4 flex flex-wrap items-center gap-2.5">
            <button type="button" onClick={run} disabled={busy || adding === 0} className={primary}>{x.importN.replace("{n}", String(adding))}</button>
            <button type="button" onClick={() => { setCheck(null); setFile(null); setMap({}); }} className={secondary}>{x.back}</button>
            {check.summary.skipped > 0 && <button type="button" onClick={skipped} className={quiet}>{x.downloadSkipped}</button>}
          </div>
        </div>
      )}

      {done && (
        <section className="rounded-[18px] border border-[#bfe7df] bg-[#f6fcfa] p-6">
          <h2 className="mb-2 text-[19px] font-semibold text-[#177a70]">{x.doneTitle.replace("{n}", String(done.submitted + done.draft))}</h2>
          <p className="mb-4 text-sm text-[#3b3957]">{x.doneLead.replace("{s}", String(done.submitted)).replace("{d}", String(done.draft)).replace("{k}", String(done.skipped))}</p>
          <div className="flex flex-wrap gap-2.5">
            <Link href={`/${locale}/applications`} className={primary}>{x.toAdmissions}</Link>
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
