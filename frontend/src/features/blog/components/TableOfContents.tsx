import React from 'react';
import type { ContentBlock } from '../types';

interface TableOfContentsProps {
  blocks: ContentBlock[];
}

export const TableOfContents: React.FC<TableOfContentsProps> = ({ blocks }) => {
  const headings = blocks
    .map((b: any) => {
      const data = b.data && typeof b.data === 'object' ? b.data : b;
      return {
        id: (data.id || b.id || '') as string,
        text: (data.text || b.text || '') as string,
        level: Number(data.level ?? b.level ?? 2) as 2 | 3,
        type: b.type || data.type,
      };
    })
    .filter((h) => h.type === 'heading' && Boolean(h.id && h.text));

  if (headings.length < 2) {
    return null;
  }

  const handleScroll = (e: React.MouseEvent<HTMLAnchorElement>, id: string) => {
    e.preventDefault();
    const target = document.getElementById(id);
    if (target) {
      target.scrollIntoView({ behavior: 'smooth' });
      window.history.pushState(null, '', `#${id}`);
    }
  };

  return (
    <nav
      aria-label="Table of Contents"
      className="bg-neutral-50 border border-neutral-200/80 rounded-2xl p-5 mb-8"
    >
      <div className="flex items-center gap-2 mb-4 font-bold text-neutral-900 text-sm">
        <svg
          className="size-4 text-brand-600"
          fill="none"
          viewBox="0 0 24 24"
          stroke="currentColor"
        >
          <path
            strokeLinecap="round"
            strokeLinejoin="round"
            strokeWidth={2}
            d="M4 6h16M4 12h16M4 18h7"
          />
        </svg>
        <span>Table of Contents</span>
      </div>
      <ul className="space-y-2 text-sm">
        {headings.map((h, i) => (
          <li
            key={i}
            className={h.level === 3 ? 'ps-4 text-neutral-600' : 'font-medium text-neutral-800'}
          >
            <a
              href={`#${h.id}`}
              onClick={(e) => handleScroll(e, h.id!)}
              className="hover:text-brand-600 transition-colors block py-0.5"
            >
              {h.text}
            </a>
          </li>
        ))}
      </ul>
    </nav>
  );
};
