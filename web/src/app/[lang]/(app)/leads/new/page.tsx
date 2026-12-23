"use client";

import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { buttonClass, Field, inputClass } from "@/components/ui";
import { api, ApiError } from "@/lib/api";
import { localized } from "@/lib/i18n";
import type { Lead, Source } from "@/lib/types";

type Duplicate = { id: string; lead_no: string; parent_first_name: string; parent_last_name: string | null };

export default function NewLeadPage() {
  const { locale, t, me } = useSession();
  const router = useRouter();
  const [sources, setSources] = useState<Source[]>([]);
  const [form, setForm] = useState({ parent_first_name: "", parent_last_name: "", phone: "", email: "", source_id: "", child_first_name: "", child_dob: "" });
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [duplicates, setDuplicates] = useState<Duplicate[]>([]);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    api<{ data: Source[] }>("/lead-sources").then((r) => setSources(r.data)).catch(() => setSources([]));
  }, []);

  const set = (key: keyof typeof form) => (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) =>
    setForm({ ...form, [key]: e.target.value });

  async function submit(event: React.FormEvent) {
    event.preventDefault();
    setBusy(true);
    setErrors({});
    try {
      const body = await api<{ data: Lead; possible_duplicates: Duplicate[] }>("/leads", {
        method: "POST",
        body: JSON.stringify({
          school_id: me?.schools.length === 1 ? me.schools[0].id : undefined,
          parent_first_name: form.parent_first_name,
          parent_last_name: form.parent_last_name || null,
          phone: form.phone || null,
          email: form.email || null,
          source_id: form.source_id || null,
          preferred_locale: locale,
          children: form.child_first_name ? [{ first_name: form.child_first_name, date_of_birth: form.child_dob || null }] : [],
        }),
      });
      if (body.possible_duplicates.length > 0) {
        setDuplicates(body.possible_duplicates);
        setTimeout(() => router.push(`/${locale}/leads/view?id=${body.data.id}`), 2500);
      } else {
        router.push(`/${locale}/leads/view?id=${body.data.id}`);
      }
    } catch (e) {
      if (e instanceof ApiError) setErrors(e.errors);
    } finally {
      setBusy(false);
    }
  }

  const err = (key: string) => errors[key]?.[0];

  return (
    <form onSubmit={submit} className="flex max-w-2xl flex-col gap-4">
      <h1 className="text-2xl font-semibold">{t.newLead}</h1>
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <Field label={t.firstName} error={err("parent_first_name")}>
          <input className={inputClass} required value={form.parent_first_name} onChange={set("parent_first_name")} />
        </Field>
        <Field label={t.lastName}>
          <input className={inputClass} value={form.parent_last_name} onChange={set("parent_last_name")} />
        </Field>
        <Field label={t.phone} error={err("phone")}>
          <input className={inputClass} dir="ltr" placeholder="050 123 4567" value={form.phone} onChange={set("phone")} />
        </Field>
        <Field label={t.email} error={err("email")}>
          <input className={inputClass} dir="ltr" type="email" value={form.email} onChange={set("email")} />
        </Field>
        <Field label={t.source}>
          <select className={inputClass} value={form.source_id} onChange={set("source_id")}>
            <option value="">—</option>
            {sources.map((s) => (
              <option key={s.id} value={s.id}>{localized(locale, s.name_en, s.name_ar)}</option>
            ))}
          </select>
        </Field>
      </div>
      <fieldset className="grid grid-cols-1 gap-4 rounded-xl border border-slate-200 p-4 sm:grid-cols-2">
        <legend className="px-1 text-sm font-medium">{t.child}</legend>
        <Field label={t.childFirstName}>
          <input className={inputClass} value={form.child_first_name} onChange={set("child_first_name")} />
        </Field>
        <Field label={t.dateOfBirth}>
          <input className={inputClass} type="date" value={form.child_dob} onChange={set("child_dob")} />
        </Field>
      </fieldset>
      {duplicates.length > 0 ? (
        <div className="rounded-md bg-amber-50 p-3 text-sm text-amber-800">
          {t.possibleDuplicates} {duplicates.map((d) => `${d.lead_no} (${d.parent_first_name} ${d.parent_last_name ?? ""})`).join(", ")}
        </div>
      ) : null}
      <div className="flex gap-3">
        <button className={buttonClass} disabled={busy}>{busy ? t.saving : t.save}</button>
        <button type="button" className="rounded-md border border-slate-300 px-4 py-2 text-sm" onClick={() => router.back()}>{t.cancel}</button>
      </div>
    </form>
  );
}
