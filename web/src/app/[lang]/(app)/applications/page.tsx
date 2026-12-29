"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { Chips, Pager, PageHeader, Pill, primary, SearchBox, secondary, Table, useFormat } from "@/components/kit";
import { RegistrationForms } from "@/components/registration";
import { api, type Paginated } from "@/lib/api";
import { APPLICATION_TONE, type Application } from "@/lib/models";

export default function ApplicationsPage() {
  const { t, locale, can } = useSession();
  const m = t.m;
  const f = useFormat();
  const router = useRouter();
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState(useSearchParams().get("status") ?? "");
  const [online, setOnline] = useState(false);
  const [forms, setForms] = useState(false);
  const [page, setPage] = useState(1);
  const [result, setResult] = useState<Paginated<Application> | null>(null);

  useEffect(() => {
    const params = new URLSearchParams({ page: String(page), per_page: "25", sort: "-created_at" });
    if (search) params.set("search", search);
    if (status) params.set("filter[status]", status);
    if (online) params.set("filter[source]", "ONLINE_FORM");
    const timer = setTimeout(() => api<Paginated<Application>>(`/applications?${params}`).then(setResult).catch(() => setResult({ data: [], meta: { current_page: 1, last_page: 1, total: 0, per_page: 25 } })), 250);
    return () => clearTimeout(timer);
  }, [search, status, online, page]);

  if (!can("admissions.application.read")) return <p className="text-sm text-[#6b6985]">{m.common.noAccess}</p>;
  const statuses = ["SUBMITTED", "UNDER_REVIEW", "ASSESSMENT_SCHEDULED", "OFFERED", "WAITLISTED", "ACCEPTED", "ENROLLED", "REJECTED"];

  return (
    <div>
      <PageHeader title={m.admissions.title} lead={m.admissions.lead} action={
        <div className="flex flex-wrap gap-2">
          {can("admissions.registration_form.read") && <button type="button" onClick={() => setForms(true)} className={secondary}>{m.onlineForm.button}</button>}
          {can("admissions.application.create") && <Link href={`/${locale}/applications/import`} className={secondary}>{m.appImport.button}</Link>}
          {can("admissions.application.create") && <Link href={`/${locale}/applications/form`} className={primary}>+ {m.admissions.newApplication}</Link>}
        </div>
      } />
      <div className="mb-3 flex flex-wrap gap-2.5">
        <SearchBox value={search} onChange={(v) => { setSearch(v); setPage(1); }} placeholder={m.admissions.search} />
      </div>
      <div className="mb-4 flex flex-wrap items-center gap-2">
        <button type="button" aria-pressed={online} onClick={() => { setOnline(!online); setPage(1); }} className={`h-8 rounded-full px-3.5 text-[13px] font-semibold ${online ? "bg-[#1f5fc0] text-white" : "bg-[#eaf2fe] text-[#1f5fc0]"}`}>{m.onlineForm.chip}</button>
        <Chips value={status} onChange={(v) => { setStatus(v); setPage(1); }} options={[{ value: "", label: m.common.all }, ...statuses.map((s) => ({ value: s, label: m.admissions.statuses[s] }))]} />
      </div>
      <Table
        rows={result?.data ?? null}
        rowKey={(a) => a.id}
        empty={m.admissions.noApplications}
        onRow={(a) => router.push(`/${locale}/applications/view?id=${a.id}`)}
        columns={[
          { label: "#", cell: (a) => <span className="font-medium tabular-nums" dir="ltr">{a.application_no}</span> },
          { label: m.admissions.child, cell: (a) => <span className="flex flex-wrap items-center gap-2"><bdi className="font-semibold">{f.name(`${a.child_first_name_en ?? ""} ${a.child_last_name_en ?? ""}`.trim(), [a.child_first_name_ar, a.child_last_name_ar].filter(Boolean).join(" "))}</bdi>{a.source === "ONLINE_FORM" && <Pill label={m.onlineForm.badge} tone="blue" />}{a.source === "IMPORT" && <Pill label={m.admissions.uploadedBadge} tone="grey" />}</span> },
          { label: m.common.program, cell: (a) => (a.program ? f.name(a.program.name_en, a.program.name_ar) : "") },
          { label: m.admissions.startDate, cell: (a) => f.date(a.preferred_start_date) },
          { label: m.admissions.applied, cell: (a) => f.date(a.submitted_at ?? a.created_at) },
          { label: m.common.status, cell: (a) => <Pill label={m.admissions.statuses[a.status] ?? a.status} tone={APPLICATION_TONE[a.status]} /> },
        ]}
      />
      <Pager page={page} last={result?.meta.last_page ?? 1} onPage={setPage} />
      {forms && <RegistrationForms onClose={() => setForms(false)} />}
    </div>
  );
}
