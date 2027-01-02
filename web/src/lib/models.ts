import type { Tone } from "@/components/kit";

/** Shapes the module screens read from the API. */
export type OnlineParent = { name: string; nationality?: string; occupation?: string; phone?: string; email?: string };
export type OnlineAnswers = {
  child?: { nationality_other?: boolean; full_name_en?: string; full_name_ar?: string; religion?: string; mother_tongue?: string; other_languages?: string; position_in_family?: string; position_other?: string; passport_last_4?: string; photo_path?: string };
  father?: OnlineParent | null; mother?: OnlineParent | null; home_address?: string | null;
  emergency_contacts?: { name: string; relation: string; phone: string }[];
  health?: { allergies?: string; declaration?: string; details?: string };
  confirmation?: { name: string; at: string };
  acknowledgement?: { name: string } | null;
  home_phone?: string | null;
  imported?: { source_id?: string; submitted_at?: string; file?: string; row?: number } | null;
  days_needed?: number[];
};
export type Application = {
  id: string;
  application_no: string;
  school_id: string;
  academic_year_id: string;
  program_id: string | null;
  lead_id: string | null;
  family_id: string | null;
  student_id: string | null;
  enrol_route?: "CLASS" | "DAYCARE" | null;
  enrol_services?: Service[] | null;
  enrol_plans?: Plans | null;
  transport?: { id: string; direction: string; start_date: string; route?: { id: string; code: string; name: string }; stop?: { id: string; name: string; pickup_time: string | null; drop_time: string | null } } | null;
  daycare_enrolment?: { id: string; weekdays: number[]; start_date: string; package?: { name_en: string; name_ar: string | null }; room?: { name_en: string; name_ar: string | null } } | null;
  child_first_name_en: string | null;
  child_last_name_en: string | null;
  child_first_name_ar: string | null;
  child_last_name_ar: string | null;
  date_of_birth: string | null;
  gender: string | null;
  nationality: string | null;
  preferred_start_date: string | null;
  source?: string | null;
  emirates_id_last_4?: string | null;
  form_data?: OnlineAnswers | null;
  status: string;
  submitted_at: string | null;
  decision_at: string | null;
  offer_expires_at: string | null;
  rejection_reason: string | null;
  created_at: string;
  program?: { id: string; code: string; name_en: string; name_ar: string | null } | null;
  school?: { id: string; code: string; name_en: string; name_ar?: string | null } | null;
  assigned_to?: { id: string; first_name: string; last_name: string | null } | null;
  status_history?: { id: string; from_status: string | null; to_status: string; note: string | null; created_at: string }[];
  assessments?: { id: string; scheduled_at: string; result: string; notes: string | null }[];
};

export const APPLICATION_TONE: Record<string, Tone> = {
  DRAFT: "grey", SUBMITTED: "blue", UNDER_REVIEW: "purple", ASSESSMENT_SCHEDULED: "purple", OFFERED: "green", ACCEPTED: "green",
  WAITLISTED: "orange", REJECTED: "red", WITHDRAWN: "grey", ENROLLED: "green",
};


