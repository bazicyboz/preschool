"use client";

import { useCallback, useEffect, useMemo, useState } from "react";
import { Plus, Search, X } from "lucide-react";
import { useSession } from "@/components/AppProviders";
import { api, ApiError, type Paginated } from "@/lib/api";

type Assignment = { assignment_id: string; role_id: string; role_key: string | null; role_name_en: string | null; role_name_ar: string | null; school_id: string | null };
type User = {
  id: string;
  email: string | null;
  phone: string | null;
  first_name: string;
  last_name: string | null;
  full_name: string;
  preferred_locale: "en" | "ar";
  status: "ACTIVE" | "INVITED" | "SUSPENDED" | "DISABLED";
  last_login_at: string | null;
  roles: Assignment[];
  linked_children?: { id: string; name_en: string; name_ar: string | null }[];
};
type Role = { id: string; key: string; name_en: string; name_ar: string | null; description: string | null; is_system: boolean; users_count: number | null; permissions: string[] };
type Catalogue = Record<string, { key: string }[]>;
type Draft = { id: string | null; first_name: string; last_name: string; email: string; phone: string; preferred_locale: "en" | "ar"; roles: { role_id: string; school_id: string | null }[]; send_invite: boolean; access: "invite" | "password"; password: string; password_confirmation: string; must_change_password: boolean };

const STATUS_TINT: Record<string, { bg: string; fg: string }> = {
  ACTIVE: { bg: "#e8f7f4", fg: "#177a70" },
  INVITED: { bg: "#eaf2fe", fg: "#1f5fc0" },
  SUSPENDED: { bg: "#fff3ec", fg: "#c85a26" },
  DISABLED: { bg: "#f4f4f9", fg: "#5d5b78" },
};
const AVATARS = [["#f1effe", "#5a4bd6"], ["#e8f7f4", "#177a70"], ["#eaf2fe", "#1f5fc0"], ["#fff3ec", "#c85a26"]];
/** Order of areas in the role table, from the first part of each permission key. */
const AREAS = ["crm", "admissions", "students", "attendance", "academics", "staff", "finance", "transport", "communication", "reports", "iam", "tenancy", "portal"];
/** Which column each permission action belongs to. */
const COLUMN: Record<string, "see" | "addEdit" | "approve" | "export"> = { read: "see", approve: "approve", export: "export" };
const COLUMNS = ["see", "addEdit", "approve", "export"] as const;

const field = "h-10 rounded-[10px] border border-[#e4e3ee] bg-white px-3 text-sm text-[#1f1d3a] outline-none focus:border-brand";

export default function UsersPage() {
  const { t, can } = useSession();
  const u = t.users;
  const [tab, setTab] = useState<"people" | "roles">("people");
  const [roles, setRoles] = useState<Role[]>([]);
  const [draft, setDraft] = useState<Draft | null>(null);
  const [editing, setEditing] = useState<User | null>(null);
  const [reload, setReload] = useState(0);

  const loadRoles = useCallback(() => {
    if (can("iam.role.read")) api<{ data: Role[] }>("/roles").then((r) => setRoles(r.data)).catch(() => setRoles([]));
  }, [can]);
  useEffect(loadRoles, [loadRoles]);

  if (!can("iam.user.read")) return <p className="text-sm text-[#6b6985]">{t.dash.nothingWaiting}</p>;

  const openAdd = () => {
    const teacher = roles.find((r) => r.key === "teacher");
    setEditing(null);
    setDraft({ id: null, first_name: "", last_name: "", email: "", phone: "", preferred_locale: "en", roles: teacher ? [{ role_id: teacher.id, school_id: null }] : [], send_invite: true, access: "password", password: "", password_confirmation: "", must_change_password: true });
    setTab("people");
  };
  const openEdit = (user: User) => {
    setEditing(user);
    setDraft({
      id: user.id, first_name: user.first_name, last_name: user.last_name ?? "", email: user.email ?? "", phone: user.phone ?? "",
      preferred_locale: user.preferred_locale, roles: user.roles.map((r) => ({ role_id: r.role_id, school_id: r.school_id })), send_invite: false, access: "invite", password: "", password_confirmation: "", must_change_password: true,
    });
  };
  const close = () => {
    setDraft(null);
    setEditing(null);
  };

  return (
    <div className="-m-5 flex flex-wrap sm:-m-7">
      <section className="flex min-w-0 flex-[999_1_560px] flex-col">
        <div className="flex flex-wrap items-end gap-4 px-5 pt-6 sm:px-7">
          <div className="min-w-60 flex-1">
            <h1 className="text-[26px] font-semibold leading-tight">{u.title}</h1>
            <p className="mt-1.5 text-sm text-[#6b6985]">{u.lead}</p>
          </div>
          {can("iam.user.create") && (
            <button type="button" onClick={openAdd} className="flex h-11 items-center gap-1.5 rounded-xl bg-brand px-4 text-sm font-semibold text-white hover:brightness-110">
              <Plus className="size-4" aria-hidden />
              {u.add}
            </button>
          )}
        </div>
        <div role="tablist" className="mt-4 flex gap-1.5 border-b border-[#f0eff6] px-5 sm:px-7">
          {(["people", "roles"] as const).filter((k) => k === "people" || can("iam.role.read")).map((k) => (
            <button
              key={k}
              type="button"
              role="tab"
              aria-selected={tab === k}
              onClick={() => setTab(k)}
              className={`-mb-px border-b-2 px-3.5 py-2.5 text-sm font-semibold ${tab === k ? "border-brand text-[#1f1d3a]" : "border-transparent text-[#8a88a6]"}`}
            >
              {k === "people" ? u.people : u.roles}
            </button>
          ))}
        </div>
        {tab === "people" ? (
          <People roles={roles} onOpen={openEdit} openId={editing?.id ?? null} reload={reload} />
        ) : (
          <Roles roles={roles} onChanged={loadRoles} />
        )}
      </section>
      {draft && (
        <UserDrawer
          key={draft.id ?? "new"}
          draft={draft}
          user={editing}
          roles={roles}
          onClose={close}
          onSaved={(user) => {
            setReload((n) => n + 1);
            loadRoles();
            if (user) openEdit(user);
            else close();
          }}
        />
      )}
    </div>
  );
}

