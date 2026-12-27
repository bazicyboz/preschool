"use client";

import { useSession } from "@/components/AppProviders";
import { SubNav } from "@/components/SubNav";
import type { Tone } from "@/components/kit";

export const ATTENDANCE_TONE: Record<string, Tone> = { PRESENT: "green", LATE: "orange", HALF_DAY: "blue", ABSENT: "red", EXCUSED: "grey", ON_LEAVE: "grey" };

export type PortalChild = {
  id: string;
  student_no: string;
  first_name_en: string;
  last_name_en: string | null;
  first_name_ar: string | null;
  last_name_ar: string | null;
  preferred_name: string | null;
  date_of_birth: string;
  status: string;
  active_enrollment?: { class_section?: { id: string; name: string } | null } | null;
  today?: { status: string; check_in_at: string | null; check_out_at: string | null; picked_up_by: string | null } | null;
};

export function PortalNav() {
  const { t, can } = useSession();
  const p = t.m.portal;
  return (
    <SubNav label={t.m.nav.portal} links={[
      { href: "/portal", label: p.title, show: can("portal.child.read") },
      { href: "/portal/invoices", label: p.invoices, show: can("portal.invoice.read") },
      { href: "/messages", label: t.m.messages.title, show: can("portal.message.read") },
    ]} />
  );
}
