"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { AddButton, Drawer, errorText, field, Label, Notice, PageHeader, primary, textarea, useFormat } from "@/components/kit";
import { Picker } from "@/components/pickers";
import { MessagesNav } from "@/components/SubNav";
import { api } from "@/lib/api";
import type { ChatMessage, Conversation, Student } from "@/lib/models";

type Child = { id: string; first_name_en: string; last_name_en: string | null; first_name_ar: string | null };

export default function MessagesPage() {
  const { t, can, me } = useSession();
  const m = t.m;
  const ms = m.messages;
  const f = useFormat();
  const [list, setList] = useState<Conversation[] | null>(null);
  const [openId, setOpenId] = useState("");
  const [thread, setThread] = useState<ChatMessage[] | null>(null);
  const [body, setBody] = useState("");
  const [starting, setStarting] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const end = useRef<HTMLDivElement>(null);
  const reader = can("communication.message.read") || can("portal.message.read");
  const writer = can("communication.message.create") || can("portal.message.create");

  const loadList = useCallback(() => api<{ data: Conversation[] }>("/conversations").then((r) => setList(r.data)).catch(() => setList([])), []);
  const loadThread = useCallback((id: string) => api<{ data: ChatMessage[] }>(`/conversations/${id}/messages`).then((r) => setThread(r.data)).catch((e) => setError(errorText(e, m.common.failed))), [m.common.failed]);
  useEffect(() => { loadList(); }, [loadList]);
  useEffect(() => {
    if (!openId) return;
    loadThread(openId).then(loadList);
  }, [openId, loadThread, loadList]);
  useEffect(() => { end.current?.scrollIntoView({ block: "end" }); }, [thread]);

  if (!reader) return <p className="text-sm text-[#6b6985]">{m.common.noAccess}</p>;
  const childName = (c?: Child | null) => (c ? f.name(`${c.first_name_en} ${c.last_name_en ?? ""}`, c.first_name_ar) : "");
  const current = list?.find((c) => c.id === openId);

  const send = () => {
    setBusy(true);
    setError(null);
    api(`/conversations/${openId}/messages`, { method: "POST", body: JSON.stringify({ body }) })
      .then(() => { setBody(""); return loadThread(openId); })
      .then(loadList)
      .catch((e) => setError(errorText(e, m.common.failed)))
      .finally(() => setBusy(false));
  };

  return (
    <div>
      <MessagesNav />
      <PageHeader title={ms.title} lead={ms.lead} action={writer ? <AddButton label={ms.newConversation} onClick={() => setStarting(true)} /> : undefined} />
      <div className="grid min-h-[480px] gap-4 lg:grid-cols-[320px_1fr]">
        <ul className="flex flex-col gap-1.5">
          {list === null && <li className="text-sm text-[#8a88a6]">{t.loading}</li>}
          {list?.length === 0 && <li className="rounded-[14px] bg-[#f7f6fc] p-4 text-sm text-[#6b6985]">{ms.noConversations}</li>}
          {list?.map((c) => (
            <li key={c.id}>
              <button type="button" aria-pressed={openId === c.id} onClick={() => { setOpenId(c.id); setThread(null); }} className={`w-full rounded-xl px-3 py-2.5 text-start ${openId === c.id ? "bg-[#f1effe]" : "bg-[#f7f6fc] hover:bg-[#f1effe]"}`}>
                <div className="flex items-center gap-2">
                  <bdi className={`flex-1 text-sm ${c.unread ? "font-bold" : "font-semibold"}`}>{c.subject}</bdi>
                  {c.unread > 0 && <span className="flex h-5 min-w-5 items-center justify-center rounded-full bg-brand px-1.5 text-[11px] font-bold text-white">{c.unread}</span>}
                </div>
                <div className="mt-0.5 flex items-center gap-2 text-xs text-[#8a88a6]">
                  <bdi className="flex-1">{childName(c.student)}</bdi>
                  <span>{f.dateTime(c.last_message_at)}</span>
                </div>
              </button>
            </li>
          ))}
        </ul>
        <section className="flex flex-col rounded-2xl border border-[#f0eff6]">
          {!openId ? <p className="m-auto p-6 text-sm text-[#8a88a6]">{ms.pick}</p> : (
            <>
              <header className="border-b border-[#f0eff6] px-4 py-3">
                <h2 className="font-semibold"><bdi>{current?.subject}</bdi></h2>
                <p className="text-xs text-[#8a88a6]">{ms.about} <bdi>{childName(current?.student)}</bdi></p>
              </header>
              <div className="flex max-h-[520px] flex-1 flex-col gap-2 overflow-y-auto p-4">
                {thread === null && <p className="text-sm text-[#8a88a6]">{t.loading}</p>}
                {thread?.map((msg) => {
                  const mine = msg.sender_id === me?.user.id;
                  return (
                    <div key={msg.id} className={`max-w-[80%] rounded-2xl px-3.5 py-2.5 text-sm ${mine ? "self-end bg-brand text-white" : "self-start bg-[#f4f4f9]"}`}>
                      <div className={`mb-0.5 text-[11px] ${mine ? "text-white/80" : "text-[#8a88a6]"}`}>
                        <bdi>{mine ? ms.you : msg.sender ? `${msg.sender.first_name} ${msg.sender.last_name ?? ""}` : ""}</bdi> · {f.dateTime(msg.created_at)}
                      </div>
                      <p className="whitespace-pre-line"><bdi>{msg.body}</bdi></p>
                    </div>
                  );
                })}
                <div ref={end} />
              </div>
              {writer && (
                <div className="flex gap-2 border-t border-[#f0eff6] p-3">
                  <textarea aria-label={ms.reply} placeholder={ms.reply} value={body} onChange={(e) => setBody(e.target.value)} className={`${textarea} min-h-11 flex-1`} />
                  <button type="button" onClick={send} disabled={busy || !body.trim()} className={`${primary} self-end`}>{ms.send}</button>
                </div>
              )}
              <div className="px-3 pb-3"><Notice error={error} /></div>
            </>
          )}
        </section>
      </div>
      {starting && <NewConversation onClose={() => setStarting(false)} onStarted={(id) => { setStarting(false); loadList().then(() => setOpenId(id)); }} />}
    </div>
  );
}

