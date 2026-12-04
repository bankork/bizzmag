/**
 * Shapes returned by the Phase 1 API (see docs/api/openapi.json and the
 * backend presenters). Money is integer kobo; rates are basis points.
 */

export type AreaKey = "admin" | "desk" | "staff";

export type EmployeeProfile = {
  id: number;
  display_name: string;
  job_title: string | null;
  is_active: boolean;
};

export type BusinessSummary = {
  id: number;
  name: string;
  currency: string;
  timezone: string;
  logo_url: string | null;
};

export type Me = {
  user: {
    id: number;
    name: string;
    email: string | null;
    phone: string | null;
    must_change_password: boolean;
    employee_profile: EmployeeProfile | null;
  };
  business: BusinessSummary;
  roles: { id: number; name: string; system_key: string | null }[];
  permissions: string[];
  discount_cap: { percent_bp: number | null; per_invoice_kobo: number | null };
  session: { kind: "personal" | "privileged"; idle_timeout_seconds: number };
  home: AreaKey;
};

export type StaffUser = {
  id: number;
  name: string;
  email: string | null;
  phone: string | null;
  is_active: boolean;
  must_change_password: boolean;
  last_login_at: string | null;
  disabled_at: string | null;
  roles: { id: number; name: string }[];
  employee_profile: EmployeeProfile | null;
  created_at: string | null;
};

export type Role = {
  id: number;
  name: string;
  description: string | null;
  system_key: string | null;
  is_system: boolean;
  is_owner: boolean;
  discount_cap_bp: number | null;
  discount_cap_kobo: number | null;
  permissions: string[];
  users_count: number;
};

export type PermissionDefinition = { name: string; group: string; label: string };

export type RangedSetting = { value: number; default: number; range: { min: number; max: number } | null };

export type NumberingSetting = { format: string; default: string; example: string };

export type BusinessSettings = {
  version: number;
  profile: {
    name: string;
    phone: string | null;
    email: string | null;
    address: string | null;
    receipt_footer: string | null;
    invoice_footer: string | null;
    timezone: string;
    currency: string;
    logo_url: string | null;
  };
  numbering: Record<"order" | "invoice" | "receipt", NumberingSetting>;
  windows: Record<"late_submission_hours" | "transfer_alert_days" | "share_link_days", RangedSetting>;
  sessions: Record<"idle_minutes_privileged" | "idle_days_low_risk", RangedSetting>;
};

export type TaxSetting = {
  version: number;
  enabled: boolean;
  name: string;
  rate_bp: number;
  mode: "inclusive" | "exclusive";
  updated_at: string | null;
};

export type HistoryEntry = {
  id: number;
  action: string;
  actor: { id: number; name: string } | null;
  before: Record<string, unknown> | null;
  after: Record<string, unknown> | null;
  at: string | null;
};

export type Pagination = { page: number; per_page: number; total: number; last_page: number };

export type ItemType = "service" | "product";

export type SplitMethod = "equal" | "primary_assistant";

export type CatalogueCategory = {
  id: number;
  type: ItemType;
  name: string;
  sort_order: number;
  is_active: boolean;
  version: number;
  items_count: number | null;
};

/**
 * A service, product or variant. `price_kobo` is absent, not null, for
 * people who may not see prices (BR-041). A service with variants has no
 * price of its own.
 */
export type CatalogueItem = {
  id: number;
  category_id: number;
  parent_id: number | null;
  type: ItemType;
  name: string;
  description: string | null;
  /** API path of the menu image, or null without one. Variants use their service's. */
  image_url?: string | null;
  has_variants: boolean;
  price_kobo?: number | null;
  taxable: boolean;
  quantity_allowed: boolean;
  allocation_method: SplitMethod | null;
  primary_share_bp: number | null;
  sort_order: number;
  is_active: boolean;
  orderable: boolean;
  version: number;
  variants?: CatalogueItem[];
};

export type CatalogueHistoryEntry = HistoryEntry & {
  item: { id: number; name: string | null; is_variant: boolean };
};

/** Phone and email are absent for people without customer.view_contact. */
export type Customer = {
  id: number;
  name: string;
  has_phone: boolean;
  has_email: boolean;
  phone?: string | null;
  phone_display?: string | null;
  email?: string | null;
  /** API path of the photo, or null without one. */
  photo_url?: string | null;
  notes: string | null;
  is_removed: boolean;
  removed_at: string | null;
  version: number;
  created_at: string | null;
  visits?: number;
  last_visit_at?: string | null;
  spent_kobo?: number;
  owes_kobo?: number;
};

