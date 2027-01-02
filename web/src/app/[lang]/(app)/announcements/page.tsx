"use client";

import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { AddButton, Drawer, errorText, field, Label, Notice, PageHeader, Pill, primary, textarea, useFormat } from "@/components/kit";
import { fill } from "@/components/pickers";
import { MessagesNav } from "@/components/SubNav";
import { api, type Paginated } from "@/lib/api";
import { classesPath, type ClassSection, pickablePrograms, type Program, useLookup } from "@/lib/lookups";
import type { Announcement } from "@/lib/models";

export default function AnnouncementsPage() {
  const { t, can } = useSession();
  const m = t.m;
  const an = m.announcements;
  const f = useFormat();
  const [rows, setRows] = useState<Announcement[] | null>(null);
  const [writing, setWriting] = useState(false);
  const [reload, setReload] = useState(0);
  const [message, setMessage] = useState<string | null>(null);

  useEffect(() => {
    api<Paginated<Announcement>>("/announcements?per_page=50&sort=-created_at").then((r) => setRows(r.data)).catch(() => setRows([]));
  }, [reload]);

  if (!can("communication.announcement.read")) return <p className="text-sm text-[#6b6985]">{m.common.noAccess}</p>;
  const now = f.today;

  return (
    <div>
      <MessagesNav />
      <PageHeader title={an.title} lead={an.lead} action={can("communication.announcement.create") ? <AddButton label={an.newAnnouncement} onClick={() => setWriting(true)} /> : undefined} />
      <div className="mb-3"><Notice message={message} /></div>
      {rows === null && <p className="text-sm text-[#8a88a6]">{t.loading}</p>}
      {rows?.length === 0 && <p className="rounded-[14px] bg-[#f7f6fc] p-4 text-sm text-[#6b6985]">{an.noAnnouncements}</p>}
      <div className="flex flex-col gap-3">
        {rows?.map((a) => (
          <article key={a.id} className="rounded-2xl border border-[#f0eff6] p-4">
            <div className="mb-1.5 flex flex-wrap items-center gap-2">
              <h2 className="flex-1 font-semibold"><bdi>{f.name(a.title_en, a.title_ar)}</bdi></h2>
              {a.is_pinned && <Pill label={an.pinned} tone="purple" />}
              {a.publish_at && a.publish_at.slice(0, 10) > now && <Pill label={an.scheduled} tone="orange" />}
              <span className="text-xs text-[#8a88a6]">{f.dateTime(a.publish_at ?? a.created_at)}</span>
            </div>
            <p className="line-clamp-3 whitespace-pre-line text-sm text-[#4b4966]"><bdi>{f.name(a.body_en, a.body_ar)}</bdi></p>
            <div className="mt-2 flex flex-wrap gap-1.5">
              {a.audiences?.map((x) => <Pill key={x.id} label={an.audiences[x.audience_type] ?? x.audience_type} tone="blue" />)}
              {a.channels.map((c) => <Pill key={c} label={an.channelNames[c] ?? c} />)}
            </div>
          </article>
        ))}
      </div>
      {writing && <Write onClose={() => setWriting(false)} onSent={(n) => { setWriting(false); setMessage(n === null ? an.willSend : fill(an.sentTo, { n })); setReload((x) => x + 1); }} />}
    </div>
  );
}

