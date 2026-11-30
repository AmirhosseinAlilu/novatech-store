import { describe, it, expect, vi, beforeEach } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { MemoryRouter } from 'react-router';
import AdminSearchPage from './AdminSearchPage';
import { searchApi } from '@/features/search/api';

vi.mock('@/features/search/api', () => ({
  searchApi: {
    getStatus: vi.fn(),
    updateSettings: vi.fn(),
    resetCircuitBreaker: vi.fn(),
    triggerReindex: vi.fn(),
    triggerVerify: vi.fn(),
    getRuns: vi.fn(),
    getSynonyms: vi.fn(),
    createSynonym: vi.fn(),
    updateSynonym: vi.fn(),
    deleteSynonym: vi.fn(),
    previewSynonym: vi.fn(),
    getAnalytics: vi.fn(),
  },
}));

const createWrapper = () => {
  const queryClient = new QueryClient({
    defaultOptions: {
      queries: { retry: false },
    },
  });
  return ({ children }: { children: React.ReactNode }) => (
    <QueryClientProvider client={queryClient}>
      <MemoryRouter>{children}</MemoryRouter>
    </QueryClientProvider>
  );
};

describe('AdminSearchPage', () => {
  beforeEach(() => {
    vi.clearAllMocks();

    vi.mocked(searchApi.getStatus).mockResolvedValue({
      health: 'available',
      version: '1.12.0',
      error: null,
      stats: null,
      counts: {
        db_published_products: 250,
        db_categories: 14,
        db_brands: 20,
        outbox_pending: 0,
        outbox_parked: 0,
      },
      engine: {
        configured: 'meilisearch',
        active: 'meilisearch',
        meilisearch_enabled: true,
        circuit_breaker_open: false,
      },
    });

    vi.mocked(searchApi.getRuns).mockResolvedValue({
      data: [
        {
          id: 1,
          type: 'reindex',
          status: 'succeeded',
          docs_total: 250,
          docs_indexed: 250,
          error: null,
          started_at: '2026-10-29T10:00:00Z',
          finished_at: '2026-10-29T10:01:00Z',
          meta: null,
          created_at: '2026-10-29T10:00:00Z',
        },
      ],
      meta: { current_page: 1, last_page: 1, total: 1 },
    });

    vi.mocked(searchApi.getSynonyms).mockResolvedValue({
      data: [
        {
          id: 1,
          terms: ['smartphone', 'mobile', 'phone'],
          is_active: true,
          created_at: '2026-10-29T10:00:00Z',
          updated_at: '2026-10-29T10:00:00Z',
        },
      ],
      meta: { current_page: 1, last_page: 1, total: 1 },
    });

    vi.mocked(searchApi.getAnalytics).mockResolvedValue({
      summary: {
        total_searches_30d: 1200,
        total_zero_results_30d: 60,
        zero_results_rate_percent: 5,
        unique_queries_count: 320,
      },
      top_searches: [
        {
          id: 1,
          term: 'Samsung Galaxy Phone',
          normalized_term: 'samsung galaxy phone',
          searches_count: 150,
          zero_results_count: 0,
          last_searched_at: '2026-10-29T11:00:00Z',
        },
      ],
      zero_results: [
        {
          id: 2,
          term: 'PlayStation 5 Pro',
          normalized_term: 'playstation 5 pro',
          searches_count: 45,
          zero_results_count: 45,
          last_searched_at: '2026-10-29T11:00:00Z',
        },
      ],
      daily_trends: [],
    });
  });

  it('renders page header and tabs correctly', async () => {
    render(<AdminSearchPage />, { wrapper: createWrapper() });

    expect(await screen.findByText('Search Management (Meilisearch & Hybrid)')).toBeInTheDocument();
    expect(screen.getByText('Index Status & Operations')).toBeInTheDocument();
    expect(screen.getByText('Search Synonyms')).toBeInTheDocument();
    expect(screen.getByText('Search Analytics')).toBeInTheDocument();
  });

  it('renders engine health and counts on the status tab', async () => {
    render(<AdminSearchPage />, { wrapper: createWrapper() });

    expect(await screen.findByText('Healthy (Available)')).toBeInTheDocument();
    expect(screen.getByText('Meilisearch (Primary)')).toBeInTheDocument();
    expect(screen.getByText('Closed (Normal)')).toBeInTheDocument();
  });

  it('switches to synonyms tab and displays synonym groups', async () => {
    render(<AdminSearchPage />, { wrapper: createWrapper() });

    const synonymsTab = screen.getByText('Search Synonyms');
    fireEvent.click(synonymsTab);

    expect(await screen.findByText('Live Synonym Tester')).toBeInTheDocument();
    expect(await screen.findByText('smartphone')).toBeInTheDocument();
    expect(screen.getByText('mobile')).toBeInTheDocument();
  });

  it('switches to analytics tab and displays search metrics', async () => {
    render(<AdminSearchPage />, { wrapper: createWrapper() });

    const analyticsTab = screen.getByText('Search Analytics');
    fireEvent.click(analyticsTab);

    expect(await screen.findByText('Top Search Terms (Top 15)')).toBeInTheDocument();
    expect(screen.getByText('Samsung Galaxy Phone')).toBeInTheDocument();
    expect(screen.getByText('PlayStation 5 Pro')).toBeInTheDocument();
  });
});
