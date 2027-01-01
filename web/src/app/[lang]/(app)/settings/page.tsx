"use client";

import { useSearchParams } from "next/navigation";
import { useCallback, useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { AddButton, Card, Chips, Drawer, errorText, field, Label, Notice, Pager, PageHeader, Pill, primary, quiet, secondary, Tabs, useFormat } from "@/components/kit";
import { EnquiryLinkCard } from "@/components/enquirylink";
import { api, fetchBlob, type Paginated } from "@/lib/api";

type Org = { name: string; name_ar: string | null; legal_name: string | null; trn: string | null; trade_licence_no: string | null; phone: string | null; email: string | null; website: string | null; address: string | null; default_locale: string; default_currency: string; timezone: string; has_logo: boolean };
type School = { id: string; code: string; name_en: string; name_ar: string | null; emirate: string | null; regulator: string | null; license_no: string | null; address_line: string | null; city: string | null; phone: string | null; email: string | null; capacity: number | null; is_active: boolean };
type Year = { id: string; name: string; start_date: string; end_date: string; is_current: boolean };
type Term = { id: string; academic_year_id: string; name: string; sequence: number; start_date: string; end_date: string };
type Entry = { id: string; action: string; entity_type: string; entity_id: string | null; before: Record<string, unknown> | null; after: Record<string, unknown> | null; ip_address: string | null; created_at: string; actor_user?: { id: string; first_name: string | null; last_name: string | null; email: string } | null };
type Person = { id: string; first_name: string | null; last_name: string | null; email: string };
type Connection = { id: string; page_id: string; page_name: string | null; school_id: string | null; verify_token: string; is_active: boolean; last_lead_at: string | null; last_error: string | null; leads_received: number; has_app_secret: boolean; has_page_token: boolean };
type RegForm = { id: string; public_key: string; is_active: boolean; school?: { name_en: string; name_ar: string | null } };
type TabKey = "org" | "branches" | "years" | "me" | "audit" | "instagram";

const blank = (v: string) => (v.trim() === "" ? null : v.trim());

export default function SettingsPage() {
  const { t, can } = useSession();
  const s = t.m.settings;
  const [tab, setTab] = useState<TabKey>((useSearchParams().get("tab") as TabKey) || (can("tenancy.setting.read") ? "org" : "me"));
  const tabs: { value: TabKey; label: string; show: boolean }[] = [
    { value: "org", label: s.tabs.org, show: can("tenancy.setting.read") },
    { value: "branches", label: s.tabs.branches, show: can("tenancy.school.read") },
    { value: "years", label: s.tabs.years, show: can("tenancy.academic_year.read") },
    { value: "me", label: s.tabs.me, show: true },
    { value: "audit", label: s.tabs.audit, show: can("iam.audit_log.read") },
    { value: "instagram", label: s.tabs.instagram, show: can("crm.setting.read") || can("admissions.registration_form.read") },
  ];
  const shown = tabs.filter((x) => x.show);
  const current = shown.some((x) => x.value === tab) ? tab : "me";
  return (
    <div>
      <PageHeader title={s.title} lead={s.lead} />
      <Tabs value={current} onChange={setTab} tabs={shown} />
      {current === "org" && <OrgTab />}
      {current === "branches" && <BranchesTab />}
      {current === "years" && <YearsTab />}
      {current === "me" && <MeTab />}
      {current === "audit" && <AuditTab />}
      {current === "instagram" && <InstagramTab />}
    </div>
  );
}

// ---- Nursery profile ---------------------------------------------------

function OrgTab() {
  const { t, can } = useSession();
  const s = t.m.settings;
  const [org, setOrg] = useState<Org | null>(null);
  const [logo, setLogo] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const edit = can("tenancy.setting.update");

  useEffect(() => { api<{ data: Org }>("/organisation").then((r) => setOrg(r.data)).catch(() => setOrg(null)); }, []);
  useEffect(() => {
    if (!org?.has_logo) return;
    let url = "";
    fetchBlob("/organisation/logo").then((b) => { url = URL.createObjectURL(b); setLogo(url); }).catch(() => setLogo(null));
    return () => { if (url) URL.revokeObjectURL(url); };
  }, [org?.has_logo]);

  if (!org) return <p className="text-sm text-[#8a88a6]">{t.loading}</p>;
  const set = (k: keyof Org, v: string) => setOrg({ ...org, [k]: v });
  const save = () => {
    setError(null);
    setMessage(null);
    const body = { name: org.name, name_ar: blank(org.name_ar ?? ""), legal_name: blank(org.legal_name ?? ""), trn: blank(org.trn ?? ""), trade_licence_no: blank(org.trade_licence_no ?? ""), phone: blank(org.phone ?? ""), email: blank(org.email ?? ""), website: blank(org.website ?? ""), address: blank(org.address ?? ""), default_locale: org.default_locale, default_currency: org.default_currency, timezone: org.timezone };
    api<{ data: Org }>("/organisation", { method: "PATCH", body: JSON.stringify(body) }).then((r) => { setOrg(r.data); setMessage(s.saved); }).catch((e) => setError(errorText(e, t.m.common.failed)));
  };
  const upload = (file: File) => {
    const body = new FormData();
    body.append("logo", file);
    setError(null);
    api<{ data: Org }>("/organisation/logo", { method: "POST", body }).then((r) => { setOrg({ ...r.data, has_logo: false }); setTimeout(() => setOrg(r.data), 0); setMessage(s.saved); }).catch((e) => setError(errorText(e, t.m.common.failed)));
  };
  const input = (k: keyof Org, label: string, opts: { dir?: "ltr" | "rtl"; hint?: string } = {}) => (
    <Label text={label}>
      <input value={String(org[k] ?? "")} dir={opts.dir} disabled={!edit} onChange={(e) => set(k, e.target.value)} className={`${field} w-full`} />
      {opts.hint && <span className="text-xs text-[#8a88a6]">{opts.hint}</span>}
    </Label>
  );
  return (
    <div className="flex flex-wrap items-start gap-5">
      <div className="flex w-full flex-col items-center gap-2.5 rounded-[18px] border border-[#eceaf5] bg-white p-5 sm:w-[210px]">
        {logo ? (
          // eslint-disable-next-line @next/next/no-img-element
          <img src={logo} alt={s.logo} className="size-24 rounded-3xl object-contain" />
        ) : <span className="flex size-24 items-center justify-center rounded-3xl bg-[#f1effe] text-3xl font-bold text-brand">{org.name.slice(0, 2).toUpperCase()}</span>}
        {edit && (
          <label className={`${secondary} cursor-pointer`}>
            {org.has_logo ? s.changeLogo : s.uploadLogo}
            <input type="file" accept="image/png,image/jpeg" className="sr-only" onChange={(e) => { const f = e.target.files?.[0]; if (f) upload(f); }} />
          </label>
        )}
        <span className="text-center text-xs text-[#8a88a6]">{s.logoHint}</span>
      </div>
      <div className="flex min-w-0 flex-1 basis-[520px] flex-col gap-5">
        <Notice error={error} message={message} />
        <Card title={s.group}>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
            {input("name", s.nameEn)}{input("name_ar", s.nameAr, { dir: "rtl" })}{input("legal_name", s.legal)}{input("trn", s.trn, { dir: "ltr", hint: s.trnHint })}{input("trade_licence_no", s.trade, { dir: "ltr" })}
          </div>
        </Card>
        <Card title={s.contact}>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">{input("phone", s.phone, { dir: "ltr" })}{input("email", s.email, { dir: "ltr" })}{input("website", s.website, { dir: "ltr" })}{input("address", s.address)}</div>
        </Card>
        <Card title={s.defaults}>
          <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
            {input("default_currency", s.currency, { dir: "ltr" })}{input("timezone", s.timezone, { dir: "ltr" })}
            <Label text={s.language}><select value={org.default_locale} disabled={!edit} onChange={(e) => set("default_locale", e.target.value)} className={`${field} w-full`}><option value="en">English</option><option value="ar">العربية</option></select></Label>
          </div>
        </Card>
        {edit && <button type="button" onClick={save} disabled={!org.name} className={`${primary} self-start`}>{t.m.common.save}</button>}
      </div>
    </div>
  );
}

// ---- Branches -----------------------------------------------------------

function BranchesTab() {
  const { t, can } = useSession();
  const s = t.m.settings;
  const f = useFormat();
  const [rows, setRows] = useState<School[] | null>(null);
  const [edit, setEdit] = useState<School | "new" | null>(null);
  const [error, setError] = useState<string | null>(null);
  const load = useCallback(() => api<Paginated<School>>("/schools?per_page=100").then((r) => setRows(r.data)).catch(() => setRows([])), []);
  useEffect(() => { load(); }, [load]);
  const toggle = (b: School) => api(`/schools/${b.id}`, { method: "PATCH", body: JSON.stringify({ is_active: !b.is_active }) }).then(load).catch((e) => setError(errorText(e, t.m.common.failed)));
  if (rows === null) return <p className="text-sm text-[#8a88a6]">{t.loading}</p>;
  return (
    <div>
      <div className="mb-3 flex justify-end">{can("tenancy.school.create") && <AddButton label={s.addBranch} onClick={() => setEdit("new")} />}</div>
      <Notice error={error} />
      <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        {rows.map((b) => (
          <section key={b.id} className={`rounded-[18px] border border-[#eceaf5] bg-white p-4 ${b.is_active ? "" : "opacity-60"}`}>
            <div className="mb-1 flex items-center gap-2"><bdi className="flex-1 text-[17px] font-semibold">{f.name(b.name_en, b.name_ar)}</bdi><Pill label={b.is_active ? s.open : s.notInUse} tone={b.is_active ? "green" : "grey"} /></div>
            <p className="mb-3 text-[13px] text-[#8a88a6]"><bdi dir="ltr">{b.code}</bdi>{b.city ? <> · <bdi>{b.city}</bdi></> : null}{b.emirate ? ` · ${s.emirates[b.emirate] ?? b.emirate}` : ""}</p>
            <dl className="mb-3 grid grid-cols-2 gap-2 text-sm">
              {[[s.regulator, b.regulator], [s.licence, b.license_no], [s.capacity, b.capacity], [s.phone, b.phone]].map(([k, v]) => <div key={String(k)}><dt className="text-xs text-[#8a88a6]">{k}</dt><dd><bdi dir="auto">{v ?? "–"}</bdi></dd></div>)}
            </dl>
            {can("tenancy.school.update") && (
              <div className="flex gap-2">
                <button type="button" onClick={() => setEdit(b)} className={secondary}>{s.editBranch}</button>
                <button type="button" onClick={() => toggle(b)} className={quiet}>{b.is_active ? s.setOff : s.setOn}</button>
              </div>
            )}
          </section>
        ))}
      </div>
      {edit && <BranchForm branch={edit === "new" ? null : edit} onClose={() => setEdit(null)} onSaved={() => { setEdit(null); load(); }} />}
    </div>
  );
}

function BranchForm({ branch, onClose, onSaved }: { branch: School | null; onClose: () => void; onSaved: () => void }) {
  const { t } = useSession();
  const s = t.m.settings;
  const [form, setForm] = useState({ name_en: branch?.name_en ?? "", name_ar: branch?.name_ar ?? "", code: branch?.code ?? "", emirate: branch?.emirate ?? "", regulator: branch?.regulator ?? "", license_no: branch?.license_no ?? "", address_line: branch?.address_line ?? "", city: branch?.city ?? "", phone: branch?.phone ?? "", email: branch?.email ?? "", capacity: branch?.capacity ? String(branch.capacity) : "" });
  const [error, setError] = useState<string | null>(null);
  const set = (k: keyof typeof form, v: string) => setForm((x) => ({ ...x, [k]: v }));
  const save = () => {
    setError(null);
    const body = { name_en: form.name_en, code: form.code, name_ar: blank(form.name_ar), emirate: form.emirate || null, regulator: form.regulator || null, license_no: blank(form.license_no), address_line: blank(form.address_line), city: blank(form.city), phone: blank(form.phone), email: blank(form.email), capacity: form.capacity ? Number(form.capacity) : null };
    api(branch ? `/schools/${branch.id}` : "/schools", { method: branch ? "PATCH" : "POST", body: JSON.stringify(body) }).then(onSaved).catch((e) => setError(errorText(e, t.m.common.failed)));
  };
  const text = (k: keyof typeof form, label: string, dir?: "ltr" | "rtl") => <Label text={label}><input value={form[k]} dir={dir} onChange={(e) => set(k, e.target.value)} className={`${field} w-full`} /></Label>;
  return (
    <Drawer title={branch ? s.editBranch : s.addBranch} onClose={onClose}>
      {text("name_en", s.nameEn)}{text("name_ar", s.nameAr, "rtl")}
      <div className="grid grid-cols-2 gap-2.5">{text("code", s.code, "ltr")}{text("capacity", s.capacity, "ltr")}</div>
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={s.emirate}><select value={form.emirate} onChange={(e) => set("emirate", e.target.value)} className={`${field} w-full`}><option value="">{s.none}</option>{Object.entries(s.emirates).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Label>
        <Label text={s.regulator}><select value={form.regulator} onChange={(e) => set("regulator", e.target.value)} className={`${field} w-full`}><option value="">{s.none}</option>{["ADEK", "KHDA", "SPEA", "MOE"].map((k) => <option key={k} value={k}>{k}</option>)}</select></Label>
      </div>
      {text("license_no", s.licence, "ltr")}{text("address_line", s.address)}{text("city", s.city)}
      <div className="grid grid-cols-2 gap-2.5">{text("phone", s.phone, "ltr")}{text("email", s.email, "ltr")}</div>
      <Notice error={error} />
      <button type="button" onClick={save} disabled={!form.name_en || !form.code} className={primary}>{t.m.common.save}</button>
    </Drawer>
  );
}

// ---- School years and terms ---------------------------------------------

function YearsTab() {
  const { t, can } = useSession();
  const s = t.m.settings;
  const f = useFormat();
  const [years, setYears] = useState<Year[] | null>(null);
  const [terms, setTerms] = useState<Term[]>([]);
  const [panel, setPanel] = useState<"year" | { year: Year } | null>(null);
  const [error, setError] = useState<string | null>(null);
  const load = useCallback(() => {
    api<Paginated<Year>>("/academic-years?per_page=50&sort=-start_date").then((r) => setYears(r.data)).catch(() => setYears([]));
    api<Paginated<Term>>("/terms?per_page=200").then((r) => setTerms(r.data)).catch(() => setTerms([]));
  }, []);
  useEffect(() => { load(); }, [load]);
  const makeCurrent = (y: Year) => api(`/academic-years/${y.id}/make-current`, { method: "POST" }).then(load).catch((e) => setError(errorText(e, t.m.common.failed)));
  if (years === null) return <p className="text-sm text-[#8a88a6]">{t.loading}</p>;
  return (
    <div className="flex flex-col gap-4">
      <div className="flex justify-end">{can("tenancy.academic_year.create") && <AddButton label={s.addYear} onClick={() => setPanel("year")} />}</div>
      <Notice error={error} />
      {years.length === 0 && <p className="text-sm text-[#6b6985]">{s.noYears}</p>}
      {years.map((y) => (
        <section key={y.id} className={`rounded-[18px] border bg-white p-4 ${y.is_current ? "border-[#bfe7df]" : "border-[#eceaf5]"}`}>
          <div className="mb-3 flex flex-wrap items-center gap-2.5">
            <bdi dir="ltr" className="text-[17px] font-semibold">{y.name}</bdi>
            <span className="text-[13px] text-[#8a88a6]">{f.date(y.start_date)} – {f.date(y.end_date)}</span>
            <span className="flex-1" />
            {y.is_current ? <Pill label={s.current} tone="green" /> : can("tenancy.academic_year.update") && <button type="button" onClick={() => makeCurrent(y)} className={secondary}>{s.makeCurrent}</button>}
            {can("tenancy.academic_year.update") && <button type="button" onClick={() => setPanel({ year: y })} className={quiet}>{s.addTerm}</button>}
          </div>
          <div className="grid gap-2.5 sm:grid-cols-3">
            {terms.filter((x) => x.academic_year_id === y.id).sort((a, b) => a.sequence - b.sequence).map((x) => (
              <div key={x.id} className="rounded-xl bg-[#f7f6fc] p-3"><bdi className="block text-sm font-semibold">{x.name}</bdi><span className="text-xs text-[#8a88a6]">{f.date(x.start_date)} – {f.date(x.end_date)}</span></div>
            ))}
            {terms.every((x) => x.academic_year_id !== y.id) && <p className="text-sm text-[#8a88a6]">{s.noTerms}</p>}
          </div>
        </section>
      ))}
      {panel && <YearForm term={panel === "year" ? null : panel.year} next={panel === "year" ? 0 : terms.filter((x) => x.academic_year_id === panel.year.id).length + 1} onClose={() => setPanel(null)} onSaved={() => { setPanel(null); load(); }} />}
    </div>
  );
}

function YearForm({ term, next, onClose, onSaved }: { term: Year | null; next: number; onClose: () => void; onSaved: () => void }) {
  const { t } = useSession();
  const s = t.m.settings;
  const [form, setForm] = useState({ name: "", start_date: term?.start_date ?? "", end_date: "" });
  const [error, setError] = useState<string | null>(null);
  const save = () => {
    setError(null);
    const body = term ? { ...form, academic_year_id: term.id, sequence: next } : form;
    api(term ? "/terms" : "/academic-years", { method: "POST", body: JSON.stringify(body) }).then(onSaved).catch((e) => setError(errorText(e, t.m.common.failed)));
  };
  return (
    <Drawer title={term ? `${s.addTerm}: ${term.name}` : s.addYear} onClose={onClose}>
      <Label text={term ? s.termName : s.yearName}><input value={form.name} dir={term ? undefined : "ltr"} placeholder={term ? "" : s.yearNameHint} onChange={(e) => setForm({ ...form, name: e.target.value })} className={`${field} w-full`} /></Label>
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={s.start}><input type="date" dir="ltr" value={form.start_date} onChange={(e) => setForm({ ...form, start_date: e.target.value })} className={`${field} w-full`} /></Label>
        <Label text={s.end}><input type="date" dir="ltr" value={form.end_date} onChange={(e) => setForm({ ...form, end_date: e.target.value })} className={`${field} w-full`} /></Label>
      </div>
      <Notice error={error} />
      <button type="button" onClick={save} disabled={!form.name || !form.start_date || !form.end_date} className={primary}>{t.m.common.save}</button>
    </Drawer>
  );
}

// ---- My profile ---------------------------------------------------------

function MeTab() {
  const { t, me, reload } = useSession();
  const s = t.m.settings;
  const [form, setForm] = useState({ first_name: me?.user.first_name ?? "", last_name: me?.user.last_name ?? "", phone: (me?.user as { phone?: string | null } | undefined)?.phone ?? "", preferred_locale: me?.user.preferred_locale ?? "en" });
  const [pwd, setPwd] = useState({ current_password: "", password: "", password_confirmation: "" });
  const [error, setError] = useState<string | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const save = () => {
    setError(null);
    setMessage(null);
    api("/me", { method: "PATCH", body: JSON.stringify({ ...form, last_name: blank(form.last_name), phone: blank(form.phone) }) }).then(() => { setMessage(s.saved); return reload(); }).catch((e) => setError(errorText(e, t.m.common.failed)));
  };
  const change = () => {
    setError(null);
    setMessage(null);
    api("/auth/password/change", { method: "POST", body: JSON.stringify(pwd) }).then(() => { setPwd({ current_password: "", password: "", password_confirmation: "" }); setMessage(s.passwordChanged); }).catch((e) => setError(errorText(e, t.m.common.failed)));
  };
  return (
    <div className="flex max-w-3xl flex-col gap-5">
      <Notice error={error} message={message} />
      <Card title={s.yourDetails}>
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <Label text={s.firstName}><input value={form.first_name} onChange={(e) => setForm({ ...form, first_name: e.target.value })} className={`${field} w-full`} /></Label>
          <Label text={s.lastName}><input value={form.last_name} onChange={(e) => setForm({ ...form, last_name: e.target.value })} className={`${field} w-full`} /></Label>
          <Label text={s.email}><input value={me?.user.email ?? ""} disabled dir="ltr" className={`${field} w-full bg-[#f7f6fc]`} /><span className="text-xs text-[#8a88a6]">{s.signInEmail}</span></Label>
          <Label text={s.mobile}><input value={form.phone} dir="ltr" onChange={(e) => setForm({ ...form, phone: e.target.value })} className={`${field} w-full`} /></Label>
          <Label text={s.appLanguage}><select value={form.preferred_locale} onChange={(e) => setForm({ ...form, preferred_locale: e.target.value as "en" | "ar" })} className={`${field} w-full`}><option value="en">English</option><option value="ar">العربية</option></select></Label>
        </div>
        <button type="button" onClick={save} disabled={!form.first_name} className={`${primary} mt-4`}>{t.m.common.save}</button>
      </Card>
      <Card title={s.password}>
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
          <Label text={s.currentPassword}><input type="password" autoComplete="current-password" value={pwd.current_password} onChange={(e) => setPwd({ ...pwd, current_password: e.target.value })} className={`${field} w-full`} /></Label>
          <Label text={s.newPassword}><input type="password" autoComplete="new-password" value={pwd.password} onChange={(e) => setPwd({ ...pwd, password: e.target.value })} className={`${field} w-full`} /></Label>
          <Label text={s.confirmPassword}><input type="password" autoComplete="new-password" value={pwd.password_confirmation} onChange={(e) => setPwd({ ...pwd, password_confirmation: e.target.value })} className={`${field} w-full`} /></Label>
        </div>
        <button type="button" onClick={change} disabled={!pwd.current_password || !pwd.password} className={`${secondary} mt-4`}>{s.password}</button>
      </Card>
    </div>
  );
}

// ---- Audit log ------------------------------------------------------------

const ACTION_TONE: Record<string, "blue" | "green" | "red" | "grey" | "orange" | "purple"> = { UPDATE: "blue", CREATE: "green", DELETE: "red", LOGIN: "grey", LOGOUT: "grey", LOGIN_FAILED: "orange", VIEW_SENSITIVE: "orange", EXPORT: "purple", PERMISSION_CHANGE: "orange", RESTORE: "green", IMPERSONATE: "red" };
const SKIP = ["id", "tenant_id", "created_at", "updated_at"];

function AuditTab() {
  const { t } = useSession();
  const s = t.m.settings;
  const f = useFormat();
  const [action, setAction] = useState("");
  const [who, setWho] = useState("");
  const [from, setFrom] = useState("");
  const [to, setTo] = useState("");
  const [pageNo, setPageNo] = useState(1);
  const [result, setResult] = useState<Paginated<Entry> | null>(null);
  const [open, setOpen] = useState("");
  const [people, setPeople] = useState<Person[]>([]);
  const [error, setError] = useState<string | null>(null);
  const query = useCallback(() => {
    const q = new URLSearchParams();
    if (action) q.set("filter[action]", action);
    if (who) q.set("filter[actor_user_id]", who);
    if (from) q.set("from", from);
    if (to) q.set("to", to);
    return q;
  }, [action, who, from, to]);
  useEffect(() => {
    const q = query();
    q.set("page", String(pageNo));
    q.set("per_page", "50");
    api<Paginated<Entry>>(`/audit-logs?${q}`).then(setResult).catch(() => setResult({ data: [], meta: { current_page: 1, last_page: 1, total: 0, per_page: 50 } }));
  }, [query, pageNo]);
  useEffect(() => { api<Paginated<Person>>("/users?per_page=100&sort=first_name").then((r) => setPeople(r.data)).catch(() => setPeople([])); }, []);
  const download = () => {
    setError(null);
    fetchBlob(`/audit-logs/export?${query()}`).then((b) => {
      const url = URL.createObjectURL(b);
      const a = document.createElement("a");
      a.href = url;
      a.download = `audit-log-${f.today}.xlsx`;
      a.click();
      setTimeout(() => URL.revokeObjectURL(url), 30000);
    }).catch((e) => setError(errorText(e, t.m.common.failed)));
  };
  const name = (p?: Entry["actor_user"]) => (p ? `${p.first_name ?? ""} ${p.last_name ?? ""}`.trim() || p.email : s.system);
  const show = (v: unknown) => (v === null || v === undefined || v === "" ? "–" : typeof v === "object" ? JSON.stringify(v) : String(v));
  const changes = (e: Entry) => {
    const b = e.before ?? {};
    const a = e.after ?? {};
    return [...new Set([...Object.keys(b), ...Object.keys(a)])].filter((k) => !SKIP.includes(k) && JSON.stringify(b[k]) !== JSON.stringify(a[k])).map((k) => ({ k, b: show(b[k]), a: show(a[k]) }));
  };
  return (
    <div>
      <div className="mb-3 flex flex-wrap items-end gap-2.5">
        <Label text={s.who}><select value={who} onChange={(e) => { setWho(e.target.value); setPageNo(1); }} className={field}><option value="">{s.everyone}</option>{people.map((p) => <option key={p.id} value={p.id}>{`${p.first_name ?? ""} ${p.last_name ?? ""}`.trim() || p.email}</option>)}</select></Label>
        <Label text={s.from}><input type="date" dir="ltr" value={from} onChange={(e) => { setFrom(e.target.value); setPageNo(1); }} className={field} /></Label>
        <Label text={s.to}><input type="date" dir="ltr" value={to} onChange={(e) => { setTo(e.target.value); setPageNo(1); }} className={field} /></Label>
        <span className="flex-1" />
        <button type="button" onClick={download} className={secondary}>{s.export}</button>
      </div>
      <div className="mb-3"><Chips value={action} onChange={(v) => { setAction(v); setPageNo(1); }} options={[{ value: "", label: t.m.common.all }, ...["UPDATE", "CREATE", "DELETE", "VIEW_SENSITIVE", "EXPORT", "LOGIN", "LOGIN_FAILED"].map((k) => ({ value: k, label: s.actions[k] }))]} /></div>
      <Notice error={error} />
      {result === null ? <p className="text-sm text-[#8a88a6]">{t.loading}</p> : result.data.length === 0 ? <p className="rounded-xl bg-[#f7f6fc] p-4 text-sm text-[#6b6985]">{s.noEntries}</p> : (
        <div className="overflow-hidden rounded-[18px] border border-[#eceaf5] bg-white">
          {result.data.map((e) => {
            const list = open === e.id ? changes(e) : [];
            return (
              <div key={e.id} className="border-b border-[#f0eff6] last:border-0">
                <button type="button" onClick={() => setOpen(open === e.id ? "" : e.id)} aria-expanded={open === e.id} className={`grid w-full grid-cols-[110px_1fr] items-center gap-x-3 gap-y-1 px-4 py-3 text-start text-sm sm:grid-cols-[130px_170px_150px_1fr] ${open === e.id ? "bg-[#f7f6fc]" : ""}`}>
                  <span className="text-[13px] text-[#8a88a6]">{f.dateTime(e.created_at)}</span>
                  <bdi className="font-semibold">{name(e.actor_user)}</bdi>
                  <span><Pill label={s.actions[e.action] ?? e.action} tone={ACTION_TONE[e.action] ?? "grey"} /></span>
                  <span className="text-[#3b3957]">{e.entity_type}{e.after && typeof e.after.name_en === "string" ? <> · <bdi>{e.after.name_en}</bdi></> : null}</span>
                </button>
                {open === e.id && (
                  <div className="bg-[#fbfaff] px-4 pb-4 pt-2 text-[13px]">
                    {list.length === 0 ? <p className="text-[#8a88a6]">{s.nothingChanged}</p> : (
                      <div className="grid grid-cols-[minmax(120px,180px)_1fr_1fr] gap-x-3 gap-y-1.5">
                        <span className="text-[#8a88a6]">{s.field}</span><span className="text-[#8a88a6]">{s.before}</span><span className="text-[#8a88a6]">{s.after}</span>
                        {list.map((c) => <div key={c.k} className="contents"><span className="font-semibold" dir="ltr">{c.k}</span><bdi className="break-all text-[#c0264a]">{c.b}</bdi><bdi className="break-all text-[#177a70]">{c.a}</bdi></div>)}
                      </div>
                    )}
                    {e.ip_address && <p className="mt-2 text-xs text-[#8a88a6]" dir="ltr">{e.ip_address}</p>}
                  </div>
                )}
              </div>
            );
          })}
        </div>
      )}
      <Pager page={pageNo} last={result?.meta.last_page ?? 1} onPage={setPageNo} />
    </div>
  );
}

// ---- Instagram --------------------------------------------------------------

function InstagramTab() {
  const { t, locale, can } = useSession();
  const s = t.m.settings;
  const f = useFormat();
  const [forms, setForms] = useState<RegForm[]>([]);
  const [conns, setConns] = useState<Connection[] | null>(null);
  const [webhook, setWebhook] = useState("");
  const [adding, setAdding] = useState(false);
  const [form, setForm] = useState({ page_id: "", page_name: "", app_secret: "", page_access_token: "" });
  const [error, setError] = useState<string | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const load = useCallback(() => {
    if (can("admissions.registration_form.read")) api<{ data: RegForm[] }>("/registration-forms").then((r) => setForms(r.data.filter((x) => x.is_active))).catch(() => setForms([]));
    if (can("crm.setting.read")) api<{ data: Connection[]; webhook_url: string }>("/meta-connections").then((r) => { setConns(r.data); setWebhook(r.webhook_url); }).catch(() => setConns([]));
  }, [can]);
  useEffect(() => { load(); }, [load]);
  const link = (key: string) => `${window.location.origin}/${locale}/register/?form=${key}&source=instagram`;
  const copy = (text: string) => navigator.clipboard.writeText(text).then(() => setMessage(s.copied)).catch(() => setMessage(text));
  const fail = (e: unknown) => setError(errorText(e, t.m.common.failed));
  const add = () => { setError(null); api("/meta-connections", { method: "POST", body: JSON.stringify({ ...form, page_name: blank(form.page_name) }) }).then(() => { setAdding(false); setForm({ page_id: "", page_name: "", app_secret: "", page_access_token: "" }); load(); }).catch(fail); };
  const patch = (c: Connection, body: object) => api(`/meta-connections/${c.id}`, { method: "PATCH", body: JSON.stringify(body) }).then(load).catch(fail);
  const remove = (c: Connection) => api(`/meta-connections/${c.id}`, { method: "DELETE" }).then(load).catch(fail);
  const edit = can("crm.setting.update");
  return (
    <div className="flex max-w-4xl flex-col gap-5">
      <Notice error={error} message={message} />
      {can("crm.setting.read") && <EnquiryLinkCard />}
      {can("admissions.registration_form.read") && (
        <Card title={s.igLinkTitle}>
          <p className="mb-3 text-sm text-[#6b6985]">{s.igLinkLead}</p>
          {forms.length === 0 ? <p className="text-sm text-[#8a88a6]">{s.igNoForm}</p> : forms.map((x) => (
            <div key={x.id} className="mb-2 flex flex-wrap items-center gap-2">
              <bdi className="text-sm font-semibold">{f.name(x.school?.name_en, x.school?.name_ar)}</bdi>
              <code dir="ltr" className="min-w-0 flex-1 break-all rounded-lg bg-[#f7f6fc] px-2.5 py-1.5 text-xs">{link(x.public_key)}</code>
              <button type="button" onClick={() => copy(link(x.public_key))} className={secondary}>{s.copy}</button>
            </div>
          ))}
        </Card>
      )}
      {can("crm.setting.read") && (
        <Card title={s.adsTitle}>
          <p className="mb-3 text-sm text-[#6b6985]">{s.adsLead}</p>
          <ol className="mb-4 flex list-decimal flex-col gap-1.5 ps-5 text-sm text-[#3b3957]">{s.steps.map((step) => <li key={step}>{step}</li>)}</ol>
          <div className="mb-4 flex flex-wrap items-center gap-2"><span className="text-xs text-[#8a88a6]">{s.callback}</span><code dir="ltr" className="break-all rounded-lg bg-[#f7f6fc] px-2.5 py-1.5 text-xs">{webhook}</code><button type="button" onClick={() => copy(webhook)} className={quiet}>{s.copy}</button></div>
          {(conns ?? []).map((c) => (
            <div key={c.id} className="mb-3 rounded-2xl border border-[#eceaf5] p-3.5 text-sm">
              <div className="mb-1 flex flex-wrap items-center gap-2"><bdi className="flex-1 font-semibold">{c.page_name || c.page_id}</bdi><Pill label={c.is_active ? s.active : s.paused} tone={c.is_active ? "green" : "grey"} /></div>
              <p className="text-xs text-[#8a88a6]"><span dir="ltr">{c.page_id}</span> · {s.leadsIn.replace("{n}", String(c.leads_received))}{c.last_lead_at ? ` · ${s.lastLead} ${f.dateTime(c.last_lead_at)}` : ""}</p>
              <div className="my-2 flex flex-wrap items-center gap-2"><span className="text-xs text-[#8a88a6]">{s.verifyToken}</span><code dir="ltr" className="rounded-lg bg-[#f7f6fc] px-2 py-1 text-xs">{c.verify_token}</code><button type="button" onClick={() => copy(c.verify_token)} className={quiet}>{s.copy}</button></div>
              {c.last_error && <p className="mb-2 text-xs text-[#c0264a]">{s.lastError}: <bdi>{c.last_error}</bdi></p>}
              {edit && <div className="flex gap-2"><button type="button" onClick={() => patch(c, { is_active: !c.is_active })} className={secondary}>{c.is_active ? s.pause : s.resume}</button><button type="button" onClick={() => remove(c)} className={quiet}>{s.remove}</button></div>}
            </div>
          ))}
          {edit && (adding ? (
            <div className="flex flex-col gap-2.5 rounded-2xl border border-dashed border-[#d9d5f5] p-3.5">
              <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                <Label text={s.pageId}><input dir="ltr" inputMode="numeric" value={form.page_id} onChange={(e) => setForm({ ...form, page_id: e.target.value.replace(/\D/g, "") })} className={`${field} w-full`} /></Label>
                <Label text={s.pageName}><input value={form.page_name} onChange={(e) => setForm({ ...form, page_name: e.target.value })} className={`${field} w-full`} /></Label>
                <Label text={s.appSecret}><input type="password" autoComplete="off" dir="ltr" value={form.app_secret} onChange={(e) => setForm({ ...form, app_secret: e.target.value })} className={`${field} w-full`} /></Label>
                <Label text={s.pageToken}><input type="password" autoComplete="off" dir="ltr" value={form.page_access_token} onChange={(e) => setForm({ ...form, page_access_token: e.target.value })} className={`${field} w-full`} /></Label>
              </div>
              <p className="text-xs text-[#8a88a6]">{s.keysSaved}</p>
              <button type="button" onClick={add} disabled={!form.page_id || !form.app_secret || !form.page_access_token} className={`${primary} self-start`}>{s.connect}</button>
            </div>
          ) : <button type="button" onClick={() => setAdding(true)} className={`${secondary} self-start`}>{s.addConnection}</button>)}
        </Card>
      )}
    </div>
  );
}