function NewConversation({ onClose, onStarted }: { onClose: () => void; onStarted: (id: string) => void }) {
  const { t, can } = useSession();
  const m = t.m;
  const ms = m.messages;
  const f = useFormat();
  const staffSide = can("students.student.read");
  const [children, setChildren] = useState<Child[]>([]);
  const [form, setForm] = useState({ student_id: "", subject: "", body: "" });
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    if (staffSide) return;
    api<{ data: Child[] }>("/parent/children").then((r) => setChildren(r.data)).catch(() => setChildren([]));
  }, [staffSide]);

  const studentId = form.student_id || (staffSide ? "" : children[0]?.id ?? "");
  const save = () => {
    setBusy(true);
    setError(null);
    api<{ data: Conversation }>("/conversations", { method: "POST", body: JSON.stringify({ ...form, student_id: studentId }) })
      .then((r) => onStarted(r.data.id))
      .catch((e) => setError(errorText(e, m.common.failed)))
      .finally(() => setBusy(false));
  };

  return (
    <Drawer title={ms.newConversation} onClose={onClose}>
      {staffSide ? (
        <Picker<Student>
          label={ms.about}
          placeholder={m.students.search}
          path="/students?filter[status]=ACTIVE"
          value={form.student_id}
          onPick={(s) => setForm({ ...form, student_id: s.id })}
          render={(s) => <><bdi className="flex-1">{f.name(`${s.first_name_en} ${s.last_name_en ?? ""}`, s.first_name_ar)}</bdi><span className="text-xs text-[#8a88a6]">{s.active_enrollment?.class_section?.name}</span></>}
        />
      ) : (
        <Label text={ms.about}>
          <select value={studentId} onChange={(e) => setForm({ ...form, student_id: e.target.value })} className={field}>
            {children.map((c) => <option key={c.id} value={c.id}>{f.name(`${c.first_name_en} ${c.last_name_en ?? ""}`, c.first_name_ar)}</option>)}
          </select>
        </Label>
      )}
      <Label text={ms.subject}><input value={form.subject} onChange={(e) => setForm({ ...form, subject: e.target.value })} className={field} /></Label>
      <Label text={ms.message}><textarea value={form.body} onChange={(e) => setForm({ ...form, body: e.target.value })} className={`${textarea} min-h-32`} /></Label>
      <Notice error={error} />
      <button type="button" onClick={save} disabled={busy || !studentId || !form.subject.trim() || !form.body.trim()} className={primary}>{ms.send}</button>
    </Drawer>
  );
}
