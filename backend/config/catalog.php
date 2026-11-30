<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Listing
    |--------------------------------------------------------------------------
    |
    | Page-size bounds for every catalog collection endpoint. `max_per_page`
    | exists so a client cannot ask for the whole table in one request. The Form
    | Requests reject anything above it with a 422 naming the field, so a
    | hand-typed URL is told why rather than quietly served a different page
    | size; ListProducts clamps as a second line of defence, in case a caller
    | ever reaches the Action without going through the request.
    |
    */

    'pagination' => [
        'default_per_page' => 24,
        'max_per_page' => 48,
    ],

    /*
    |--------------------------------------------------------------------------
    | Sorting
    |--------------------------------------------------------------------------
    |
    | The whitelist behind `?sort=`. The key is the token a client sends; the
    | value is the column it maps to and the direction it sorts in. A request
    | value is only ever used as a *key* into this map, never interpolated into
    | an `orderBy` — so no request can reach an arbitrary column.
    |
    | `min_price_cents` and `max_price_cents` are not columns: the product query
    | aliases them from the variant aggregate, and MySQL permits ordering by a
    | select alias.
    |
    */

    'sorts' => [
        'newest' => ['column' => 'created_at', 'direction' => 'desc'],
        'oldest' => ['column' => 'created_at', 'direction' => 'asc'],
        'name' => ['column' => 'name', 'direction' => 'asc'],
        'name_desc' => ['column' => 'name', 'direction' => 'desc'],
        'price' => ['column' => 'min_price_cents', 'direction' => 'asc'],
        'price_desc' => ['column' => 'min_price_cents', 'direction' => 'desc'],
        'featured' => ['column' => 'is_featured', 'direction' => 'desc'],
    ],

    'default_sort' => 'newest',

    /*
    |--------------------------------------------------------------------------
    | Search
    |--------------------------------------------------------------------------
    |
    | A plain LIKE over a small set of columns. This is deliberately not an
    | external search engine; see docs/api/overview.md for the limitations.
    |
    */

    'search' => [
        'min_length' => 2,
        'max_length' => 100,
        'suggestion_products' => 5,
        'suggestion_terms' => 5,
        'suggestion_taxonomy' => 6,
        'popular_limit' => 10,
        'popular_ttl' => 600,
        'history_limit' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Facets
    |--------------------------------------------------------------------------
    |
    | The filter panel's bounds. `max_attributes` and `max_values_per_attribute`
    | cap what /products/filters returns; the caps exist because the panel is a
    | sidebar, not a data dump, and an attribute dictionary that grew past them
    | would paginate itself.
    |
    */

    'filters' => [
        'max_attributes' => 10,
        'max_values_per_attribute' => 20,
        'max_facet_values' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Images
    |--------------------------------------------------------------------------
    |
    | `disk` is the Laravel filesystem disk uploads are written to. The `public`
    | disk lives outside the web root (storage/app/public) and is reachable only
    | through the public/storage symlink, which `php artisan storage:link`
    | creates — see docs/architecture/security.md.
    |
    | `allowed_mimes` is a list of *extensions*, not MIME subtypes, because that
    | is what both checks below actually compare against: the `mimes:` validation
    | rule and UploadProductImage both call `UploadedFile::extension()`, which
    | derives the extension from the file's detected type. A real JPEG reports
    | "jpg" — not "jpeg" — so both spellings are listed. Dropping "jpg" would
    | reject every JPEG a browser ever uploads, and the `mimes` rule would not
    | catch the disagreement: Laravel merges jpg/jpeg into its own rule
    | parameters, so the Form Request would pass and the Action would 422.
    |
    | Derived sizes (thumbnails, responsive variants) are NOT generated in this
    | phase; the original file is served as uploaded.
    |
    */

    'images' => [
        'disk' => env('CATALOG_IMAGE_DISK', 'public'),
        'max_kilobytes' => (int) env('CATALOG_IMAGE_MAX_KB', 4096),
        'allowed_mimes' => ['jpg', 'jpeg', 'png', 'webp', 'gif'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Category tree
    |--------------------------------------------------------------------------
    |
    | A hard ceiling on how far the ancestor walk will climb while validating a
    | proposed `parent_id`. The walk also stops when it reaches a deleted row,
    | so this only ever bites on a genuinely deep tree.
    |
    */

    'max_category_depth' => 32,

];
