/**
 * TypeScript Contracts: Blog & SEO System (Phase 13)
 *
 * Single source of truth for Blog models, content blocks, moderation queues,
 * and Schema.org structured data payloads.
 */

export interface PaginationMeta {
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
}

export type BlockType = 'heading' | 'paragraph' | 'list' | 'image' | 'quote';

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

export type BlogPostStatus = 'draft' | 'published' | 'archived';

export interface BlogPostItem {
  id: number;
  title: string;
  slug: string;
  excerpt: string | null;
  featured_image: string | null;
  featured_image_alt: string | null;
  published_at: string | null;
  reading_minutes: number;
  comments_count: number;
  views_count?: number;
  status?: BlogPostStatus;
  category: BlogCategory | null;
  tags: BlogTag[];
  author: BlogPostAuthor | null;
  meta_title?: string | null;
  meta_description?: string | null;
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

export type CommentStatus = 'pending' | 'approved' | 'rejected';

export interface BlogComment {
  id: number;
  body: string;
  created_at: string;
  user: {
    name: string;
  };
  status?: CommentStatus;
  rejection_reason?: string | null;
  post?: {
    id: number;
    title: string;
    slug: string;
  };
}

export interface AdminRedirectItem {
  id: number;
  from_path: string;
  to_path: string;
  status_code: number;
  created_at: string;
}
