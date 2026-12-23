"use client";

import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { api, type Paginated } from "@/lib/api";

type Card = { label: string; value: number | null };

export default function DashboardPage() {
  const { t, me, can } = useSession();
  const [cards, setCards] = useState<Card[]>([]);

  useEffect(() => {
    const total = (path: string) =>
      api<Paginated<unknown>>(path).then((r) => r.meta.total).catch(() => null);

    const wanted: [string, string, boolean][] = [
      [t.openLeads, "/leads?filter[status]=OPEN&per_page=1", can("crm.lead.read")],
      [t.overdueFollowUps, "/follow-ups?overdue=1&per_page=1", can("crm.follow_up.read")],
      [t.applications, "/applications?filter[status]=SUBMITTED,UNDER_REVIEW,ASSESSMENT_SCHEDULED&per_page=1", can("admissions.application.read")],
      [t.students, "/students?filter[status]=ACTIVE&per_page=1", can("students.student.read")],
    ];
    const shown = wanted.filter(([, , allowed]) => allowed);

    Promise.all(shown.map(([, path]) => total(path))).then((values) =>
      setCards(shown.map(([label], i) => ({ label, value: values[i] }))),
    );
  }, [t, can]);

  return (
    <section className="flex flex-col gap-6">
      <h1 className="text-2xl font-semibold">
        {t.welcome}, {me?.user.first_name}
      </h1>
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        {cards.map((card) => (
          <div key={card.label} className="rounded-xl border border-slate-200 bg-white p-5">
            <p className="text-sm text-slate-500">{card.label}</p>
            <p className="mt-2 text-3xl font-semibold tabular-nums">{card.value ?? "—"}</p>
          </div>
        ))}
      </div>
    </section>
  );
}
