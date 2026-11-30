# Compare API

The comparison matrix — a stateless read of 2–4 products in the same primary
category. No auth; the matrix is public data.

## GET `/api/v1/compare?ids=1,2,3`

The ids must all belong to products in the same primary category — a laptop
and a shoe share no axes to compare on.

### Response

```json
{
  "success": true,
  "data": {
    "products": [
      { "id": 1, "name": "…", "slug": "…", "image": { "url": "…" }, "brand": "…", "min_price_cents": 69900, "rating_avg": 45, "rating_count": 12 }
    ],
    "rows": [
      { "key": "price", "label": "Price", "group": "Pricing", "values": { "1": 69900, "2": 79900 }, "is_different": true },
      { "key": "rating", "label": "Rating", "group": "Rating", "values": { "1": 4.5, "2": 4.0 }, "is_different": true },
      { "key": "brand", "label": "Brand", "group": "Brand", "values": { "1": "A", "2": "B" }, "is_different": true },
      { "key": "attr_5", "label": "Material", "group": "Specifications", "values": { "1": "Aluminum", "2": "Titanium" }, "is_different": true }
    ]
  },
  "meta": { "missing_ids": [99] }
}
```

`meta.missing_ids` lists ids that named nothing — unpublished or deleted —
so the client can prune its own list without an error.

### Errors

| Status | Code | When |
|---|---|---|
| 422 | `invalid_count` | fewer than 2 or more than 4 ids |
| 422 | `incompatible_categories` | products sit in different categories |
