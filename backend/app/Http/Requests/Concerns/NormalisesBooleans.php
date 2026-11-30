<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Make a boolean flag mean the same thing whichever content type carried it.
 *
 * Over JSON, `{"is_active": false}` arrives as the boolean false. The same
 * field in a multipart or urlencoded body — which is what an image upload has
 * to be, and what any form-style client sends — arrives as the *string*
 * "false". A model's `boolean` cast is `(bool) $value`, and `(bool) "false"` is
 * true, so without this an admin unpublishing a record would publish it, and
 * `is_primary=false` on an upload would demote the product's real main image.
 *
 * `filter_var(..., FILTER_VALIDATE_BOOLEAN)` is the one place PHP's own rules
 * get this right, so the conversion happens here, before validation, after
 * which every Action can trust a real boolean.
 */
trait NormalisesBooleans
{
    /**
     * Rewrite the named fields to real booleans.
     *
     * Fields are named as dot paths, and `*` matches any segment, so a nested
     * flag is spelled `variants.*.is_default`.
     *
     * Two things are deliberately left alone:
     *
     *   - **An absent field** stays absent. The catalog's update Actions treat a
     *     missing key as "leave this alone", so defaulting it here would turn
     *     every partial update into a silent write of that column.
     *   - **A null** stays null. "Not stated" is not "false", and coercing it
     *     would quietly drop a `boolean` rule failure — turning a 422 into an
     *     unpublished-then-republished record.
     */
    protected function normaliseBooleans(string ...$fields): void
    {
        $input = $this->input();

        foreach (array_keys(Arr::dot($input)) as $key) {
            if (! Str::is($fields, $key)) {
                continue;
            }

            $value = Arr::get($input, $key);

            if ($value === null || is_array($value)) {
                continue;
            }

            Arr::set($input, $key, filter_var($value, FILTER_VALIDATE_BOOLEAN));
        }

        // The whole input is replaced rather than merged: a dotted key handed to
        // merge() would be stored literally, as a key called "variants.0.x".
        // replace() touches the request input only, leaving uploaded files in
        // their own bag for the action to pick up.
        $this->replace($input);
    }
}
