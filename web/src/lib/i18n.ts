export const locales = ["en", "ar"] as const;
export type Locale = (typeof locales)[number];

export const isLocale = (value: string): value is Locale =>
  (locales as readonly string[]).includes(value);

export const dir = (locale: Locale) => (locale === "ar" ? "rtl" : "ltr");

const en = {
  appName: "Little Stars",
  signIn: "Sign in",
  signingIn: "Signing in…",
  email: "Email",
  password: "Password",
  schoolGroup: "School group (if asked)",
  signOut: "Sign out",
  dashboard: "Dashboard",
  leads: "Leads",
  newLead: "New lead",
  welcome: "Welcome back",
  openLeads: "Open leads",
  overdueFollowUps: "Overdue follow-ups",
  applications: "Applications in review",
  students: "Active students",
  search: "Search by name, phone or lead number",
  allStages: "All stages",
  leadNo: "Lead no.",
  parent: "Parent",
  phone: "Phone",
  stage: "Stage",
  source: "Source",
  nextFollowUp: "Next follow-up",
  created: "Created",
  noLeads: "No leads match.",
  loading: "Loading…",
  save: "Save",
  saving: "Saving…",
  cancel: "Cancel",
  firstName: "First name",
  lastName: "Last name",
  child: "Child",
  childFirstName: "Child's first name",
  dateOfBirth: "Date of birth",
  children: "Children",
  timeline: "Timeline",
  addNote: "Add to timeline",
  type: "Type",
  details: "Details",
  outcome: "Outcome",
  status: "Status",
  assignedTo: "Assigned to",
  lostReason: "Reason the lead was lost",
  possibleDuplicates: "This parent may already be a lead:",
  previous: "Previous",
  next: "Next",
  of: "of",
  language: "العربية",
  notAllowed: "You do not have access to this page.",
  activity: {
    CALL: "Call",
    EMAIL: "Email",
    SMS: "SMS",
    WHATSAPP: "WhatsApp",
    VISIT: "Visit",
    MEETING: "Meeting",
    NOTE: "Note",
    STAGE_CHANGE: "Stage change",
    ASSIGNMENT: "Assignment",
  },
};

type Dictionary = typeof en;

const ar: Dictionary = {
  appName: "النجوم الصغيرة",
  signIn: "تسجيل الدخول",
  signingIn: "جارٍ تسجيل الدخول…",
  email: "البريد الإلكتروني",
  password: "كلمة المرور",
  schoolGroup: "مجموعة المدارس (عند الطلب)",
  signOut: "تسجيل الخروج",
  dashboard: "لوحة التحكم",
  leads: "العملاء المحتملون",
  newLead: "عميل محتمل جديد",
  welcome: "مرحباً بعودتك",
  openLeads: "عملاء محتملون مفتوحون",
  overdueFollowUps: "متابعات متأخرة",
  applications: "طلبات قيد المراجعة",
  students: "الطلاب النشطون",
  search: "ابحث بالاسم أو الهاتف أو رقم العميل",
  allStages: "كل المراحل",
  leadNo: "رقم العميل",
  parent: "ولي الأمر",
  phone: "الهاتف",
  stage: "المرحلة",
  source: "المصدر",
  nextFollowUp: "المتابعة التالية",
  created: "تاريخ الإنشاء",
  noLeads: "لا توجد نتائج.",
  loading: "جارٍ التحميل…",
  save: "حفظ",
  saving: "جارٍ الحفظ…",
  cancel: "إلغاء",
  firstName: "الاسم الأول",
  lastName: "اسم العائلة",
  child: "الطفل",
  childFirstName: "الاسم الأول للطفل",
  dateOfBirth: "تاريخ الميلاد",
  children: "الأطفال",
  timeline: "السجل",
  addNote: "إضافة إلى السجل",
  type: "النوع",
  details: "التفاصيل",
  outcome: "النتيجة",
  status: "الحالة",
  assignedTo: "مسند إلى",
  lostReason: "سبب فقدان العميل",
  possibleDuplicates: "قد يكون ولي الأمر هذا مسجلاً مسبقاً:",
  previous: "السابق",
  next: "التالي",
  of: "من",
  language: "English",
  notAllowed: "ليس لديك صلاحية الوصول إلى هذه الصفحة.",
  activity: {
    CALL: "مكالمة",
    EMAIL: "بريد إلكتروني",
    SMS: "رسالة نصية",
    WHATSAPP: "واتساب",
    VISIT: "زيارة",
    MEETING: "اجتماع",
    NOTE: "ملاحظة",
    STAGE_CHANGE: "تغيير المرحلة",
    ASSIGNMENT: "إسناد",
  },
};

export const dictionaries: Record<Locale, Dictionary> = { en, ar };
export type { Dictionary };

/** Pick the bilingual column for the current language, falling back to English. */
export function localized(locale: Locale, en?: string | null, ar?: string | null): string {
  return (locale === "ar" ? ar || en : en || ar) ?? "";
}

export function formatDate(locale: Locale, value?: string | null, withTime = false): string {
  if (!value) return "—";
  return new Intl.DateTimeFormat(locale === "ar" ? "ar-AE-u-nu-latn" : "en-AE", {
    dateStyle: "medium",
    ...(withTime ? { timeStyle: "short" } : {}),
    timeZone: "Asia/Dubai",
  }).format(new Date(value));
}