function Write({ onClose, onSent }: { onClose: () => void; onSent: (recipients: number | null) => void }) {
  const { t, me } = useSession();
  const m = t.m;
  const an = m.announcements;
  const f = useFormat();
  const programs = useLookup<Program>("/programs");
  const classes = useLookup<ClassSection>(classesPath);
  const [form, setForm] = useState({ school_id: me?.schools[0]?.id ?? "", title_en: "", title_ar: "", body_en: "", body_ar: "", publish_at: "", expires_at: "", is_pinned: false });
  const [audience, setAudience] = useState({ audience_type: "PARENTS", target_id: "" });
  const [channels, setChannels] = useState<string[]>(["IN_APP"]);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const set = (k: keyof typeof form, v: string | boolean) => setForm((x) => ({ ...x, [k]: v }));
  const targets = audience.audience_type === "SCHOOL" ? (me?.schools ?? []).map((s) => ({ id: s.id, label: f.name(s.name_en, s.name_ar) }))
    : audience.audience_type === "PROGRAM" ? pickablePrograms(programs).map((p) => ({ id: p.id, label: f.name(p.name_en, p.name_ar) }))
    : audience.audience_type === "SECTION" ? classes.map((c) => ({ id: c.id, label: c.name }))
    : null;
  const targetId = targets ? audience.target_id || targets[0]?.id || "" : null;

  const send = () => {
    setBusy(true);
    setError(null);
    const body = {
      ...form,
      school_id: form.school_id || null,
      title_ar: form.title_ar || null,
      body_ar: form.body_ar || null,
      publish_at: form.publish_at ? `${form.publish_at}:00+04:00` : null,
      expires_at: form.expires_at ? `${form.expires_at}T23:59:00+04:00` : null,
      channels,
      audiences: [{ audience_type: audience.audience_type, target_id: targetId }],
    };
    api<{ recipients: number | null }>("/announcements", { method: "POST", body: JSON.stringify(body) })
      .then((r) => onSent(r.recipients))
      .catch((e) => setError(errorText(e, m.common.failed)))
      .finally(() => setBusy(false));
  };

  return (
    <Drawer title={an.newAnnouncement} onClose={onClose}>
      <Label text={an.titleEn}><input value={form.title_en} onChange={(e) => set("title_en", e.target.value)} className={field} /></Label>
      <Label text={an.bodyEn}><textarea value={form.body_en} onChange={(e) => set("body_en", e.target.value)} className={`${textarea} min-h-28`} /></Label>
      <Label text={an.titleAr}><input dir="rtl" value={form.title_ar} onChange={(e) => set("title_ar", e.target.value)} className={field} /></Label>
      <Label text={an.bodyAr}><textarea dir="rtl" value={form.body_ar} onChange={(e) => set("body_ar", e.target.value)} className={`${textarea} min-h-28`} /></Label>
      {(me?.schools.length ?? 0) > 1 && (
        <Label text={m.common.branch}>
          <select value={form.school_id} onChange={(e) => set("school_id", e.target.value)} className={field}>
            <option value="">{m.common.all}</option>
            {me!.schools.map((s) => <option key={s.id} value={s.id}>{f.name(s.name_en, s.name_ar)}</option>)}
          </select>
        </Label>
      )}
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={an.audience}>
          <select value={audience.audience_type} onChange={(e) => setAudience({ audience_type: e.target.value, target_id: "" })} className={field}>
            {Object.keys(an.audiences).map((k) => <option key={k} value={k}>{an.audiences[k]}</option>)}
          </select>
        </Label>
        {targets && (
          <Label text={an.audiences[audience.audience_type]}>
            <select value={targetId ?? ""} onChange={(e) => setAudience({ ...audience, target_id: e.target.value })} className={field}>
              {targets.map((x) => <option key={x.id} value={x.id}>{x.label}</option>)}
            </select>
          </Label>
        )}
      </div>
      <fieldset className="flex flex-wrap gap-4 text-sm">
        <legend className="mb-1.5 text-xs text-[#6b6985]">{an.channels}</legend>
        {Object.keys(an.channelNames).map((c) => (
          <label key={c} className="flex items-center gap-2">
            <input type="checkbox" checked={channels.includes(c)} onChange={(e) => setChannels(e.target.checked ? [...channels, c] : channels.filter((x) => x !== c))} className="accent-[#6c5ce7]" />
            {an.channelNames[c]}
          </label>
        ))}
      </fieldset>
      {channels.includes("EMAIL") && !form.publish_at && <Notice message={an.emailWarning} />}
      <div className="grid grid-cols-2 gap-2.5">
        <Label text={an.publishAt}><input type="datetime-local" value={form.publish_at} onChange={(e) => set("publish_at", e.target.value)} className={field} /></Label>
        <Label text={an.expiresAt}><input type="date" value={form.expires_at} onChange={(e) => set("expires_at", e.target.value)} className={field} /></Label>
      </div>
      <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={form.is_pinned} onChange={(e) => set("is_pinned", e.target.checked)} className="accent-[#6c5ce7]" />{an.pinned}</label>
      <Notice error={error} />
      <button type="button" onClick={send} disabled={busy || !form.title_en.trim() || !form.body_en.trim() || channels.length === 0 || (targets !== null && !targetId)} className={primary}>{m.messages.send}</button>
    </Drawer>
  );
}
