import React from 'react';
import { resolveMediaUrl } from '@/lib/media';
import { normalizeContentBlock, type ContentBlock } from '../types';

interface ContentBlockRendererProps {
  blocks: ContentBlock[];
}

export const ContentBlockRenderer: React.FC<ContentBlockRendererProps> = ({ blocks }) => {
  if (!blocks || blocks.length === 0) {
    return null;
  }

  return (
    <div className="prose prose-neutral max-w-none text-neutral-800 leading-relaxed space-y-4">
      {blocks.map((rawBlock, idx) => {
        const block = normalizeContentBlock(rawBlock);

        switch (block.type) {
          case 'heading': {
            const level = Number(block.level ?? 2);
            const id = block.id;
            const text = block.text ?? '';

            if (level === 3) {
              return (
                <h3
                  key={idx}
                  id={id}
                  className="text-lg md:text-xl font-bold text-neutral-900 mt-6 mb-3 scroll-mt-24"
                >
                  {text}
                </h3>
              );
            }
            return (
              <h2
                key={idx}
                id={id}
                className="text-xl md:text-2xl font-bold text-neutral-900 mt-8 mb-4 scroll-mt-24"
              >
                {text}
              </h2>
            );
          }

          case 'paragraph': {
            const text = block.text ?? '';
            return (
              <p
                key={idx}
                className="text-neutral-700 leading-8 text-base md:text-lg mb-4 text-justify"
              >
                {text}
              </p>
            );
          }

          case 'list': {
            const style = block.style ?? 'bullet';
            const rawItems = block.items;
            const items = Array.isArray(rawItems) ? rawItems : [];

            if (style === 'ordered') {
              return (
                <ol
                  key={idx}
                  className="list-decimal list-inside space-y-2 mb-5 ps-4 text-neutral-700 leading-7"
                >
                  {items.map((item, itemIdx) => (
                    <li key={itemIdx}>{item}</li>
                  ))}
                </ol>
              );
            }
            return (
              <ul
                key={idx}
                className="list-disc list-inside space-y-2 mb-5 ps-4 text-neutral-700 leading-7"
              >
                {items.map((item, itemIdx) => (
                  <li key={itemIdx}>{item}</li>
                ))}
              </ul>
            );
          }

          case 'image': {
            const url = (block.url ?? '').trim();
            const isSafeImageUrl = (() => {
              if (!url) return false;
              if (url.startsWith('/') && !url.startsWith('//')) return true;
              try {
                const parsed = new URL(url);
                if (parsed.protocol === 'https:') return true;
                return parsed.protocol === 'http:' && (parsed.hostname === 'localhost' || parsed.hostname === '127.0.0.1');
              } catch {
                return false;
              }
            })();
            if (!isSafeImageUrl) return null;
            const alt = block.alt ?? '';
            const caption = block.caption;

            return (
              <figure key={idx} className="my-6">
                <img
                  src={resolveMediaUrl(url)}
                  alt={alt}
                  loading="lazy"
                  className="w-full rounded-2xl object-cover max-h-[500px] border border-neutral-100 shadow-sm"
                />
                {caption && (
                  <figcaption className="text-center text-sm text-neutral-500 mt-2">
                    {caption}
                  </figcaption>
                )}
              </figure>
            );
          }

          case 'quote': {
            const text = block.text ?? '';
            const author = block.author;

            return (
              <blockquote
                key={idx}
                className="my-6 border-s-4 border-brand-500 bg-brand-50/50 p-4 rounded-e-xl text-neutral-800"
              >
                <p className="text-base md:text-lg font-medium leading-7 mb-2">
                  “{text}”
                </p>
                {author && (
                  <cite className="block not-italic text-sm text-neutral-500">
                    — {author}
                  </cite>
                )}
              </blockquote>
            );
          }

          default:
            return null;
        }
      })}
    </div>
  );
};
