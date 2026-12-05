import type { PaginationMeta } from '@/types/api';

export interface HeadingBlock {
  type: 'heading';
  level: 2 | 3;
  text: string;
  id?: string;
}

export interface ParagraphBlock {
  type: 'paragraph';
  text: string;
}

export interface ListBlock {
  type: 'list';
  style: 'bullet' | 'ordered';
  items: string[];
}

export interface ImageBlock {
  type: 'image';
  url: string;
  alt: string;
  caption?: string;
}

export interface QuoteBlock {
  type: 'quote';
  text: string;
  author?: string;
}

export type ContentBlock =
  | HeadingBlock
  | ParagraphBlock
  | ListBlock
  | ImageBlock
  | QuoteBlock;

export interface RawContentBlockFields {
  type?: string;
  level?: number;
  text?: string;
  id?: string;
  style?: string;
  items?: string[];
  url?: string;
  alt?: string;
  caption?: string;
  author?: string;
  cite?: string;
}

export type RawContentBlock = ContentBlock & {
  data?: RawContentBlockFields;
  cite?: string;
};

export interface NormalizedContentBlock extends RawContentBlockFields {
  type: string;
}

/**
 * Normalize flat or `{ type, data }` wrapped blog blocks into a uniform shape.
 */
export function normalizeContentBlock(raw: ContentBlock | RawContentBlock): NormalizedContentBlock {
  const b = raw as RawContentBlock;
  const nested = b.data && typeof b.data === 'object' ? b.data : {};
  return {
    type: String(b.type || nested.type || ''),
    level: nested.level ?? ('level' in b ? b.level : undefined),
    text: nested.text ?? ('text' in b ? b.text : undefined),
    id: nested.id ?? ('id' in b ? b.id : undefined),
    style: nested.style ?? ('style' in b ? b.style : undefined),
    items: nested.items ?? ('items' in b ? b.items : undefined),
    url: nested.url ?? ('url' in b ? b.url : undefined),
    alt: nested.alt ?? ('alt' in b ? b.alt : undefined),
    caption: nested.caption ?? ('caption' in b ? b.caption : undefined),
    author: nested.author ?? nested.cite ?? ('author' in b ? b.author : undefined) ?? b.cite,
  };
}

export interface BlogCategory {
  id: number;
  name: string;
  slug: string;
  description?: string | null;
  posts_count?: number;
}

export interface BlogTag {
  id: number;
  name: string;
  slug: string;
  posts_count?: number;
}

export interface BlogPostAuthor {
  id?: number;
  name: string;
}

export interface BlogPostItem {
  id: number;
  title: string;
  slug: string;
  excerpt: string | null;
  featured_image: string | { url: string; alt?: string | null } | null;
  featured_image_alt: string | null;
  published_at: string | null;
  reading_minutes: number;
  comments_count: number;
  views_count?: number;
  status?: 'draft' | 'published' | 'archived';
  category: BlogCategory | null;
  tags: BlogTag[];
  author: BlogPostAuthor | string | null;
  meta_title?: string | null;
  meta_description?: string | null;
}

export function getBlogImageUrl(image: string | { url: string; alt?: string | null } | null | undefined): string | null {
  if (!image) return null;
  if (typeof image === 'string') return image;
  return image.url || null;
}

export interface SeoPayload {
  title: string;
  description: string | null;
  canonical: string;
  robots: string;
  og?: {
    type: string;
    title: string;
    description: string | null;
    image: string | null;
    url: string;
    site_name: string;
    locale: string;
  };
  twitter?: {
    card: string;
    title: string;
    description: string | null;
    image: string | null;
  };
  breadcrumbs?: Array<{ name: string; url: string }>;
  json_ld?: Array<Record<string, unknown>>;
  meta_title?: string;
  meta_description?: string | null;
  canonical_url?: string;
  og_image?: string | null;
}

export interface BlogPostDetail extends BlogPostItem {
  blocks: ContentBlock[];
  comments_enabled: boolean;
  seo?: SeoPayload;
}

export interface BlogComment {
  id: number;
  body: string;
  created_at: string;
  user: {
    name: string;
  };
  status?: 'pending' | 'approved' | 'rejected';
  rejection_reason?: string | null;
  post?: {
    id: number;
    title: string;
    slug: string;
  };
}

export interface BlogPostListResult {
  items: BlogPostItem[];
  meta: PaginationMeta;
}

export interface BlogCommentListResult {
  items: BlogComment[];
  meta: PaginationMeta;
}

export interface BlogListParams {
  category?: string;
  tag?: string;
  q?: string;
  page?: number;
  per_page?: number;
}
