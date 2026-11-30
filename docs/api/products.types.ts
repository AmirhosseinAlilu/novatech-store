/**
 * The public catalogue's response shapes — Phase 5.
 *
 * These interfaces are the contract the frontend is written against. The API
 * never leaks a field that is not listed here; adding one is a breaking change
 * to this file.
 */

export interface ApiEnvelope<T> {
    success: boolean;
    data: T;
    meta: PaginationMeta | Record<string, never>;
    errors: ApiError[];
}

export interface PaginationMeta {
    current_page: number;
    per_page: number;
    total: number;
    last_page: number;
    sort?: string;
}

export interface ApiError {
    code: string;
    message: string;
    field?: string | null;
}

/* ------------------------------------------------------------------ */
/* Product card (listing)                                              */
/* ------------------------------------------------------------------ */

export interface ProductImage {
    id: number;
    product_id: number;
    variant_id: number | null;
    url: string;
    alt_text: string | null;
    mime: string;
    width: number;
    height: number;
    size_bytes: number;
    position: number;
    is_primary: boolean;
    created_at: string;
    updated_at: string;
}

export interface Brand {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    logo_path: string | null;
    website_url: string | null;
    is_active: boolean | null;
    sort_order: number | null;
    created_at: string | null;
    updated_at: string | null;
}

export interface Category {
    id: number;
    parent_id: number | null;
    name: string;
    slug: string;
    description: string | null;
    is_active: boolean | null;
    sort_order: number | null;
    created_at: string | null;
    updated_at: string | null;
}

export interface ProductPrice {
    min_cents: number | null;
    max_cents: number | null;
    compare_at_min_cents: number | null;
    discount_percent: number | null;
    has_range: boolean;
}

export interface ProductRating {
    average: number | null;
    count: number;
}

export interface ProductCard {
    id: number;
    name: string;
    slug: string;
    short_description: string | null;
    primary_image: ProductImage | null;
    brand: Brand | null;
    category: Category | null;
    price: ProductPrice;
    rating: ProductRating;
    in_stock: boolean | null;
    default_variant_id: number | null;
}

/* ------------------------------------------------------------------ */
/* Product detail                                                      */
/* ------------------------------------------------------------------ */

export interface VariantAttributeValue {
    id: number;
    attribute_id: number;
    value: string;
    slug: string;
    color_hex: string | null;
    sort_order: number;
    attribute: {
        id: number;
        name: string;
        slug: string;
        type: 'variant' | 'descriptive';
        unit: string | null;
        is_filterable: boolean;
        sort_order: number;
    } | null;
}

export interface ProductVariant {
    id: number;
    product_id: number;
    sku: string;
    barcode: string | null;
    name: string | null;
    price_cents: number;
    compare_price_cents: number | null;
    discount_percent: number | null;
    is_active: boolean;
    in_stock: boolean;
    available_quantity: number | null;
    low_stock: boolean;
    is_default: boolean;
    attribute_values: VariantAttributeValue[];
    image: ProductImage | null;
    created_at: string;
    updated_at: string;
}

export interface ProductOption {
    slug: string;
    name: string;
    values: Array<{
        slug: string;
        value: string;
        color_hex: string | null;
    }>;
}

export interface ProductSpecification {
    id: number;
    attribute_id: number;
    value: string;
    slug: string;
    color_hex: string | null;
    sort_order: number;
    attribute: {
        id: number;
        name: string;
        slug: string;
        type: 'variant' | 'descriptive';
        unit: string | null;
        is_filterable: boolean;
        sort_order: number;
    } | null;
}

export interface RatingSummary {
    average: number | null;
    count: number;
    distribution: { 1: number; 2: number; 3: number; 4: number; 5: number };
}

export interface SeoBlock {
    meta_title: string;
    meta_description: string | null;
    canonical_url: string;
    og_image: string | null;
}

export interface ProductDetail extends ProductCard {
    sku: string | null;
    description: string | null;
    breadcrumbs: Array<{ slug: string; name: string }>;
    images: ProductImage[];
    variants: ProductVariant[];
    options: ProductOption[];
    specifications: ProductSpecification[];
    rating_summary: RatingSummary;
    seo: SeoBlock;
    weight: number | null;
    dimensions: unknown | null;
    published_at: string | null;
}

/* ------------------------------------------------------------------ */
/* Facets                                                              */
/* ------------------------------------------------------------------ */

export interface BrandFacet {
    slug: string;
    name: string;
    count: number;
}

export interface RatingBucket {
    stars: 1 | 2 | 3 | 4 | 5;
    count: number;
}

export interface AttributeFacetValue {
    slug: string;
    value: string;
    color_hex: string | null;
    count: number;
}

export interface AttributeFacet {
    slug: string;
    name: string;
    type: 'checkbox' | 'color' | 'range';
    unit: string | null;
    values: AttributeFacetValue[];
}

export interface ProductFacets {
    price: { min_cents: number | null; max_cents: number | null };
    brands: BrandFacet[];
    in_stock: number;
    rating: RatingBucket[];
    attributes: AttributeFacet[];
}

/* ------------------------------------------------------------------ */
/* Search                                                              */
/* ------------------------------------------------------------------ */

export interface SuggestionProduct {
    id: number;
    name: string;
    slug: string;
    image_url: string | null;
}

export interface SuggestionTaxonomy {
    kind: 'brand' | 'category';
    id: number;
    name: string;
    slug: string;
}

export interface Suggestions {
    products: SuggestionProduct[];
    taxonomy: SuggestionTaxonomy[];
    popular: string[];
}

export interface PopularTerm {
    term: string;
    searches_count: number;
}

export interface SearchHistoryEntry {
    id: number;
    term: string;
    search_count: number;
    last_searched_at: string;
}
