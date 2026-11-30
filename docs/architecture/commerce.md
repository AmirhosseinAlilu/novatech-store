# Commerce architecture

Catalog, inventory, pricing, orders, and payments.

**Phase 4 implemented the catalog slice**: categories, brands, products, variants, attributes, and images, plus the public read API and the admin write API for them. **Inventory, cart, checkout, orders, payments, coupons and reviews are still not implemented** — the sections below describe the intended design, not existing code, and each says so.

## Product vs variant

- **Product:** merchandising entity (name, description, brand, categories, media).
- **Variant:** sellable SKU (attributes such as color/size, `sku`, prices in USD cents, barcode).

Cart items and order items store `product_variant_id`. Do not use `product.stock` as the inventory model.

Example: product “Air Run 1”; variants “Black / 42”, “Black / 43”, “White / 42”.

See [ADR-004](../decisions/ADR-004-product-variant-model.md).

## Catalog (implemented)

The pieces that exist, and the conventions that hold them together:

| Concept | Table | What it is |
|---------|-------|------------|
| Category | `categories` | A tree by `parent_id`. Public listing serves active nodes only; the ancestor walk refuses a cycle and caps depth |
| Brand | `brands` | A label on a product. Optional, and deleting one leaves its products in place |
| Product | `products` | Merchandising content and publication state (`draft` / `active` / `archived`). No price, no SKU, no stock |
| Variant | `product_variants` | The sellable unit: unique `sku`, `price_cents`, `is_default`, `is_active` |
| Attribute | `attributes` | A reusable definition — Colour, Size, Material. `type` is `variant` (splits a product into SKUs) or `descriptive` (describes it) |
| Attribute value | `attribute_values` | One allowed value of an attribute, unique within it |
| Image | `product_images` | Metadata plus a storage key. Bytes live on a filesystem disk, never in a column |

Conventions worth knowing before writing anything that touches the catalog:

- **A product has at least one variant, always.** The variant is what a cart line will point at, so a product with none is unbuyable rather than merely incomplete. Deletion of the last variant is refused.
- **Exactly one default variant per product.** A new variant only takes the flag by claiming it, and deleting the default promotes a sibling — preferring an active one. A product therefore never ends up with no default.
- **An attribute must be declared before a variant can use its values.** `product_attribute` is the declaration ("this product varies by Size"); `variant_attribute_values` is the assignment. A value of an undeclared axis is a `422`, not a silent extra.
- **One value per attribute per variant.** MySQL cannot express this without denormalising, so `ValidAttributeValues` enforces it — importing a constrained JSON column for it is explicitly not the approach ([ADR-011](../decisions/ADR-011-catalog-attribute-model.md)).
- **A descriptive value can never define a variant, and a variant value can never be a product spec.** The direction is checked on write.
- **Slugs are derived from the name when not supplied, and stay put on rename.** A soft-deleted row still holds its slug.

### Image storage

Uploads go through Laravel's filesystem. `config('catalog.images.disk')` selects the disk (`public` by default), and the storage key is generated server-side as `catalog/products/{product_id}/{ulid}.{ext}` — never taken from the client, and never derived from the uploaded filename. `product_images` holds the key, the disk, the MIME type, the dimensions and the byte size; the URL is asked of the disk when the response is built, so a key is never assembled into a URL by hand.

`allowed_mimes` in `config/catalog.php` is a list of **extensions**, because that is what both the `mimes:` rule and the upload Action compare against. A real JPEG reports `jpg`, not `jpeg`, so both spellings are listed. Thumbnails and responsive variants are not generated in this phase.

## Inventory (planned)

Per variant (single warehouse first):

- `on_hand`
- `reserved`
- `available = on_hand - reserved`

Mutations append `inventory_transactions`. Checkout **reserves** then **converts to sale** (or releases on failure). Concurrent checkouts use row locks / conditional updates so `available` cannot go negative. The UI never decrements stock.

Phase 4 prepared the variant this hangs off and stopped there: **no inventory table exists**, and because `products` has no stock column, nothing can be mistaken for one. The catalog API therefore offers no "in stock" filter — §8 of the Phase 4 brief allows one only when a reliable inventory source exists, and inventing stock numbers to satisfy it would have been worse than omitting the filter.

## Pricing (partially implemented)

Implemented today: a variant's `price_cents` (and an optional `compare_price_cents`), stored as integer USD cents, written only by an authorized admin, and never accepted as truth from a client. A product's advertised range is derived from its **active** variants — an inactive variant is not buyable, so it does not set a price.

Not implemented: the pricing pipeline below. There are no coupons, no discounts, and no promotional engine in this phase.

Backend computes (later phases):

1. Variant base price (USD cents)
2. Catalog/compare rules
3. Coupons (server-validated)
4. Shipping (later)
5. Final quote

Checkout flow:

```text
Cart → re-price → stock check → coupon check → server quote → transactional order
```

The client may show a price; placing an order uses the **server quote**, not posted line prices as truth.

See [ADR-005](../decisions/ADR-005-money-in-cents.md).

## Orders (planned)

Created in a DB transaction. Line items snapshot:

- variant id
- product name
- SKU
- unit price (USD cents)
- quantity
- line total

Later product edits must not change historical orders. Status changes append `order_status_histories`.

The catalog is already built to make that snapshot possible and cheap: a variant owns its own SKU and price, so an order line can copy four fields off one row without reading the product at all. This is also why a deleted variant keeps its SKU reserved — a historical order line may still name it.

## Payments (planned)

`OrderController` is decoupled from specific providers behind `PaymentGatewayInterface`:

```text
PaymentGatewayInterface (contract)
├── MockPaymentGateway (local/demo checkout & automated tests)
├── ZarinPalPaymentGateway (optional redirect gateway adapter)
└── Fake/NullGateway (unit & integration tests)
```

Callbacks: verify signature/token where the provider supports it, validate amount and order state, apply **idempotency_key** so retries do not double-capture or double-mark paid. Gateways are not implemented.
