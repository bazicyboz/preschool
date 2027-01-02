"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { dayText } from "@/components/daycare";
import { AddButton, Chips, Drawer, errorText, field, Label, Notice, Pager, PageHeader, Pill, primary, SearchBox, secondary, Table, useFormat } from "@/components/kit";
import { api, type Paginated } from "@/lib/api";
import { classesPath, type ClassSection, useLookup } from "@/lib/lookups";
import { type Family, STUDENT_TONE, type Student } from "@/lib/models";

export default function StudentsPage() {
  const { t, locale, can } = useSession();
  const m = t.m;
  const s = m.students;
  const f = useFormat();
  const router = useRouter();
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState("ACTIVE");
  const [care, setCare] = useState("");
  const [page, setPage] = useState(1);
  const [result, setResult] = useState<Paginated<Student> | null>(null);
  const [adding, setAdding] = useState(false);

  useEffect(() => {
    const params = new URLSearchParams({ page: String(page), per_page: "25", sort: "first_name_en" });
    if (search) params.set("search", search);
    if (status) params.set("filter[status]", status);
    if (care === "vacation") params.set("on_vacation", "1");
    else if (care) params.set("care", care);
    const timer = setTimeout(() => api<Paginated<Student>>(`/students?${params}`).then(setResult).catch(() => setResult({ data: [], meta: { current_page: 1, last_page: 1, total: 0, per_page: 25 } })), 250);
    return () => clearTimeout(timer);
  }, [search, status, care, page]);

  if (!can("students.student.read")) return <p className="text-sm text-[#6b6985]">{m.common.noAccess}</p>;

  return (
    <div>
      <PageHeader title={s.title} lead={s.lead} action={can("students.student.create") ? <div className="flex flex-wrap gap-2"><Link href={`/${locale}/students/import`} className={secondary}>{t.m.studentImport.button}</Link><AddButton label={s.newStudent} onClick={() => setAdding(true)} /></div> : undefined} />
      <div className="mb-3 flex flex-wrap gap-2.5">
        <SearchBox value={search} onChange={(v) => { setSearch(v); setPage(1); }} placeholder={s.search} />
      </div>
      <div className="mb-4 flex flex-col gap-2">
        <Chips value={status} onChange={(v) => { setStatus(v); setPage(1); }} options={[{ value: "", label: m.common.all }, ...Object.keys(s.statuses).map((k) => ({ value: k, label: s.statuses[k] }))]} />
        <Chips value={care} onChange={(v) => { setCare(v); setPage(1); }} options={[...Object.keys(m.care.filter).map((k) => ({ value: k, label: m.care.filter[k] })), { value: "vacation", label: m.vac.filter }]} />
      </div>
      <Table
        rows={result?.data ?? null}
        rowKey={(r) => r.id}
        empty={s.noStudents}
        onRow={(r) => router.push(`/${locale}/students/view?id=${r.id}`)}
        columns={[
          { label: m.common.name, cell: (r) => (
            <div>
              <bdi className="font-semibold">{f.name(`${r.first_name_en} ${r.last_name_en ?? ""}`.trim(), [r.first_name_ar, r.last_name_ar].filter(Boolean).join(" "))}</bdi>
              <div className="text-xs text-[#8a88a6]" dir="ltr">{r.student_no}</div>
            </div>
          ) },
          { label: m.common.class, cell: (r) => r.daycare_place && !r.daycare_place.with_class ? "" : r.active_enrollment?.class_section?.name ?? "" },
          { label: m.care.daycare, cell: (r) => r.daycare_place
            ? <span className="flex flex-col gap-0.5"><Pill label={f.name(r.daycare_place.package?.name_en, r.daycare_place.package?.name_ar) || m.care.daycare} tone="orange" /><span className="text-xs text-[#8a88a6]">{dayText(r.daycare_place.weekdays, m.daycare.weekdays, m.daycare.everyDay, m.daycare.asBooked)}</span></span>
            : r.daycare_fee ? <Pill label={m.care.noPlace} tone="grey" /> : "" },
          { label: s.family, cell: (r) => <bdi>{r.family?.name ?? ""}</bdi> },
          { label: m.common.dob, cell: (r) => f.date(r.date_of_birth) },
          { label: m.common.status, cell: (r) => r.current_vacation ? <Pill label={m.vac.backOn.replace("{date}", f.date(r.current_vacation.return_date))} tone="blue" /> : <Pill label={s.statuses[r.status] ?? r.status} tone={STUDENT_TONE[r.status]} /> },
        ]}
      />
      <Pager page={page} last={result?.meta.last_page ?? 1} onPage={setPage} />
      {adding && <AddStudent onClose={() => setAdding(false)} onAdded={(id) => router.push(`/${locale}/students/view?id=${id}`)} />}
    </div>
  );
}

