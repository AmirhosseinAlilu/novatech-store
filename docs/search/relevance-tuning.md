# Relevance Tuning & Text Normalization

This document details the ranking configuration, searchable attributes, typo tolerance, and synonym mappings for storefront search.

## 1. Searchable Attributes Priority

```php
'searchableAttributes' => [
    'name',                  // Top priority: Product title
    'sku',                   // Exact variant SKUs
    'brand_name',            // Brand name
    'category_names',        // Breadcrumbs & taxonomy
    'attribute_values',      // Specs (RAM, Storage, Color, etc.)
    'short_description',     // Summary text
    'description',           // Body text
]
```

## 2. Ranking Rules Order

```php
'rankingRules' => [
    'words',                 // Number of matching words
    'typo',                  // Typo distance
    'proximity',             // Word proximity
    'attribute',             // Order in searchableAttributes
    'sort',                  // Requested sort (if any)
    'exactness',             // Exact keyword match
    'sales_count:desc',      // Popularity tie-breaker
    'rating_avg:desc',       // Quality tie-breaker
]
```

## 3. Typo Tolerance

```php
'typoTolerance' => [
    'enabled' => true,
    'minWordSizeForTypos' => [
        'oneTypo' => 4,      // Words < 4 chars allow 0 typos (e.g. "ram", "usb")
        'twoTypos' => 8,     // Words < 8 chars allow max 1 typo
    ],
    'disableOnWords' => [
        'pro', 'max', 'plus', 'ultra', 'mini', 'lite', 'air', // Crucial model distinctions
    ],
]
```

## 4. Text Normalization

All indexed documents and incoming user queries pass through `App\Support\TextNormalizer`:
- **Whitespace & Punctuation Folding**: Multiple whitespace runs, soft hyphens, and zero-width separators are collapsed cleanly.
- **Unicode Digit Folding**: Regional numeral systems fold to ASCII `0-9` so numeric model numbers and SKUs match consistently.
- **Legacy Character Folding**: Non-ASCII compatibility character variants normalize cleanly before matching.

## 5. Symmetric Synonyms

Managed via database (`search_synonyms`) and pushed into Meilisearch settings. For each group `[w1, w2, w3]`, Meilisearch establishes full bidirectional equivalences:
- `phone` $\iff$ `smartphone` $\iff$ `mobile`
- `laptop` $\iff$ `notebook` $\iff$ `ultrabook`
- `earbuds` $\iff$ `headphones` $\iff$ `headset`