export type CustomerSegment = "all" | "regular" | "new" | "owing" | "removed";

export type CustomerSort = "recent" | "name" | "spent" | "balance" | "visits";

export type CustomerListSummary = { customers: number; added_this_month: number; regulars: number; first_visit_this_month: number; owed_kobo: number; owing: number };

export type CustomerBill = {
  invoice_id: number;
  number: string;
  order_id: number;
  reference: string;
  billed_day: string;
  items: string[];
  total_kobo: number;
  paid_kobo: number;
  balance_kobo: number;
  status: "paid" | "partially_paid" | "unpaid" | "voided";
};

export type CustomerProfile = {
  customer: Customer;
  added_by: string | null;
  figures: {
    visits: number;
    first_visit_at: string | null;
    last_visit_at: string | null;
    spent_kobo: number;
    bills: number;
    average_bill_kobo: number;
    owes_kobo: number;
    owing_bills: number;
    oldest_owed_day: string | null;
  } | null;
  usually_books: { name: string; count: number }[];
  served_by: { employee_id: number; name: string; job_title: string | null; count: number }[];
  bills: CustomerBill[] | null;
  payments: { kind: "payment" | "refund"; amount_kobo: number; method: string; at: string; by: string; reference: string; reversed: boolean }[] | null;
  activity: { action: string; at: string; by: string | null; fields: string[] }[];
};

export type DuplicateMatch = { id: number; name: string };

export type OrderStatus = "open" | "finalised" | "cancelled";

export type ItemStatus = "requested" | "pending_approval" | "approved" | "rejected" | "cancelled";

export type ExecutionStatus = "confirmed" | "disputed" | "superseded" | "cancelled";

export type AllocationMethod = "equal" | "primary_assistant" | "custom";

export type Contributor = { employee_id: number; name: string; is_primary: boolean; share_bp: number };

/** A recorded service. Shares are percentages of credit, never money. */
export type Execution = {
  id: number;
  order_item_id: number;
  status: ExecutionStatus;
  late: boolean;
  submitted_by: { id: number; name: string };
  submitted_at: string;
  allocation_method: AllocationMethod;
  primary_share_bp: number | null;
  supersedes_id: number | null;
  override_reason: string | null;
  dispute_reason: string | null;
  disputed_by: string | null;
  resolution_reason: string | null;
  includes_me: boolean;
  contributors: Contributor[];
};

/**
 * One line on a visit. The price fields are present only for people who may
 * see prices (order.view_all); employees never receive them (BR-041).
 */
export type OrderItem = {
  id: number;
  type: ItemType;
  name: string;
  quantity: number;
  status: ItemStatus;
  origin: "order" | "desk_add" | "additional_request";
  request_note: string | null;
  decision_reason: string | null;
  cancel_reason: string | null;
  requested_by: number;
  assigned: { employee_id: number; name: string }[];
  assigned_to_me: boolean;
  work: Execution | null;
  history: Execution[];
  unit_price_kobo?: number;
  override_price_kobo?: number | null;
  override_reason?: string | null;
  line_value_kobo?: number;
  taxable?: boolean;
};

export type Order = {
  id: number;
  reference: string;
  status: OrderStatus;
  customer_name: string;
  is_guest: boolean;
  /** The desk's note for staff, given when the visit was opened. */
  staff_note?: string | null;
  opened_at: string;
  opened_business_day: string;
  opened_by: string;
  cancelled_at: string | null;
  cancel_reason: string | null;
  finalised_at: string | null;
  late_window_ends_at: string | null;
  progress: { services: number; recorded: number; disputed: number; waiting: number; pending_approval: number };
  items: OrderItem[];
  customer_id?: number | null;
  subtotal_kobo?: number;
  /** For people who see prices: the invoice once the visit is billed. */
  invoice?: { id: number; number: string; total_kobo: number } | null;
  /** For people who see prices: what has been paid. Balance and status for billed visits only. */
  payment?: { paid_kobo: number; total_kobo: number | null; balance_kobo: number | null; status: PaymentStatus | null };
  phone?: string | null;
  phone_display?: string | null;
};

export type StaffMember = { id: number; name: string; job_title: string | null; is_me: boolean };

export type Approval = ExtraServiceApproval | DiscountApproval;

