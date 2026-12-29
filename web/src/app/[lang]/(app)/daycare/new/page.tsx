"use client";

import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";
import { useSession } from "@/components/AppProviders";
import { type DaycareRoom, dayText, hhmm, type Pkg } from "@/components/daycare";
import { errorText, field, Label, Notice, PageHeader, primary, secondary, useFormat } from "@/components/kit";
import { api, openPage, type Paginated } from "@/lib/api";

type Source = "APPLICATION" | "STUDENT" | "NEW";
type App = { id: string; application_no: string; child_first_name_en: string; child_last_name_en: string | null; child_first_name_ar: string | null; date_of_birth: string; status: string };
type StudentRow = { id: string; student_no: string; first_name_en: string; last_name_en: string | null; first_name_ar: string | null };
type Quote = { lines: { description: string; net: string; tax_percent: string; tax: string; total: string }[]; total: string; monthly: string | null };
type Done = { enrolment: { id: string }; invoice: { id: string; invoice_no: string; total: string } | null; payment: { id: string; receipt_no: string; amount: string } | null };

const today = () => new Intl.DateTimeFormat("en-CA", { timeZone: "Asia/Dubai" }).format(new Date());

export default function NewDaycareEnrolment() {
  const { t, can, me, locale } = useSession();
  const d = t.m.daycare;
  const f = useFormat();
  const schoolId = me?.schools[0]?.id ?? "";
  const [step, setStep] = useState(0);
  const params = useSearchParams();
  const fromApp = params.get("application") ?? "";
  const fromStudent = params.get("student") ?? "";
  const [source, setSource] = useState<Source>(fromStudent ? "STUDENT" : "APPLICATION");
  const [apps, setApps] = useState<App[] | null>(null);
  const [appId, setAppId] = useState(fromApp);
  const [q, setQ] = useState("");
  const [students, setStudents] = useState<StudentRow[]>([]);
  const [student, setStudent] = useState<StudentRow | null>(null);
  const [child, setChild] = useState({ first_name_en: "", last_name_en: "", date_of_birth: "", gender: "MALE", parent_name: "", parent_phone: "", parent_email: "", parent_relation: "MOTHER" });
  const [packages, setPackages] = useState<Pkg[]>([]);
  const [pkgId, setPkgId] = useState("");
  const [days, setDays] = useState<number[]>([]);
  const [start, setStart] = useState(today());
  const [drop, setDrop] = useState("");
  const [pick, setPick] = useState("");
  const [rooms, setRooms] = useState<DaycareRoom[] | null>(null);
  const [roomId, setRoomId] = useState("");
  const [reg, setReg] = useState(true);
  const [dep, setDep] = useState(true);
  const [quote, setQuote] = useState<Quote | null>(null);
  const [method, setMethod] = useState("POS_CARD");
  const [amount, setAmount] = useState("");
  const [reference, setReference] = useState("");
  const [chequeDate, setChequeDate] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [done, setDone] = useState<Done | null>(null);

  useEffect(() => {
    if (!schoolId) return;
    api<{ data: App[] }>(`/daycare/applications?school_id=${schoolId}`).then((r) => setApps(r.data)).catch(() => setApps([]));
    api<{ data: Pkg[] }>(`/daycare/packages?school_id=${schoolId}`).then((r) => setPackages(r.data.filter((p) => p.is_active))).catch(() => undefined);
    api<{ data: DaycareRoom[] }>(`/daycare/rooms?school_id=${schoolId}`).then((r) => setRooms(r.data)).catch(() => setRooms([]));
  }, [schoolId]);
  useEffect(() => {
    if (!fromStudent) return;
    api<{ data: StudentRow }>(`/students/${fromStudent}`).then((r) => { setStudent(r.data); setQ(`${r.data.first_name_en} ${r.data.last_name_en ?? ""}`.trim()); }).catch(() => undefined);
  }, [fromStudent]);
  useEffect(() => {
    if (source !== "STUDENT" || q.trim().length < 2 || (student && fromStudent)) return;
    const h = setTimeout(() => api<Paginated<StudentRow>>(`/students?per_page=8&search=${encodeURIComponent(q)}`).then((r) => setStudents(r.data)).catch(() => undefined), 250);
    return () => clearTimeout(h);
  }, [q, source, student, fromStudent]);
  const pkg = packages.find((p) => p.id === pkgId);
  const weekdays = !pkg || pkg.billing !== "MONTHLY" ? [] : (pkg.days_per_week ?? 5) >= 5 ? [1, 2, 3, 4, 5] : days;
  useEffect(() => {
    if (step !== 3 || !pkg) return;
    api<{ data: Quote }>("/daycare/quote", { method: "POST", body: JSON.stringify({ package_id: pkg.id, weekdays, start_date: start, charge_registration: reg, charge_deposit: dep }) })
      .then((r) => { setQuote(r.data); setAmount(r.data.total); })
      .catch((e) => setError(errorText(e, t.m.common.failed)));
    // weekdays is derived from pkg and days
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [step, pkgId, days, start, reg, dep]);

  if (!can("daycare.enrolment.create") || !can("finance.invoice.create")) return <p className="text-sm text-[#6b6985]">{t.m.common.noAccess}</p>;

  const app = apps?.find((a) => a.id === appId);
  const childName = source === "APPLICATION" ? (app ? f.name(`${app.child_first_name_en} ${app.child_last_name_en ?? ""}`.trim(), app.child_first_name_ar) : "") : source === "STUDENT" ? (student ? f.name(`${student.first_name_en} ${student.last_name_en ?? ""}`.trim(), student.first_name_ar) : "") : `${child.first_name_en} ${child.last_name_en}`.trim();
  const room = rooms?.find((r) => r.id === roomId);
  const ready = [
    source === "APPLICATION" ? !!appId : source === "STUDENT" ? !!student : !!(child.first_name_en && child.date_of_birth && child.parent_name && child.parent_phone),
    !!pkg && (pkg.billing !== "MONTHLY" || weekdays.length === (pkg.days_per_week ?? 5)) && !!start,
    !!room && !(room.capacity !== null && (weekdays.length ? weekdays : [1, 2, 3, 4, 5]).some((w) => (room.places[String(w)] ?? 1) <= 0) && weekdays.length > 0),
    true,
  ][step];
  const pickPackage = (p: Pkg) => { setPkgId(p.id); setDays((p.days_per_week ?? 5) < 5 ? [] : [1, 2, 3, 4, 5]); setDrop(hhmm(p.start_time)); setPick(hhmm(p.end_time)); };
  const toggle = (w: number) => setDays((x) => (x.includes(w) ? x.filter((y) => y !== w) : [...x, w].sort()));

  const submit = () => {
    if (!pkg || !room) return;
    setBusy(true);
    setError(null);
    const body = {
      source, application_id: source === "APPLICATION" ? appId : source === "STUDENT" && fromApp && student?.id === fromStudent ? fromApp : undefined, student_id: source === "STUDENT" ? student?.id : undefined,
      child: source === "NEW" ? { ...child, parent_email: child.parent_email || null, last_name_en: child.last_name_en || null } : undefined,
      package_id: pkg.id, room_id: room.id, weekdays, start_date: start, drop_off: drop || null, pick_up: pick || null,
      charge_registration: reg, charge_deposit: dep,
      payment: method !== "LATER" && quote && Number(quote.total) > 0 && can("finance.payment.create") ? { method, amount, reference: reference || null, cheque_date: chequeDate || null } : null,
    };
    api<{ data: Done }>("/daycare/enrolments", { method: "POST", body: JSON.stringify(body) })
      .then((r) => setDone(r.data))
      .catch((e) => setError(errorText(e, t.m.common.failed)))
      .finally(() => setBusy(false));
  };

  if (done) {
    return (
      <div>
        <PageHeader title={d.newEnrol} back={{ href: "/daycare", label: d.title }} />
        <section className="rounded-[18px] border border-[#bfe7df] bg-[#f6fcfa] p-6">
          <h2 className="mb-2 text-[19px] font-semibold text-[#177a70]">{d.doneTitle.replace("{name}", childName)}</h2>
          <p className="text-sm text-[#3b3957]">{pkg && f.name(pkg.name_en, pkg.name_ar)} · {room && f.name(room.name_en, room.name_ar)} · {dayText(weekdays, d.weekdays, d.everyDay, d.asBooked)} · {f.date(start)}</p>
          {done.invoice && <p className="mt-1 text-sm text-[#3b3957]">{d.doneInvoice.replace("{no}", done.invoice.invoice_no).replace("{total}", f.money(done.invoice.total))}</p>}
          {done.payment && <p className="mt-1 text-sm text-[#3b3957]">{d.donePaid.replace("{no}", done.payment.receipt_no).replace("{amount}", f.money(done.payment.amount))}</p>}
          <div className="mt-4 flex flex-wrap gap-2.5">
            {done.payment && <button type="button" onClick={() => openPage(`/payments/${done.payment?.id}/receipt`).catch((e) => setError(errorText(e, t.m.common.failed)))} className={primary}>{d.printReceipt}</button>}
            <Link href={`/${locale}/daycare`} className={secondary}>{d.toList}</Link>
            <button type="button" onClick={() => window.location.reload()} className={secondary}>{d.another}</button>
          </div>
          <div className="mt-3"><Notice error={error} /></div>
        </section>
      </div>
    );
  }

  const choice = (on: boolean) => `w-full rounded-2xl border-2 p-4 text-start ${on ? "border-brand bg-[#fbfaff]" : "border-[#f0eff6] bg-white"}`;

  return (
    <div>
      <PageHeader title={d.newEnrol} back={{ href: "/daycare", label: d.title }} />
      <ol className="mb-5 flex flex-wrap gap-2">
        {d.steps.map((label, i) => (
          <li key={label} className={`flex items-center gap-2 rounded-full px-3.5 py-2 text-[13px] font-semibold ${i === step ? "bg-[#f1effe] text-[#5a4bd6]" : "bg-[#f7f6fc] text-[#6b6985]"}`}>
            <span className={`flex size-[22px] items-center justify-center rounded-full text-xs ${i < step ? "bg-[#e8f7f4] text-[#177a70]" : i === step ? "bg-brand text-white" : "bg-white text-[#8a88a6]"}`}>{i < step ? "✓" : i + 1}</span>{label}
          </li>
        ))}
      </ol>
      <div className="flex flex-wrap items-start gap-5">
        <div className="min-w-0 flex-[999_1_520px]">
          {step === 0 && (
            <div className="flex flex-col gap-3">
              <h2 className="text-[17px] font-semibold">{d.childTitle}</h2>
              {(["APPLICATION", "STUDENT", "NEW"] as const).filter((s) => s !== "APPLICATION" || can("admissions.application.approve")).map((s) => (
                <button key={s} type="button" onClick={() => setSource(s)} className={choice(source === s)}>
                  <span className="font-semibold">{d.source[s]}</span><span className="mt-1 block text-[13px] text-[#6b6985]">{d.sourceSub[s]}</span>
                </button>
              ))}
              {source === "APPLICATION" && (apps?.length === 0 ? <p className="text-sm text-[#6b6985]">{d.noApps}</p> : (
                <Label text={d.pickApp}><select value={appId} onChange={(e) => setAppId(e.target.value)} className={field}><option value="">…</option>{apps?.map((a) => <option key={a.id} value={a.id}>{a.application_no} · {f.name(`${a.child_first_name_en} ${a.child_last_name_en ?? ""}`.trim(), a.child_first_name_ar)} · {f.date(a.date_of_birth)}</option>)}</select></Label>
              ))}
              {source === "STUDENT" && (
                <div>
                  <Label text={d.findStudent}><input value={q} onChange={(e) => { setQ(e.target.value); setStudent(null); }} className={field} /></Label>
                  <ul className="mt-2 flex flex-col gap-1">{students.map((s) => <li key={s.id}><button type="button" onClick={() => { setStudent(s); setQ(`${s.first_name_en} ${s.last_name_en ?? ""}`); setStudents([]); }} className="w-full rounded-xl px-3 py-2 text-start text-sm hover:bg-[#f7f6fc]"><bdi className="font-semibold">{f.name(`${s.first_name_en} ${s.last_name_en ?? ""}`.trim(), s.first_name_ar)}</bdi> <span dir="ltr" className="text-xs text-[#8a88a6]">{s.student_no}</span></button></li>)}</ul>
                </div>
              )}
              {source === "NEW" && (
                <div className="grid gap-3 sm:grid-cols-2">
                  <Label text={d.firstName}><input value={child.first_name_en} onChange={(e) => setChild({ ...child, first_name_en: e.target.value })} className={field} /></Label>
                  <Label text={d.lastName}><input value={child.last_name_en} onChange={(e) => setChild({ ...child, last_name_en: e.target.value })} className={field} /></Label>
                  <Label text={d.dob}><input type="date" max={today()} value={child.date_of_birth} onChange={(e) => setChild({ ...child, date_of_birth: e.target.value })} className={field} /></Label>
                  <Label text={d.gender}><select value={child.gender} onChange={(e) => setChild({ ...child, gender: e.target.value })} className={field}><option value="MALE">{d.boy}</option><option value="FEMALE">{d.girl}</option></select></Label>
                  <Label text={d.parentName}><input value={child.parent_name} onChange={(e) => setChild({ ...child, parent_name: e.target.value })} className={field} /></Label>
                  <Label text={d.relation}><select value={child.parent_relation} onChange={(e) => setChild({ ...child, parent_relation: e.target.value })} className={field}><option value="MOTHER">{d.mother}</option><option value="FATHER">{d.father}</option><option value="GUARDIAN">{d.guardian}</option></select></Label>
                  <Label text={d.parentPhone}><input dir="ltr" inputMode="tel" value={child.parent_phone} onChange={(e) => setChild({ ...child, parent_phone: e.target.value })} className={field} /></Label>
                  <Label text={d.parentEmail}><input dir="ltr" type="email" value={child.parent_email} onChange={(e) => setChild({ ...child, parent_email: e.target.value })} className={field} /></Label>
                </div>
              )}
            </div>
          )}

          {step === 1 && (
            <div className="flex flex-col gap-4">
              {packages.length === 0 && <p className="text-sm text-[#6b6985]">{d.noPackages}</p>}
              <div className="grid gap-2.5 [grid-template-columns:repeat(auto-fill,minmax(200px,1fr))]">
                {packages.map((p) => (
                  <button key={p.id} type="button" onClick={() => pickPackage(p)} className={choice(pkgId === p.id)}>
                    <span className="block font-semibold">{f.name(p.name_en, p.name_ar)}</span>
                    <span className="my-1 block text-xs text-[#6b6985]" dir="ltr">{hhmm(p.start_time)} – {hhmm(p.end_time)}</span>
                    <span className="font-bold">{f.money(p.price)}</span> <span className="text-xs text-[#8a88a6]">{d.per[p.billing]}</span>
                  </button>
                ))}
              </div>
              {pkg && (
                <>
                  <div>
                    <div className="mb-2 flex flex-wrap gap-2">
                      {d.weekdays.map((w, i) => {
                        const on = weekdays.includes(i + 1);
                        const part = pkg.billing === "MONTHLY" && (pkg.days_per_week ?? 5) < 5;
                        return <button key={w} type="button" disabled={!part} onClick={() => toggle(i + 1)} className={`h-10 min-w-16 rounded-xl border px-3 text-sm font-semibold ${on ? "border-brand bg-brand text-white" : "border-[#e4e3ee] bg-white text-[#6b6985]"}`}>{w}</button>;
                      })}
                    </div>
                    <p className={`text-xs ${pkg.billing === "MONTHLY" && weekdays.length !== (pkg.days_per_week ?? 5) ? "text-[#c0264a]" : "text-[#6b6985]"}`}>
                      {pkg.billing !== "MONTHLY" ? d.visitDays : (pkg.days_per_week ?? 5) >= 5 ? d.allDays : d.chooseDays.replace("{n}", String(pkg.days_per_week))}
                    </p>
                  </div>
                  <div className="flex flex-wrap gap-3">
                    <Label text={d.startDate}><input type="date" value={start} onChange={(e) => setStart(e.target.value)} className={field} /></Label>
                    <Label text={d.dropOff}><input type="time" value={drop} onChange={(e) => setDrop(e.target.value)} className={field} /></Label>
                    <Label text={d.pickUp}><input type="time" value={pick} onChange={(e) => setPick(e.target.value)} className={field} /></Label>
                  </div>
                </>
              )}
            </div>
          )}

          {step === 2 && (
            <div className="flex flex-col gap-2.5">
              <p className="text-sm text-[#6b6985]">{d.roomLead}</p>
              {rooms?.length === 0 && <p className="text-sm text-[#6b6985]">{d.noRooms}</p>}
              {rooms?.map((r) => {
                const shown = weekdays.length ? weekdays : [1, 2, 3, 4, 5];
                return (
                  <button key={r.id} type="button" onClick={() => setRoomId(r.id)} className={choice(roomId === r.id)}>
                    <span className="font-semibold">{f.name(r.name_en, r.name_ar)}</span>
                    <span className="mt-1 block text-xs text-[#6b6985]">{[r.age_group, r.capacity !== null ? d.cap.replace("{n}", String(r.capacity)) : d.noCap, d.ratio.replace("{n}", String(r.children_per_staff))].filter(Boolean).join(" · ")}</span>
                    {r.capacity !== null && (
                      <span className="mt-2 flex flex-wrap gap-1.5">
                        {shown.map((w) => { const left = r.places[String(w)] ?? 0; return <span key={w} className={`rounded-lg px-2 py-1 text-xs ${left > 0 ? "bg-[#e8f7f4] text-[#177a70]" : "bg-[#fdecef] text-[#c0264a]"}`}>{d.weekdays[w - 1]} · {left > 0 ? d.left.replace("{n}", String(left)) : d.full}</span>; })}
                      </span>
                    )}
                    {!r.has_class && <span className="mt-2 block text-xs text-[#c85a26]">{d.noClass}</span>}
                  </button>
                );
              })}
            </div>
          )}

          {step === 3 && (
            <div className="flex flex-col gap-4">
              <p className="text-sm text-[#6b6985]">{d.feesLead}</p>
              <div className="flex flex-wrap gap-4 text-sm">
                <label className="flex items-center gap-2"><input type="checkbox" checked={reg} onChange={(e) => setReg(e.target.checked)} />{d.chargeReg}</label>
                <label className="flex items-center gap-2"><input type="checkbox" checked={dep} onChange={(e) => setDep(e.target.checked)} />{d.chargeDep}</label>
              </div>
              {quote && (quote.lines.length === 0 ? <p className="text-sm text-[#6b6985]">{d.nothingDue}</p> : (
                <div className="overflow-hidden rounded-2xl border border-[#f0eff6]">
                  {quote.lines.map((l) => (
                    <div key={l.description} className="flex items-center gap-3 border-b border-[#f0eff6] px-4 py-2.5 text-sm">
                      <span className="me-auto">{l.description}</span>
                      <span className="text-xs text-[#8a88a6]">{Number(l.tax_percent) > 0 ? `VAT ${Number(l.tax_percent)}%` : "—"}</span>
                      <span className="w-28 text-end font-semibold tabular-nums">{f.money(l.total)}</span>
                    </div>
                  ))}
                  <div className="flex justify-between bg-[#f7f6fc] px-4 py-3 font-bold"><span>{d.dueNow}</span><span className="tabular-nums">{f.money(quote.total)}</span></div>
                </div>
              ))}
              {quote?.monthly && <p className="text-[13px] text-[#3b3957]">{d.monthly.replace("{amount}", f.money(quote.monthly))}</p>}
              {quote && Number(quote.total) > 0 && can("finance.payment.create") && (
                <div className="flex flex-wrap items-end gap-3">
                  <Label text={d.collect}><select value={method} onChange={(e) => setMethod(e.target.value)} className={field}>{["POS_CARD", "CASH", "BANK_TRANSFER", "CHEQUE", "LATER"].map((m) => <option key={m} value={m}>{d.method[m]}</option>)}</select></Label>
                  {method !== "LATER" && <Label text={d.amount}><input inputMode="decimal" value={amount} onChange={(e) => setAmount(e.target.value)} className={`${field} w-36`} /></Label>}
                  {(method === "BANK_TRANSFER" || method === "CHEQUE") && <Label text={d.reference}><input value={reference} onChange={(e) => setReference(e.target.value)} className={field} /></Label>}
                  {method === "CHEQUE" && <Label text={d.chequeDate}><input type="date" value={chequeDate} onChange={(e) => setChequeDate(e.target.value)} className={field} /></Label>}
                </div>
              )}
            </div>
          )}

          <div className="mt-5"><Notice error={error} /></div>
          <div className="mt-3 flex flex-wrap gap-2.5">
            {step < 3
              ? <button type="button" disabled={!ready} onClick={() => setStep(step + 1)} className={primary}>{d.next}</button>
              : <button type="button" disabled={busy || !quote} onClick={submit} className={primary}>{method === "LATER" || !quote || Number(quote.total) === 0 || !can("finance.payment.create") ? d.enrolOnly : d.enrolPay}</button>}
            {step > 0 && <button type="button" onClick={() => setStep(step - 1)} className={secondary}>{d.back}</button>}
          </div>
        </div>

        <aside className="flex-[1_1_260px] rounded-[18px] border border-[#f0eff6] bg-white p-4 text-[13px]">
          {([[d.child, childName], [d.package, pkg ? f.name(pkg.name_en, pkg.name_ar) : ""], [d.days, pkg ? dayText(weekdays, d.weekdays, d.everyDay, d.asBooked) : ""], [d.room, room ? f.name(room.name_en, room.name_ar) : ""], [d.startDate, f.date(start)], [d.dueNow, quote ? f.money(quote.total) : ""]] as const).map(([k, v]) => (
            <div key={k} className="flex justify-between gap-3 border-b border-[#f7f6fc] py-1.5"><span className="text-[#6b6985]">{k}</span><bdi className="text-end font-semibold">{v || "—"}</bdi></div>
          ))}
        </aside>
      </div>
    </div>
  );
}
