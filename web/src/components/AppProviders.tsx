"use client";

import { createContext, useCallback, useContext, useEffect, useMemo, useState } from "react";
import { api, hasAccessToken, logout as apiLogout, refreshSession, setApiLocale } from "@/lib/api";
import { dictionaries, type Dictionary, type Locale } from "@/lib/i18n";
import type { Me } from "@/lib/types";

type Session = {
  locale: Locale;
  t: Dictionary;
  me: Me | null;
  ready: boolean;
  can: (permission: string) => boolean;
  reload: () => Promise<Me | null>;
  signOut: () => Promise<void>;
};

const SessionContext = createContext<Session | null>(null);

/** Restores the session from the refresh cookie when needed, then loads /me. */
async function fetchMe(): Promise<Me | null> {
  try {
    if (!hasAccessToken() && !(await refreshSession())) return null;
    return (await api<{ data: Me }>("/me")).data;
  } catch {
    return null;
  }
}

export function AppProviders({ locale, children }: { locale: Locale; children: React.ReactNode }) {
  const [me, setMe] = useState<Me | null>(null);
  const [ready, setReady] = useState(false);
  setApiLocale(locale);

  const reload = useCallback(async () => {
    const next = await fetchMe();
    setMe(next);
    setReady(true);
    return next;
  }, []);

  useEffect(() => {
    let active = true;
    fetchMe().then((next) => {
      if (!active) return;
      setMe(next);
      setReady(true);
    });
    return () => {
      active = false;
    };
  }, []);

  const value = useMemo<Session>(
    () => ({
      locale,
      t: dictionaries[locale],
      me,
      ready,
      can: (permission) => me?.permissions.includes(permission) ?? false,
      reload,
      signOut: async () => {
        await apiLogout();
        setMe(null);
      },
    }),
    [locale, me, ready, reload],
  );

  return <SessionContext.Provider value={value}>{children}</SessionContext.Provider>;
}

export function useSession(): Session {
  const session = useContext(SessionContext);
  if (!session) throw new Error("useSession must be used inside AppProviders");
  return session;
}
