<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * Slug generation for catalogue records.
 *
 * Categories, brands, products and attribute definitions are all addressed by a
 * unique slug, so the "derive one, and make it unique" step lives in one place
 * rather than being re-invented per Action.
 *
 * Two details that matter:
 *
 *   - Uniqueness is checked against soft-deleted rows too. MySQL's unique index
 *     does not know about `deleted_at`, so a slug freed by a soft delete is
 *     still taken as far as the database is concerned. Checking without
 *     `withTrashed()` would let this helper hand out a slug the insert then
 *     rejects.
 *   - A non-Latin name (non-ASCII scripts, for instance) does not transliterate, so
 *     `Str::slug()` returns an empty string. Rather than emit `item`, this
 *     falls back to a short random token, which is at least a usable URL. An
 *     admin who wants a readable slug supplies one explicitly.
 */
final class Slug
{
    /**
     * A slug derived from $source that no row of $modelClass is using.
     *
     * @param  class-string<Model>  $modelClass
     * @param  int|null  $ignoreId  The row being updated, which may keep its own slug.
     */
    public static function unique(string $modelClass, string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source);

        if ($base === '') {
            $base = Str::lower(Str::random(8));
        }

        $slug = $base;
        $suffix = 1;

        while (self::taken($modelClass, $slug, $ignoreId)) {
            $suffix++;
            $slug = $base.'-'.$suffix;
        }

        return $slug;
    }

    /**
     * A slug derived from $source that is free within an already-scoped query.
     *
     * Attribute values are the case that needs this: "M" may exist under both a
     * Size attribute and a T-shirt fit attribute, because their unique index is
     * on (attribute_id, slug) rather than on slug alone. Passing the scope in
     * keeps that rule in the schema instead of restating it here.
     *
     * The query is cloned per attempt — `$attribute->values()` hands back a
     * builder that would otherwise accumulate a `where` on every loop.
     *
     * @param  Builder<*>  $query  e.g. `$attribute->values()`
     * @param  int|null  $ignoreId  The row being updated, which may keep its own slug.
     */
    public static function uniqueWithin(Builder $query, string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source);

        if ($base === '') {
            $base = Str::lower(Str::random(8));
        }

        $slug = $base;
        $suffix = 1;

        while ((clone $query)
            ->where('slug', $slug)
            ->when($ignoreId !== null, fn (Builder $q): Builder => $q->whereKeyNot($ignoreId))
            ->exists()
        ) {
            $suffix++;
            $slug = $base.'-'.$suffix;
        }

        return $slug;
    }

    /**
     * The uniqueness rule for a slug a client supplied.
     *
     * This is the validation-side twin of `unique()` above, and it has to agree
     * with it: every catalogue slug column carries a plain unique index, and
     * MySQL does not know what `deleted_at` means. A soft-deleted row still
     * holds its slug, so the slug is still taken.
     *
     * That makes the obvious-looking refinement — `->whereNull('deleted_at')`,
     * to "free up" the slug of a deleted record — actively harmful. It passes
     * validation on a payload the insert then rejects with a 1062, turning what
     * should be a 422 with a field name into a 500. Table-based `Rule::unique`
     * is used for the same reason the SKU rules are: it queries the table as
     * MySQL sees it, so validation and the index cannot disagree.
     *
     * @param  string  $table  The table whose `slug` column is being claimed.
     * @param  int|null  $ignoreId  The row being updated, which may keep its own slug.
     */
    public static function uniqueRule(string $table, ?int $ignoreId = null): Unique
    {
        $rule = Rule::unique($table, 'slug');

        return $ignoreId === null ? $rule : $rule->ignore($ignoreId);
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private static function taken(string $modelClass, string $slug, ?int $ignoreId): bool
    {
        $query = $modelClass::query();

        if (in_array(SoftDeletes::class, class_uses_recursive($modelClass), true)) {
            $query->withTrashed();
        }

        $query->where('slug', $slug);

        if ($ignoreId !== null) {
            $query->whereKeyNot($ignoreId);
        }

        return $query->exists();
    }
}
