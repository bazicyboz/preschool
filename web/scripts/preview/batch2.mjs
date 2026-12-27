// Sample invoices, payments, refunds and fee setup for the previews.
const page = (data) => ({ data, meta: { current_page: 1, last_page: 1, total: data.length, per_page: 25 } });
const kid = (id, no, first, last) => ({ id, student_no: no, first_name_en: first, last_name_en: last });
const fam = (id, no, name) => ({ id, family_no: no, name });
const inv = (id, no, student, family, label, due, total, paid, status) => ({ id, invoice_no: no, school_id: "s1", student_id: student.id, family_id: family.id, academic_year_id: "y1", installment_label: label, issue_date: "2026-12-01", due_date: due, currency: "AED", subtotal: (total / 1.05).toFixed(2), discount_total: "0.00", tax_total: (total - total / 1.05).toFixed(2), total: total.toFixed(2), amount_paid: paid.toFixed(2), balance_due: (total - paid).toFixed(2), status, notes: null, void_reason: null, student, family });
const maitha = kid("s1", "STU-00001", "Maitha", "Al Nuaimi");
const aarav = kid("s3", "STU-00003", "Aarav", "Shah");
const noor = kid("s4", "STU-00004", "Noor", "Haddad");
const zayed = kid("s2", "STU-00002", "Zayed", "Al Hashimi");
const nuaimi = fam("f1", "FAM-00012", "Al Nuaimi family");
const invoices = [
  inv("i1", "INV-2026-00141", maitha, nuaimi, "Term 2", "2027-01-05", 13650, 5000, "PARTIALLY_PAID"),
  inv("i2", "INV-2026-00142", aarav, fam("f2", "FAM-00013", "Shah family"), "Term 2", "2027-01-05", 13650, 0, "ISSUED"),
  inv("i3", "INV-2026-00118", noor, fam("f4", "FAM-00015", "Haddad family"), "Term 1 transport", "2026-12-10", 2100, 0, "OVERDUE"),
  inv("i4", "INV-2026-00097", zayed, fam("f3", "FAM-00014", "Al Hashimi family"), "Term 1", "2026-09-15", 13650, 13650, "PAID"),
  inv("i5", "INV-2026-00150", maitha, nuaimi, "Uniform", "2027-01-10", 420, 0, "DRAFT"),
];
invoices[0].lines = [
  { id: "l1", fee_head_id: "h1", description: "Tuition, Term 2", quantity: "1.00", unit_amount: "12000.00", discount_amount: "600.00", tax_rate_percent: "5.00", tax_amount: "570.00", line_total: "11970.00", sequence: 1 },
  { id: "l2", fee_head_id: "h3", description: "Meals, Term 2", quantity: "1.00", unit_amount: "1600.00", discount_amount: "0.00", tax_rate_percent: "5.00", tax_amount: "80.00", line_total: "1680.00", sequence: 2 },
];
invoices[0].discount_total = "600.00";
invoices[0].subtotal = "13600.00";
invoices[0].tax_total = "650.00";
invoices[0].allocations = [{ id: "pa1", payment_id: "p1", invoice_id: "i1", amount: "5000.00", created_at: "2026-12-20T07:30:00Z" }];
const payments = [
  { id: "p1", school_id: "s1", receipt_no: "RCT-2026-00388", family_id: "f1", amount: "5000.00", currency: "AED", method: "POS_CARD", status: "SUCCEEDED", reference: "POS 551204", cheque_date: null, bank_name: null, paid_at: "2026-12-20T07:30:00Z", notes: null, family: nuaimi },
  { id: "p2", school_id: "s1", receipt_no: "RCT-2026-00387", family_id: "f3", amount: "13650.00", currency: "AED", method: "BANK_TRANSFER", status: "SUCCEEDED", reference: "FT2609140021", cheque_date: null, bank_name: "Emirates NBD", paid_at: "2026-09-14T09:00:00Z", notes: null, family: fam("f3", "FAM-00014", "Al Hashimi family") },
  { id: "p3", school_id: "s1", receipt_no: "RCT-2026-00380", family_id: "f2", amount: "2000.00", currency: "AED", method: "CHEQUE", status: "PARTIALLY_REFUNDED", reference: "000417", cheque_date: "2026-12-01", bank_name: "ADCB", paid_at: "2026-12-01T06:10:00Z", notes: null, family: fam("f2", "FAM-00013", "Shah family") },
];
const refunds = [
  { id: "r1", refund_no: "RFD-2026-00012", payment_id: "p3", invoice_id: null, amount: "500.00", reason: "Paid twice for the trip to the aquarium", status: "REQUESTED", method: "CHEQUE", requested_by_id: "u2", approved_at: null, processed_at: null, gateway_refund_id: null, created_at: "2026-12-22T08:00:00Z" },
  { id: "r2", refund_no: "RFD-2026-00011", payment_id: "p3", invoice_id: null, amount: "250.00", reason: "Withdrawn from swimming club", status: "APPROVED", method: "CHEQUE", requested_by_id: "u2", approved_at: "2026-12-21T08:00:00Z", processed_at: null, gateway_refund_id: null, created_at: "2026-12-19T08:00:00Z" },
];
const tax = { id: "t1", code: "SR", name: "VAT 5%", rate: "5.00", is_active: true };
const heads = [
  { id: "h1", code: "TUITION", name_en: "Tuition", name_ar: "الرسوم الدراسية", tax_rate_id: "t1", is_refundable: true, is_discountable: true, is_active: true },
  { id: "h2", code: "REGISTRATION", name_en: "Registration", name_ar: "التسجيل", tax_rate_id: "t1", is_refundable: false, is_discountable: false, is_active: true },
  { id: "h3", code: "MEALS", name_en: "Meals", name_ar: "الوجبات", tax_rate_id: "t1", is_refundable: true, is_discountable: false, is_active: true },
  { id: "h4", code: "TRANSPORT", name_en: "Transport", name_ar: "النقل", tax_rate_id: "t1", is_refundable: true, is_discountable: true, is_active: true },
];
export const batch2 = {
  "GET /invoices": page(invoices),
  "GET /invoices/i1": { data: invoices[0] },
  "GET /payments": page(payments),
  "GET /payments/p1": { data: { ...payments[0], allocations: [{ id: "pa1", payment_id: "p1", invoice_id: "i1", amount: "5000.00", invoice: { id: "i1", invoice_no: "INV-2026-00141", installment_label: "Term 2" } }], refunds: [] } },
  "GET /refunds": page(refunds),
  "GET /tax-rates": { data: [tax, { id: "t2", code: "ZR", name: "Zero-rated", rate: "0.00", is_active: true }] },
  "GET /fee-heads": { data: heads },
  "GET /fee-structures": { data: [
    { id: "fs1", school_id: "s1", academic_year_id: "y1", program_id: "p1", name: "FS1 full day 2026-27", currency: "AED", approved_ref: "KHDA-FEE-2026-118", is_active: true, program: { id: "p1", code: "FS1", name_en: "Foundation Stage 1" }, items: [
      { id: "fi1", fee_head_id: "h1", amount: "36000.00", frequency: "ANNUAL", is_mandatory: true, fee_head: heads[0] },
      { id: "fi2", fee_head_id: "h2", amount: "1500.00", frequency: "ONE_TIME", is_mandatory: true, fee_head: heads[1] },
      { id: "fi3", fee_head_id: "h3", amount: "1600.00", frequency: "TERM", is_mandatory: false, fee_head: heads[2] },
    ] },
  ] },
  "GET /installment-plans": { data: [{ id: "ip1", name: "3 terms", is_active: true, items: [{ id: "ii1", sequence: 1, label: "Term 1", percentage: "40.00", due_date: "2026-08-25" }, { id: "ii2", sequence: 2, label: "Term 2", percentage: "30.00", due_date: "2027-01-05" }, { id: "ii3", sequence: 3, label: "Term 3", percentage: "30.00", due_date: "2027-04-05" }] }] },
  "GET /discounts": { data: [{ id: "d1", code: "SIB2", name: "Second child", category: "SIBLING", type: "PERCENT", value: "5.00", fee_head_id: "h1", sibling_order: 2, requires_approval: false, valid_from: null, valid_to: null, is_active: true }, { id: "d2", code: "STAFF50", name: "Staff child", category: "STAFF", type: "PERCENT", value: "50.00", fee_head_id: "h1", sibling_order: null, requires_approval: true, valid_from: null, valid_to: "2027-07-02", is_active: true }] },
};