function AddStudent({ onClose, onAdded }: { onClose: () => void; onAdded: (id: string) => void }) {
  const { t, me } = useSession();
  const m = t.m;
  const f = useFormat();
  const classes = useLookup<ClassSection>(classesPath);
  const [familySearch, setFamilySearch] = useState("");
  const [families, setFamilies] = useState<Family[]>([]);
  const [form, setForm] = useState({ school_id: me?.schools[0]?.id ?? "", family_id: "", class_section_id: "", first_name_en: "", last_name_en: "", first_name_ar: "", last_name_ar: "", date_of_birth: "", gender: "FEMALE", nationality: "", admission_date: f.today });
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    const timer = setTimeout(() => {
      api<Paginated<Family>>(`/families?per_page=10&search=${encodeURIComponent(familySearch)}`).then((r) => setFamilies(r.data)).catch(() => setFamilies([]));
    }, 250);
    return () => clearTimeout(timer);
  }, [familySearch]);

  const set = (key: keyof typeof form, value: string) => setForm((x) => ({ ...x, [key]: value }));
  const save = () => {
    setBusy(true);
    setError(null);
    const body = Object.fromEntries(Object.entries(form).map(([k, v]) => [k, v === "" ? null : v]));
    api<{ data: Student }>("/students", { method: "POST", body: JSON.stringify(body) })
      .then((r) => onAdded(r.data.id))
      .catch((e) => setError(errorText(e, t.m.common.failed)))
      .finally(() => setBusy(false));
  };

  return (
    <Drawer title={m.students.newStudent} onClose={onClose}>
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={m.admissions.firstNameEn}><input value={form.first_name_en} onChange={(e) => set("first_name_en", e.target.value)} className={field} /></Label>
        <Label text={m.admissions.lastNameEn}><input value={form.last_name_en} onChange={(e) => set("last_name_en", e.target.value)} className={field} /></Label>
        <Label text={m.admissions.firstNameAr}><input dir="rtl" value={form.first_name_ar} onChange={(e) => set("first_name_ar", e.target.value)} className={field} /></Label>
        <Label text={m.admissions.lastNameAr}><input dir="rtl" value={form.last_name_ar} onChange={(e) => set("last_name_ar", e.target.value)} className={field} /></Label>
        <Label text={m.common.dob}><input type="date" value={form.date_of_birth} onChange={(e) => set("date_of_birth", e.target.value)} className={field} /></Label>
        <Label text={m.common.gender}>
          <select value={form.gender} onChange={(e) => set("gender", e.target.value)} className={field}>
            <option value="FEMALE">{m.common.genders.FEMALE}</option>
            <option value="MALE">{m.common.genders.MALE}</option>
          </select>
        </Label>
        <Label text={m.common.nationality}><input maxLength={2} dir="ltr" value={form.nationality} onChange={(e) => set("nationality", e.target.value.toUpperCase())} className={field} /></Label>
        <Label text={m.students.admission}><input type="date" value={form.admission_date} onChange={(e) => set("admission_date", e.target.value)} className={field} /></Label>
      </div>
      {(me?.schools.length ?? 0) > 1 && (
        <Label text={m.common.branch}>
          <select value={form.school_id} onChange={(e) => set("school_id", e.target.value)} className={field}>
            {me!.schools.map((s) => <option key={s.id} value={s.id}>{f.name(s.name_en, s.name_ar)}</option>)}
          </select>
        </Label>
      )}
      <Label text={m.common.class}>
        <select value={form.class_section_id} onChange={(e) => set("class_section_id", e.target.value)} className={field}>
          <option value="">{m.common.none}</option>
          {classes.filter((c) => c.school_id === form.school_id).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
        </select>
      </Label>
      <Label text={m.students.family}>
        <input type="search" placeholder={m.families.search} value={familySearch} onChange={(e) => setFamilySearch(e.target.value)} className={field} />
      </Label>
      <div className="flex flex-col gap-1.5">
        {families.map((fam) => (
          <label key={fam.id} className={`flex items-center gap-2 rounded-[10px] px-2.5 py-2 text-[13px] ${form.family_id === fam.id ? "bg-[#f1effe]" : "bg-white"}`}>
            <input type="radio" name="family" checked={form.family_id === fam.id} onChange={() => set("family_id", fam.id)} className="accent-[#6c5ce7]" />
            <bdi className="flex-1">{fam.name}</bdi>
            <span className="text-xs text-[#8a88a6]" dir="ltr">{fam.family_no}</span>
          </label>
        ))}
      </div>
      <Notice error={error} />
      <button type="button" onClick={save} disabled={busy || !form.family_id || !form.first_name_en || !form.date_of_birth} className={primary}>{m.common.save}</button>
    </Drawer>
  );
}
