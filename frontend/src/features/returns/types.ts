export type ReturnStatus =
  | 'draft'
  | 'requested'
  | 'approved'
  | 'rejected'
  | 'cancelled'
  | 'received'
  | 'refund_pending'
  | 'completed'
  | 'closed_no_refund';

export type ReturnReasonCode =
  | 'defective'
  | 'damaged_in_transit'
  | 'wrong_item'
  | 'missing_parts'
  | 'not_as_described'
  | 'changed_mind'
  | 'size_mismatch'
  | 'arrived_late'
  | 'other';

export type ReturnCondition =
  | 'unopened'
  | 'opened_unused'
  | 'used'
  | 'damaged';

export interface ReturnImage {
  id: number;
  file_name: string;
  file_size: number;
  mime_type: string;
  preview_url: string;
  created_at?: string;
}

export interface ReturnItem {
  id: number;
  order_item_id: number;
  quantity: number;
  quantity_received?: number | null;
  quantity_accepted?: number | null;
  reason_code: ReturnReasonCode;
  condition: ReturnCondition;
  inspection_result?: string | null;
  restock_disposition?: string | null;
  gross_amount?: number;
  deduction_amount?: number;
  net_amount?: number;
  note?: string | null;
  order_item?: {
    id: number;
    product_name: string;
    sku?: string | null;
    unit_price: number;
    line_total: number;
    product_slug?: string | null;
    image_url?: string | null;
  };
}

export interface ReturnStatusHistory {
  id: number;
  from_status: string | null;
  to_status: string;
  actor_type: string;
  note: string | null;
  created_at: string;
}

export interface ReturnRequest {
  id: number;
  number: string;
  order_id: number;
  user_id: number;
  status: ReturnStatus;
  status_label: string;
  customer_note: string | null;
  admin_note: string | null;
  refund_shipping?: boolean | null;
  shipping_override_reason?: string | null;
  return_carrier: string | null;
  return_tracking_code: string | null;
  customer_shipped_at: string | null;
  requested_at: string | null;
  approved_at: string | null;
  received_at: string | null;
  inspected_at: string | null;
  completed_at: string | null;
  closed_at: string | null;
  rejection_reason_code?: string | null;
  cancel_reason?: string | null;
  items_count?: number;
  order?: {
    id: number;
    number: string;
    grand_total: number;
    paid_at?: string | null;
  };
  customer?: {
    id: number;
    name: string;
    email?: string | null;
    phone?: string | null;
    is_high_return_rate?: boolean;
    return_rate_percentage?: number;
    total_orders_count?: number;
    returned_orders_count?: number;
  };
  items?: ReturnItem[];
  images?: ReturnImage[];
  histories?: ReturnStatusHistory[];
  refund?: {
    id: string;
    amount: number;
    status: string;
    status_label: string;
    method: string;
    gateway_reference?: string | null;
    external_reference?: string | null;
  } | null;
  allowed_actions?: string[];
  created_at?: string;
  updated_at?: string;
}

export interface ReturnEligibilityItem {
  order_item_id: number;
  product_name: string;
  purchased_quantity: number;
  previously_returned_quantity: number;
  remaining_returnable_quantity: number;
  is_returnable: boolean;
  return_window_days: number;
  ineligible_reasons: string[];
}

export interface ReturnEligibility {
  eligible: boolean;
  order_number: string;
  reasons: string[];
  items: ReturnEligibilityItem[];
}

export interface ReturnReceiptItem {
  product_name: string;
  quantity_accepted: number;
  unit_price: number;
  gross_amount: number;
  deduction_amount: number;
  net_amount: number;
}

export interface ReturnReceipt {
  return_number: string;
  order_number: string;
  customer_name: string;
  customer_phone?: string | null;
  total_refunded: number;
  shipping_refund: number;
  items_refund_total: number;
  refund_method: string;
  reference?: string | null;
  status: string;
  status_label: string;
  created_at: string;
  completed_at?: string | null;
  items: ReturnReceiptItem[];
}

export const RETURN_REASON_LABELS: Record<ReturnReasonCode, string> = {
  defective: 'Defective or malfunctioning item',
  damaged_in_transit: 'Damaged during shipping',
  wrong_item: 'Wrong item received',
  missing_parts: 'Missing parts or accessories',
  not_as_described: 'Does not match listing description',
  changed_mind: 'Changed mind (unopened / unused)',
  size_mismatch: 'Size or fit mismatch',
  arrived_late: 'Arrived significantly later than expected',
  other: 'Other reason',
};

export const RETURN_CONDITION_LABELS: Record<ReturnCondition, string> = {
  unopened: 'Sealed / Unopened',
  opened_unused: 'Opened, Unused',
  used: 'Lightly Used',
  damaged: 'Damaged / Defective',
};

export const RETURN_STATUS_CONFIG: Record<
  ReturnStatus,
  { label: string; badgeClass: string; stepIndex: number }
> = {
  draft: {
    label: 'Draft',
    badgeClass: 'bg-slate-100 text-slate-700 border-slate-200',
    stepIndex: 0,
  },
  requested: {
    label: 'Pending Review',
    badgeClass: 'bg-amber-50 text-amber-700 border-amber-200',
    stepIndex: 1,
  },
  approved: {
    label: 'Approved (Awaiting Shipment)',
    badgeClass: 'bg-sky-50 text-sky-700 border-sky-200',
    stepIndex: 2,
  },
  received: {
    label: 'Received at Warehouse',
    badgeClass: 'bg-indigo-50 text-indigo-700 border-indigo-200',
    stepIndex: 3,
  },
  refund_pending: {
    label: 'Refund Pending',
    badgeClass: 'bg-purple-50 text-purple-700 border-purple-200',
    stepIndex: 4,
  },
  completed: {
    label: 'Completed',
    badgeClass: 'bg-emerald-50 text-emerald-700 border-emerald-200',
    stepIndex: 5,
  },
  closed_no_refund: {
    label: 'Closed (No Refund)',
    badgeClass: 'bg-slate-100 text-slate-600 border-slate-200',
    stepIndex: 5,
  },
  rejected: {
    label: 'Rejected',
    badgeClass: 'bg-rose-50 text-rose-700 border-rose-200',
    stepIndex: -1,
  },
  cancelled: {
    label: 'Cancelled',
    badgeClass: 'bg-slate-100 text-slate-500 border-slate-200',
    stepIndex: -1,
  },
};
