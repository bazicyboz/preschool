"use client";

import Link from "next/link";
import { useCallback, useEffect, useState } from "react";
import { ArrowDown, ArrowUp, GraduationCap, GripVertical, Plus, SlidersHorizontal } from "lucide-react";
import { useSession } from "@/components/AppProviders";
import { AreaChart, Ring } from "@/components/AreaChart";
import { api } from "@/lib/api";

type ChildToday = { id: string; name_en: string; name_ar: string | null; status: string | null; check_in_at: string | null; check_out_at: string | null };
type Tile = {
  key: string;
  visible: boolean;
  value: number | null;
  of?: number;
  not_marked?: number;
  amount?: string;
  currency?: string;
  this_week?: number;
  overdue?: number;
  shared?: number;
  severe?: number;
  conversations?: number;
  due?: string;
  next_due?: string | null;
  name?: string;
  time?: string | null;
  children?: number | ChildToday[];
  marked?: number;
  link: string;
};
type ListItem = {
  id: string;
  title: string | null;
  title_ar?: string | null;
  detail?: string | null;
  kind?: string | null;
  note?: string | null;
  amount?: string | null;
  at?: string | null;
  time?: string | null;
  late?: boolean;
  unread?: number;
  children?: number;
  name?: string;
};
type List = { type: string; count: number; link: string; items: ListItem[] };
type ApprovalItem = { id: string; title: string | null; detail?: string | null; amount?: string; start_date?: string; end_date?: string };
type Approval = { type: string; count: number; link: string; items: ApprovalItem[] };
type Point = { date: string; value: number | null };
type Dashboard = {
  date: string;
  view: string;
  tiles: Tile[];
  customised: boolean;
  approvals: Approval[];
  lists: List[];
  trends: { enquiries?: Point[]; collections?: Point[]; attendance?: Point[] };
};
type LayoutRow = { key: string; visible: boolean };

/** Pages that exist in this web app so far; other tiles show their number without a link. */
const PAGES = ["/leads", "/applications", "/students", "/attendance", "/users", "/invoices", "/payments", "/refunds", "/leave-requests", "/lesson-plans", "/daily-logs", "/observations", "/driver", "/messages", "/portal", "/portal/invoices", "/teacher", "/facility"];

/** The four colour cards, in order: blue, green, purple, navy. */
const CARD_COLOURS = [
  { bg: "linear-gradient(160deg, #3d8bfd 0%, #1f6fe0 100%)", shadow: "#1f6fe0", dot: "#2f80ed" },
  { bg: "linear-gradient(160deg, #6cc3a2 0%, #46a684 100%)", shadow: "#46a684", dot: "#4fae8c" },
  { bg: "linear-gradient(160deg, #9a8cfa 0%, #7a6af0 100%)", shadow: "#7a6af0", dot: "#8b7cf6" },
  { bg: "linear-gradient(160deg, #3a42c4 0%, #262c96 100%)", shadow: "#262c96", dot: "#2c33a6" },
];

/** Tints for the blocks on the right: what waits on the user's OK, and each role's lists. */
const TINT = {
  orange: { bg: "#fff3ec", fg: "#c85a26" },
  teal: { bg: "#e8f7f4", fg: "#177a70" },
  purple: { bg: "#f1effe", fg: "#5a4bd6" },
  grey: { bg: "#f4f4f9", fg: "#5d5b78" },
  red: { bg: "#fdecef", fg: "#c0264a" },
  blue: { bg: "#eaf2fe", fg: "#1f5fc0" },
};
const APPROVAL_TINTS: Record<string, { bg: string; fg: string }> = {
  refund: TINT.orange,
  leave: TINT.teal,
  admission: TINT.purple,
  lesson_plan: TINT.grey,
};
const LIST_TINTS: Record<string, { bg: string; fg: string }> = {
  follow_ups: TINT.purple,
  tours: TINT.teal,
  late: TINT.orange,
  refunds_to_pay: TINT.orange,
  overdue: TINT.red,
  drafts: TINT.purple,
  allergies: TINT.red,
  activities: TINT.teal,
  messages: TINT.purple,
  stops: TINT.blue,
  daily_logs: TINT.teal,
  invoices: TINT.orange,
};

