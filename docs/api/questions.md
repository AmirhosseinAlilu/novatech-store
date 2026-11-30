# Questions API

Phase 11. Customer questions with staff answers, moderated by default.

Same rules as reviews: auth to submit, `pending` until approved,
`display_name` only in public output, and the staff member who answered
is never exposed — the public shape says `answered_by: "store"`.

## GET `/api/v1/products/{slug}/questions`

Public. The approved questions on a product, each with its answers.

### Query params

| Param | Values | Default |
|-------|--------|---------|
| `answered` | `1` / `0` — only answered / only unanswered | — |
| `page` | ≥1 | 1 |
| `per_page` | 1–30 | 10 |

### Response

```json
{
  "success": true,
  "data": [{
    "id": 5,
    "body": "Is this product water resistant?",
    "author": { "display_name": "Alex M." },
    "created_at": "…",
    "answers": [{
      "id": 3,
      "body": "Yes, it is IP68 water resistant.",
      "answered_by": "store",
      "created_at": "…"
    }]
  }],
  "meta": {
    "current_page": 1, "per_page": 10, "total": 5, "last_page": 1,
    "limits": { "body_min": 10, "body_max": 500 }
  },
  "errors": []
}
```

`meta.limits` is `shop.questions` — the form's bounds come from the
server, not a hardcoded constant.

## POST `/api/v1/products/{slug}/questions`

Auth. Ask a question — `{ "body": "…" }`, `body_min`–`body_max` chars.

`duplicate_question` (409) when the caller has already asked the same
normalized question on the same product — `body_hash` is the dedupe key
the DB enforces, not a similarity guess. `contains_links` (422) for a
link-shaped body.

### Response `201`

```json
{ "success": true, "data": { "id": 5, "body": "…", "status": "pending" }, "meta": {}, "errors": [] }
```

## GET `/api/v1/account/questions`

Auth. The caller's own questions, every status — pending shows as
pending, rejected shows the reason label, answers show under the
question.

```json
{ "success": true, "data": [{
  "id": 5, "body": "…",
  "status": "approved",
  "moderation_reason": null,
  "product": { "name": "…", "slug": "…", "image": "…" },
  "answered": true,
  "answers": [{ "id": 3, "body": "…", "answered_by": "store", "created_at": "…" }],
  "created_at": "…", "updated_at": "…"
}], "meta": {…}, "errors": [] }
```

## DELETE `/api/v1/questions/{id}`

Auth, owner only. Deletes the question and its answers. `204`. `404`
for a stranger's id.

## Error codes

| Code | When |
|------|------|
| `duplicate_question` | The same normalized body on the same product (409) |
| `contains_links` | Body carries a URL/email/phone when `reject_links` is on (422) |
| `product_not_found` | Unpublished or deleted product (404) |
| `unauthenticated` | Guest submit (401) |
| `VALIDATION_ERROR` | Bounds (422) |
