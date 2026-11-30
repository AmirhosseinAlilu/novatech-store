# Reviews API

Phase 11. Verified-purchase reviews with images, moderated by default.

## The rules that shape the API

- **Auth required to submit.** The author is always the session user —
  `user_id`, `status`, `is_verified_purchase`, `order_id` are never
  accepted from the request.
- **Moderation by default.** A new review is `pending` and invisible
  publicly until a moderator approves it (`auto_approve` in
  `shop.reviews` is a dev flag, off in production).
- **Privacy.** Public output never exposes the author — no user id, no
  email, no full name. The `display_name` is first name + last initial
  ("Alex M."), or "Customer" when empty.
- **One review per user per product.** `UNIQUE(user_id, product_id)` —
  a reviewer edits their one review, they do not write a second opinion.
- **Snapshots only.** Aggregates count APPROVED reviews only and refresh
  on every state change.

## GET `/api/v1/products/{slug}/reviews`

Public. The approved reviews for a product — the section's list, plus the
summary the header shows.

### Query params

| Param | Values | Default |
|-------|--------|---------|
| `sort` | `newest`, `rating_desc`, `rating_asc` | `newest` |
| `rating` | 1–5 | — |
| `with_images` | `1` | — |
| `verified` | `1` | — |
| `page` | ≥1 | 1 |
| `per_page` | 1–30 | 10 |

Invalid `sort`/`rating` ⇒ `422`.

### Response

```json
{
  "success": true,
  "data": [{
    "id": 12,
    "rating": 4,
    "title": "Great product",
    "body": "Works smoothly and matches all advertised specs.",
    "is_verified_purchase": true,
    "author": { "display_name": "Alex M." },
    "images": [{ "url": "…", "thumb_url": "…", "width": 800, "height": 600 }],
    "created_at": "…"
  }],
  "meta": {
    "current_page": 1, "per_page": 10, "total": 12, "last_page": 2,
    "summary": {
      "average": 4.25,
      "count": 4,
      "distribution": { "1": 0, "2": 0, "3": 0, "4": 3, "5": 1 },
      "verified_count": 1,
      "with_images_count": 1
    }
  },
  "errors": []
}
```

`meta.summary` is the product's own numbers, not the filtered list's — a
rating filter narrows the cards without rewriting the summary.

## GET `/api/v1/products/{slug}/review-eligibility`

Optional auth — a guest is told the reason they cannot review rather
than asked to log in first.

```json
{
  "success": true,
  "data": {
    "can_review": true,
    "reason": "ok",
    "my_review": null,
    "limits": { "title_max": 120, "body_min": 10, "body_max": 2000, "max_images": 4, "max_image_kb": 2048 }
  },
  "meta": {}, "errors": []
}
```

`reason` is one of `not_authenticated`, `product_unavailable`,
`already_reviewed`, `not_purchased`, `ok`. `my_review` is the caller's
own review when one exists — the shape `/account/reviews` returns.
`limits` comes from `shop.reviews` so the form never hardcodes bounds.

## POST `/api/v1/products/{slug}/reviews`

Auth. Submit a review — multipart, because it may carry images.

### Request (multipart)

| Field | Rule |
|-------|------|
| `rating` | integer 1–5, required |
| `title` | ≤ `title_max`, optional |
| `body` | `body_min`–`body_max` chars, required, no links |
| `images` | ≤ `max_images` files, each ≤ `max_image_kb`, JPEG/PNG/WebP only |

Rejects `not_purchased` (403) when `require_purchase` is on and the user
has no paid-or-later order item for the product; `already_reviewed`
(409) on a second submit; `contains_links` (422) when `reject_links`
catches a URL/email/phone in body or title. Validation errors are
field-keyed — `images.0`, `images.1` for per-image problems.

### Response `201`

The created `ReviewResource` — `status` is `pending` unless
`auto_approve` is on.

## GET `/api/v1/account/reviews`

Auth. The caller's own reviews, every status — pending shows as pending,
rejected shows the reason LABEL (never the moderator's internal note).

```json
{ "success": true, "data": [{
  "id": 12, "rating": 4, "title": "…", "body": "…",
  "is_verified_purchase": true,
  "status": "rejected",
  "moderation_reason": { "code": "spam", "label": "Promotional content or spam" },
  "revision": 1,
  "product": { "name": "…", "slug": "…", "image": "…" },
  "images": [ { "url": "…", "thumb_url": "…" } ],
  "created_at": "…", "updated_at": "…"
}], "meta": {…}, "errors": [] }
```

## PATCH `/api/v1/reviews/{id}`

Auth, owner only. Edit `rating`/`title`/`body` — images are immutable
after submit (delete and resubmit to change them). Any edit returns the
review to `pending`, bumps `revision`, clears the moderation fields, and
drops it from the aggregates until re-approved. `404` for a stranger's id.

## DELETE `/api/v1/reviews/{id}`

Auth, owner only. Hard delete — the row and its image files go away so
the user may review the product again. `204`. `404` for a stranger's id.

## Error codes

| Code | When |
|------|------|
| `not_purchased` | `require_purchase` and no paid-or-later order item (403) |
| `already_reviewed` | Second review on the same product (409) |
| `contains_links` | Body or title carries a URL/email/phone when `reject_links` is on (422) |
| `product_not_found` | Unpublished or deleted product (404) |
| `unauthenticated` | Guest submit (401) |
| `VALIDATION_ERROR` | Bounds, ratings, image rules (422) |
