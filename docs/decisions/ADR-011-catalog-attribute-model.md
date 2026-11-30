# ADR-011 — Catalog attribute model

- Status: Accepted
- Date: 2026-10-14

## Context

Phase 4 needs attributes for two jobs that look similar and are not:

- **Variant-defining** — Colour, Size, Storage capacity. These split a product into SKUs. "Black / 42" is a different variant from "White / 42" because of them.
- **Descriptive** — Material, Origin, Weight. These describe the product and never split it. There is one "Cotton shirt", not one per material.

The Phase 4 brief pulls in three directions at once:

- "reusable (Color, Size, Storage capacity, Material)" — one dictionary, not two.
- "distinguish variant-defining from descriptive" — the two jobs must not be mixed up.
- "Use normalized relationships rather than storing arbitrary structured product data in an uncontrolled JSON column."

The obvious shortcut is a `products.attributes` JSON column: `{"colour": "Black", "size": 42, "material": "Cotton"}`. It is one column, one write, and no joins. It is also unqueryable — the storefront's "show me all the black shirts" filter becomes a full scan with a JSON path, and nothing stops `{"colour": "Black"}` on one product and `{"color": "black"}` on the next. It also cannot say which of its keys is supposed to split the product.

The other shortcut is a `product_options` table with a `type` column per row. That loses reuse: two products that both vary by Size get two unrelated Size rows.

## Decision

**One dictionary, a discriminator on the definition, and normalised pivots for the assignments.**

- `attributes` holds the definitions, with `type` (`variant` / `descriptive`) backed by `App\Enums\AttributeType` and persisted as a `string(20)` — never a native MySQL `ENUM`.
- `attribute_values` holds the allowed values, unique **per attribute** on both `value` and `slug`. Scoping is what lets "M" exist under Size and under Fit without colliding.
- `product_attribute` **declares the axes** a product varies along. It carries no values: a product can declare that it varies by Size before any variant exists.
- `variant_attribute_values` assigns values to a variant — the values that make its SKU what it is.
- `product_attribute_values` assigns values to the product as descriptive specs.
- The direction is enforced on write: a `variant` attribute's value cannot be attached as a product spec, and a `descriptive` attribute's value cannot define a variant. An attribute's `type` cannot change while a product declares it as an axis or while any of its values is attached.
- **One value per attribute per variant.** MySQL cannot express that constraint without denormalising (a copy of `attribute_id` on the pivot, then a unique key on it), so `App\Rules\ValidAttributeValues` enforces it in the Form Requests and the pivot keeps its own uniqueness on the (`variant`, `value`) pair. The rule is the guard; the index is the backstop for the pair, not for the axis.
- **A product must have at least one variant**, and exactly one of them is the default. A product nobody can buy is not a valid catalog state.

## Consequences

- The storefront filter is an index-backed join — `variant_attribute_values` → `attribute_values` → `attributes` — rather than a JSON path scan. The cost is four tables where the shortcut had one.
- Adding a value to the dictionary is data entry, not a migration. Adding a *kind* of attribute is a row, not a schema change.
- Deleting is guarded rather than cascading: an attribute that is declared as an axis, or whose value is attached anywhere, cannot be deleted. The dictionary cannot be gutted out from under the catalog.
- The pivot tables use `ON DELETE RESTRICT` on `attribute_value_id`, so the constraint holds even for a write that bypasses the Actions.
- A variant's values are read back with the attribute, because "M" alone is ambiguous — `M` under Size and `M` under Fit are different facts. API responses load `attributeValues.attribute`.
- The one-value-per-axis rule lives in application code. A direct database write can still create a variant with two sizes; that is a data-repair problem, not a validation one, and it is the price of not denormalising.
- Revisit if filtering ever needs a value *combination* index (Size = M **and** Colour = Red) at a scale where the joins stop being fast. The normalised shape is what makes that an index change rather than a redesign.

## Notes

The Phase 4 brief asks that a simple product's single default variant be "modelled explicitly and documented". It is: a product that does not vary has one variant, `is_default` true, and no attribute values. There is no "simple product" flag and no nullable variant — the variant is the sellable unit in both cases, which keeps the cart, order and inventory code that comes later free of a second shape.
