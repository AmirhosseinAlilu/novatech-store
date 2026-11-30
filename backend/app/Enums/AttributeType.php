<?php

namespace App\Enums;

/**
 * What an attribute is for.
 *
 * The distinction is the reason `attributes` is one reusable dictionary rather
 * than two tables, and it is enforced in the catalog Actions:
 *
 *   - `variant`     — the attribute splits a product into SKUs. A product that
 *                     varies by Colour and Size declares both, and every
 *                     variant carries exactly one value of each axis.
 *   - `descriptive` — the attribute describes the product as a whole and never
 *                     splits it (Material: Cotton, Origin: Italy).
 *
 * A value may only be attached in the direction its attribute's type allows:
 * a variant attribute's value cannot become a product-level spec, and a
 * descriptive attribute's value can never define a variant.
 *
 * Persisted as a string in `attributes.type`, never a native MySQL ENUM.
 */
enum AttributeType: string
{
    /** Defines what makes a SKU unique. */
    case Variant = 'variant';

    /** Describes the product without splitting it. */
    case Descriptive = 'descriptive';
}