export type GuardianLite = { id: string; first_name_en: string; last_name_en: string | null; first_name_ar: string | null; last_name_ar: string | null; phone: string | null; email: string | null; preferred_locale?: string | null; user_id?: string | null };
export type Student = {
  id: string;
  school_id: string;
  family_id: string;
  student_no: string;
  first_name_en: string;
  middle_name_en: string | null;
  last_name_en: string | null;
  first_name_ar: string | null;
  last_name_ar: string | null;
  preferred_name: string | null;
  date_of_birth: string;
  gender: "MALE" | "FEMALE";
  nationality: string | null;
  religion: string | null;
  home_language: string | null;
  admission_date: string;
  status: string;
  left_date: string | null;
  family?: { id: string; family_no: string; name: string } | null;
  active_enrollment?: { id: string; class_section_id: string; start_date: string; class_section?: { id: string; name: string; program_id: string; school_id?: string } } | null;
  guardians?: { id: string; guardian_id: string; relation: string; is_primary: boolean; is_billing_contact: boolean; can_pickup: boolean; has_custody: boolean; receives_notices: boolean; guardian?: GuardianLite }[];
  emergency_contacts?: { id: string; name: string; relation: string; phone: string; alt_phone: string | null; can_pickup: boolean; priority: number | null }[];
  allergies?: { id: string; allergen: string; reaction: string | null; severity: string; action_plan: string | null }[];
  status_changes?: { id: string; type: string; effective_date: string; reason: string | null; destination_school: string | null; created_at: string }[];
  daycare_place?: { id: string; package_id: string; weekdays: number[]; with_class: boolean; start_date: string; drop_off?: string | null; pick_up?: string | null; student_service_id?: string | null; package?: { id: string; name_en: string; name_ar: string | null; billing: string; start_time?: string; end_time?: string; price?: string }; room?: { id: string; name_en: string; name_ar: string | null } } | null;
  daycare_fee?: { id: string; amount: string; plan: "MONTHLY" | "YEARLY"; start_date: string } | null;
  current_vacation?: { id: string; from_date: string; return_date: string; note: string | null } | null;
};
export const STUDENT_TONE: Record<string, Tone> = { ACTIVE: "green", ON_HOLD: "orange", TRANSFERRED: "blue", WITHDRAWN: "grey", GRADUATED: "purple" };
export type Family = {
  id: string;
  family_no: string;
  name: string;
  address_line: string | null;
  area: string | null;
  city: string | null;
  emirate: string | null;
  students_count?: number;
  guardians?: GuardianLite[];
  students?: { id: string; student_no: string; first_name_en: string; last_name_en: string | null; status: string; school_id: string }[];
};
export type DocumentRow = { id: string; category: string; file_name: string; mime_type: string; size_bytes: number; expires_on: string | null; created_at: string };

export type InvoiceLine = { id: string; fee_head_id: string; description: string; quantity: string; unit_amount: string; discount_amount: string; tax_rate_percent: string; tax_amount: string; line_total: string; sequence: number };
export type Allocation = { id: string; payment_id: string; invoice_id: string; amount: string; created_at?: string; invoice?: { id: string; invoice_no: string; installment_label: string | null } };
export type Invoice = {
  id: string;
  invoice_no: string;
  school_id: string;
  student_id: string | null;
  family_id: string | null;
  academic_year_id: string | null;
  installment_label: string | null;
  issue_date: string;
  due_date: string;
  currency: string;
  subtotal: string;
  discount_total: string;
  tax_total: string;
  total: string;
  amount_paid: string;
  balance_due: string;
  status: string;
  notes: string | null;
  void_reason: string | null;
  student?: { id: string; student_no: string; first_name_en: string; last_name_en: string | null } | null;
  family?: { id: string; family_no: string; name: string } | null;
  lines?: InvoiceLine[];
  allocations?: Allocation[];
};
export const INVOICE_TONE: Record<string, Tone> = { DRAFT: "grey", ISSUED: "blue", PARTIALLY_PAID: "purple", PAID: "green", OVERDUE: "red", VOID: "grey" };

export type Refund = { id: string; refund_no: string; payment_id: string; invoice_id: string | null; amount: string; reason: string; status: string; method: string; requested_by_id: string | null; approved_at: string | null; processed_at: string | null; gateway_refund_id: string | null; created_at: string };
export const REFUND_TONE: Record<string, Tone> = { REQUESTED: "orange", APPROVED: "blue", REJECTED: "grey", PROCESSED: "green" };

export type Payment = {
  id: string;
  school_id: string;
  receipt_no: string | null;
  family_id: string | null;
  amount: string;
  currency: string;
  method: string;
  status: string;
  reference: string | null;
  cheque_date: string | null;
  bank_name: string | null;
  paid_at: string | null;
  notes: string | null;
  family?: { id: string; family_no: string; name: string } | null;
  allocations?: Allocation[];
  refunds?: Refund[];
};
export const PAYMENT_TONE: Record<string, Tone> = { PENDING: "orange", SUCCEEDED: "green", FAILED: "red", PARTIALLY_REFUNDED: "purple", REFUNDED: "grey" };

