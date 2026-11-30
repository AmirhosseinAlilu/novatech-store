<?php

namespace App\Rules;

use App\Enums\AttributeType;
use App\Models\AttributeValue;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Collection;

/**
 * Validates a list of attribute_value_ids attached to a variant or a product.
 *
 * Four separate failure modes are possible, and each is checked rather than
 * left to produce nonsense data:
 *
 *   1. A value that does not exist, or a duplicated id in the payload.
 *   2. A value whose attribute is the wrong *kind*. A descriptive value must
 *      never define a variant, and a variant value must never become a
 *      product-level spec. This is the rule that keeps the two halves of the
 *      attribute model from bleeding into each other.
 *   3. Two values of the same attribute on one variant — a shirt cannot be
 *      both Size M and Size L. MySQL cannot express "at most one value per
 *      attribute per variant" without denormalising attribute_id onto the
 *      pivot, so it is checked here instead. See ADR-011.
 *   4. When `$mustBeDeclaredAxis` is set, a value belonging to an attribute the
 *      product never declared as one of its axes. Without that check a variant
 *      could carry a Colour value for a product that never said it varies by
 *      colour, and the storefront's filter would have nothing to match against.
 *
 * Axes are passed in as ids rather than as a Product because the caller often
 * knows better than the database does: on create the product does not exist
 * yet, and on update the axes may be changing in the very same request.
 */
final class ValidAttributeValues implements ValidationRule
{
    /**
     * @param  AttributeType  $expectedType  The kind of attribute these values must belong to.
     * @param  list<int>  $declaredAttributeIds  The axes the product varies along.
     * @param  bool  $mustBeDeclaredAxis  True when the values define a variant and so must be
     *                                    one of the product's declared axes.
     */
    public function __construct(
        private readonly AttributeType $expectedType,
        private readonly array $declaredAttributeIds = [],
        private readonly bool $mustBeDeclaredAxis = false,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null) {
            return;
        }

        if (! is_array($value)) {
            $fail('The :attribute must be a list of attribute value ids.');

            return;
        }

        $ids = collect($value)->map(static fn ($id): int => (int) $id);

        if ($ids->count() !== $ids->unique()->count()) {
            $fail('The :attribute contains the same value twice.');

            return;
        }

        if ($ids->isEmpty()) {
            return;
        }

        $values = AttributeValue::query()
            ->with('attribute:id,type')
            ->whereIn('id', $ids)
            ->get();

        if ($values->count() !== $ids->count()) {
            $fail('The :attribute contains a value that does not exist.');

            return;
        }

        if (! $this->allMatchType($values)) {
            $fail($this->typeMessage());

            return;
        }

        if ($this->hasTwoValuesOfOneAttribute($values)) {
            $fail('The :attribute contains two values of the same attribute; a variant takes one value per attribute.');

            return;
        }

        if ($this->mustBeDeclaredAxis && ! $this->allAreDeclaredAxes($values)) {
            $fail('The :attribute contains a value for an attribute this product does not vary along.');
        }
    }

    /**
     * @param  Collection<int, AttributeValue>  $values
     */
    private function allMatchType(Collection $values): bool
    {
        return $values->every(
            fn (AttributeValue $value): bool => $value->attribute?->type === $this->expectedType
        );
    }

    /**
     * @param  Collection<int, AttributeValue>  $values
     */
    private function hasTwoValuesOfOneAttribute(Collection $values): bool
    {
        return $values->groupBy('attribute_id')->contains(
            fn (Collection $group): bool => $group->count() > 1
        );
    }

    /**
     * @param  Collection<int, AttributeValue>  $values
     */
    private function allAreDeclaredAxes(Collection $values): bool
    {
        return $values->every(
            fn (AttributeValue $value): bool => in_array($value->attribute_id, $this->declaredAttributeIds, true)
        );
    }

    private function typeMessage(): string
    {
        return $this->expectedType === AttributeType::Variant
            ? 'The :attribute contains a descriptive value; a variant may only use variant attributes.'
            : 'The :attribute contains a variant value; a product spec may only use descriptive attributes.';
    }
}