export type ExtraServiceApproval = {
  type: "additional_service";
  order_item_id: number;
  name: string;
  quantity: number;
  note: string | null;
  requested_by: { id: number; name: string | null };
  requested_at: string | null;
  order: { id: number; reference: string; customer_name: string };
  unit_price_kobo?: number;
  line_value_kobo?: number;
};

/** An over-limit discount waiting for a second person (FR-ADD-008). */
export type DiscountApproval = {
  type: "discount";
  approval_request_id: number;
  name: string;
  kind: DiscountKind;
  value: number;
  amount_kobo: number;
  total_now_kobo: number;
  total_after_kobo: number;
  note: string;
  requested_by: { id: number; name: string };
  requested_at: string | null;
  order: { id: number; reference: string; customer_name: string };
};

export type DiscountKind = "fixed" | "percent";

export type DiscrepancyCode = "R1" | "R2" | "R3" | "R4" | "R5" | "R6" | "R7" | "R8" | "R9";

/** One problem on a visit (SRS §4.9). Blocking ones stop ordinary billing. */
export type Finding = {
  code: DiscrepancyCode;
  blocking: boolean;
  high_priority: boolean;
  label: string;
  order_item_id: number | null;
  execution_id: number | null;
  item_name: string | null;
};

export type TaxSnapshot = { enabled: boolean; name: string; rate_bp: number; mode: "exclusive" | "inclusive" };

export type BillLine = {
  order_item_id: number;
  key: number;
  type: "service" | "product";
  description: string;
  quantity: number;
  unit_price_kobo: number;
  line_value_kobo: number;
  line_discount_kobo: number;
  invoice_discount_share_kobo: number;
  discounted_kobo: number;
  net_kobo: number;
  tax_kobo: number;
  line_total_kobo: number;
  taxable: boolean;
};

export type Breakdown = {
  lines: BillLine[];
  tax: TaxSnapshot;
  subtotal_kobo: number;
  line_discount_total_kobo: number;
  invoice_discount_kobo: number;
  discount_total_kobo: number;
  tax_kobo: number;
  net_total_kobo: number;
  total_kobo: number;
};

export type BillDiscount = {
  id: number;
  order_item_id: number | null;
  item_name: string | null;
  kind: DiscountKind;
  value: number;
  amount_kobo: number | null;
  reason: string;
  status: string;
  applied_by: string;
  approved_by: string | null;
};

export type PendingDiscount = BillDiscount & { approval_request_id: number; requested_at: string | null; mine: boolean };

/** The bill of a visit. Draft fields are present only while it is open. */
export type BillPreview = {
  order_id: number;
  status: OrderStatus;
  findings: Finding[];
  invoice: { id: number; number: string } | null;
  can_finalise?: boolean;
  nothing_to_bill?: boolean;
  blocking?: Finding[];
  breakdown?: Breakdown;
  problems?: { discount_id: number | null; order_item_id: number | null; message: string }[];
  discounts?: BillDiscount[];
  pending_discounts?: PendingDiscount[];
  paid_kobo?: number;
  balance_kobo?: number;
  my_discount_cap?: { percent_bp: number | null; per_invoice_kobo: number | null };
};

export type InvoiceLine = Omit<BillLine, "key" | "discounted_kobo"> & { original_price_kobo: number | null };

export type InvoiceRevision = {
  revision_no: number;
  number_printed: string;
  refund_id: number | null;
  business_day: string;
  created_at: string;
  created_by: string;
  reason: string | null;
  subtotal_kobo: number;
  line_discount_kobo: number;
  invoice_discount_kobo: number;
  invoice_discount: { kind: DiscountKind; value: number } | null;
  tax: TaxSnapshot;
  tax_kobo: number;
  net_kobo: number;
  total_kobo: number;
  lines: InvoiceLine[];
};

export type InvoiceSummary = {
  id: number;
  number: string;
  number_printed: string;
  status: "finalised" | "voided";
  order: { id: number; reference: string; customer_name: string };
  business_day: string | null;
  finalised_at: string | null;
  total_kobo: number;
  /** In lists only: what has been paid and what is still owed. */
  paid_kobo?: number;
  balance_kobo?: number;
  payment_status?: "paid" | "partially_paid" | "unpaid" | "voided";
  /** In lists only: the services and products on the bill. */
  items?: string[];
};

