import { describe, expect, it } from 'vitest';
import { render, screen, fireEvent } from '@testing-library/react';
import { SmartImage } from './SmartImage';

describe('SmartImage', () => {
  it('renders loading overlay with spinner while image is loading', () => {
    render(<SmartImage src="https://example.com/test.jpg" alt="Test image" />);

    expect(screen.getByRole('status', { name: 'Loading...' })).toBeInTheDocument();
    const img = screen.getByAltText('Test image');
    expect(img).toHaveClass('opacity-0');
  });

  it('hides loading overlay and reveals image with opacity-100 on load', () => {
    render(<SmartImage src="https://example.com/test.jpg" alt="Test image" />);

    const img = screen.getByAltText('Test image');
    fireEvent.load(img);

    expect(screen.queryByRole('status')).not.toBeInTheDocument();
    expect(img).toHaveClass('opacity-100');
  });

  it('shows clean fallback icon on error without raw broken text', () => {
    render(<SmartImage src="https://example.com/broken.jpg" alt="Broken image" />);

    const img = screen.getByAltText('Broken image');
    fireEvent.error(img);

    expect(screen.queryByRole('status')).not.toBeInTheDocument();
    expect(screen.getByRole('img', { name: 'Broken image' })).toBeInTheDocument();
  });

  it('immediately renders without loading overlay if image is already cached', () => {
    const cachedUrl = 'https://example.com/already-cached.jpg';
    const { unmount } = render(<SmartImage src={cachedUrl} alt="Cached image" />);

    // Trigger initial load so it enters the cache
    const firstImg = screen.getByAltText('Cached image');
    fireEvent.load(firstImg);
    unmount();

    // Re-mount: should immediately be loaded without any loading status overlay
    render(<SmartImage src={cachedUrl} alt="Re-cached image" />);
    expect(screen.queryByRole('status')).not.toBeInTheDocument();
    const secondImg = screen.getByAltText('Re-cached image');
    expect(secondImg).toHaveClass('opacity-100');
  });
});
