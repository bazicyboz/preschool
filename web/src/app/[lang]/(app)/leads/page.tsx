"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { buttonClass, inputClass, StageBadge } from "@/components/ui";
import { api, type Paginated } from "@/lib/api";
import { formatDate, localized } from "@/lib/i18n";
import type { Lead, Stage } from "@/lib/types";

export default function LeadsPage() {
  const { locale, t, can } = useSession();
  const [stages, setStages] = useState<Stage[]>([]);
  // The top bar's search box opens this page with ?search=.
  const urlSearch = useSearchParams().get("search") ?? "";
  const [search, setSearch] = useState(urlSearch);
  const [seenUrlSearch, setSeenUrlSearch] = useState(urlSearch);
  if (urlSearch !== seenUrlSearch) {
    setSeenUrlSearch(urlSearch);
    setSearch(urlSearch);
  }
  const [stageId, setStageId] = useState("");
  const [page, setPage] = useState(1);
  const [result, setResult] = useState<Paginated<Lead> | null>(null);

  useEffect(() => {
    api<{ data: Stage[] }>("/pipeline-stages").then((r) => setStages(r.data)).catch(() => setStages([]));
  }, []);

  useEffect(() => {
    const params = new URLSearchParams({ page: String(page), per_page: "25", sort: "-created_at" });
    if (search) params.set("search", search);
    if (stageId) params.set("filter[stage_id]", stageId);
    const timer = setTimeout(() => {
      api<Paginated<Lead>>(`/leads?${params}`).then(setResult).catch(() => setResult(null));
    }, 250);
    return () => clearTimeout(timer);
  }, [search, stageId, page]);

  if (!can("crm.lead.read")) return <p>{t.notAllowed}</p>;

  return (
    <section className="flex flex-col gap-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <h1 className="text-2xl font-semibold">{t.leads}</h1>
        {can("crm.lead.create") ? (
          <Link href={`/${locale}/leads/new`} className={buttonClass}>
            {t.newLead}
          </Link>
        ) : null}
      </div>
      <div className="flex flex-wrap gap-3">
        <input
          className={`${inputClass} min-w-72 flex-1`}
          placeholder={t.search}
          value={search}
          onChange={(e) => {
            setSearch(e.target.value);
            setPage(1);
          }}
        />
        <select className={inputClass} value={stageId} onChange={(e) => { setStageId(e.target.value); setPage(1); }}>
          <option value="">{t.allStages}</option>
          {stages.map((s) => (
            <option key={s.id} value={s.id}>
              {localized(locale, s.name_en, s.name_ar)}
            </option>
          ))}
        </select>
      </div>
      <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white">
        <table className="w-full text-sm">
          <thead className="bg-slate-50 text-start text-slate-600">
            <tr>
              {[t.leadNo, t.parent, t.phone, t.stage, t.source, t.nextFollowUp, t.created].map((h) => (
                <th key={h} className="px-4 py-3 text-start font-medium">{h}</th>
              ))}
            </tr>
          </thead>
          <tbody>
            {result === null ? (
              <tr><td colSpan={7} className="px-4 py-6 text-slate-500">{t.loading}</td></tr>
            ) : result.data.length === 0 ? (
              <tr><td colSpan={7} className="px-4 py-6 text-slate-500">{t.noLeads}</td></tr>
            ) : (
              result.data.map((lead) => (
                <tr key={lead.id} className="border-t border-slate-100 hover:bg-slate-50">
                  <td className="px-4 py-3 font-mono text-xs">
                    <Link href={`/${locale}/leads/view?id=${lead.id}`} className="text-teal-700 hover:underline">{lead.lead_no}</Link>
                  </td>
                  <td className="px-4 py-3">{lead.parent_first_name} {lead.parent_last_name}</td>
                  <td className="px-4 py-3" dir="ltr">{lead.phone ?? lead.email}</td>
                  <td className="px-4 py-3">{lead.stage ? <StageBadge name={localized(locale, lead.stage.name_en, lead.stage.name_ar)} color={lead.stage.color} /> : null}</td>
                  <td className="px-4 py-3">{localized(locale, lead.source?.name_en, lead.source?.name_ar) || "—"}</td>
                  <td className="px-4 py-3">{formatDate(locale, lead.next_follow_up_at, true)}</td>
                  <td className="px-4 py-3">{formatDate(locale, lead.created_at)}</td>
                </tr>
              ))
            )}
          </tbody>
        </table>
      </div>
      {result && result.meta.last_page > 1 ? (
        <div className="flex items-center gap-3 text-sm">
          <button className="rounded-md border px-3 py-1 disabled:opacity-50" disabled={page <= 1} onClick={() => setPage(page - 1)}>{t.previous}</button>
          <span>{result.meta.current_page} {t.of} {result.meta.last_page}</span>
          <button className="rounded-md border px-3 py-1 disabled:opacity-50" disabled={page >= result.meta.last_page} onClick={() => setPage(page + 1)}>{t.next}</button>
        </div>
      ) : null}
    </section>
  );
}
