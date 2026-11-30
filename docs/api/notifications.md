# Notifications API

Phase 10. The bell — the customer's own notifications, newest first.

All endpoints are `auth:sanctum`. Every one is scoped to the caller's own
notifications — a foreign or unknown id answers `404`, never `403`.

`type` is the notification's class basename (`OrderPaidNotification`, …).
`url` is a **relative** frontend path such as `/orders/ABC123` — a
notification's job is to bring the customer back inside the shop, so an
absolute or external URL is stripped rather than sent. `data` carries only
`order_number` when the notification is order-related — never internal
ids, references, or secrets.

## GET `/api/v1/notifications`

Own notifications, paginated, newest first.

| Param | Values | Default |
|-------|--------|---------|
| `unread` | `1` (truthy) — filters to `read_at IS NULL` | all |
| `page` | ≥1 | 1 |
| `per_page` | 1–50 | 20 |

### Response

```json
{
  "success": true,
  "data": [{
    "id": "01JGX…",
    "type": "OrderPaidNotification",
    "title": "Payment confirmed",
    "body": "Payment for order #ABC123 has been confirmed.",
    "url": "/orders/ABC123",
    "data": { "order_number": "ABC123" },
    "read_at": null,
    "created_at": "2026-10-17T10:00:00+00:00"
  }],
  "meta": { "current_page": 1, "per_page": 20, "total": 2, "last_page": 1 },
  "errors": []
}
```

## GET `/api/v1/notifications/unread-count`

The badge's number — the `unread` filter's count, cheap enough to poll.

```json
{ "success": true, "data": { "count": 3 }, "meta": {}, "errors": [] }
```

## POST `/api/v1/notifications/{id}/read`

Idempotent — marking an already-read notification is a no-op, not an
error. `204`.

## POST `/api/v1/notifications/read-all`

Marks every unread notification read in one update. `204`.

## DELETE `/api/v1/notifications/{id}`

Deletes one of the caller's own notifications. `204`. Repeating the delete
on the same id answers `404`.
