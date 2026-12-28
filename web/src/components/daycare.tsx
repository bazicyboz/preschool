"use client";

export type Pkg = { id: string; school_id: string; name_en: string; name_ar: string | null; billing: "MONTHLY" | "PER_DAY" | "PER_HOUR"; days_per_week: number | null; start_time: string; end_time: string; price: string; min_hours: number | null; is_active: boolean; sequence: number };
export type DaycareRoom = { id: string; name_en: string; name_ar: string | null; age_group: string | null; children_per_staff: number; capacity: number | null; has_class: boolean; places: Record<string, number | null> };
export type Enrolment = {
  id: string; school_id: string; student_id: string; package_id: string; room_id: string; weekdays: number[]; drop_off: string | null; pick_up: string | null; start_date: string; end_date: string | null; status: string; balance_due?: string;
  student?: { id: string; student_no: string; first_name_en: string; last_name_en: string | null; first_name_ar: string | null; last_name_ar: string | null; date_of_birth: string };
  package?: { id: string; name_en: string; name_ar: string | null; billing: string; price: string };
  room?: { id: string; name_en: string; name_ar: string | null };
};

export const hhmm = (v?: string | null) => (v ?? "").slice(0, 5);

/** "Mon, Wed, Thu", "Mon to Fri" or "As booked". */
export function dayText(days: number[] | undefined, names: string[], everyDay: string, asBooked: string) {
  if (!days || days.length === 0) return asBooked;
  if (days.length === 5) return everyDay;
  return days.map((d) => names[d - 1]).join(/[\u0600-\u06FF]/.test(names[0] ?? "") ? "، " : ", ");
}