function People({ roles, onOpen, openId, reload }: { roles: Role[]; onOpen: (user: User) => void; openId: string | null; reload: number }) {
  const { t, locale } = useSession();
  const u = t.users;
  const [search, setSearch] = useState("");
  const [role, setRole] = useState("");
  const [status, setStatus] = useState("");
  const [page, setPage] = useState(1);
  const [result, setResult] = useState<Paginated<User> | null>(null);

  useEffect(() => {
    const params = new URLSearchParams({ page: String(page), per_page: "25", sort: "first_name" });
    if (search) params.set("search", search);
    if (role) params.set("role", role);
    if (status) params.set("filter[status]", status);
    const timer = setTimeout(() => {
      api<Paginated<User>>(`/users?${params}`).then(setResult).catch(() => setResult(null));
    }, 250);
    return () => clearTimeout(timer);
  }, [search, role, status, page, reload]);

  const roleName = (r: { name_en: string | null; name_ar: string | null } | { role_name_en: string | null; role_name_ar: string | null }) =>
    "name_en" in r ? (locale === "ar" && r.name_ar) || r.name_en : (locale === "ar" && r.role_name_ar) || r.role_name_en;
  const lastSeen = (iso: string | null) =>
    iso ? new Intl.DateTimeFormat(locale === "ar" ? "ar-AE-u-nu-latn" : "en-GB", { day: "numeric", month: "short", hour: "2-digit", minute: "2-digit", hour12: false, timeZone: "Asia/Dubai" }).format(new Date(iso)) : u.never;
  const chip = (active: boolean) => (active ? "bg-brand text-white" : "bg-[#f4f4f9] text-[#4b4966] hover:bg-[#ecebf5]");

  return (
    <div className="flex flex-col gap-3 px-5 py-5 sm:px-7">
      <div className="flex flex-wrap items-center gap-2.5">
        <label className="flex h-[42px] min-w-0 flex-[1_1_260px] items-center gap-2 rounded-xl bg-[#f4f4f9] px-3.5 text-sm text-[#8a88a6]">
          <Search className="size-4" aria-hidden />
          <span className="sr-only">{u.search}</span>
          <input type="search" value={search} onChange={(e) => { setSearch(e.target.value); setPage(1); }} placeholder={u.search} className="min-w-0 flex-1 bg-transparent text-[#1f1d3a] outline-none" />
        </label>
        <button type="button" onClick={() => { setRole(""); setPage(1); }} className={`h-[34px] rounded-full px-3 text-[13px] font-semibold ${chip(role === "")}`}>{u.allRoles}</button>
        {roles.map((r) => (
          <button key={r.id} type="button" onClick={() => { setRole(r.key); setPage(1); }} className={`h-[34px] rounded-full px-3 text-[13px] font-semibold ${chip(role === r.key)}`}>{roleName(r)}</button>
        ))}
      </div>
      <div className="flex flex-wrap gap-2">
        {["", "ACTIVE", "INVITED", "SUSPENDED", "DISABLED"].map((s) => (
          <button key={s || "any"} type="button" onClick={() => { setStatus(s); setPage(1); }} className={`h-[30px] rounded-full border border-[#ecebf3] px-3 text-xs font-semibold ${status === s ? "bg-[#1f1d3a] text-white" : "bg-white text-[#6b6985]"}`}>
            {s ? u.status[s] : u.anyStatus}
          </button>
        ))}
      </div>
      <div className="overflow-x-auto">
        <table className="w-full min-w-[720px] border-collapse text-sm">
          <thead>
            <tr className="text-xs text-[#8a88a6]">
              {[u.colName, u.colRoles, u.colStatus, u.colLast, ""].map((h, i) => (
                <th key={i} className="border-b border-[#efeef5] px-2 py-2.5 text-start font-medium">{h}</th>
              ))}
            </tr>
          </thead>
          <tbody>
            {result?.data.map((user, i) => {
              const tint = STATUS_TINT[user.status];
              const [abg, afg] = AVATARS[i % AVATARS.length];
              const kids = user.linked_children?.map((c) => (locale === "ar" && c.name_ar) || c.name_en).join(locale === "ar" ? "، " : ", ");
              return (
                <tr key={user.id} className={openId === user.id ? "bg-[#f7f6fc]" : ""}>
                  <td className="border-b border-[#f3f2f8] px-2 py-3">
                    <div className="flex items-center gap-2.5">
                      <span className="flex size-9 shrink-0 items-center justify-center rounded-full text-[13px] font-bold" style={{ background: abg, color: afg }}>
                        {`${user.first_name[0] ?? ""}${user.last_name?.[0] ?? ""}`.toUpperCase()}
                      </span>
                      <div className="min-w-0">
                        <div className="font-semibold"><bdi>{user.full_name}</bdi></div>
                        <div className="text-xs text-[#8a88a6]" dir="ltr">{[user.email, user.phone].filter(Boolean).join(" · ")}</div>
                      </div>
                    </div>
                  </td>
                  <td className="border-b border-[#f3f2f8] px-2 py-3">
                    <div className="flex flex-wrap gap-1.5">
                      {user.roles.map((r) => (
                        <span key={r.assignment_id} className="rounded-full bg-[#f1effe] px-2.5 py-0.5 text-xs font-semibold text-[#5a4bd6]">{roleName(r)}</span>
                      ))}
                    </div>
                    {kids && <div className="mt-1 text-xs text-[#8a88a6]">{u.linkedTo} <bdi>{kids}</bdi></div>}
                  </td>
                  <td className="border-b border-[#f3f2f8] px-2 py-3">
                    <span className="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold" style={{ background: tint.bg, color: tint.fg }}>
                      <span aria-hidden className="size-1.5 rounded-full" style={{ background: tint.fg }} />
                      {u.status[user.status]}
                    </span>
                  </td>
                  <td className="border-b border-[#f3f2f8] px-2 py-3 text-[13px] text-[#6b6985]"><bdi>{lastSeen(user.last_login_at)}</bdi></td>
                  <td className="border-b border-[#f3f2f8] px-2 py-3 text-end">
                    <button type="button" onClick={() => onOpen(user)} className="h-[34px] rounded-[10px] bg-[#f1effe] px-3.5 text-[13px] font-semibold text-brand hover:bg-[#e7e3fd]">{u.edit}</button>
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
        {result && result.data.length === 0 && <p className="mt-4 rounded-[14px] bg-[#f7f6fc] p-4 text-sm text-[#6b6985]">{u.noMatch}</p>}
        {!result && <p className="mt-4 text-sm text-[#8a88a6]">{t.loading}</p>}
      </div>
      {result && result.meta.last_page > 1 && (
        <div className="flex items-center justify-end gap-2 text-sm">
          <button type="button" disabled={page <= 1} onClick={() => setPage(page - 1)} className="h-9 rounded-lg px-3 text-brand disabled:opacity-40">‹</button>
          <span className="tabular-nums text-[#6b6985]" dir="ltr">{page} / {result.meta.last_page}</span>
          <button type="button" disabled={page >= result.meta.last_page} onClick={() => setPage(page + 1)} className="h-9 rounded-lg px-3 text-brand disabled:opacity-40">›</button>
        </div>
      )}
    </div>
  );
}

function UserDrawer({ draft: initial, user, roles, onClose, onSaved }: { draft: Draft; user: User | null; roles: Role[]; onClose: () => void; onSaved: (user: User | null) => void }) {
  const { t, me, locale, can } = useSession();
  const u = t.users;
  const [draft, setDraft] = useState(initial);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const isNew = draft.id === null;
  const isSelf = user?.id === me?.user.id;
  const assignable = roles.filter((r) => r.key !== "parent" || draft.roles.some((x) => x.role_id === r.id));
  const schools = me?.schools ?? [];
  const schoolName = (s: { name_en: string; name_ar: string | null }) => (locale === "ar" && s.name_ar) || s.name_en;

  const set = <K extends keyof Draft>(key: K, value: Draft[K]) => setDraft((d) => ({ ...d, [key]: value }));
  const toggleRole = (roleId: string) =>
    setDraft((d) => ({
      ...d,
      roles: d.roles.some((r) => r.role_id === roleId) ? d.roles.filter((r) => r.role_id !== roleId) : [...d.roles, { role_id: roleId, school_id: schools.length === 1 ? schools[0].id : null }],
    }));
  const setBranch = (roleId: string, schoolId: string) =>
    setDraft((d) => ({ ...d, roles: d.roles.map((r) => (r.role_id === roleId ? { ...r, school_id: schoolId || null } : r)) }));

  const fail = (e: unknown) => {
    if (e instanceof ApiError) setError(Object.values(e.errors)[0]?.[0] ?? e.message);
    else setError(t.m.common.failed);
  };

  const save = async () => {
    if (draft.roles.length === 0) return setError(u.needOneRole);
    if (isNew && draft.access === "password" && draft.password !== draft.password_confirmation) return setError(u.passwordsDiffer);
    setBusy(true);
    setError(null);
    setNotice(null);
    const details: Record<string, string | null> = { first_name: draft.first_name, last_name: draft.last_name || null, phone: draft.phone || null, preferred_locale: draft.preferred_locale };
    // Some logins (drivers, parents) have no email; only send it when there is one.
    if (draft.email) details.email = draft.email;
    try {
      if (isNew) {
        const access = draft.access === "password"
          ? { password: draft.password, password_confirmation: draft.password_confirmation, must_change_password: draft.must_change_password, send_invite: false }
          : { send_invite: draft.send_invite };
        await api("/users", { method: "POST", body: JSON.stringify({ ...details, roles: draft.roles, ...access }) });
        onSaved(null);
      } else {
        await api(`/users/${draft.id}`, { method: "PATCH", body: JSON.stringify(details) });
        const res = can("iam.role.update")
          ? await api<{ data: User }>(`/users/${draft.id}/roles`, { method: "PUT", body: JSON.stringify({ roles: draft.roles }) })
          : await api<{ data: User }>(`/users/${draft.id}`);
        setNotice(u.saved);
        onSaved({ ...res.data, linked_children: user?.linked_children });
      }
    } catch (e) {
      fail(e);
    } finally {
      setBusy(false);
    }
  };

  const act = async (run: () => Promise<unknown>, message: string) => {
    setBusy(true);
    setError(null);
    setNotice(null);
    try {
      await run();
      setNotice(message);
    } catch (e) {
      fail(e);
    } finally {
      setBusy(false);
    }
  };
  const setStatus = (status: User["status"]) =>
    act(async () => {
      const res = await api<{ data: User }>(`/users/${user!.id}`, { method: "PATCH", body: JSON.stringify({ status }) });
      onSaved({ ...res.data, linked_children: user?.linked_children });
    }, u.statusChanged);

  const tint = user ? STATUS_TINT[user.status] : null;
  const label = "flex flex-col gap-1.5 text-xs text-[#6b6985]";

  return (
    <aside className="flex min-w-0 flex-[1_1_360px] flex-col gap-3.5 border-s border-[#f0eff6] bg-[#fbfbfe] p-5 sm:p-6 lg:max-w-[440px]">
      <div className="flex items-center gap-2.5">
        <h2 className="flex-1 text-lg font-semibold"><bdi>{isNew ? u.add : user?.full_name}</bdi></h2>
        <button type="button" onClick={onClose} aria-label={t.cancel} className="flex size-[34px] items-center justify-center rounded-[10px] bg-[#f1effe] text-brand">
          <X className="size-4" aria-hidden />
        </button>
      </div>
      {user && tint && (
        <span className="inline-flex w-fit items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold" style={{ background: tint.bg, color: tint.fg }}>{u.status[user.status]}</span>
      )}
      <div className="grid grid-cols-2 gap-2.5">
        <label className={label}>{u.firstName}<input value={draft.first_name} onChange={(e) => set("first_name", e.target.value)} className={field} required /></label>
        <label className={label}>{u.lastName}<input value={draft.last_name} onChange={(e) => set("last_name", e.target.value)} className={field} /></label>
      </div>
      <label className={label}>{u.email}<input type="email" dir="ltr" value={draft.email} onChange={(e) => set("email", e.target.value)} className={field} required /></label>
      <div className="grid grid-cols-2 gap-2.5">
        <label className={label}>{u.phone}<input type="tel" dir="ltr" value={draft.phone} onChange={(e) => set("phone", e.target.value)} className={field} /></label>
        <label className={label}>
          {u.language}
          <select value={draft.preferred_locale} onChange={(e) => set("preferred_locale", e.target.value as "en" | "ar")} className={field}>
            <option value="en">English</option>
            <option value="ar">العربية</option>
          </select>
        </label>
      </div>

      <div>
        <p className="mb-2 mt-1 text-[13px] font-semibold">{u.rolesAndBranch}</p>
        <div className="flex flex-col gap-1.5">
          {assignable.map((r) => {
            const chosen = draft.roles.find((x) => x.role_id === r.id);
            const locked = !isNew && !can("iam.role.update");
            return (
              <div key={r.id} className={`flex flex-wrap items-center gap-2 rounded-[10px] px-2.5 py-2 text-[13px] ${chosen ? "bg-[#f1effe]" : "bg-white"}`}>
                <label className="flex flex-1 items-center gap-2">
                  <input type="checkbox" checked={!!chosen} disabled={locked} onChange={() => toggleRole(r.id)} className="size-4 accent-[#6c5ce7]" />
                  {(locale === "ar" && r.name_ar) || r.name_en}
                </label>
                {chosen && schools.length > 0 && (
                  <select aria-label={u.rolesAndBranch} value={chosen.school_id ?? ""} disabled={locked} onChange={(e) => setBranch(r.id, e.target.value)} className="h-8 rounded-lg border border-[#e4e3ee] bg-white px-2 text-xs">
                    <option value="">{u.allBranches}</option>
                    {schools.map((s) => <option key={s.id} value={s.id}>{schoolName(s)}</option>)}
                  </select>
                )}
              </div>
            );
          })}
        </div>
        {isNew && <p className="mt-2 text-xs text-[#8a88a6]">{u.parentNote}</p>}
      </div>

      {user?.linked_children && user.linked_children.length > 0 && (
        <p className="rounded-[10px] bg-[#e8f7f4] px-3 py-2.5 text-[13px] text-[#177a70]">
          {u.linkedTo} <bdi>{user.linked_children.map((c) => (locale === "ar" && c.name_ar) || c.name_en).join(locale === "ar" ? "، " : ", ")}</bdi>
        </p>
      )}
      {isNew && (
        <fieldset className="flex flex-col gap-2.5 rounded-2xl border border-[#f0eff6] p-3.5">
          <legend className="px-1 text-[13px] font-semibold text-[#3b3957]">{u.howSignIn}</legend>
          <div className="flex flex-wrap gap-2">
            {(["invite", "password"] as const).map((a) => (
              <label key={a} className={`flex cursor-pointer items-center gap-2 rounded-xl border px-3 py-2 text-[13px] ${draft.access === a ? "border-[#6c5ce7] bg-[#fbfaff]" : "border-[#e4e3ee]"}`}>
                <input type="radio" name="access" checked={draft.access === a} onChange={() => set("access", a)} className="accent-[#6c5ce7]" />
                {a === "invite" ? u.byInvite : u.byPassword}
              </label>
            ))}
          </div>
          {draft.access === "invite" ? (
            <label className="flex items-center gap-2 text-[13px]">
              <input type="checkbox" checked={draft.send_invite} onChange={(e) => set("send_invite", e.target.checked)} className="size-4 accent-[#6c5ce7]" />
              {u.sendInvite}
            </label>
          ) : <PasswordFields draft={draft} set={(k, v) => set(k, v as Draft[typeof k])} />}
        </fieldset>
      )}

      {error && <p role="alert" className="rounded-xl bg-red-50 p-3 text-sm text-red-700">{error}</p>}
      {notice && <p role="status" className="rounded-xl bg-[#f1effe] p-3 text-sm text-[#5a4bd6]">{notice}</p>}

      {(isNew ? can("iam.user.create") : can("iam.user.update")) && (
        <div className="flex flex-wrap gap-2">
          <button type="button" onClick={save} disabled={busy} className="h-[42px] rounded-xl bg-brand px-5 text-sm font-semibold text-white hover:brightness-110 disabled:opacity-60">{isNew ? (draft.access === "password" || !draft.send_invite ? u.add : u.addAndInvite) : u.save}</button>
          <button type="button" onClick={onClose} className="h-[42px] rounded-xl px-4 text-sm text-[#6b6985] hover:bg-slate-50">{t.cancel}</button>
        </div>
      )}

      {user && can("iam.user.update") && !isSelf && user.status !== "SUSPENDED" && user.status !== "DISABLED" && (
        <SetPassword user={user} onDone={(x) => onSaved(x)} />
      )}

      {user && can("iam.user.update") && (
        <div className="flex flex-col gap-2 border-t border-[#efeef5] pt-3.5">
          <p className="text-[13px] font-semibold">{u.access}</p>
          {isSelf ? (
            <p className="text-xs text-[#8a88a6]">{u.yourself}</p>
          ) : (
            <>
              {user.status === "INVITED" && can("iam.user.create") && (
                <Action label={u.resendInvite} hint={u.resendHint} colour="#6c5ce7" disabled={busy} onClick={() => act(() => api(`/users/${user.id}/invite`, { method: "POST" }), u.inviteSent)} />
              )}
              {user.status === "ACTIVE" && user.email && (
                <Action label={u.passwordLink} hint={u.passwordHint} colour="#6c5ce7" disabled={busy} onClick={() => act(() => api(`/users/${user.id}/password-link`, { method: "POST" }), u.passwordSent)} />
              )}
              {user.status === "SUSPENDED" || user.status === "DISABLED" ? (
                <Action label={u.reactivate} hint={u.reactivateHint} colour="#177a70" disabled={busy} onClick={() => setStatus("ACTIVE")} />
              ) : (
                user.status !== "INVITED" && <Action label={u.suspend} hint={u.suspendHint} colour="#c85a26" disabled={busy} onClick={() => setStatus("SUSPENDED")} />
              )}
              {user.status !== "DISABLED" && (
                <Action label={u.disable} hint={u.disableHint} colour="#c0264a" disabled={busy} onClick={() => window.confirm(u.confirmDisable) && setStatus("DISABLED")} />
              )}
            </>
          )}
        </div>
      )}
    </aside>
  );
}

function Action({ label, hint, colour, onClick, disabled }: { label: string; hint: string; colour: string; onClick: () => void; disabled?: boolean }) {
  return (
    <button type="button" onClick={onClick} disabled={disabled} className="flex flex-col items-start gap-0.5 rounded-xl border border-[#ecebf3] bg-white px-3 py-2.5 text-start hover:bg-[#fbfbfe] disabled:opacity-60">
      <span className="text-[13px] font-semibold" style={{ color: colour }}>{label}</span>
      <span className="text-xs text-[#8a88a6]">{hint}</span>
    </button>
  );
}

function Roles({ roles, onChanged }: { roles: Role[]; onChanged: () => void }) {
  const { t, locale, can } = useSession();
  const u = t.users;
  const [pickedId, setPickedId] = useState<string | null>(null);
  const [catalogue, setCatalogue] = useState<Catalogue>({});
  const [checked, setChecked] = useState<string[] | null>(null);
  const [creating, setCreating] = useState(false);
  const [form, setForm] = useState({ name_en: "", name_ar: "", clone_from: "" });
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);

  useEffect(() => {
    api<{ data: Catalogue }>("/permissions").then((r) => setCatalogue(r.data)).catch(() => setCatalogue({}));
  }, []);

  const picked = roles.find((r) => r.id === pickedId) ?? roles.find((r) => r.key === "teacher") ?? roles[0];
  const name = (r: Role) => (locale === "ar" && r.name_ar) || r.name_en;
  const granted = checked ?? picked?.permissions ?? [];
  const editable = !!picked && !picked.is_system && can("iam.role.update");

  /** Every permission key, by area and column, from the catalogue. */
  const grid = useMemo(() => {
    const keys = Object.values(catalogue).flat().map((p) => p.key);
    const areas = [...AREAS, ...new Set(keys.map((k) => k.split(".")[0]))].filter((a, i, all) => all.indexOf(a) === i && keys.some((k) => k.startsWith(`${a}.`)));
    return areas.map((area) => ({
      area,
      cells: COLUMNS.map((col) => keys.filter((k) => k.startsWith(`${area}.`) && (COLUMN[k.split(".").at(-1) ?? ""] ?? "addEdit") === col)),
    }));
  }, [catalogue]);

  const toggleCell = (keys: string[]) => {
    const all = keys.every((k) => granted.includes(k));
    setChecked(all ? granted.filter((k) => !keys.includes(k)) : [...new Set([...granted, ...keys])]);
  };

  const savePermissions = () => {
    if (!picked || !checked) return;
    setError(null);
    api(`/roles/${picked.id}/permissions`, { method: "PUT", body: JSON.stringify({ permissions: checked }) })
      .then(() => {
        setChecked(null);
        setNotice(u.saved);
        onChanged();
      })
      .catch((e: Error) => setError(e.message));
  };

  const createRole = () => {
    setError(null);
    const key = `custom_${form.name_en.toLowerCase().replace(/[^a-z0-9]+/g, "_").replace(/^_+|_+$/g, "").slice(0, 40) || "role"}_${Date.now().toString(36).slice(-4)}`;
    api<{ data: Role }>("/roles", { method: "POST", body: JSON.stringify({ key, name_en: form.name_en, name_ar: form.name_ar || null, clone_from: form.clone_from || null }) })
      .then((r) => {
        setCreating(false);
        setForm({ name_en: "", name_ar: "", clone_from: "" });
        setPickedId(r.data.id);
        setChecked(null);
        onChanged();
      })
      .catch((e: unknown) => setError(e instanceof ApiError ? Object.values(e.errors)[0]?.[0] ?? e.message : t.m.common.failed));
  };

  return (
    <div className="flex flex-wrap gap-5 px-5 py-5 sm:px-7">
      <div className="flex min-w-0 flex-[1_1_260px] flex-col gap-2 lg:max-w-[320px]">
        {roles.map((r) => (
          <button
            key={r.id}
            type="button"
            onClick={() => { setPickedId(r.id); setChecked(null); setNotice(null); }}
            className={`flex items-center gap-2.5 rounded-[14px] border px-3.5 py-3 text-start ${picked?.id === r.id ? "border-[#c9c2fb] bg-[#f1effe]" : "border-[#ecebf3] bg-white"}`}
          >
            <span className="flex-1">
              <span className="block text-sm font-semibold">{name(r)}</span>
              <span className="block text-xs text-[#8a88a6]">{r.is_system ? u.systemRole : u.customRole}</span>
            </span>
            <span className="text-xs font-semibold tabular-nums text-brand">{r.users_count ?? 0}</span>
          </button>
        ))}
        {can("iam.role.create") && !creating && (
          <button type="button" onClick={() => setCreating(true)} className="h-10 rounded-xl border border-dashed border-[#c9c7da] text-[13px] font-semibold text-brand">+ {u.newCustomRole}</button>
        )}
        {creating && (
          <div className="flex flex-col gap-2 rounded-[14px] border border-[#ecebf3] p-3">
            <input placeholder={u.roleName} value={form.name_en} onChange={(e) => setForm({ ...form, name_en: e.target.value })} className={field} />
            <input placeholder={u.roleNameAr} dir="rtl" value={form.name_ar} onChange={(e) => setForm({ ...form, name_ar: e.target.value })} className={field} />
            <label className="flex flex-col gap-1 text-xs text-[#6b6985]">
              {u.startFrom}
              <select value={form.clone_from} onChange={(e) => setForm({ ...form, clone_from: e.target.value })} className={field}>
                <option value="">—</option>
                {roles.map((r) => <option key={r.id} value={r.id}>{name(r)}</option>)}
              </select>
            </label>
            <div className="flex gap-2">
              <button type="button" disabled={!form.name_en.trim()} onClick={createRole} className="h-9 rounded-lg bg-brand px-3.5 text-[13px] font-semibold text-white disabled:opacity-50">{u.createRole}</button>
              <button type="button" onClick={() => setCreating(false)} className="h-9 rounded-lg px-3 text-[13px] text-[#6b6985]">{t.cancel}</button>
            </div>
          </div>
        )}
      </div>

      {picked && (
        <div className="min-w-0 flex-[999_1_420px]">
          <h2 className="text-lg font-semibold">{name(picked)}</h2>
          <p className="mb-3.5 mt-1 text-[13px] text-[#6b6985]">{picked.description ?? ""} {editable ? u.editPermissions : ""}</p>
          <div className="overflow-x-auto">
            <table className="w-full min-w-[480px] border-collapse text-[13px]">
              <thead>
                <tr className="text-xs text-[#8a88a6]">
                  <th className="border-b border-[#efeef5] p-2 text-start font-medium">{u.area}</th>
                  {COLUMNS.map((c) => <th key={c} className="border-b border-[#efeef5] p-2 font-medium">{u[c]}</th>)}
                </tr>
              </thead>
              <tbody>
                {grid.map((row) => (
                  <tr key={row.area}>
                    <td className="border-b border-[#f3f2f8] p-2.5 font-medium">{u.areas[row.area] ?? row.area}</td>
                    {row.cells.map((keys, i) => {
                      if (keys.length === 0) return <td key={i} className="border-b border-[#f3f2f8] p-2.5" />;
                      const have = keys.filter((k) => granted.includes(k)).length;
                      const state = have === 0 ? "none" : have === keys.length ? "all" : "some";
                      const mark = (
                        <span
                          className={`inline-flex size-[22px] items-center justify-center rounded-[7px] text-[12px] font-bold ${state === "all" ? "bg-brand text-white" : state === "some" ? "bg-[#c9c2fb] text-[#3e2fb8]" : "bg-[#efeef5] text-transparent"}`}
                          aria-label={state === "none" ? "" : state === "all" ? u[COLUMNS[i]] : `${u.some}: ${u[COLUMNS[i]]}`}
                          title={keys.join("\n")}
                        >
                          {state === "all" ? "✓" : state === "some" ? "–" : ""}
                        </span>
                      );
                      return (
                        <td key={i} className="border-b border-[#f3f2f8] p-2.5 text-center">
                          {editable ? <button type="button" onClick={() => toggleCell(keys)}>{mark}</button> : mark}
                        </td>
                      );
                    })}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
          {error && <p role="alert" className="mt-3 rounded-xl bg-red-50 p-3 text-sm text-red-700">{error}</p>}
          {notice && <p role="status" className="mt-3 rounded-xl bg-[#f1effe] p-3 text-sm text-[#5a4bd6]">{notice}</p>}
          {editable && checked && (
            <button type="button" onClick={savePermissions} className="mt-3 h-10 rounded-xl bg-brand px-4 text-sm font-semibold text-white">{u.savePermissions}</button>
          )}
          <p className="mt-3.5 text-xs text-[#8a88a6]">{u.rolesNote}</p>
        </div>
      )}
    </div>
  );
}

type Pw = { password: string; password_confirmation: string; must_change_password: boolean };

function PasswordFields({ draft, set }: { draft: Pw; set: <K extends keyof Pw>(k: K, v: Pw[K]) => void }) {
  const { t } = useSession();
  const u = t.users;
  const [show, setShow] = useState(false);
  const input = "h-10 w-full rounded-[10px] border border-[#e4e3ee] bg-white px-3 text-sm outline-none focus:border-[#6c5ce7]";
  const differ = draft.password_confirmation !== "" && draft.password !== draft.password_confirmation;
  return (
    <div className="flex flex-col gap-2.5">
      <label className="flex flex-col gap-1 text-[13px] font-semibold text-[#3b3957]">
        {u.password}
        <span className="flex gap-2">
          <input type={show ? "text" : "password"} autoComplete="new-password" dir="ltr" value={draft.password} onChange={(e) => set("password", e.target.value)} className={input} />
          <button type="button" onClick={() => setShow(!show)} className="h-10 shrink-0 rounded-[10px] bg-[#f4f4f9] px-3 text-[13px] font-semibold text-[#3b3957]">{show ? u.hide : u.show}</button>
        </span>
      </label>
      <label className="flex flex-col gap-1 text-[13px] font-semibold text-[#3b3957]">
        {u.confirmPassword}
        <input type={show ? "text" : "password"} autoComplete="new-password" dir="ltr" value={draft.password_confirmation} onChange={(e) => set("password_confirmation", e.target.value)} className={input} />
      </label>
      <p className={`text-xs ${differ ? "text-red-700" : "text-[#8a88a6]"}`}>{differ ? u.passwordsDiffer : u.passwordRule}</p>
      <label className="flex items-center gap-2 text-[13px]">
        <input type="checkbox" checked={draft.must_change_password} onChange={(e) => set("must_change_password", e.target.checked)} className="size-4 accent-[#6c5ce7]" />
        {u.mustChange}
      </label>
      <p className="text-xs text-[#8a88a6]">{u.passwordNote}</p>
    </div>
  );
}

/** Edit user: an admin sets a new password; the person is signed out everywhere. */
function SetPassword({ user, onDone }: { user: User; onDone: (u: User) => void }) {
  const { t } = useSession();
  const u = t.users;
  const [pw, setPw] = useState<Pw>({ password: "", password_confirmation: "", must_change_password: true });
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  const save = async () => {
    if (pw.password !== pw.password_confirmation) return setError(u.passwordsDiffer);
    setBusy(true);
    setError(null);
    setNotice(null);
    try {
      const res = await api<{ data: User }>(`/users/${user.id}/password`, { method: "PUT", body: JSON.stringify(pw) });
      setPw({ password: "", password_confirmation: "", must_change_password: true });
      setNotice(u.passwordSet);
      onDone({ ...res.data, linked_children: user.linked_children });
    } catch (e) {
      setError(e instanceof ApiError ? e.message : t.m.common.failed);
    } finally {
      setBusy(false);
    }
  };
  return (
    <div className="flex flex-col gap-2.5 border-t border-[#efeef5] pt-3.5">
      <p className="text-[13px] font-semibold">{u.setNewPassword}</p>
      <PasswordFields draft={pw} set={(k, v) => setPw((x) => ({ ...x, [k]: v }))} />
      {error && <p role="alert" className="rounded-xl bg-red-50 p-3 text-sm text-red-700">{error}</p>}
      {notice && <p role="status" className="rounded-xl bg-[#f1effe] p-3 text-sm text-[#5a4bd6]">{notice}</p>}
      <button type="button" onClick={save} disabled={busy || !pw.password || !pw.password_confirmation} className="h-[42px] w-fit rounded-xl bg-[#f1effe] px-5 text-sm font-semibold text-[#5a4bd6] disabled:opacity-60">{u.setPasswordButton}</button>
    </div>
  );
}
