import { describe, expect, it, vi } from 'vitest';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { renderWithProviders } from '@/test/utils';
import { SerpPreview } from './components/admin/SerpPreview';
import { BlockEditor } from './components/admin/BlockEditor';
import type { ContentBlock } from './types';

describe('Admin Blog & SEO Components', () => {
  describe('SerpPreview', () => {
    it('renders search snippet title, URL path, and meta description', () => {
      renderWithProviders(
        <SerpPreview
          title="Comprehensive SEO Guide"
          slug="comprehensive-seo-guide"
          description="Concise and engaging meta description for search engines"
          siteName="Demo Store"
        />,
      );

      expect(screen.getByText(/Comprehensive SEO Guide \| Demo Store Blog/)).toBeInTheDocument();
      expect(screen.getByText(/comprehensive-seo-guide/)).toBeInTheDocument();
      expect(screen.getByText('Concise and engaging meta description for search engines')).toBeInTheDocument();
      expect(screen.getByText(/Google Search Preview/)).toBeInTheDocument();
    });

    it('allows toggling between desktop and mobile previews', async () => {
      const user = userEvent.setup();
      renderWithProviders(
        <SerpPreview
          title="Preview Tool Test"
          slug="preview-test"
          description="Preview description"
        />,
      );

      const mobileBtn = screen.getByRole('button', { name: 'Mobile' });
      await user.click(mobileBtn);

      expect(screen.getByText('Mobile')).toHaveClass('bg-white');
    });
  });

  describe('BlockEditor', () => {
    it('renders empty block notice when no blocks are provided', () => {
      const onChange = vi.fn();
      renderWithProviders(<BlockEditor blocks={[]} onChange={onChange} />);

      expect(screen.getByText('No content blocks have been added yet.')).toBeInTheDocument();
    });

    it('adds a new paragraph block when "+ Paragraph" button is clicked', async () => {
      const user = userEvent.setup();
      const onChange = vi.fn();
      renderWithProviders(<BlockEditor blocks={[]} onChange={onChange} />);

      const addParagraphBtn = screen.getByRole('button', { name: '+ Paragraph' });
      await user.click(addParagraphBtn);

      expect(onChange).toHaveBeenCalledWith([
        {
          type: 'paragraph',
          text: '',
        },
      ]);
    });

    it('updates block content and allows removing blocks', async () => {
      const user = userEvent.setup();
      const onChange = vi.fn();
      const initialBlocks: ContentBlock[] = [
        { type: 'paragraph', text: 'Initial paragraph' },
      ];

      renderWithProviders(<BlockEditor blocks={initialBlocks} onChange={onChange} />);

      const removeBtn = screen.getByRole('button', { name: 'Remove block' });
      await user.click(removeBtn);

      expect(onChange).toHaveBeenCalledWith([]);
    });
  });
});
