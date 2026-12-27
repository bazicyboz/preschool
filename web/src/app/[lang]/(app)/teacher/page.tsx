"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { Card, errorText, Notice, PageHeader, secondary, useFormat } from "@/components/kit";
import { api } from "@/lib/api";

type ClassDay = {
  class: { id: string; name: string };
  children: number;
  attendance: { present: number; absent: number; not_marked: number };
  daily_logs_to_write: number;
  allergy_alerts: { student_id: string; student_name: string; allergen: string; severity: string; action_plan: string | null }[];
};
type Today = { date: string; classes: ClassDay[]; activities: { id: string; title: string; starts_at: string; ends_at: string | null; location: string | null }[] };

export default function TeacherTodayPage() {
  const { t, locale, can } = useSession();
  const m = t.m;
  const tc = m.teacher;
  const f = useFormat();
  const [today, setToday] = useState<Today | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    api<{ data: Today }>("/teacher/today").then((r) => setToday(r.data)).catch((e) => setError(errorText(e, tc.notTeacher)));
  }, [tc.notTeacher]);

  if (!can("academics.class.read")) return <p className="text-sm text-[#6b6985]">{m.common.noAccess}</p>;

  return (
    <div>
      <PageHeader title={tc.title} lead={today ? `${f.date(today.date)} · ${tc.lead}` : tc.lead} />
      <Notice error={error} />
      {!today && !error && <p className="text-sm text-[#8a88a6]">{t.loading}</p>}
      {today?.classes.length === 0 && <p className="rounded-[14px] bg-[#f7f6fc] p-4 text-sm text-[#6b6985]">{tc.noClasses}</p>}
      <div className="grid gap-4 xl:grid-cols-[1fr_320px]">
        <div className="flex flex-col gap-4">
          {today?.classes.map((c) => (
            <Card key={c.class.id} title={c.class.name}>
              <div className="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
                {[[tc.children, c.children, "#1f1d3a"], [tc.present, c.attendance.present, "#177a70"], [tc.absent, c.attendance.absent, "#c0264a"], [tc.notMarked, c.attendance.not_marked, "#c85a26"]].map(([label, value, color]) => (
                  <div key={String(label)} className="rounded-xl bg-[#f7f6fc] p-3">
                    <div className="text-xs text-[#8a88a6]">{label}</div>
                    <div className="text-2xl font-semibold tabular-nums" style={{ color: String(color) }}>{value}</div>
                  </div>
                ))}
              </div>
              {c.allergy_alerts.length > 0 && (
                <div className="mb-4 rounded-xl bg-[#fdecef] p-3 text-sm text-[#8f1d38]">
                  <h3 className="mb-1 font-semibold">{tc.alerts}</h3>
                  <ul className="flex flex-col gap-1">
                    {c.allergy_alerts.map((a, i) => (
                      <li key={`${a.student_id}-${i}`}><bdi className="font-semibold">{a.student_name}</bdi>: <bdi>{a.allergen}</bdi> ({m.students.severities[a.severity] ?? a.severity}){a.action_plan && <> · <bdi>{a.action_plan}</bdi></>}</li>
                    ))}
                  </ul>
                </div>
              )}
              <div className="flex flex-wrap gap-2">
                <Link href={`/${locale}/attendance`} className={secondary}>{tc.markRegister}{c.attendance.not_marked > 0 && ` (${c.attendance.not_marked})`}</Link>
                {can("academics.daily_log.read") && <Link href={`/${locale}/daily-logs`} className={secondary}>{tc.writeLogs}{c.daily_logs_to_write > 0 && ` (${c.daily_logs_to_write})`}</Link>}
              </div>
            </Card>
          ))}
        </div>
        {today && (
          <Card title={tc.activities}>
            {today.activities.length === 0 ? <p className="text-sm text-[#6b6985]">{tc.noActivities}</p> : (
              <ul className="flex flex-col gap-2 text-sm">
                {today.activities.map((a) => (
                  <li key={a.id} className="rounded-xl bg-[#f7f6fc] px-3 py-2">
                    <span className="me-2 font-semibold tabular-nums" dir="ltr">{f.time(a.starts_at)}</span>
                    <bdi>{a.title}</bdi>
                    {a.location && <div className="text-xs text-[#8a88a6]"><bdi>{a.location}</bdi></div>}
                  </li>
                ))}
              </ul>
            )}
          </Card>
        )}
      </div>
    </div>
  );
}
