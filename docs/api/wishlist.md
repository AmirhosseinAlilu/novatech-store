# Wishlist API

The caller's saved products — a saved-for-later shelf. Behind `auth:sanctum`;
the wishlist is a customer's own, never named by a client.

## GET `/api/v1/wishlist`

Paginated product cards of the saved products, published only. A wishlist
item whose product is unpublished or deleted stays in the row but does not
reach the list — the storefront never resurrects a dead product.

## GET `/api/v1/wishlist/ids`

`{ "product_ids": [1, 2, 3] }` — the lightweight heart state, so a listing
can mark its hearts without hydrating every row.

## POST `/api/v1/wishlist/items`

`{ product_id }` — save a product. Idempotent: a second click answers the
same set, not a duplicate row.

## DELETE `/api/v1/wishlist/items/{product}`

Forget a saved product. Idempotent — a second delete answers 204.

## POST `/api/v1/wishlist/items/{product}/move-to-cart`

Move the saved product to the cart. The wishlist row is removed only after
the cart add succeeds — a failed move does not orphan the item.

A product with exactly one buyable variant adds it automatically; a
multi-variant product must name one with `{ variant_id, quantity? }`,
otherwise 422 `variant_required`.
