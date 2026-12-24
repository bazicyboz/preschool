"use client";

import { useCallback, useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { buttonClass, Field, inputClass } from "@/components/ui";
import { api, ApiError, download } from "@/lib/api";

type ReportInfo = { key: string; title: string; uses_period: boolean; filters: string[] };
type Column = { key: string; label: string; type: "text" | "int" | "money" | "percent" | "date" };
type ReportData = {
  key: string;
  title: string;
  subtitle: string;
  columns: Column[];
  rows: Record<string, string | number | null>[];
  row_count: number;
  truncated: boolean;
  totals: Record<string, number>;
};
type ExportJob = { id: string; report: string; format: string; status: string; row_count: number | null; created_at: string };

const today = () => new Date().toISOString().slice(0, 10);
const monthStart = () => today().slice(0, 8) + "01";

export default function ReportsPage() {
  const { t, locale, can } = useSession();
  const r = t.reports;
  const [reports, setReports] = useState<ReportInfo[]>([]);
  const [selected, setSelected] = useState<string>("");
  const [from, setFrom] = useState(monthStart);
  const [to, setTo] = useState(today);
  const [data, setData] = useState<ReportData | null>(null);
  const [exports, setExports] = useState<ExportJob[]>([]);
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const canExport = can("reports.report.export");

  const number = useCallback(
    (value: number, digits = 0) =>
      new Intl.NumberFormat(locale === "ar" ? "ar-AE-u-nu-latn" : "en-AE", { minimumFractionDigits: digits, maximumFractionDigits: digits }).format(value),
    [locale],
  );

  const loadExports = useCallback(() => {
    if (canExport) api<{ data: ExportJob[] }>("/exports").then((res) => setExports(res.data)).catch(() => undefined);
  }, [canExport]);

  useEffect(() => {
    api<{ data: ReportInfo[] }>("/reports")
      .then((res) => {
        setReports(res.data);
        setSelected((current) => current || res.data[0]?.key || "");
      })
      .catch((e: Error) => setError(e.message));
    loadExports();
  }, [loadExports]);

  // While an export is being prepared, check on it every 20 seconds.
  useEffect(() => {
    if (!exports.some((job) => job.status === "QUEUED" || job.status === "RUNNING")) return;
    const timer = setInterval(loadExports, 20000);
    return () => clearInterval(timer);
  }, [exports, loadExports]);

  const info = reports.find((report) => report.key === selected);
  const query = () => (info?.uses_period ? `?from=${from}&to=${to}` : "");

  const run = () => {
    if (!info) return;
    setBusy(true);
    setError(null);
    api<{ data: ReportData }>(`/reports/${info.key}${query()}`)
      .then((res) => setData(res.data))
      .catch((e) => setError(e instanceof ApiError ? e.message : String(e)))
      .finally(() => setBusy(false));
  };

  const exportAs = (format: "xlsx" | "csv" | "pdf") => {
    if (!info) return;
    setError(null);
    setNotice(null);
    api<{ data: ExportJob }>(`/reports/${info.key}/exports`, {
      method: "POST",
      body: JSON.stringify({ format, ...(info.uses_period ? { from, to } : {}) }),
    })
      .then((res) => {
        if (res.data.status === "DONE") return download(`/exports/${res.data.id}/download`, `${info.key}.${format}`);
        setNotice(r.preparing);
      })
      .catch((e) => setError(e instanceof ApiError ? e.message : String(e)))
      .finally(loadExports);
  };

  const cell = (value: string | number | null | undefined, type: Column["type"]) => {
    if (value === null || value === undefined || value === "") return "";
    if (type === "money") return number(Number(value), 2);
    if (type === "int") return number(Number(value));
    if (type === "percent") return `${number(Number(value), 1)}%`;
    return String(value);
  };

  const statusLabel: Record<string, string> = { DONE: r.ready, QUEUED: r.queued, RUNNING: r.queued, FAILED: r.failed, EXPIRED: r.expired };
  const titleOf = (key: string) => reports.find((report) => report.key === key)?.title ?? key;

  return (
    <section className="flex flex-col gap-6">
      <h1 className="text-2xl font-semibold">{r.title}</h1>

      <div className="flex flex-wrap items-end gap-3 rounded-xl border border-slate-200 bg-surface p-4">
        <Field label={r.choose}>
          <select className={inputClass} value={selected} onChange={(e) => { setSelected(e.target.value); setData(null); }}>
            {reports.map((report) => (
              <option key={report.key} value={report.key}>{report.title}</option>
            ))}
          </select>
        </Field>
        {info?.uses_period && (
          <>
            <Field label={r.from}>
              <input type="date" className={inputClass} value={from} max={to} onChange={(e) => setFrom(e.target.value)} dir="ltr" />
            </Field>
            <Field label={r.to}>
              <input type="date" className={inputClass} value={to} min={from} onChange={(e) => setTo(e.target.value)} dir="ltr" />
            </Field>
          </>
        )}
        <button type="button" className={buttonClass} onClick={run} disabled={!info || busy}>
          {busy ? t.loading : r.run}
        </button>
        {canExport && info && (
          <div className="flex items-center gap-2 ms-auto">
            <span className="text-sm text-slate-500">{r.download}:</span>
            {(["xlsx", "csv", "pdf"] as const).map((format) => (
              <button key={format} type="button" onClick={() => exportAs(format)} className="rounded-md border border-slate-300 bg-surface px-3 py-2 text-sm uppercase hover:bg-slate-50">
                {format === "xlsx" ? "Excel" : format}
              </button>
            ))}
          </div>
        )}
      </div>

      {error && <p role="alert" className="rounded-md bg-red-50 p-3 text-sm text-red-700">{error}</p>}
      {notice && <p className="rounded-md bg-teal-50 p-3 text-sm text-teal-800">{notice}</p>}

      {data && (
        <div className="overflow-x-auto rounded-xl border border-slate-200 bg-surface">
          <div className="border-b border-slate-100 p-4">
            <h2 className="font-semibold">{data.title}</h2>
            <p className="text-sm text-slate-500">{data.subtitle} · {number(data.row_count)} {r.rows}</p>
          </div>
          {data.rows.length === 0 ? (
            <p className="p-4 text-sm text-slate-500">{r.noRows}</p>
          ) : (
            <table className="w-full text-sm">
              <thead className="bg-slate-50 text-slate-600">
                <tr>
                  {data.columns.map((column) => (
                    <th key={column.key} className={`px-3 py-2 font-medium ${column.type === "text" || column.type === "date" ? "text-start" : "text-end"}`}>{column.label}</th>
                  ))}
                </tr>
              </thead>
              <tbody>
                {data.rows.map((row, i) => (
                  <tr key={i} className="border-t border-slate-100">
                    {data.columns.map((column) => (
                      <td key={column.key} className={`px-3 py-2 ${column.type === "text" || column.type === "date" ? "text-start" : "text-end tabular-nums"}`}>{cell(row[column.key], column.type)}</td>
                    ))}
                  </tr>
                ))}
                {Object.keys(data.totals).length > 0 && (
                  <tr className="border-t-2 border-slate-300 font-semibold">
                    {data.columns.map((column, i) => (
                      <td key={column.key} className={`px-3 py-2 ${column.key in data.totals ? "text-end tabular-nums" : "text-start"}`}>
                        {column.key in data.totals ? cell(data.totals[column.key], column.type) : i === 0 ? r.total : ""}
                      </td>
                    ))}
                  </tr>
                )}
              </tbody>
            </table>
          )}
          {data.truncated && <p className="p-4 text-sm text-slate-500">{r.truncated}</p>}
        </div>
      )}

      {canExport && exports.length > 0 && (
        <div className="rounded-xl border border-slate-200 bg-surface p-4">
          <h2 className="mb-2 font-semibold">{r.recent}</h2>
          <ul className="divide-y divide-slate-100 text-sm">
            {exports.slice(0, 10).map((job) => (
              <li key={job.id} className="flex flex-wrap items-center gap-3 py-2">
                <span className="flex-1">{titleOf(job.report)} · <span className="uppercase">{job.format === "xlsx" ? "Excel" : job.format}</span></span>
                <span className="text-slate-500">{statusLabel[job.status] ?? job.status}</span>
                {job.status === "DONE" && (
                  <button type="button" className="text-teal-700 hover:underline" onClick={() => download(`/exports/${job.id}/download`, `${job.report}.${job.format}`).catch((e: Error) => setError(e.message))}>
                    {r.download}
                  </button>
                )}
              </li>
            ))}
          </ul>
        </div>
      )}
    </section>
  );
}
