# ADR-004 — Product variant model

- Status: Accepted
- Date: 2026-10-08

## Context

Size/color (and similar) options must not share a single stock counter or price on the parent product.

## Decision

The **variant** is the SKU. It owns SKU, prices (USD cents), barcode, attribute values, and inventory. Cart and order lines reference `product_variant_id`. The product is the merchandising parent.

## Consequences

PDP loads a product plus variants. Filters may be product-level; purchase is always a variant. Migrations in Phase 4 must not put `stock` on `products` as the primary model.
