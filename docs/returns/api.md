# Returns & Refunds API Reference

All endpoints reside under the `/api/v1` namespace and require Sanctum authentication unless explicitly stated.

---

## 1. Customer Endpoints

### 1.1 Check Return Eligibility
`GET /api/v1/orders/{order:number}/returnable`

**Response (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "is_eligible": true,
    "order_number": "ORD-2026-0001",
    "delivery_date": "2026-10-25T14:30:00.000000Z",
    "window_days": 7,
    "window_expires_at": "2026-11-01T14:30:00.000000Z",
    "items": [
      {
        "order_item_id": 142,
        "product_name": "Samsung Galaxy S24 Ultra",
        "ordered_quantity": 1,
        "already_returned_quantity": 0,
        "remaining_returnable_quantity": 1,
        "is_returnable": true,
        "unit_price": 119900
      }
    ]
  }
}
```

### 1.2 Create Return Draft
`POST /api/v1/returns`

**Headers:**
`Idempotency-Key: <UUID>`

**Payload:**
```json
{
  "order_number": "ORD-2026-0001",
  "reason": "defective",
  "customer_note": "Screen flickers intermittently and power button sticks.",
  "items": [
    {
      "order_item_id": 142,
      "quantity": 1,
      "condition": "opened_unused"
    }
  ]
}
```

### 1.3 Upload Evidence Image
`POST /api/v1/returns/{returnRequest:number}/images`

**Payload (`multipart/form-data`):**
`image: (binary JPEG/PNG/WebP, max 10MB)`

### 1.4 Submit Return Request
`POST /api/v1/returns/{returnRequest:number}/submit`

**Headers:**
`Idempotency-Key: <UUID>`

Transitions return request from `draft` to `requested`.

### 1.5 Submit Shipment Tracking Code
`POST /api/v1/returns/{returnRequest:number}/shipment`

**Payload:**
```json
{
  "tracking_code": "TRK-984321098",
  "carrier": "UPS",
  "shipping_cost": 1200
}
```

### 1.6 View Customer Printable Receipt
`GET /api/v1/returns/{returnRequest:number}/receipt`

Returns full receipt snapshot with formatted `en-US` timestamps, USD cents refunded breakdown, and financial ledger reference.

---

## 2. Admin Endpoints

Protected by `RequirePermission` middleware.

| Method | Endpoint | Permission | Description |
| :--- | :--- | :--- | :--- |
| `GET` | `/admin/returns` | `returns.view` | Paginated returns list with counts, search, and status filters |
| `GET` | `/admin/returns/{number}` | `returns.view` | Full return detail with allowed actions and customer return rate |
| `POST` | `/admin/returns/{number}/approve` | `returns.process` | Approve return and provide shipping instructions to customer |
| `POST` | `/admin/returns/{number}/reject` | `returns.process` | Reject return with mandatory rejection reason |
| `POST` | `/admin/returns/{number}/mark-received` | `returns.process` | Confirm parcel receipt at fulfillment center |
| `POST` | `/admin/returns/{number}/refund-preview` | `returns.process` | Pure, side-effect-free calculation preview |
| `POST` | `/admin/returns/{number}/inspect` | `returns.process` | Submit technical inspection, execute single restock, reserve ledger |
| `POST` | `/admin/returns/{number}/refund/execute` | `returns.refund` | Execute reserved refund via automated gateway or transition to manual |
| `POST` | `/admin/refunds/{id}/complete-manual` | `returns.refund` | Complete manual payout with external bank reference |
| `POST` | `/admin/refunds/{id}/retry` | `returns.refund` | Retry failed gateway refund |
| `POST` | `/admin/refunds/{id}/cancel` | `returns.refund` | Cancel pending or failed refund |
| `GET` | `/admin/refunds` | `refunds.view` | List all ledger refund transactions |
| `POST` | `/admin/orders/{number}/goodwill-refunds` | `returns.refund` | Issue goodwill refund within order payment cap |
