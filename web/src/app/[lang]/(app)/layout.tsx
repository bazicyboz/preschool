import { Suspense } from "react";
import { AppShell } from "@/components/AppShell";

/**
 * Signed-in area. Everything here depends on the user's session and the URL,
 * so it renders on the client inside a Suspense boundary; the static shell
 * is just the loading state.
 */
export default function SignedInLayout({ children }: { children: React.ReactNode }) {
  return (
    <Suspense fallback={<p className="p-8 text-slate-500">…</p>}>
      <AppShell>{children}</AppShell>
    </Suspense>
  );
}
