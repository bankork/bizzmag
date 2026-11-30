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
  notes: string | null;
  is_removed: boolean;
  removed_at: string | null;
  version: number;
  created_at: string | null;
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
};

export type Invoice = InvoiceSummary & {
  void: { reason: string | null; by: string | null; at: string | null } | null;
  current_revision_no: number;
  revisions: InvoiceRevision[];
  exception: { reason: string; by: string; at: string; discrepancies: { code: DiscrepancyCode; item_name: string | null }[] } | null;
  paid_kobo: number;
  balance_kobo: number;
};

export type ExceptionRow = {
  code: DiscrepancyCode;
  label: string;
  high_priority: boolean;
  subject_type: "finalisation_exception" | "price_override" | "late_work" | "late_request";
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
};

export type MyWork = Execution & {
  item_name: string;
  order: { id: number; reference: string; customer_name: string; status: OrderStatus };
  my_share_bp: number | null;
};

export type CustomerVisit = { id: number; reference: string; status: OrderStatus; opened_at: string; items: string[]; subtotal_kobo: number };

export type AppNotification = {
  id: number;
  type: string;
  title: string;
  body: string | null;
  data: { order_id?: number; order_item_id?: number; execution_id?: number; approval_request_id?: number; reference?: string; approved?: boolean; high_priority?: boolean };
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