export type WorkQueue = Partial<Record<"approvals" | "unpaid_bills" | "closings_to_approve" | "transfers_to_confirm" | "review_queue" | "bonuses_to_approve" | "bonuses_to_pay", number>>;

export type Invoice = InvoiceSummary & {
  void: { reason: string | null; by: string | null; at: string | null } | null;
  current_revision_no: number;
  revisions: InvoiceRevision[];
  exception: { reason: string; by: string; at: string; discrepancies: { code: DiscrepancyCode; item_name: string | null }[] } | null;
  paid_kobo: number;
  balance_kobo: number;
  salon?: { name: string | null; address: string | null; phone: string | null };
  customer?: { id: number; phone_display: string | null; visits: number } | null;
  served_by?: string[];
};

export type ExceptionRow = {
  /** R7 to R9 from reconciliation; DSC, CAN, REV, REF, CLS and TRF are the Phase 6 kinds. */
  code: DiscrepancyCode | "DSC" | "CAN" | "REV" | "REF" | "CLS" | "TRF";
  label: string;
  high_priority: boolean;
  subject_type: ExceptionSubject;
  subject_id: number;
  order: { id: number; reference: string; customer_name: string } | null;
  item_name: string | null;
  detail: string;
  by: string | null;
  at: string;
  review: { by: string; at: string; note: string | null } | null;
  original_price_kobo?: number;
  new_price_kobo?: number;
  invoice_number?: string | null;
  discrepancies?: DiscrepancyCode[];
  amount_kobo?: number | null;
  closing_id?: number;
};

export type ExceptionSubject =
  | "finalisation_exception"
  | "price_override"
  | "late_work"
  | "late_request"
  | "reversal"
  | "refund"
  | "item_cancellation"
  | "discount_approval"
  | "closing_discrepancy"
  | "rejected_transfer";

export type MyWork = Execution & {
  item_name: string;
  order: { id: number; reference: string; customer_name: string; status: OrderStatus };
  my_share_bp: number | null;
};

export type CustomerVisit = { id: number; reference: string; status: OrderStatus; opened_at: string; items: string[]; done_by?: string[]; subtotal_kobo: number };

export type AppNotification = {
  id: number;
  type: string;
  title: string;
  body: string | null;
  data: { order_id?: number; order_item_id?: number; execution_id?: number; approval_request_id?: number; reference?: string; approved?: boolean; high_priority?: boolean; closing_id?: number; business_day?: string; audience?: "self" | "approver" };
  read: boolean;
  created_at: string;
};

export type PaymentMethod = "cash" | "pos" | "transfer";

export type PaymentStatus = "unpaid" | "partially_paid" | "paid";

export type TransferStatus = "unverified" | "verified" | "rejected";

export type Payment = {
  id: number;
  method: PaymentMethod;
  method_label: string;
  amount_kobo: number;
  external_reference: string | null;
  recorded_at: string;
  recorded_by: { id: number; name: string };
  business_day: string;
  receipt: { id: number; number: string; part_payment: boolean } | null;
  /** The optional proof: a POS slip, transfer screenshot or PDF. */
  proof?: { name: string; mime_type: string; size_bytes: number; by: string } | null;
  reversal: { kind: "manual" | "transfer_rejected"; reason: string; by: string; at: string } | null;
  transfer_status: TransferStatus | null;
  verification: { status: "verified" | "rejected"; reason: string | null; by: string; at: string } | null;
};

export type Refund = {
  id: number;
  amount_kobo: number;
  method: PaymentMethod;
  method_label: string;
  reason: string;
  by: string;
  at: string;
  business_day: string;
};

export type DocumentType = "invoice" | "receipt";

export type Delivery = {
  id: number;
  document_type: DocumentType;
  document_id: number;
  channel: "email";
  recipient: string;
  status: "queued" | "sent" | "failed";
  error: string | null;
  sent_at: string | null;
  created_at: string | null;
};

/** The money on one visit (FR-PAY-012): three separate figures and their history. */
export type VisitPayments = {
  order_id: number;
  order_status: OrderStatus;
  total_kobo: number;
  paid_kobo: number;
  balance_kobo: number;
  payment_status: PaymentStatus;
  payments: Payment[];
  refunds: Refund[];
  deliveries: Delivery[];
  customer: { name: string; email: string | null; whatsapp: string | null };
  recorded?: Payment;
};

export type Transfer = Payment & {
  order: { id: number; reference: string; customer_name: string };
  days_waiting: number;
};