export type TaxRate = { id: string; code: string; name: string; rate: string; is_active: boolean };
export type FeeHead = { id: string; code: string; name_en: string; name_ar: string | null; tax_rate_id: string | null; is_refundable: boolean; is_discountable: boolean; is_active: boolean };
export type FeeStructure = { id: string; school_id: string; academic_year_id: string; program_id: string; name: string; currency: string; approved_ref: string | null; is_active: boolean; program?: { id: string; code: string; name_en: string }; items: { id: string; fee_head_id: string; amount: string; frequency: string; is_mandatory: boolean; fee_head?: { id: string; code: string; name_en: string; name_ar: string | null } }[] };
export type InstallmentPlan = { id: string; name: string; is_active: boolean; items: { id: string; sequence: number; label: string; percentage: string; due_date: string }[] };
export type Discount = { id: string; code: string; name: string; category: string; type: string; value: string; fee_head_id: string | null; sibling_order: number | null; requires_approval: boolean; valid_from: string | null; valid_to: string | null; is_active: boolean };

export type StaffMember = {
  id: string;
  school_id: string;
  user_id: string | null;
  department_id: string | null;
  employee_no: string;
  first_name_en: string;
  last_name_en: string | null;
  first_name_ar: string | null;
  last_name_ar: string | null;
  designation: string;
  gender: string | null;
  date_of_birth: string | null;
  nationality?: string | null;
  email: string | null;
  phone: string | null;
  emirates_id_last_4?: string | null;
  visa_expiry: string | null;
  teaching_license_no: string | null;
  license_expiry: string | null;
  driving_license_expiry: string | null;
  employment_type: string | null;
  join_date: string;
  leave_date: string | null;
  status: string;
  department?: { id: string; name: string } | null;
  user?: { id: string; email: string; status: string } | null;
};
export const STAFF_TONE: Record<string, Tone> = { ACTIVE: "green", ON_LEAVE: "orange", RESIGNED: "grey", TERMINATED: "grey" };

export type LeaveType = { id: string; name: string; days_per_year: number | null; is_paid: boolean };
export type LeaveRequest = { id: string; staff_id: string; leave_type_id: string; start_date: string; end_date: string; days: string; reason: string | null; status: string; decided_at: string | null; created_at: string; staff?: { id: string; first_name_en: string; last_name_en: string | null; school_id: string }; leave_type?: { id: string; name: string } };
export const LEAVE_TONE: Record<string, Tone> = { PENDING: "orange", APPROVED: "green", REJECTED: "red", CANCELLED: "grey" };

export type LessonPlan = { id: string; class_section_id: string; learning_area_id: string | null; week_start: string; title: string; objectives: string | null; content: Record<string, string> | null; resources: string | null; status: string; author_id: string; class_section?: { id: string; name: string }; learning_area?: { id: string; code: string; name_en: string; name_ar: string | null } | null; author?: { id: string; first_name: string; last_name: string | null } };
export const PLAN_TONE: Record<string, Tone> = { DRAFT: "grey", SUBMITTED: "orange", APPROVED: "green" };

export type DailyLog = { id: string; student_id: string; log_date: string; mood: string | null; meals: { meal: string; amount: string }[] | null; nap_start: string | null; nap_end: string | null; toileting: unknown; activities: string | null; teacher_note: string | null; published_at: string | null };
export type Observation = { id: string; student_id: string; domain_id: string; observed_on: string; milestone: string | null; rating: string | null; note: string; shared_with_parent: boolean; domain?: { id: string; key: string; name_en: string; name_ar: string | null }; observer?: { id: string; first_name: string; last_name: string | null } };
export const RATING_TONE: Record<string, Tone> = { EMERGING: "orange", DEVELOPING: "blue", SECURE: "green", EXCEEDING: "purple" };

export type Vehicle = { id: string; school_id: string; plate_no: string; model: string | null; capacity: number; registration_expiry: string | null; insurance_expiry: string | null; is_active: boolean };
export type Stop = { id: string; sequence: number; name: string; latitude: string | null; longitude: string | null; pickup_time: string | null; drop_time: string | null };
export type Route = { id: string; school_id: string; code: string; name: string; vehicle_id: string | null; driver_id: string | null; supervisor_id: string | null; is_active: boolean; stops: Stop[]; vehicle?: { id: string; plate_no: string; capacity: number } | null; driver?: { id: string; first_name_en: string; last_name_en: string | null } | null; supervisor?: { id: string; first_name_en: string; last_name_en: string | null } | null };
export type Rider = { student: { id: string; student_no: string; first_name_en: string; last_name_en: string | null; first_name_ar: string | null } | null; stop: { id: string; sequence: number; name: string; pickup_time: string | null; drop_time: string | null } | null; direction: string; guardian_phone: string | null };
export type Trip = { id: string; route_id: string; trip_date: string; direction: string; status: string; started_at: string | null; ended_at: string | null; route: { id: string; code: string; name: string }; stops: Stop[]; riders: Rider[]; events: { student_id: string | null; type: string; occurred_at: string }[] };
export const TRIP_TONE: Record<string, Tone> = { SCHEDULED: "grey", IN_PROGRESS: "blue", COMPLETED: "green", CANCELLED: "grey" };

