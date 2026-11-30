/**
 * The search feature's shapes — the autocomplete's sections.
 *
 * The API's suggestion payload, not the listing's product type — a suggestion
 * is a thumbnail row, not a card, and the taxonomy hits are labelled by kind
 * so the UI can tell a category from a brand without a second request.
 */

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

// Admin Search Types
export interface SearchStatusData {
  health: 'available' | 'unavailable';
  version: string | null;
  error: string | null;
  stats: {
    databaseSize?: number;
    lastUpdate?: string;
    indexes?: Record<string, { numberOfDocuments: number; isIndexing: boolean }>;
  } | null;
  counts: {
    db_published_products: number;
    db_categories: number;
    db_brands: number;
    outbox_pending: number;
    outbox_parked: number;
  };
  engine: {
    configured: string;
    active: 'meilisearch' | 'database';
    meilisearch_enabled: boolean;
    circuit_breaker_open: boolean;
  };
}

export interface SearchRun {
  id: number;
  type: 'reindex' | 'verify' | 'repair';
  status: 'queued' | 'running' | 'succeeded' | 'failed' | 'cancelled';
  docs_total: number;
  docs_indexed: number;
  error: string | null;
  started_at: string | null;
  finished_at: string | null;
  meta: Record<string, unknown> | null;
  created_at: string;
}

export interface SearchSynonym {
  id: number;
  terms: string[];
  is_active: boolean;
  created_at: string;
  updated_at: string;
}

export interface SearchAnalyticsData {
  summary: {
    total_searches_30d: number;
    total_zero_results_30d: number;
    zero_results_rate_percent: number;
    unique_queries_count: number;
  };
  top_searches: Array<{
    id: number;
    term: string;
    normalized_term: string;
    searches_count: number;
    zero_results_count: number;
    last_searched_at: string;
  }>;
  zero_results: Array<{
    id: number;
    term: string;
    normalized_term: string;
    searches_count: number;
    zero_results_count: number;
    last_searched_at: string;
  }>;
  daily_trends: Array<{
    date: string;
    total_searches: number;
    total_zero_results: number;
  }>;
}