export type Receipt = {
  id: number;
  number: string;
  order: { id: number; reference: string };
  invoice_number: string | null;
  customer_name: string;
  part_payment: boolean;
  total_kobo: number;
  paid_kobo: number;
  balance_kobo: number;
  created_at: string;
  payment: Payment;
};

export type ShareLink = { id: number; url: string; expires_at: string; message: string; whatsapp_url: string };

export type RefundChoice = { amount_kobo: number; method: PaymentMethod };

export type AmendmentChanges = {
  reason: string;
  remove?: number[];
  reinstate?: number[];
  approve?: number[];
  add?: { catalogue_item_id: number; quantity: number }[];
  prices?: { order_item_id: number; price_kobo: number }[];
  discounts?: { order_item_id: number | null; kind: DiscountKind | "none"; value: number | null }[];
  refund?: RefundChoice;
};

export type AmendmentPreview = {
  invoice_id: number;
  current: { revision_no: number; total_kobo: number };
  proposed: Breakdown & { revision_no: number };
  paid_kobo: number;
  refund_required_kobo: number;
  balance_after_kobo: number;
};

export type TimelineEvent = {
  id: number;
  at: string | null;
  action: string;
  label: string;
  actor: string | null;
  detail: string | null;
  reason: string | null;
  sod_exempt: boolean;
};

/* Phase 6: end of day, dashboard, reports, imports, audit search. */

export type ClosingStatus = "draft" | "submitted" | "approved";

export type ClosingLine = { method: PaymentMethod; label: string; expected_kobo: number; declared_kobo: number; discrepancy_kobo: number };

export type ClosingTransfer = {
  payment_id: number;
  order_id: number;
  reference: string;
  customer_name: string;
  amount_kobo: number;
  external_reference: string | null;
  status: "unverified" | "verified" | "rejected" | "reversed";
  reversed: boolean;
};

export type ClosingBrief = {
  id: number;
  business_day: string;
  status: ClosingStatus;
  status_label: string;
  version: number;
  person: { id: number; name: string };
  frozen: boolean;
  lines: ClosingLine[];
  expected_kobo: number;
  discrepancy_kobo: number | null;
  submission_no: number;
  submitted_at: string | null;
  approved_by: string | null;
  approved_at: string | null;
};

export type Closing = ClosingBrief & {
  opening_float_kobo: number | null;
  declared_cash_kobo: number | null;
  declared_pos_kobo: number | null;
  transfers_confirmed: boolean;
  note: string | null;
  transfers: ClosingTransfer[];
  event_count: number;
  submissions: { submission_no: number; lines: ClosingLine[] }[];
  history: { kind: "submitted" | "returned" | "approved" | "reopened"; label: string; by: string; at: string; reason: string | null; sod_exempt: boolean }[];
};

export type MyClosing = { business_day: string; closing: Closing | null; earlier_drafts: string[] };

export type Declaration = {
  version: number;
  opening_float_kobo: number | null;
  declared_cash_kobo: number | null;
  declared_pos_kobo: number | null;
  transfers_confirmed: boolean;
  note: string | null;
};

export type PosDayTotal = { business_day: string; expected_kobo: number; declared_kobo: number; closings_submitted: number; closings_total: number };

export type PeriodPreset = "today" | "week" | "month" | "year";

export type PeriodQuery = { period: PeriodPreset } | { from: string; to: string };

export type MethodFigures = { received_kobo: number; reversed_kobo: number; refunded_kobo: number; collected_kobo: number; payments: number };

export type Dashboard = {
  period: { from: string; to: string; preset: PeriodPreset | "custom" };
  today: string;
  figures: { billed_kobo: number; invoices: number; collected_kobo: number; outstanding_kobo: number; outstanding_invoices: number };
  by_method: Record<PaymentMethod, MethodFigures>;
  outstanding_by_age: { age: string; balance_kobo: number; invoices: number }[];
  activity: { open_visits: { total: number; today: number; yesterday: number; older: number }; performed: number; top_services: { name: string; count: number }[]; waiting: number };
  discounts_and_tax: { invoices: number; subtotal_kobo: number; line_discount_kobo: number; bill_discount_kobo: number; discount_kobo: number; invoices_with_discount: number; tax_kobo: number; total_kobo: number };
  closings: {
    by_status: Record<ClosingStatus, number>;
    discrepancy_kobo: number;
    with_discrepancy: { id: number; business_day: string; person: string; status: ClosingStatus; discrepancy_kobo: number }[];
    overdue_drafts: { id: number; business_day: string; person: string }[];
  };
  transfers: {
    alert_days: number;
    unverified: number;
    unverified_kobo: number;
    oldest: { payment_id: number; order_id: number; reference: string; customer_name: string; amount_kobo: number; external_reference: string | null; recorded_by: string; business_day: string; days_waiting: number }[];
    rejected: number;
    rejected_kobo: number;
  };
  attention: { count: number; items: ExceptionRow[] };
  recent_activity: (TimelineEvent & { order_id: number | null })[];
  staff: DashboardStaff;
  bonuses: DashboardBonuses;
};

