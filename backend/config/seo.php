<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Search Engine Indexing
    |--------------------------------------------------------------------------
    |
    | When false, the site responds with `noindex, nofollow` headers and meta
    | tags, and robots.txt disallows all crawling. Only enabled by default in
    | production environments to prevent dev/staging indexing.
    |
    */

    'indexing_enabled' => (bool) env('SEO_INDEXING_ENABLED', env('APP_ENV') === 'production'),

    /*
    |--------------------------------------------------------------------------
    | SEO HTML Shell
    |--------------------------------------------------------------------------
    |
    | When enabled, a backend route serves the built frontend `index.html` with
    | route-specific meta/head tags and a lightweight semantic root snapshot.
    |
    */

    'shell' => [
        'enabled' => (bool) env('SEO_SHELL_ENABLED', false),
        'dist_path' => env('SEO_SHELL_DIST_PATH', base_path('../frontend/dist/index.html')),
    ],

    /*
    |--------------------------------------------------------------------------
    | Title Separator & Tag Index Threshold
    |--------------------------------------------------------------------------
    |
    | Separator between page title and site name / suffix.
    | Tags with fewer than `tag_index_min_posts` published posts are marked
    | `noindex, follow` and excluded from sitemaps.
    |
    */

    'title_separator' => env('SEO_TITLE_SEPARATOR', ' | '),

    'tag_index_min_posts' => (int) env('SEO_TAG_INDEX_MIN_POSTS', 5),

    /*
    |--------------------------------------------------------------------------
    | Sitemap & Caching
    |--------------------------------------------------------------------------
    |
    | Sitemap chunks chunk large collections (products, etc.) at this ceiling.
    | Cache TTL for resolver outputs and sitemaps in seconds.
    |
    */

    'sitemap' => [
        'chunk_size' => (int) env('SEO_SITEMAP_CHUNK_SIZE', 10000),
    ],

    'cache_ttl' => (int) env('SEO_CACHE_TTL', 3600),

    /*
    |--------------------------------------------------------------------------
    | Default Fallbacks (Overridden by admin settings if present)
    |--------------------------------------------------------------------------
    */

    'defaults' => [
        'title_suffix' => env('SEO_DEFAULT_TITLE_SUFFIX', 'NovaTech Store'),
        'description' => env('SEO_DEFAULT_DESCRIPTION', 'Shop electronics, apparel, home essentials, and lifestyle gear with fast US shipping and hassle-free returns.'),
        'og_image' => env('SEO_DEFAULT_OG_IMAGE', null),
        'organization_logo' => env('SEO_ORGANIZATION_LOGO', null),
    ],

];
