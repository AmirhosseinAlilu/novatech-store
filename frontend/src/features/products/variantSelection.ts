/**
 * The variant selection's logic — pure functions, so it can be tested
 * without rendering a component.
 *
 * A product's `options` are the axes it varies along (Colour, Size, Storage)
 * and each `variant` is one concrete combination of them. The selection the
 * customer is making is one value per axis; the variant that matches is the
 * buyable unit. Everything about which value can be picked next — which
 * colour is available in the size already chosen — is decided here so the
 * component is just rendering what this module says is selectable.
 *
 * The matching key is `attribute_values[].slug` on the variant plus the
 * `attribute_id` that ties it back to an axis. An axis knows which of its
 * values each variant carries because the value's slug is unique within the
 * attribute — "m" under Size is not "m" under another axis, and the axis's
 * own slug list is what disambiguates them.
 */

import type { ProductOption, ProductVariant } from './types';

export type AxisSlug = string;
export type ValueSlug = string;
export type Selection = Record<AxisSlug, ValueSlug>;

/**
 * The value a variant carries on one axis, or null when it carries none.
 *
 * A variant carries one value per declared axis; finding it is a lookup over
 * its attribute_values against the axis's own slug set, not a guess by name.
 */
function variantValueOnAxis(variant: ProductVariant, axis: ProductOption): ValueSlug | null {
  const slugs = new Set(axis.values.map((v) => v.slug));
  const hit = variant.attribute_values.find((av) => slugs.has(av.slug));
  return hit?.slug ?? null;
}

/**
 * Whether a variant satisfies every axis of a selection.
 *
 * The selection may be partial — an axis with no chosen value is ignored,
 * because the point of asking is "could this variant still be picked", not
 * "is this the exact one".
 */
function variantSatisfies(variant: ProductVariant, options: ProductOption[], selection: Selection): boolean {
  return options.every((axis) => {
    const wanted = selection[axis.slug];
    if (wanted === undefined) {
      return true;
    }
    return variantValueOnAxis(variant, axis) === wanted;
  });
}

/**
 * The variant matching a complete selection — one value per axis.
 *
 * Returns null when the selection does not fully specify every axis, or when
 * no variant carries exactly that combination.
 */
export function findMatchingVariant(
  variants: ProductVariant[],
  options: ProductOption[],
  selection: Selection,
): ProductVariant | null {
  if (options.some((axis) => selection[axis.slug] === undefined)) {
    return null;
  }

  return variants.find((variant) => variantSatisfies(variant, options, selection)) ?? null;
}

/**
 * Whether an option value is selectable under the other current selections.
 *
 * A value is available when at least one active, in-stock variant carries it
 * AND satisfies every other axis's current choice. The axis being tested is
 * not part of the constraint — a colour's availability is about "is there
 * stock in this colour given the size I already picked", not "is there
 * stock in this colour given the colour I already picked".
 */
export function isValueAvailable(
  variants: ProductVariant[],
  options: ProductOption[],
  selection: Selection,
  axisSlug: AxisSlug,
  valueSlug: ValueSlug,
): boolean {
  const axis = options.find((o) => o.slug === axisSlug);
  if (axis === undefined) {
    return false;
  }

  const constrained = { ...selection };
  delete constrained[axisSlug];

  return variants.some(
    (variant) =>
      variant.is_active &&
      variant.in_stock &&
      variantValueOnAxis(variant, axis) === valueSlug &&
      variantSatisfies(variant, options, constrained),
  );
}

/**
 * The selection a click produces, snapped to a valid combination.
 *
 * If the proposed selection names a combination with no in-stock variant,
 * the other axes are adjusted to the nearest in-stock variant that does
 * carry the clicked value — the customer picks a colour and the size snaps
 * to what exists in that colour rather than dead-ending on an empty state.
 */
export function resolveSelection(
  variants: ProductVariant[],
  options: ProductOption[],
  current: Selection,
  axisSlug: AxisSlug,
  valueSlug: ValueSlug,
): Selection {
  const next = { ...current, [axisSlug]: valueSlug };
  const buyable = (v: ProductVariant) => v.is_active && v.in_stock;

  const match = findMatchingVariant(variants, options, next);
  if (match !== null && buyable(match)) {
    return next;
  }

  // Snap: find the first in-stock variant carrying the clicked value and
  // take its values for the other axes.
  const candidate = variants.find(
    (v) => buyable(v) && variantValueOnAxis(v, options.find((o) => o.slug === axisSlug)!) === valueSlug,
  );

  if (candidate === undefined) {
    // Nothing in stock carries this value at all — the value should have
    // been unselectable, but honour the click anyway rather than lose it.
    return next;
  }

  const snapped: Selection = { [axisSlug]: valueSlug };
  for (const axis of options) {
    if (axis.slug === axisSlug) {
      continue;
    }
    const value = variantValueOnAxis(candidate, axis);
    if (value !== null) {
      snapped[axis.slug] = value;
    }
  }

  return snapped;
}

/**
 * The initial selection for a product.
 *
 * `default_variant_id` wins; an explicit `?variant=` that resolves to a real
 * variant wins over it (a shared link's choice beats the store's default);
 * the first buyable variant is the fallback so the page opens on something
 * purchasable, not on an out-of-stock default.
 */
export function initialSelection(
  variants: ProductVariant[],
  options: ProductOption[],
  defaultVariantId: number | null,
  requestedVariantId: number | null,
): Selection {
  const pick =
    variants.find((v) => v.id === requestedVariantId && v.is_active) ??
    variants.find((v) => v.id === defaultVariantId && v.is_active) ??
    variants.find((v) => v.is_active && v.in_stock) ??
    variants.find((v) => v.is_active) ??
    variants[0];

  if (pick === undefined) {
    return {};
  }

  const selection: Selection = {};
  for (const axis of options) {
    const value = variantValueOnAxis(pick, axis);
    if (value !== null) {
      selection[axis.slug] = value;
    }
  }

  return selection;
}

/**
 * Whether a product has anything to select at all.
 *
 * A product with a single variant and no axes is not a selector — the
 * purchase panel shows its one price without a picker.
 */
export function hasVariantSelection(options: ProductOption[]): boolean {
  return options.some((option) => option.values.length > 0);
}
