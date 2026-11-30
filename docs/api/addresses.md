# Addresses & Provinces API

Phase 9. The address book behind checkout.

## GET `/api/v1/provinces`

Public. Regions/states, ordered for the dropdown.

```json
{ "success": true, "data": [{ "id": 1, "name": "California", "slug": "california" }], "meta": {}, "errors": [] }
```

## GET `/api/v1/provinces/{province}/cities`

Public. The cities of one state/province — the dependent second select. Route
model-binding on `Province` (by id).

```json
{ "success": true, "data": [{ "id": 1, "name": "San Francisco" }], "meta": {}, "errors": [] }
```

## GET `/api/v1/addresses`

Auth. The caller's saved addresses, default first.

```json
{
  "success": true,
  "data": [{
    "id": 3,
    "recipient_name": "…",
    "recipient_phone": "+1 555 234 5678",
    "province": { "id": 1, "name": "California" },
    "city": { "id": 1, "name": "San Francisco" },
    "address_line": "…",
    "postal_code": "94104",
    "plaque": null,
    "unit": null,
    "is_default": true
  }],
  "meta": {}, "errors": []
}
```

## POST `/api/v1/addresses`

Auth. Create. `user_id` is always the session user — the request never
carries it.

```json
{
  "recipient_name": "…",
  "recipient_phone": "+1 555 234 5678",
  "province_id": 1,
  "city_id": 5,
  "address_line": "…",
  "postal_code": "94104",
  "plaque": null,
  "unit": null,
  "is_default": false
}
```

Validation: `recipient_phone` accepts E.164 / international phone format (`+15552345678`); `postal_code` is
validated for regional length/format; `city_id` must exist (the backend trusts the form's
dependent-select only as far as the `exists` rule — the pair is validated
again server-side when the order prices shipping). `is_default` true clears
the flag on the caller's other addresses in the same transaction, so at
most one default exists per user.

Errors: `422` per-field validation · `422 address_limit` past
`shop.addresses.max_per_user` (default 10).

## PUT|PATCH `/api/v1/addresses/{address}`

Auth. Same fields, all `sometimes`. Updating `is_default` to true swaps the
flag transactionally. A stranger's address answers `404`.

## DELETE `/api/v1/addresses/{address}`

Auth. Soft-deletes — the address snapshot already lives on any order that
used it, so deleting an address never rewrites order history. Returns `204`.
A stranger's address answers `404`.
