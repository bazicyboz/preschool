"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { useState } from "react";
import { useSession } from "@/components/AppProviders";
import { buttonClass, Field, inputClass } from "@/components/ui";
import { acceptInvite, api, ApiError } from "@/lib/api";

/** Sets a password from an emailed link: an invite (signs in) or a reset (back to sign-in). */
export function SetPasswordForm({ mode }: { mode: "invite" | "reset" }) {
  const { locale, t, reload } = useSession();
  const s = t.setPassword;
  const router = useRouter();
  const token = useSearchParams().get("token") ?? "";
  const [password, setPassword] = useState("");
  const [confirmation, setConfirmation] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [done, setDone] = useState(false);
  const [busy, setBusy] = useState(false);

  async function submit(event: React.FormEvent) {
    event.preventDefault();
    setBusy(true);
    setError(null);
    try {
      if (mode === "invite") {
        await acceptInvite(token, password, confirmation);
        await reload();
        router.replace(`/${locale}`);
      } else {
        await api("/auth/password/reset", { method: "POST", body: JSON.stringify({ token, password, password_confirmation: confirmation }) });
        setDone(true);
      }
    } catch (e) {
      const first = e instanceof ApiError ? Object.values(e.errors ?? {})[0]?.[0] : undefined;
      setError(first ?? (e instanceof ApiError ? e.message : String(e)));
    } finally {
      setBusy(false);
    }
  }

  return (
    <main className="flex min-h-screen items-center justify-center bg-slate-50 p-6">
      <form onSubmit={submit} className="flex w-full max-w-sm flex-col gap-4 rounded-xl border border-slate-200 bg-white p-8 shadow-sm">
        <h1 className="text-xl font-semibold text-teal-700">{mode === "invite" ? s.inviteTitle : s.resetTitle}</h1>
        {!token ? (
          <p role="alert" className="rounded-md bg-red-50 p-3 text-sm text-red-700">{s.missingToken}</p>
        ) : done ? (
          <p className="text-sm">
            {s.done}{" "}
            <Link href={`/${locale}/login`} className="text-teal-700 hover:underline">{t.signIn}</Link>
          </p>
        ) : (
          <>
            <Field label={s.newPassword}>
              <input className={inputClass} type="password" autoComplete="new-password" required minLength={10} value={password} onChange={(e) => setPassword(e.target.value)} dir="ltr" />
            </Field>
            <Field label={s.confirm}>
              <input className={inputClass} type="password" autoComplete="new-password" required minLength={10} value={confirmation} onChange={(e) => setConfirmation(e.target.value)} dir="ltr" />
            </Field>
            <p className="text-xs text-slate-500">{s.hint}</p>
            {error ? <p role="alert" className="rounded-md bg-red-50 p-3 text-sm text-red-700">{error}</p> : null}
            <button className={buttonClass} disabled={busy}>{s.submit}</button>
          </>
        )}
      </form>
    </main>
  );
}
