"use client";

import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { AddButton, Chips, Pager, PageHeader, Pill, SearchBox, Table, useFormat } from "@/components/kit";
import { Expiry, StaffForm } from "@/components/staff";
import { StaffNav } from "@/components/SubNav";
import { api, type Paginated } from "@/lib/api";
import { STAFF_TONE, type StaffMember } from "@/lib/models";

export default function StaffPage() {
  const { t, locale, can } = useSession();
  const m = t.m;
  const s = m.staff;
  const f = useFormat();
  const router = useRouter();
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState("ACTIVE");
  const [page, setPage] = useState(1);
  const [result, setResult] = useState<Paginated<StaffMember> | null>(null);
  const [adding, setAdding] = useState(false);

  useEffect(() => {
    const q = new URLSearchParams({ page: String(page), per_page: "25", sort: "first_name_en" });
    if (search) q.set("search", search);
    if (status) q.set("filter[status]", status);
    const timer = setTimeout(() => api<Paginated<StaffMember>>(`/staff?${q}`).then(setResult).catch(() => setResult({ data: [], meta: { current_page: 1, last_page: 1, total: 0, per_page: 25 } })), 250);
    return () => clearTimeout(timer);
  }, [search, status, page]);

  if (!can("staff.staff.read")) return <p className="text-sm text-[#6b6985]">{m.common.noAccess}</p>;

  const soonest = (r: StaffMember) => [r.visa_expiry, r.license_expiry, r.driving_license_expiry].filter(Boolean).sort()[0] ?? null;

  return (
    <div>
      <StaffNav />
      <PageHeader title={s.title} lead={s.lead} action={can("staff.staff.create") ? <AddButton label={s.newStaff} onClick={() => setAdding(true)} /> : undefined} />
      <div className="mb-3 flex flex-wrap gap-2.5">
        <SearchBox value={search} onChange={(v) => { setSearch(v); setPage(1); }} placeholder={s.search} />
      </div>
      <div className="mb-4"><Chips value={status} onChange={(v) => { setStatus(v); setPage(1); }} options={[{ value: "", label: m.common.all }, ...Object.keys(s.statuses).map((k) => ({ value: k, label: s.statuses[k] }))]} /></div>
      <Table
        rows={result?.data ?? null}
        rowKey={(r) => r.id}
        empty={s.noStaff}
        onRow={(r) => router.push(`/${locale}/staff/view?id=${r.id}`)}
        columns={[
          { label: m.common.name, cell: (r) => (
            <div>
              <bdi className="font-semibold">{f.name(`${r.first_name_en} ${r.last_name_en ?? ""}`.trim(), [r.first_name_ar, r.last_name_ar].filter(Boolean).join(" "))}</bdi>
              <div className="text-xs text-[#8a88a6]" dir="ltr">{r.employee_no}</div>
            </div>
          ) },
          { label: s.designation, cell: (r) => <div><bdi>{r.designation}</bdi>{r.department && <div className="text-xs text-[#8a88a6]"><bdi>{r.department.name}</bdi></div>}</div> },
          { label: s.documents, cell: (r) => <Expiry date={soonest(r)} /> },
          { label: s.login, cell: (r) => (r.user ? <span className="text-xs" dir="ltr">{r.user.email}</span> : <span className="text-xs text-[#8a88a6]">{s.noLogin}</span>) },
          { label: m.common.status, cell: (r) => <Pill label={s.statuses[r.status] ?? r.status} tone={STAFF_TONE[r.status]} /> },
        ]}
      />
      <Pager page={page} last={result?.meta.last_page ?? 1} onPage={setPage} />
      {adding && <StaffForm onClose={() => setAdding(false)} onSaved={(x) => router.push(`/${locale}/staff/view?id=${x.id}`)} />}
    </div>
  );
}