export type ReportName = "revenue" | "payments" | "outstanding" | "transfers" | "discounts-tax";

export type ReportColumn = { key: string; label: string; kind: "money" | "number" | "text" | "date" };

export type Report = {
  name: ReportName;
  title: string;
  period: { from: string; to: string; preset: string };
  columns: ReportColumn[];
  rows: Record<string, string | number | null>[];
  totals: Record<string, number>;
};

export type ImportType = "customers" | "catalogue";

export type ImportStatus = "checked" | "imported" | "failed" | "discarded";

export type ImportBatch = {
  id: number;
  type: ImportType;
  type_label: string;
  file_name: string;
  status: ImportStatus;
  total_rows: number;
  valid_rows: number;
  invalid_rows: number;
  duplicate_rows: number;
  created_count: number;
  skipped_count: number;
  create_duplicates: boolean | null;
  checked_by: string;
  checked_at: string;
  finished_by: string | null;
  finished_at: string | null;
};

export type ImportRow = {
  row_no: number;
  outcome: "valid" | "invalid" | "duplicate" | "created" | "skipped";
  errors: Record<string, string[]>;
  values: Record<string, string | number | boolean | null>;
  duplicate_of: string | null;
  created_id: number | null;
};

export type AuditKind = "money" | "price" | "access" | "settings" | "visit" | "other";

export type AuditItem = TimelineEvent & {
  subject_type: string | null;
  subject_id: number | null;
  order_id: number | null;
  order_reference?: string | null;
  kind?: AuditKind;
  ip_address?: string | null;
  before?: Record<string, unknown> | null;
  after?: Record<string, unknown> | null;
};

export type AuditPage = { items: AuditItem[]; page: number; has_more: boolean; pagination: Pagination };

export type AuditFilters = { from?: string; to?: string; actor_id?: number; action?: string; order_reference?: string; kind?: Exclude<AuditKind, "other">; q?: string; page?: number; per_page?: number };

/** Phase 7: staff performance (SRS §4.17) and bonuses (§4.18). */
export type ProvisionalFigures = { services: number; value_kobo: number; estimated_share_kobo: number };

export type PerformanceSummary = {
  employee_id: number;
  name: string;
  services: number;
  solo: number;
  collaborative: number;
  customers: number;
  participated_kobo: number;
  allocated_kobo: number;
  collected_kobo: number;
  provisional: ProvisionalFigures;
};

export type PerformanceBreakdown = { id: number; name: string; services: number; allocated_kobo: number };

export type PersonPerformance = PerformanceSummary & { by_service: PerformanceBreakdown[]; by_category: PerformanceBreakdown[] };

export type MyPerformance = {
  period: { from: string; to: string; preset: string };
  person: (PersonPerformance & { weeks?: { start: string; end: string; services: number }[]; previous?: { from: string; to: string; services: number } }) | null;
};

export type TeamPerformance = {
  period: { from: string; to: string; preset: string };
  people: PerformanceSummary[];
  by_weekday?: { day: string; services: number }[];
  totals: { services: number; allocated_kobo: number; collected_kobo: number; net_service_kobo: number; without_work_kobo: number; reconciles: boolean };
};

export type BonusPeriodKind = "weekly" | "monthly";
export type BonusBasis = "allocated" | "collected" | "count";
export type BonusTier = { from: number; rate_bp: number };
export type BonusFormula =
  | { type: "percentage"; rate_bp: number }
  | { type: "per_service"; amount_kobo: number }
  | { type: "threshold"; threshold: number; amount_kobo: number }
  | { type: "tiered"; tiers: BonusTier[] };

