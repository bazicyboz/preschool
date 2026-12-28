"use client";

import { useState } from "react";
import { useSession } from "@/components/AppProviders";
import { errorText, field, Label, primary } from "@/components/kit";
import { api } from "@/lib/api";

/** Shown instead of the app when an admin set this user's password and asked them to choose their own. */
export function PasswordGate() {
  const { t, me, signOut } = useSession();
  const g = t.m.passwordGate;
  const [pwd, setPwd] = useState({ current_password: "", password: "", password_confirmation: "" });
  const [show, setShow] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const differ = pwd.password_confirmation !== "" && pwd.password !== pwd.password_confirmation;
  const save = () => {
    setBusy(true);
    setError(null);
    api("/auth/password/change", { method: "POST", body: JSON.stringify(pwd) })
      .then(() => signOut())
      .catch((e) => setError(errorText(e, t.m.common.failed)))
      .finally(() => setBusy(false));
  };
  const type = show ? "text" : "password";

  return (
    <div className="theme-light flex min-h-screen items-center justify-center bg-[#eeedf7] p-6">
      <form onSubmit={(e) => { e.preventDefault(); save(); }} className="flex w-full max-w-md flex-col gap-3 rounded-[24px] bg-white p-7 shadow-sm">
        <h1 className="text-xl font-semibold">{g.title.replace("{name}", me?.user.first_name ?? "")}</h1>
        <p className="text-sm text-[#6b6985]">{g.lead}</p>
        <Label text={g.current}><input type={type} autoComplete="current-password" dir="ltr" value={pwd.current_password} onChange={(e) => setPwd({ ...pwd, current_password: e.target.value })} className={field} /></Label>
        <Label text={g.next}><input type={type} autoComplete="new-password" dir="ltr" value={pwd.password} onChange={(e) => setPwd({ ...pwd, password: e.target.value })} className={field} /></Label>
        <Label text={g.confirm}><input type={type} autoComplete="new-password" dir="ltr" value={pwd.password_confirmation} onChange={(e) => setPwd({ ...pwd, password_confirmation: e.target.value })} className={field} /></Label>
        <label className="flex items-center gap-2 text-[13px]"><input type="checkbox" checked={show} onChange={(e) => setShow(e.target.checked)} />{g.show}</label>
        <p className={`text-xs ${differ ? "text-red-700" : "text-[#8a88a6]"}`}>{differ ? g.differ : g.rule}</p>
        {error && <p role="alert" className="rounded-xl bg-red-50 p-3 text-sm text-red-700">{error}</p>}
        <button type="submit" disabled={busy || differ || !pwd.password || !pwd.current_password} className={primary}>{g.save}</button>
        <p className="text-xs text-[#8a88a6]">{g.after}</p>
      </form>
    </div>
  );
}
