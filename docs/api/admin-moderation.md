# Admin moderation API

Phase 11. The staff surface for approving reviews, questions and answers.

These endpoints are permission-gated, not role-gated — "may moderate"
and "may answer" are different jobs, and a role cannot tell them apart.
The `permission:` middleware checks `hasPermission`; the permissions
themselves are seeded (`reviews.moderate`, `questions.moderate`,
`questions.answer`).

| Permission | Who gets it |
|------------|-------------|
| `reviews.moderate` | Admin, Support (the "Content Manager" role) |
| `questions.moderate` | Admin, Support |
| `questions.answer` | Admin, Support, Product Manager |

Customer ⇒ `403`. Guest ⇒ `401`.

## GET `/api/v1/admin/reviews`

The moderation queue — everything that needs a decision, newest first.

### Query params

| Param | Values | Default |
|-------|--------|---------|
| `status` | `pending`, `approved`, `rejected` | `pending` |
| `rating` | 1–5 | — |
| `product` | product id | — |
| `q` | substring on title/body | — |
| `page` | ≥1 | 1 |
| `per_page` | 1–50 | 20 |

### Response

`AdminReviewResource` — the public shape plus the moderation block:

```json
{ "id": 1, "rating": 5, "title": "…", "body": "…",
  "is_verified_purchase": true, "status": "pending",
  "author": { "id": 1, "display_name": "Alex M." },
  "product": { "id": 1, "name": "…", "slug": "…" },
  "moderation": {
    "status": "pending", "reason": null, "note": null,
    "moderated_by": null, "moderated_at": null
  },
  "images": [ { "url": "…", "thumb_url": "…" } ],
  "created_at": "…" }
```

`meta.counts` is `{pending, approved, rejected}` — the tabs' numbers
without an extra query per tab.

## GET `/api/v1/admin/reviews/{id}`

One review — the same admin shape.

## POST `/api/v1/admin/reviews/{id}/approve`

Approve — `pending → approved`, `approved → approved` is an idempotent
200 (no event, no notification, no duplicate audit row). Sets
`moderated_by`/`moderated_at`/`approved_at` and refreshes the product's
rating aggregates. Audit-logged (`review.approve`).

## POST `/api/v1/admin/reviews/{id}/reject`

Reject — `pending|approved → rejected`. `reason` is required (one of
`spam`, `offensive`, `off_topic`, `personal_info`, `fake`, `other`);
`note` is optional and internal. Audit-logged (`review.reject`).

## GET `/api/v1/admin/questions`

The question queue — the same shape as the public list plus the
moderation block. Both moderators and answerers land here: the
answerer's "needs a reply" is the same data filtered differently.

### Query params

| Param | Values | Default |
|-------|--------|---------|
| `status` | `pending`, `approved`, `rejected` | `pending` |
| `answered` | `1` / `0` | — |
| `product` | product id | — |
| `page` | ≥1 | 1 |
| `per_page` | 1–50 | 20 |

## POST `/api/v1/admin/questions/{id}/approve` · `/reject`

Same moderation contract as reviews. Reject requires `reason`.

## POST `/api/v1/admin/questions/{id}/answers`

The store's reply — `questions.answer` only.

`{ "body": "…" }` — plain text, sanitized. Answering a pending question
approves it implicitly (a staff reply to a hidden question is useless).
Sets `answered_at`, writes the audit row (`question.answer`), and fires
`QuestionAnswered` after commit — the customer gets the bell + the
confirmation email.

## PATCH|DELETE `/api/v1/admin/answers/{id}`

Edit or remove a staff answer — `questions.answer` only. Deleting the
last answer clears the question's `answered_at` — a question with no
answers is unanswered again.

## Error codes

| Code | When |
|------|------|
| `invalid_status` | Unknown `status`/`rating` filter (422) |
| `invalid_reason` | Reject without a `ModerationReason` (422) |
| `cannot_approve` / `cannot_reject` | Illegal state transition (422) |
| `cannot_answer` | Empty or oversized body (422) |

## The curl the docs promise

Until the Phase 12 admin UI exists, approve from the command line or
curl:

```bash
# approve a pending review
curl -X POST -b cookies.txt \
  "http://localhost:8000/api/v1/admin/reviews/1/approve"

# reject with a reason
curl -X POST -b cookies.txt -H "Content-Type: application/json" \
  -d '{"reason":"spam"}' \
  "http://localhost:8000/api/v1/admin/reviews/2/reject"

# answer a question
curl -X POST -b cookies.txt -H "Content-Type: application/json" \
  -d '{"body":"Yes, it is compatible."}' \
  "http://localhost:8000/api/v1/admin/questions/1/answers"
```