export type BonusRuleDefinition = {
  schema_version?: number;
  period: BonusPeriodKind;
  basis: BonusBasis;
  formula: BonusFormula;
  filters: { category_ids: number[]; employee_ids: number[]; role_ids: number[] };
  minimums: { service_count: number | null; allocated_kobo: number | null };
};

export type BonusPeriod = { start: string; end: string; label: string };

export type BonusRule = {
  id: number;
  name: string;
  is_active: boolean;
  version_no: number | null;
  definition: BonusRuleDefinition | null;
  updated_at: string;
  versions?: { version_no: number; definition: BonusRuleDefinition; created_by: string; created_at: string }[];
  last_finished?: Record<BonusPeriodKind, BonusPeriod>;
};

export type BonusStatus = "calculated" | "approved" | "paid" | "voided";

export type BonusResult = {
  basis: number;
  formula_kobo: number;
  adjustments_kobo: number;
  payable_kobo: number;
  carry_forward_kobo: number;
  unmet_minimums: { measure: "service_count" | "allocated_kobo"; required: number; actual: number }[];
  steps: Record<string, number>[];
};

export type BonusAdjustmentState = "waiting" | "included" | "used";

export type BonusAdjustment = {
  id: number;
  employee: { id: number; name: string };
  rule: { id: number; name: string; is_active: boolean };
  kind: "correction" | "carry_forward";
  origin_period: BonusPeriod;
  origin_calculation_id: number | null;
  amount_kobo: number;
  reason: string;
  state: BonusAdjustmentState;
  used_in: { calculation_id: number; run_id: number; period: BonusPeriod; status: BonusStatus } | null;
  created_at: string;
};

export type BonusInput = {
  invoice_number: string;
  order_id: number;
  visit_reference: string;
  service: string;
  share_bp: number;
  line_net_kobo: number;
  allocated_kobo: number;
  collected_kobo: number;
  paid_kobo: number;
  total_kobo: number;
};

export type BonusLine = {
  id: number;
  run_id: number;
  rule: { id: number; name: string };
  version_no: number;
  basis: BonusBasis | null;
  employee: { id: number; name: string };
  period: BonusPeriod;
  basis_value: number;
  formula_kobo: number;
  adjustments_kobo: number;
  payable_kobo: number;
  carry_forward_kobo: number;
  status: BonusStatus;
  status_label: string;
  inputs_changed: boolean;
  calculated_by_id: number;
  calculated_at: string;
  approved_by: string | null;
  approved_at: string | null;
  approval_sod_exempt: boolean;
  voided_by: string | null;
  voided_at: string | null;
  void_reason: string | null;
  paid_at: string | null;
  payment: { amount_kobo: number; paid_on: string; method: "cash" | "transfer"; method_label: string; reference: string | null; paid_by: string } | null;
  definition?: BonusRuleDefinition;
  breakdown?: BonusResult & { figures: { allocated_kobo: number; collected_kobo: number; services: number }; in_scope: boolean };
  adjustments?: BonusAdjustment[];
  /** How many bills it used and what they came to; the rows come a page at a time. */
  inputs_summary?: { count: number; allocated_kobo: number; collected_kobo: number; by_service?: { service: string; bills: number; allocated_kobo: number }[] };
};

export type BonusRunBrief = {
  id: number;
  rule: { id: number; name: string };
  period: BonusPeriod;
  calculated_by: string;
  calculated_at: string;
  lines: number;
  payable_kobo: number;
  calculated: number;
  approved: number;
  paid: number;
  inputs_changed: number;
  not_qualified: number;
};

export type BonusRun = {
  id: number;
  rule: { id: number; name: string; is_active: boolean };
  version_no: number;
  definition: BonusRuleDefinition;
  period: BonusPeriod;
  calculated_by: string;
  calculated_by_id: number;
  calculated_at: string;
  replaced: boolean;
  lines: BonusLine[];
  voided: BonusLine[];
  not_qualified: { employee_id: number; name: string; basis: number; unmet_minimums: BonusResult["unmet_minimums"] }[];
  totals: { payable_kobo: number; calculated: number; approved: number; paid: number; inputs_changed: number };
};

export type DashboardStaff = {
  people: number;
  allocated_kobo: number;
  services: number;
  top: { employee_id: number; name: string; services: number; allocated_kobo: number; collected_kobo: number }[];
};

export type DashboardBonuses = Record<"calculated" | "approved" | "paid" | "adjustments_waiting", { count: number; kobo: number }>;
