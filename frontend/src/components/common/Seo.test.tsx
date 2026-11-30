import { describe, expect, it, beforeEach } from 'vitest';
import { render } from '@testing-library/react';
import { Seo } from './Seo';

describe('Seo Component', () => {
  beforeEach(() => {
    // Clear head
    document.head.innerHTML = '';
  });

  it('updates document.title and renders basic meta tags', () => {
    render(
      <Seo
        title="Test Page"
        description="Test page meta description"
        canonical="http://localhost:5173/test"
        robots="index,follow"
      />,
    );

    expect(document.title).toContain('Test Page');
    const canonicalLink = document.querySelector('link[rel="canonical"]');
    expect(canonicalLink).toHaveAttribute('href', 'http://localhost:5173/test');

    const descMeta = document.querySelector('meta[name="description"]');
    expect(descMeta).toHaveAttribute('content', 'Test page meta description');

    const robotsMeta = document.querySelector('meta[name="robots"]');
    expect(robotsMeta).toHaveAttribute('content', 'index,follow');
  });

  it('removes server-rendered [data-seo-ssr] elements on mount', () => {
    // Simulate server-injected SSR tags
    const ssrMeta = document.createElement('meta');
    ssrMeta.setAttribute('name', 'description');
    ssrMeta.setAttribute('content', 'SSR Old Description');
    ssrMeta.setAttribute('data-seo-ssr', '1');
    document.head.appendChild(ssrMeta);

    expect(document.querySelector('[data-seo-ssr]')).not.toBeNull();

    render(<Seo title="New Page" />);

    expect(document.querySelector('[data-seo-ssr]')).toBeNull();
  });

  it('injects JSON-LD script tag into head and removes on unmount', () => {
    const jsonLd = [
      {
        '@context': 'https://schema.org',
        '@type': 'Product',
        name: 'Test Smartphone',
      },
    ];

    const { unmount } = render(<Seo title="Product" jsonLd={jsonLd} />);

    const script = document.getElementById('client-seo-jsonld');
    expect(script).not.toBeNull();
    expect(script?.textContent).toContain('Test Smartphone');

    unmount();
    expect(document.getElementById('client-seo-jsonld')).toBeNull();
  });
});
