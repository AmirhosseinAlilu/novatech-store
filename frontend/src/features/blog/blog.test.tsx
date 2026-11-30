import { describe, expect, it } from 'vitest';
import { screen } from '@testing-library/react';
import { QueryClient } from '@tanstack/react-query';
import { renderWithProviders } from '@/test/utils';
import { authKeys } from '@/features/auth/queries';
import { ContentBlockRenderer } from './components/ContentBlockRenderer';
import { TableOfContents } from './components/TableOfContents';
import { BlogPostCard } from './components/BlogPostCard';
import { CommentForm } from './components/CommentForm';
import type { ContentBlock, BlogPostItem } from './types';

describe('Blog Feature Components', () => {
  it('renders content blocks with correct semantics and styling', () => {
    const blocks: ContentBlock[] = [
      { type: 'heading', level: 2, text: 'Second Section Title', id: 'section-2' },
      { type: 'paragraph', text: 'This is a sample paragraph inside the article body.' },
      { type: 'list', style: 'bullet', items: ['First item', 'Second item'] },
      { type: 'image', url: 'https://example.com/test.webp', alt: 'Sample image', caption: 'Image caption' },
      { type: 'quote', text: 'A memorable quote from the author', author: 'Steve Jobs' },
    ];

    renderWithProviders(<ContentBlockRenderer blocks={blocks} />);

    expect(screen.getByRole('heading', { level: 2, name: 'Second Section Title' })).toBeInTheDocument();
    expect(screen.getByText('This is a sample paragraph inside the article body.')).toBeInTheDocument();
    expect(screen.getByText('First item')).toBeInTheDocument();
    expect(screen.getByText('Second item')).toBeInTheDocument();
    expect(screen.getByAltText('Sample image')).toBeInTheDocument();
    expect(screen.getByText('Image caption')).toBeInTheDocument();
    expect(screen.getByText('“A memorable quote from the author”')).toBeInTheDocument();
    expect(screen.getByText('— Steve Jobs')).toBeInTheDocument();
  });

  it('blocks unsafe image block URL schemes in ContentBlockRenderer', () => {
    const unsafeBlocks: ContentBlock[] = [
      { type: 'image', url: 'javascript:alert(1)', alt: 'xss-js' },
      { type: 'image', url: 'data:image/svg+xml,<svg onload=alert(1)>', alt: 'xss-data' },
      { type: 'image', url: '//evil.example/payload.png', alt: 'proto-rel' },
      { type: 'image', url: 'http://insecure.example/photo.jpg', alt: 'http-ext' },
    ];

    renderWithProviders(<ContentBlockRenderer blocks={unsafeBlocks} />);

    expect(screen.queryByRole('img')).not.toBeInTheDocument();
  });

  it('allows relative and https image block URLs in ContentBlockRenderer', () => {
    const safeBlocks: ContentBlock[] = [
      { type: 'image', url: '/storage/blog/cover.webp', alt: 'relative-ok' },
      { type: 'image', url: 'https://cdn.example.com/blog/img.webp', alt: 'https-ok' },
    ];

    renderWithProviders(<ContentBlockRenderer blocks={safeBlocks} />);

    expect(screen.getByAltText('relative-ok')).toHaveAttribute('src', '/storage/blog/cover.webp');
    expect(screen.getByAltText('https-ok')).toHaveAttribute('src', 'https://cdn.example.com/blog/img.webp');
  });

  it('renders table of contents when at least 2 headings exist', () => {
    const blocks: ContentBlock[] = [
      { type: 'heading', level: 2, text: 'First Heading', id: 'heading-1' },
      { type: 'heading', level: 3, text: 'First Subheading', id: 'heading-1-1' },
    ];

    renderWithProviders(<TableOfContents blocks={blocks} />);

    expect(screen.getByRole('navigation', { name: 'Table of Contents' })).toBeInTheDocument();
    expect(screen.getByText('First Heading')).toBeInTheDocument();
    expect(screen.getByText('First Subheading')).toBeInTheDocument();
  });

  it('does not render table of contents when fewer than 2 headings exist', () => {
    const blocks: ContentBlock[] = [
      { type: 'heading', level: 2, text: 'Single Heading', id: 'heading-solo' },
    ];

    const { container } = renderWithProviders(<TableOfContents blocks={blocks} />);
    expect(container).toBeEmptyDOMElement();
  });

  it('renders blog post card with metadata and link', () => {
    const post: BlogPostItem = {
      id: 1,
      title: '2026 Laptop Buying Guide',
      slug: 'laptop-buying-guide',
      excerpt: 'Summary of the comprehensive laptop buying guide',
      featured_image: 'https://example.com/laptop.webp',
      featured_image_alt: 'Laptop photo',
      published_at: '2026-10-25T10:00:00Z',
      reading_minutes: 7,
      comments_count: 5,
      category: { id: 1, name: 'Buying Guides', slug: 'buying-guides' },
      tags: [],
      author: { name: 'Alex' },
    };

    renderWithProviders(<BlogPostCard post={post} />);

    expect(screen.getByRole('heading', { name: '2026 Laptop Buying Guide' })).toBeInTheDocument();
    expect(screen.getByText('Summary of the comprehensive laptop buying guide')).toBeInTheDocument();
    expect(screen.getByText('Buying Guides')).toBeInTheDocument();
    expect(screen.getByText(/7 min read/)).toBeInTheDocument();
    expect(screen.getByText('5')).toBeInTheDocument();
  });

  it('renders comment form guest prompt when unauthenticated', async () => {
    const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    queryClient.setQueryData(authKeys.me, null);

    renderWithProviders(<CommentForm postSlug="test-post" />, { queryClient });

    expect(
      await screen.findByText('Please sign in to your account to post a comment.'),
    ).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Sign In' })).toBeInTheDocument();
  });
});