export type Conversation = { id: string; student_id: string; subject: string; last_message_at: string | null; unread: number; student?: { id: string; first_name_en: string; last_name_en: string | null; first_name_ar: string | null } | null };
export type ChatMessage = { id: string; conversation_id: string; sender_id: string; body: string; created_at: string; sender?: { id: string; first_name: string; last_name: string | null } | null };
export type Announcement = { id: string; school_id: string | null; title_en: string; title_ar: string | null; body_en: string; body_ar: string | null; channels: string[]; publish_at: string | null; expires_at: string | null; is_pinned: boolean; created_at: string; audiences?: { id: string; audience_type: string; target_id: string | null }[] };

export type Service = "CLASS" | "DAYCARE" | "TRANSPORT";
export type FeeLine = { name_en: string; name_ar: string | null; amount: string; frequency: string; mandatory?: boolean };
export type FeeOptions = { MONTHLY?: string; YEARLY?: string };
export type FeeChoice = { id: string; name_en: string; name_ar: string | null; options: FeeOptions; billing?: string; price?: string };
export type ServiceFees = {
  currency: string; structure: string | null;
  CLASS: { options: FeeOptions; lines: FeeLine[] };
  TRANSPORT: { choices: FeeChoice[]; lines: FeeLine[] };
  DAYCARE: { choices: FeeChoice[]; one_off: FeeLine[] };
};
export type Plans = Partial<Record<Service, "MONTHLY" | "YEARLY">>;
const FREQ_ORDER = ["ONE_TIME", "ANNUAL", "TERM", "MONTHLY", "PER_DAY", "PER_HOUR"];
/** Totals by how often they are charged; a daycare package counts only when the branch has one. Mirrors ServiceFees::totals. */
export function pickPlan(options: FeeOptions, plan?: "MONTHLY" | "YEARLY"): { amount: string; frequency: string } | null {
  const want = plan ?? "MONTHLY";
  const other = want === "MONTHLY" ? "YEARLY" : "MONTHLY";
  const chosen = options[want] ? want : options[other] ? other : null;
  return chosen ? { amount: options[chosen] as string, frequency: chosen === "MONTHLY" ? "MONTHLY" : "ANNUAL" } : null;
}
/** Totals by how often they are charged; a package or route counts only when the branch has one. Mirrors ServiceFees::totals. */
export function serviceTotals(fees: ServiceFees, services: Service[], plans: Plans = {}): [string, number][] {
  const lines: { amount: string; frequency: string }[] = [];
  if (services.includes("CLASS")) {
    const l = pickPlan(fees.CLASS.options, plans.CLASS);
    lines.push(...(l ? [l] : fees.CLASS.lines.filter((x) => x.mandatory !== false)));
  }
  if (services.includes("TRANSPORT")) {
    const l = fees.TRANSPORT.choices.length === 1 ? pickPlan(fees.TRANSPORT.choices[0].options, plans.TRANSPORT) : null;
    lines.push(...(l ? [l] : fees.TRANSPORT.lines.filter((x) => x.mandatory !== false)));
  }
  if (services.includes("DAYCARE")) {
    lines.push(...fees.DAYCARE.one_off);
    const l = fees.DAYCARE.choices.length === 1 ? pickPlan(fees.DAYCARE.choices[0].options, plans.DAYCARE) : null;
    if (l) lines.push(l);
  }
  const sum = new Map<string, number>();
  for (const l of lines) sum.set(l.frequency, (sum.get(l.frequency) ?? 0) + Math.round(Number(l.amount) * 100));
  return [...sum.entries()].filter(([, v]) => v > 0).sort((x, y) => FREQ_ORDER.indexOf(x[0]) - FREQ_ORDER.indexOf(y[0])).map(([k, v]) => [k, v / 100]);
}
