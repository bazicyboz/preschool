"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { PageHeader, Pill } from "@/components/kit";
import { fill } from "@/components/pickers";
import { ATTENDANCE_TONE, type PortalChild, PortalNav } from "@/components/portal";
import { useFormat } from "@/components/kit";
import { api } from "@/lib/api";

export default function PortalPage() {
  const { t, locale, can } = useSession();
  const m = t.m;
  const p = m.portal;
  const f = useFormat();
  const [children, setChildren] = useState<PortalChild[] | null>(null);

  useEffect(() => {
    api<{ data: PortalChild[] }>("/parent/children").then((r) => setChildren(r.data)).catch(() => setChildren([]));
  }, []);

  if (!can("portal.child.read")) return <p className="text-sm text-[#6b6985]">{m.common.noAccess}</p>;

  return (
    <div>
      <PortalNav />
      <PageHeader title={p.title} lead={p.lead} />
      {children === null && <p className="text-sm text-[#8a88a6]">{t.loading}</p>}
      {children?.length === 0 && <p className="rounded-[14px] bg-[#f7f6fc] p-4 text-sm text-[#6b6985]">{p.noChildren}</p>}
      <div className="grid gap-4 md:grid-cols-2">
        {children?.map((c) => {
          const day = c.today;
          return (
            <Link key={c.id} href={`/${locale}/portal/child?id=${c.id}`} className="block rounded-2xl border border-[#f0eff6] p-5 hover:border-[#d9d5fb]">
              <div className="flex items-center gap-3">
                <span className="flex size-12 items-center justify-center rounded-full bg-[#f1effe] text-lg font-bold text-brand">{(c.preferred_name ?? c.first_name_en).slice(0, 1)}</span>
                <div className="flex-1">
                  <bdi className="text-lg font-semibold">{f.name(c.preferred_name ?? c.first_name_en, c.first_name_ar)}</bdi>
                  <div className="text-xs text-[#8a88a6]">{c.active_enrollment?.class_section?.name}</div>
                </div>
                {day && <Pill label={m.attendance.statuses[day.status] ?? day.status} tone={ATTENDANCE_TONE[day.status]} />}
              </div>
              <p className="mt-4 text-sm text-[#4b4966]">
                <span className="font-semibold">{p.today}: </span>
                {!day?.check_in_at ? p.notIn : day.check_out_at
                  ? <>{fill(p.outAt, { time: f.time(day.check_out_at) })}{day.picked_up_by && <> {fill(p.by, { name: day.picked_up_by })}</>}</>
                  : fill(p.inAt, { time: f.time(day.check_in_at) })}
              </p>
            </Link>
          );
        })}
      </div>
    </div>
  );
}
