"use client";

import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { AddButton, Drawer, errorText, field, Label, Notice, Pager, PageHeader, primary, SearchBox, Table } from "@/components/kit";
import { api, type Paginated } from "@/lib/api";
import type { Family } from "@/lib/models";

const EMIRATES = ["DXB", "AUH", "SHJ", "AJM", "UAQ", "RAK", "FUJ"];

export default function FamiliesPage() {
  const { t, locale, can } = useSession();
  const m = t.m;
  const fm = m.families;
  const router = useRouter();
  const [search, setSearch] = useState("");
  const [page, setPage] = useState(1);
  const [result, setResult] = useState<Paginated<Family> | null>(null);
  const [adding, setAdding] = useState(false);

  useEffect(() => {
    const params = new URLSearchParams({ page: String(page), per_page: "25" });
    if (search) params.set("search", search);
    const timer = setTimeout(() => api<Paginated<Family>>(`/families?${params}`).then(setResult).catch(() => setResult({ data: [], meta: { current_page: 1, last_page: 1, total: 0, per_page: 25 } })), 250);
    return () => clearTimeout(timer);
  }, [search, page]);

  if (!can("students.family.read")) return <p className="text-sm text-[#6b6985]">{m.common.noAccess}</p>;

  return (
    <div>
      <PageHeader title={fm.title} lead={fm.lead} action={can("students.family.create") ? <AddButton label={fm.newFamily} onClick={() => setAdding(true)} /> : undefined} />
      <div className="mb-4 flex flex-wrap gap-2.5">
        <SearchBox value={search} onChange={(v) => { setSearch(v); setPage(1); }} placeholder={fm.search} />
      </div>
      <Table
        rows={result?.data ?? null}
        rowKey={(r) => r.id}
        empty={fm.noFamilies}
        onRow={(r) => router.push(`/${locale}/families/view?id=${r.id}`)}
        columns={[
          { label: m.common.name, cell: (r) => <div><bdi className="font-semibold">{r.name}</bdi><div className="text-xs text-[#8a88a6]" dir="ltr">{r.family_no}</div></div> },
          { label: t.m.students.guardians, cell: (r) => (r.guardians ?? []).map((g) => <div key={g.id} className="text-[13px]"><bdi>{`${g.first_name_en} ${g.last_name_en ?? ""}`}</bdi> <span className="text-xs text-[#8a88a6]" dir="ltr">{g.phone}</span></div>) },
          { label: fm.children, cell: (r) => <span className="tabular-nums">{r.students_count ?? 0}</span> },
          { label: fm.area, cell: (r) => [r.area, r.city].filter(Boolean).join(", ") },
        ]}
      />
      <Pager page={page} last={result?.meta.last_page ?? 1} onPage={setPage} />
      {adding && <AddFamily onClose={() => setAdding(false)} onAdded={(id) => router.push(`/${locale}/families/view?id=${id}`)} />}
    </div>
  );
}

function AddFamily({ onClose, onAdded }: { onClose: () => void; onAdded: (id: string) => void }) {
  const { t } = useSession();
  const fm = t.m.families;
  const [form, setForm] = useState({ name: "", address_line: "", area: "", city: "Dubai", emirate: "DXB" });
  const [error, setError] = useState<string | null>(null);
  const save = () => {
    setError(null);
    api<{ data: Family }>("/families", { method: "POST", body: JSON.stringify(Object.fromEntries(Object.entries(form).map(([k, v]) => [k, v || null]))) })
      .then((r) => onAdded(r.data.id))
      .catch((e) => setError(errorText(e, t.m.common.failed)));
  };
  return (
    <Drawer title={fm.newFamily} onClose={onClose}>
      <Label text={t.m.common.name}><input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} className={field} /></Label>
      <Label text={fm.address}><input value={form.address_line} onChange={(e) => setForm({ ...form, address_line: e.target.value })} className={field} /></Label>
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={fm.area}><input value={form.area} onChange={(e) => setForm({ ...form, area: e.target.value })} className={field} /></Label>
        <Label text={fm.city}><input value={form.city} onChange={(e) => setForm({ ...form, city: e.target.value })} className={field} /></Label>
      </div>
      <Label text={fm.emirate}>
        <select value={form.emirate} onChange={(e) => setForm({ ...form, emirate: e.target.value })} className={field}>
          {EMIRATES.map((e) => <option key={e} value={e}>{e}</option>)}
        </select>
      </Label>
      <Notice error={error} />
      <button type="button" onClick={save} disabled={!form.name} className={primary}>{t.m.common.save}</button>
    </Drawer>
  );
}
