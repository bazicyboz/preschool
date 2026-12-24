"use client";

import Link from "next/link";
import { useCallback, useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { api } from "@/lib/api";
import { buttonClass } from "@/components/ui";
import {
  ArrowDown, ArrowUp, Baby, CalendarCheck, CalendarOff, ClipboardList, GripVertical, Inbox, PhoneCall, ReceiptText, SlidersHorizontal, UserCheck, Wallet,
  type LucideIcon,
} from "lucide-react";

type Tile = {
  key: string;
  visible: boolean;
  value: number;
  of?: number;
  not_marked?: number;
  amount?: string;
  currency?: string;
  this_week?: number;
  overdue?: number;
  link: string;
};
type ApprovalItem = { id: string; title: string | null; detail?: string | null; amount?: string; start_date?: string; end_date?: string };
type Approval = { type: string; count: number; link: string; items: ApprovalItem[] };
type Point = { date: string; value: number };
type Dashboard = {
  date: string;
  tiles: Tile[];
  customised: boolean;
  approvals: Approval[];
  trends: { enquiries?: Point[]; collections?: Point[] };
};
type LayoutRow = { key: string; visible: boolean };

/** Pages that exist in this web app so far; other tiles show their number without a link. */
const PAGES = ["/leads"];

const ICONS: Record<string, LucideIcon> = {
  children_present: Baby,
  staff_in: UserCheck,
  fees_overdue: ReceiptText,
  new_enquiries: Inbox,
  follow_ups_due: PhoneCall,
  applications_to_review: ClipboardList,
  collected_today: Wallet,
  leave_today: CalendarOff,
};

export default function DashboardPage() {
  const { t, me, locale } = useSession();
  const d = t.dash;
  const [data, setData] = useState<Dashboard | null>(null);
  const [editing, setEditing] = useState<LayoutRow[] | null>(null);
  const [dragged, setDragged] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);

  const number = useCallback(
    (value: number | string) =>
      new Intl.NumberFormat(locale === "ar" ? "ar-AE-u-nu-latn" : "en-AE", { maximumFractionDigits: 2 }).format(Number(value)),
    [locale],
  );

  const load = useCallback(() => {
    api<{ data: Dashboard }>("/dashboard")
      .then((r) => setData(r.data))
      .catch((e: Error) => setError(e.message));
  }, []);

  useEffect(load, [load]);

  const startCustomizing = () => setEditing(data?.tiles.map(({ key, visible }) => ({ key, visible })) ?? []);

  const move = (from: number, to: number) =>
    setEditing((rows) => {
      if (!rows || to < 0 || to >= rows.length || from === to) return rows;
      const next = [...rows];
      const [row] = next.splice(from, 1);
      next.splice(to, 0, row);
      return next;
    });

  const toggle = (index: number) =>
    setEditing((rows) => rows && rows.map((row, i) => (i === index ? { ...row, visible: !row.visible } : row)));

  const save = () => {
    if (!editing) return;
    setError(null);
    api("/dashboard/layout", { method: "PUT", body: JSON.stringify({ tiles: editing }) })
      .then(() => {
        setEditing(null);
        load();
      })
      .catch(() => setError(d.saveFailed));
  };

  const reset = () => {
    setError(null);
    api("/dashboard/layout", { method: "DELETE" })
      .then(() => {
        setEditing(null);
        load();
      })
      .catch(() => setError(d.saveFailed));
  };

  const subline = (tile: Tile): string | null => {
    if (tile.amount !== undefined) return `${tile.currency ?? "AED"} ${number(tile.amount)}`;
    if (tile.of !== undefined && tile.not_marked) return `${tile.not_marked} ${d.notMarked}`;
    if (tile.this_week !== undefined) return `${number(tile.this_week)} ${d.thisWeek}`;
    if (tile.overdue) return `${number(tile.overdue)} ${d.overdueCount}`;
    return null;
  };

  const visibleTiles = data?.tiles.filter((tile) => tile.visible) ?? [];

  return (
    <section className="flex flex-col gap-6">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-semibold">
            {t.welcome}, {me?.user.first_name}
          </h1>
          {data && <p className="flex items-center gap-1 text-sm text-slate-500"><CalendarCheck className="size-4" aria-hidden />{d.today}</p>}
        </div>
        {data && !editing && (
          <button type="button" onClick={startCustomizing} className="flex items-center gap-2 rounded-xl bg-surface px-4 py-2 text-sm hover:bg-slate-100">
            <SlidersHorizontal className="size-4" aria-hidden />
            {d.customize}
          </button>
        )}
      </header>

      {error && <p className="rounded-md bg-red-50 p-3 text-sm text-red-700">{error}</p>}
      {!data && !error && <p className="text-slate-500">{t.loading}</p>}

      {editing && (
        <div className="rounded-xl bg-surface p-5">
          <p className="mb-3 text-sm text-slate-600">{d.customizeHelp}</p>
          <ol className="flex flex-col gap-2">
            {editing.map((row, index) => (
              <li
                key={row.key}
                draggable
                onDragStart={() => setDragged(index)}
                onDragOver={(e) => {
                  e.preventDefault();
                  if (dragged !== null && dragged !== index) {
                    move(dragged, index);
                    setDragged(index);
                  }
                }}
                onDragEnd={() => setDragged(null)}
                className={`flex items-center gap-3 rounded-xl border bg-slate-50 px-3 py-2 ${dragged === index ? "border-teal-500" : "border-slate-200"} ${row.visible ? "" : "opacity-50"}`}
              >
                <GripVertical aria-hidden className="size-4 cursor-grab text-slate-400" />
                <label className="flex flex-1 items-center gap-2 text-sm">
                  <input type="checkbox" checked={row.visible} onChange={() => toggle(index)} aria-label={row.visible ? d.hide : d.show} />
                  {d.tiles[row.key] ?? row.key}
                </label>
                <button type="button" onClick={() => move(index, index - 1)} disabled={index === 0} aria-label={d.moveUp} className="rounded-lg p-1 text-slate-500 hover:bg-slate-100 disabled:opacity-30">
                  <ArrowUp className="size-4" aria-hidden />
                </button>
                <button type="button" onClick={() => move(index, index + 1)} disabled={index === editing.length - 1} aria-label={d.moveDown} className="rounded-lg p-1 text-slate-500 hover:bg-slate-100 disabled:opacity-30">
                  <ArrowDown className="size-4" aria-hidden />
                </button>
              </li>
            ))}
          </ol>
          <div className="mt-4 flex flex-wrap gap-2">
            <button type="button" onClick={save} className={buttonClass}>
              {d.done}
            </button>
            <button type="button" onClick={() => setEditing(null)} className="rounded-xl px-3 py-2 text-sm text-slate-600 hover:bg-slate-100">
              {t.cancel}
            </button>
            {data?.customised && (
              <button type="button" onClick={reset} className="ms-auto rounded-xl px-3 py-2 text-sm text-slate-600 hover:bg-slate-100">
                {d.reset}
              </button>
            )}
          </div>
        </div>
      )}

      {data && !editing && (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
          {visibleTiles.map((tile) => {
            const Icon = ICONS[tile.key] ?? ClipboardList;
            const body = (
              <div className="flex items-center gap-4">
                <div className="min-w-0 flex-1">
                  <p className="text-xs font-medium text-slate-500">{d.tiles[tile.key] ?? tile.key}</p>
                  <p className="mt-1 text-xl font-bold tabular-nums">
                    {number(tile.value)}
                    {tile.of !== undefined && <span className="text-sm font-medium text-slate-500"> / {number(tile.of)}</span>}
                  </p>
                  {subline(tile) && <p className="mt-0.5 truncate text-xs font-medium text-emerald-400">{subline(tile)}</p>}
                </div>
                <span className="flex size-12 shrink-0 items-center justify-center rounded-xl bg-brand text-white shadow-lg shadow-blue-900/40">
                  <Icon className="size-5" aria-hidden />
                </span>
              </div>
            );
            const path = tile.link.split("?")[0];
            return PAGES.includes(path) ? (
              <Link key={tile.key} href={`/${locale}${tile.link}`} className="rounded-xl border bg-surface p-5 transition hover:border-teal-400">
                {body}
              </Link>
            ) : (
              <div key={tile.key} className="rounded-xl border bg-surface p-5">
                {body}
              </div>
            );
          })}
        </div>
      )}

      {data && !editing && (
        <div className="rounded-xl border bg-surface p-5">
          <h2 className="mb-3 font-semibold">{d.needsYourOk}</h2>
          {data.approvals.length === 0 ? (
            <p className="text-sm text-slate-500">{d.nothingWaiting}</p>
          ) : (
            <ul className="flex flex-col divide-y divide-slate-100">
              {data.approvals.map((group) => (
                <li key={group.type} className="py-3">
                  <p className="flex items-center gap-2 text-sm font-medium">
                    {d.approvals[group.type] ?? group.type}
                    <span className="rounded-full bg-brand px-2 text-xs text-white tabular-nums">{group.count}</span>
                  </p>
                  <ul className="mt-1 text-sm text-slate-600">
                    {group.items.map((item) => (
                      <li key={item.id}>
                        {item.title}
                        {item.amount && ` · AED ${number(item.amount)}`}
                        {item.start_date && ` · ${item.start_date} → ${item.end_date}`}
                        {item.detail && ` · ${item.detail}`}
                      </li>
                    ))}
                  </ul>
                </li>
              ))}
            </ul>
          )}
        </div>
      )}

      {data && !editing && (data.trends.enquiries || data.trends.collections) && (
        <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
          {data.trends.enquiries && <Bars title={`${d.enquiries} · ${d.trends}`} points={data.trends.enquiries} format={number} />}
          {data.trends.collections && <Bars title={`${d.collections} · ${d.trends}`} points={data.trends.collections} format={number} />}
        </div>
      )}
    </section>
  );
}

/** A small bar chart: one bar per day, the latest day at the reading end. */
function Bars({ title, points, format }: { title: string; points: Point[]; format: (v: number) => string }) {
  const max = Math.max(1, ...points.map((p) => p.value));
  const total = points.reduce((sum, p) => sum + p.value, 0);
  return (
    <div className="rounded-xl border bg-surface p-5">
      <div className="mb-3 flex items-baseline justify-between gap-2">
        <h2 className="text-sm font-semibold">{title}</h2>
        <span className="text-sm text-slate-500 tabular-nums">{format(total)}</span>
      </div>
      <div className="flex h-36 items-end gap-1.5 rounded-xl bg-[#0b1437]/60 p-3" style={{ backgroundImage: "linear-gradient(127deg, #060b26 19%, #1a1f37 77%)" }}>
        {points.map((p) => (
          <div
            key={p.date}
            title={`${p.date}: ${format(p.value)}`}
            className="flex-1 rounded-full bg-gradient-to-t from-[#0075ff] to-[#21d4fd]"
            style={{ height: `${Math.max(2, (p.value / max) * 100)}%` }}
          />
        ))}
      </div>
    </div>
  );
}