/** Views whose right-hand blocks are approvals; the others show a list for the day. */
const APPROVER_VIEWS = ["admin", "principal"];

export default function DashboardPage() {
  const { t, me, locale, can } = useSession();
  const d = t.dash;
  const [data, setData] = useState<Dashboard | null>(null);
  const [editing, setEditing] = useState<LayoutRow[] | null>(null);
  const [dragged, setDragged] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);

  const number = useCallback(
    (value: number | string, digits = 0) =>
      new Intl.NumberFormat(locale === "ar" ? "ar-AE-u-nu-latn" : "en-AE", { minimumFractionDigits: digits, maximumFractionDigits: digits }).format(Number(value)),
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

  const toggle = (index: number) => setEditing((rows) => rows && rows.map((row, i) => (i === index ? { ...row, visible: !row.visible } : row)));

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

  const money = (tile: { amount?: string | null; currency?: string }) => `${tile.currency ?? "AED"} ${number(tile.amount ?? 0)}`;
  const pct = (part: number | null, whole?: number) => (whole && part !== null ? Math.round((part / whole) * 100) : null);
  const badgePct = (part: number | null, whole?: number) => (pct(part, whole) === null ? null : `${pct(part, whole)}%`);
  /** "1 payment", "3 payments": the word in d.one when the count is one. */
  const count = (n: number, word: "payments" | "invoices" | "refundsCount" | "children" | "conversations") => `${number(n)} ${n === 1 ? d.one[word] ?? d[word] : d[word]}`;
  const fraction = (tile: Tile) => `${number(tile.value ?? 0)} / ${number(tile.of ?? 0)}`;
  const clock = useCallback(
    (iso: string) => new Intl.DateTimeFormat(locale === "ar" ? "ar-AE-u-nu-latn" : "en-GB", { hour: "2-digit", minute: "2-digit", hour12: false, timeZone: "Asia/Dubai" }).format(new Date(iso)),
    [locale],
  );
  const day = useCallback(
    (date: string) => new Intl.DateTimeFormat(locale === "ar" ? "ar-AE-u-nu-latn" : "en-GB", { day: "numeric", month: "short", timeZone: "Asia/Dubai" }).format(new Date(`${date.slice(0, 10)}T12:00:00+04:00`)),
    [locale],
  );
  /** A list item's time: a clock time for today, otherwise the date. */
  const when = (at?: string | null) => {
    if (!at) return null;
    if (!at.includes("T")) return day(at);
    return at.slice(0, 10) === data?.date || new Date(at).toDateString() === new Date().toDateString() ? clock(at) : day(at);
  };
  const childName = (c: ChildToday) => (locale === "ar" && c.name_ar) || c.name_en;
  const childStatus = (c: ChildToday) => {
    if (c.check_out_at) return `${d.kinds.PICKED_UP} ${c.check_out_at}`;
    if (!c.status) return d.kinds.NOT_MARKED;
    return `${d.kinds[c.status] ?? c.status}${c.check_in_at ? ` ${c.check_in_at}` : ""}`;
  };

  /** The big figure, the line under it and the small badge for a tile. */
  const view = (tile: Tile): { value: string; sub: string | null; badge: string | null } => {
    const n = tile.value ?? 0;
    switch (tile.key) {
      case "children_present":
      case "class_present":
        return { value: fraction(tile), sub: tile.not_marked ? `${number(tile.not_marked)} ${d.notMarked}` : null, badge: badgePct(tile.value, tile.of) };
      case "staff_in":
      case "trips_today":
      case "children_on_board":
        return { value: fraction(tile), sub: null, badge: badgePct(tile.value, tile.of) };
      case "fees_overdue":
      case "invoices_due_week":
      case "fees_due":
        return { value: money(tile), sub: tile.key === "fees_due" && tile.next_due ? `${d.nextDue} ${day(tile.next_due)}` : count(n, "invoices"), badge: null };
      case "collected_today":
      case "payments_pending":
        return { value: money(tile), sub: count(n, "payments"), badge: null };
      case "collected_month":
        return { value: money(tile), sub: tile.due ? `AED ${number(tile.due)} ${d.dueThisMonth}` : null, badge: tile.due && Number(tile.due) > 0 ? `${Math.round((Number(tile.amount) / Number(tile.due)) * 100)}%` : null };
      case "refunds_to_pay":
        return { value: money(tile), sub: count(n, "refundsCount"), badge: null };
      case "new_enquiries":
        return { value: number(n), sub: `${number(tile.this_week ?? 0)} ${d.thisWeek}`, badge: null };
      case "follow_ups_due":
        return { value: number(n), sub: tile.overdue ? `${number(tile.overdue)} ${d.overdueCount}` : null, badge: null };
      case "converted_month":
        return { value: fraction(tile), sub: d.ofLeads, badge: badgePct(tile.value, tile.of) };
      case "daily_logs_to_write":
        return { value: number(n), sub: tile.of ? `${number((tile.of ?? 0) - n)} / ${number(tile.of)} ${d.written}` : null, badge: null };
      case "lesson_plans_next_week":
        return { value: fraction(tile), sub: d.classesPlanned, badge: badgePct(tile.value, tile.of) };
      case "unread_messages":
        return { value: number(n), sub: tile.conversations ? count(tile.conversations, "conversations") : null, badge: null };
      case "observations_week":
      case "my_observations_week":
        return { value: number(n), sub: tile.shared ? `${number(tile.shared)} ${d.shared}` : null, badge: null };
      case "class_allergies":
        return { value: number(n), sub: tile.severe ? `${number(tile.severe)} ${d.severe}` : null, badge: null };
      case "next_stop":
        return { value: tile.name ?? d.noTrip, sub: tile.name ? [tile.time, typeof tile.children === "number" ? count(tile.children, "children") : null].filter(Boolean).join(" · ") : null, badge: null };
      case "children_today": {
        const kids = Array.isArray(tile.children) ? tile.children : [];
        return { value: fraction(tile), sub: kids.map((c) => `${childName(c)}: ${childStatus(c)}`).join(" · ") || null, badge: badgePct(tile.value, tile.of) };
      }
      case "attendance_term":
        return { value: tile.value === null ? "—" : `${number(n)}%`, sub: tile.marked ? `${number(tile.marked)} ${d.marked}` : null, badge: null };
      default:
        return { value: number(n), sub: null, badge: null };
    }
  };

  /** The sparkline under a card's title, where the dashboard sends a 14-day series for it. */
  const series = (key: string): (number | null)[] | null => {
    const source = { children_present: data?.trends.attendance, new_enquiries: data?.trends.enquiries, collected_today: data?.trends.collections }[key];
    return source ? source.map((p) => p.value) : null;
  };

  const shown = data?.tiles.filter((tile) => tile.visible) ?? [];
  const cards = shown.slice(0, 4);
  const stats = shown.slice(4);
  const approver = APPROVER_VIEWS.includes(data?.view ?? "admin");
  const waiting = (data?.approvals.reduce((sum, group) => sum + group.count, 0) ?? 0) + (data?.lists.reduce((sum, group) => sum + group.count, 0) ?? 0);
  const hour = new Date().getHours();
  const greeting = hour < 12 ? d.goodMorning : hour < 17 ? d.goodAfternoon : d.goodEvening;
  const school = me?.schools.length === 1 ? (locale === "ar" && me.schools[0].name_ar) || me.schools[0].name_en : me?.tenant?.name;
  const dateLine = data
    ? new Intl.DateTimeFormat(locale === "ar" ? "ar-AE-u-nu-latn" : "en-GB", { weekday: "long", day: "numeric", month: "long", timeZone: "Asia/Dubai" }).format(new Date(`${data.date}T12:00:00+04:00`))
    : "";

  const cardBody = (tile: Tile, i: number) => {
    const colour = CARD_COLOURS[i % CARD_COLOURS.length];
    const v = view(tile);
    const line = series(tile.key);
    // A ring shows how much is done, so for logs still to write it shows the share written.
    const done = tile.key === "daily_logs_to_write" ? (tile.of ?? 0) - (tile.value ?? 0) : tile.value ?? 0;
    const ring = !line && tile.of ? Math.min(1, Math.max(0, done / tile.of)) : null;
    const size = tile.key === "next_stop" ? "line-clamp-2 text-lg leading-tight" : `whitespace-nowrap ${v.value.length > 12 ? "text-lg" : v.value.length > 9 ? "text-xl" : "text-2xl"}`;
    return (
      <div className="relative flex min-h-40 flex-col overflow-hidden rounded-[18px] p-3.5 text-white" style={{ background: colour.bg, boxShadow: `0 14px 24px -16px ${colour.shadow}` }}>
        <div className="relative z-10 flex items-center justify-between gap-2 text-xs font-semibold">
          <span>{d.tiles[tile.key] ?? tile.key}</span>
          {v.badge && <span className="rounded-full bg-white/25 px-2 py-0.5 text-[11px] tabular-nums" dir="ltr">{v.badge}</span>}
        </div>
        {line && <AreaChart values={line} color="#ffffff" height={46} fillOpacity={0.35} strokeWidth={1.6} className="absolute inset-x-0 top-[52px] w-full" />}
        {ring !== null && <div className="mx-auto mt-2"><Ring share={ring} /></div>}
        <div className="relative z-10 mt-auto">
          <div className={`font-bold tracking-tight tabular-nums ${size}`}><bdi>{v.value}</bdi></div>
          {v.sub && <div className="line-clamp-2 text-xs text-white/85">{v.sub}</div>}
        </div>
      </div>
    );
  };

  return (
    <div className="-m-5 flex flex-wrap sm:-m-7">
      <section className="flex min-w-0 flex-[1_1_360px] flex-col gap-5 border-e border-[#f0eff6] p-5 sm:p-7 lg:max-w-[440px]">
        <div className="flex items-center gap-3">
          <span className="flex size-8 items-center justify-center rounded-[10px] bg-teal-50 text-brand">
            <GraduationCap className="size-[18px]" aria-hidden />
          </span>
          <h1 className="flex-1 leading-snug">
            <span className="line-clamp-2 text-base font-semibold">{me?.tenant?.name ?? t.appName}</span>
            {data && <span className="block text-xs text-[#8a88a6]">{d.views[data.view] ?? ""}</span>}
          </h1>
          {data && (
            <button
              type="button"
              onClick={editing ? save : startCustomizing}
              className={`flex h-9 items-center gap-1.5 rounded-[10px] px-3.5 text-[13px] font-semibold ${editing ? "bg-brand text-white" : "bg-teal-50 text-brand hover:bg-teal-100"}`}
            >
              <SlidersHorizontal className="size-4" aria-hidden />
              {editing ? d.done : d.customize}
            </button>
          )}
        </div>

        {error && <p role="alert" className="rounded-xl bg-red-50 p-3 text-sm text-red-700">{error}</p>}
        {!data && !error && <p className="text-sm text-slate-500">{t.loading}</p>}

        {editing && (
          <div className="flex flex-col gap-2">
            <p className="mb-1 text-[13px] leading-relaxed text-[#6b6985]">{d.customizeHelp} {d.cardsHint}</p>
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
                  className={`flex items-center gap-2.5 rounded-[14px] border bg-[#f7f6fc] px-3 py-2 ${dragged === index ? "border-brand" : "border-transparent"} ${row.visible ? "" : "opacity-55"}`}
                >
                  <GripVertical className="size-4 cursor-grab text-[#a4a2bb]" aria-hidden />
                  <label className="flex flex-1 items-center gap-2 text-sm">
                    <input type="checkbox" checked={row.visible} onChange={() => toggle(index)} className="size-4 accent-[#6c5ce7]" />
                    {d.tiles[row.key] ?? row.key}
                  </label>
                  <button type="button" onClick={() => move(index, index - 1)} disabled={index === 0} aria-label={d.moveUp} className="flex size-8 items-center justify-center rounded-lg bg-white text-brand disabled:opacity-30">
                    <ArrowUp className="size-4" aria-hidden />
                  </button>
                  <button type="button" onClick={() => move(index, index + 1)} disabled={index === editing.length - 1} aria-label={d.moveDown} className="flex size-8 items-center justify-center rounded-lg bg-white text-brand disabled:opacity-30">
                    <ArrowDown className="size-4" aria-hidden />
                  </button>
                </li>
              ))}
            </ol>
            <div className="mt-2 flex flex-wrap gap-2">
              <button type="button" onClick={save} className="h-10 rounded-xl bg-brand px-5 text-sm font-semibold text-white hover:brightness-110">{d.done}</button>
              <button type="button" onClick={() => setEditing(null)} className="h-10 rounded-xl px-4 text-sm text-[#6b6985] hover:bg-slate-50">{t.cancel}</button>
              {data?.customised && <button type="button" onClick={reset} className="ms-auto h-10 rounded-xl px-4 text-sm text-[#6b6985] hover:bg-slate-50">{d.reset}</button>}
            </div>
          </div>
        )}

        {data && !editing && (
          <>
            <div className="grid grid-cols-2 gap-3.5">
              {cards.map((tile, i) =>
                PAGES.includes(tile.link.split("?")[0]) ? (
                  <Link key={tile.key} href={`/${locale}${tile.link}`} className="block rounded-[18px] transition hover:-translate-y-0.5">
                    {cardBody(tile, i)}
                  </Link>
                ) : (
                  <div key={tile.key}>{cardBody(tile, i)}</div>
                ),
              )}
            </div>
            {stats.length > 0 && (
              <div>
                <h2 className="mb-1.5 mt-1 text-[13px] font-medium text-[#8a88a6]">{d.statistics}</h2>
                <ul className="grid grid-cols-2 gap-x-5">
                  {stats.map((tile) => {
                    const v = view(tile);
                    return (
                      <li key={tile.key} className="border-b border-[#efeef5] py-3.5">
                        <p className="text-xl font-semibold tabular-nums"><bdi>{v.value}</bdi></p>
                        <p className="mt-0.5 text-[13px] text-[#6b6985]">
                          {d.tiles[tile.key] ?? tile.key}
                          {v.sub && <span className="text-[#a4a2bb]"> · {v.sub}</span>}
                        </p>
                      </li>
                    );
                  })}
                </ul>
              </div>
            )}
          </>
        )}
      </section>

      <section className="flex min-w-0 flex-[999_1_520px] flex-col">
        <div className="flex flex-wrap items-center gap-4 border-b border-s-[3px] border-[#f0eff6] border-s-brand px-5 py-6 sm:px-7">
          <div className="min-w-60 flex-1">
            <p className="text-[28px] font-semibold leading-tight">{greeting}{locale === "ar" ? "، " : ", "}<bdi>{me?.user.first_name}</bdi></p>
            <p className="mt-1.5 text-sm text-[#6b6985]">{[school, dateLine].filter(Boolean).join(" · ")}</p>
          </div>
          {can("crm.lead.create") && (
            <Link href={`/${locale}/leads/new`} className="flex h-11 items-center gap-1.5 rounded-xl bg-brand px-4 text-sm font-semibold text-white hover:brightness-110">
              <Plus className="size-4" aria-hidden />
              {d.newEnquiry}
            </Link>
          )}
        </div>

        {data && (
          <div className="flex flex-col gap-6 px-5 py-6 sm:px-7">
            <div>
              <div className="mb-3 flex items-baseline gap-2.5">
                <h2 className="text-lg font-semibold">{approver ? d.needsYourOk : d.forToday}</h2>
                {waiting > 0 && <span className="text-sm text-[#8a88a6]">{number(waiting)} {approver ? d.requests : d.items}</span>}
              </div>
              {data.approvals.length === 0 && data.lists.length === 0 ? (
                <p className="rounded-[14px] bg-[#f7f6fc] p-4 text-sm text-[#6b6985]">{approver ? d.nothingWaiting : d.nothingToday}</p>
              ) : (
                <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                  {data.approvals.map((group) => {
                    const tint = APPROVAL_TINTS[group.type] ?? APPROVAL_TINTS.lesson_plan;
                    return (
                      <div key={group.type} className="flex flex-col gap-1.5 rounded-[14px] p-4" style={{ background: tint.bg }}>
                        <p className="flex items-center gap-2 text-[13px] font-semibold" style={{ color: tint.fg }}>
                          <span aria-hidden className="size-2 rounded-full" style={{ background: tint.fg }} />
                          <span className="flex-1">{d.approvals[group.type] ?? group.type}</span>
                          <span className="rounded-full bg-white px-2 text-xs tabular-nums">{number(group.count)}</span>
                        </p>
                        <ul className="flex flex-col gap-1">
                          {group.items.map((item) => (
                            <li key={item.id} className="text-sm">
                              <bdi className="font-medium">{item.title}</bdi>
                              {item.amount && <span className="text-[#6b6985]"> · <bdi>AED {number(item.amount, 2)}</bdi></span>}
                              {item.start_date && <span className="text-[#6b6985]"> · <bdi>{item.start_date}{item.end_date && item.end_date !== item.start_date ? ` → ${item.end_date}` : ""}</bdi></span>}
                              {item.detail && <span className="block text-xs text-[#6b6985]">{item.detail}</span>}
                            </li>
                          ))}
                        </ul>
                      </div>
                    );
                  })}
                  {data.lists.map((group) => {
                    const tint = LIST_TINTS[group.type] ?? TINT.grey;
                    return (
                      <div key={group.type} className="flex flex-col gap-1.5 rounded-[14px] p-4" style={{ background: tint.bg }}>
                        <p className="flex items-center gap-2 text-[13px] font-semibold" style={{ color: tint.fg }}>
                          <span aria-hidden className="size-2 rounded-full" style={{ background: tint.fg }} />
                          <span className="flex-1">{d.lists[group.type] ?? group.type}</span>
                          <span className="rounded-full bg-white px-2 text-xs tabular-nums">{number(group.count)}</span>
                        </p>
                        <ul className="flex flex-col gap-1.5">
                          {group.items.map((item) => {
                            const title = (locale === "ar" && item.title_ar) || item.title || item.name;
                            const meta = [
                              item.kind ? d.kinds[item.kind] ?? item.kind : null,
                              item.amount ? `AED ${number(item.amount, 2)}` : null,
                              item.time ?? when(item.at),
                              typeof item.children === "number" ? count(item.children, "children") : null,
                              item.unread ? `${number(item.unread)} ${d.newCount}` : null,
                            ].filter(Boolean);
                            return (
                              <li key={item.id} className="text-sm">
                                <bdi className="font-medium">{title}</bdi>
                                {meta.length > 0 && <span className="text-[#6b6985]"> · <bdi>{meta.join(" · ")}</bdi></span>}
                                {item.late && <span className="font-medium" style={{ color: TINT.red.fg }}> · {d.late}</span>}
                                {item.detail && <span className="block text-xs text-[#6b6985]"><bdi>{item.detail}</bdi></span>}
                              </li>
                            );
                          })}
                        </ul>
                      </div>
                    );
                  })}
                </div>
              )}
            </div>

            {(data.trends.enquiries || data.trends.collections) && (
              <div className="grid grid-cols-1 gap-3.5 lg:grid-cols-2">
                {data.trends.enquiries && <Trend title={`${d.enquiries} · ${d.lastDays}`} points={data.trends.enquiries} total={number(data.trends.enquiries.reduce((s, p) => s + (p.value ?? 0), 0))} />}
                {data.trends.collections && <Trend title={`${d.collections} · ${d.lastDays}`} points={data.trends.collections} total={number(data.trends.collections.reduce((s, p) => s + (p.value ?? 0), 0))} />}
              </div>
            )}
          </div>
        )}
      </section>
    </div>
  );
}

function Trend({ title, points, total }: { title: string; points: Point[]; total: string }) {
  const first = points[0]?.date.slice(5).split("-").reverse().join("/");
  const last = points.at(-1)?.date.slice(5).split("-").reverse().join("/");
  return (
    <div className="rounded-2xl border border-[#f0eff6] p-4">
      <div className="flex items-baseline justify-between gap-2 text-[13px]">
        <span className="font-semibold">{title}</span>
        <span className="text-[#8a88a6] tabular-nums" dir="ltr">{total}</span>
      </div>
      <AreaChart values={points.map((p) => p.value)} color="#6c5ce7" height={80} className="mt-2.5 w-full" />
      <div className="mt-1 flex justify-between text-[11px] text-[#a4a2bb]" dir="ltr">
        <span>{first}</span>
        <span>{last}</span>
      </div>
    </div>
  );
}
