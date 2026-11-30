import React, { useState } from 'react';
import { formatNumber } from '@/lib/formatters';

interface SerpPreviewProps {
  title: string;
  slug: string;
  description: string;
  siteName?: string;
  baseUrl?: string;
}

export const SerpPreview: React.FC<SerpPreviewProps> = ({
  title,
  slug,
  description,
  siteName = 'NovaTech Store',
  baseUrl = 'example.com',
}) => {
  const [device, setDevice] = useState<'desktop' | 'mobile'>('desktop');

  const displayTitle = title ? `${title} | ${siteName} Blog` : `Article Title | ${siteName} Blog`;
  const displaySlug = slug || 'post-slug';
  const displayUrl = `https://${baseUrl} > blog > ${displaySlug}`;
  const displayDesc = description || 'The page meta description will appear here as the search snippet in Google results...';

  const titleLength = displayTitle.length;
  const descLength = displayDesc.length;

  return (
    <div className="bg-white rounded-2xl border border-neutral-200/80 p-5 shadow-2xs">
      <div className="flex items-center justify-between mb-4 pb-3 border-b border-neutral-100">
        <div className="flex items-center gap-2">
          <svg className="size-4 text-brand-600" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
          </svg>
          <span className="font-bold text-neutral-900 text-sm">Google Search Preview (SERP)</span>
        </div>

        <div className="flex items-center gap-1 bg-neutral-100 p-1 rounded-xl text-xs font-medium">
          <button
            type="button"
            onClick={() => setDevice('desktop')}
            className={`px-3 py-1 rounded-lg transition-colors cursor-pointer ${
              device === 'desktop' ? 'bg-white text-neutral-900 shadow-2xs' : 'text-neutral-500 hover:text-neutral-900'
            }`}
          >
            Desktop
          </button>
          <button
            type="button"
            onClick={() => setDevice('mobile')}
            className={`px-3 py-1 rounded-lg transition-colors cursor-pointer ${
              device === 'mobile' ? 'bg-white text-neutral-900 shadow-2xs' : 'text-neutral-500 hover:text-neutral-900'
            }`}
          >
            Mobile
          </button>
        </div>
      </div>

      {/* Snippet Card */}
      <div
        dir="ltr"
        className={`p-4 rounded-xl border border-neutral-100 bg-neutral-50/50 font-sans text-start ${
          device === 'mobile' ? 'max-w-sm mx-auto' : 'w-full'
        }`}
      >
        <div className="flex items-center gap-2 mb-1.5 text-xs text-neutral-600 truncate">
          <div className="size-5 rounded-full bg-neutral-200 flex items-center justify-center text-neutral-600 text-2xs font-bold">
            G
          </div>
          <span className="truncate">{displayUrl}</span>
        </div>

        <h4 className="text-blue-700 hover:underline cursor-pointer text-base md:text-lg font-medium leading-snug mb-1 line-clamp-1">
          {displayTitle}
        </h4>

        <p className="text-neutral-600 text-xs md:text-sm leading-relaxed line-clamp-2">
          {displayDesc}
        </p>
      </div>

      {/* Character Counters and Advice */}
      <div className="grid grid-cols-2 gap-4 mt-4 pt-4 border-t border-neutral-100 text-xs">
        <div>
          <div className="flex justify-between items-center mb-1 text-neutral-600">
            <span>Title Length</span>
            <span className={titleLength > 65 ? 'text-amber-600 font-bold' : 'text-neutral-500'}>
              {formatNumber(titleLength)} / 70 chars
            </span>
          </div>
          <div className="w-full bg-neutral-100 h-1.5 rounded-full overflow-hidden">
            <div
              className={`h-full ${titleLength > 65 ? 'bg-amber-500' : 'bg-brand-500'}`}
              style={{ width: `${Math.min(100, (titleLength / 70) * 100)}%` }}
            />
          </div>
        </div>

        <div>
          <div className="flex justify-between items-center mb-1 text-neutral-600">
            <span>Description Length</span>
            <span className={descLength > 160 ? 'text-amber-600 font-bold' : 'text-neutral-500'}>
              {formatNumber(descLength)} / 160 chars
            </span>
          </div>
          <div className="w-full bg-neutral-100 h-1.5 rounded-full overflow-hidden">
            <div
              className={`h-full ${descLength > 160 ? 'bg-amber-500' : 'bg-brand-500'}`}
              style={{ width: `${Math.min(100, (descLength / 160) * 100)}%` }}
            />
          </div>
        </div>
      </div>
    </div>
  );
};
