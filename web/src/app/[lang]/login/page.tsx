"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { useSession } from "@/components/AppProviders";
import { buttonClass, Field, inputClass } from "@/components/ui";
import { ApiError, login } from "@/lib/api";

export default function LoginPage() {
  const { locale, t, reload } = useSession();
  const router = useRouter();
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [tenant, setTenant] = useState("");
  const [askTenant, setAskTenant] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function submit(event: React.FormEvent) {
    event.preventDefault();
    setBusy(true);
    setError(null);
    try {
      await login(email, password, tenant || undefined);
      await reload();
      router.replace(`/${locale}`);
    } catch (e) {
      if (e instanceof ApiError && e.code === "tenant_required") setAskTenant(true);
      setError(e instanceof ApiError ? e.message : String(e));
    } finally {
      setBusy(false);
    }
  }

  return (
    <main className="flex min-h-screen items-center justify-center bg-slate-50 p-6">
      <form onSubmit={submit} className="flex w-full max-w-sm flex-col gap-4 rounded-xl border border-slate-200 bg-white p-8 shadow-sm">
        <div className="flex items-center justify-between">
          <h1 className="text-xl font-semibold text-teal-700">{t.appName}</h1>
          <Link href={`/${locale === "ar" ? "en" : "ar"}/login`} className="text-sm text-teal-700 hover:underline">
            {t.language}
          </Link>
        </div>
        <Field label={t.email}>
          <input className={inputClass} type="email" autoComplete="username" required value={email} onChange={(e) => setEmail(e.target.value)} dir="ltr" />
        </Field>
        <Field label={t.password}>
          <input className={inputClass} type="password" autoComplete="current-password" required value={password} onChange={(e) => setPassword(e.target.value)} dir="ltr" />
        </Field>
        {askTenant ? (
          <Field label={t.schoolGroup}>
            <input className={inputClass} value={tenant} onChange={(e) => setTenant(e.target.value)} dir="ltr" />
          </Field>
        ) : null}
        {error ? <p role="alert" className="rounded-md bg-red-50 p-3 text-sm text-red-700">{error}</p> : null}
        <button className={buttonClass} disabled={busy}>
          {busy ? t.signingIn : t.signIn}
        </button>
      </form>
    </main>
  );
}
