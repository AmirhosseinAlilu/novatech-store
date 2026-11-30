/**
 * The reviews + Q&A API shapes — Phase 11.
 *
 * All numbers come from the server — the frontend renders the API's
 * approved reviews and its computed summary, never recomputes.
 */

export interface ReviewImage {
  url: string;
  thumb_url: string;
  width: number;
  height: number;
}

export interface ReviewAuthor {
  display_name: string;
}

export interface Review {
  id: number;
  rating: number;
  title: string | null;
  body: string;
  is_verified_purchase: boolean;
  author: ReviewAuthor;
  images: ReviewImage[];
  created_at: string;
}

export interface ReviewSummary {
  average: number | null;
  count: number;
  distribution: Record<string, number>;
  verified_count: number;
  with_images_count: number;
}

export interface ReviewListResult {
  items: Review[];
  meta: {
    current_page: number;
    per_page: number;
    total: number;
    last_page: number;
    summary: ReviewSummary;
  };
}

export interface ReviewEligibility {
  can_review: boolean;
  reason: 'not_authenticated' | 'product_unavailable' | 'already_reviewed' | 'not_purchased' | 'ok' | string;
  my_review: OwnReview | null;
  limits: {
    title_max: number;
    body_min: number;
    body_max: number;
    max_images: number;
    max_image_kb: number;
  };
}

export interface OwnReview {
  id: number;
  rating: number;
  title: string | null;
  body: string;
  is_verified_purchase: boolean;
  status: 'pending' | 'approved' | 'rejected';
  moderation_reason: { code: string; label: string } | null;
  revision: number;
  product: { name: string; slug: string; image: string | null };
  images: ReviewImage[];
  created_at: string;
  updated_at: string;
}

export interface Question {
  id: number;
  body: string;
  author: { display_name: string };
  created_at: string;
  answers: Array<{
    id: number;
    body: string;
    answered_by: 'store';
    created_at: string;
  }>;
}

export interface QuestionListResult {
  items: Question[];
  meta: {
    current_page: number;
    per_page: number;
    total: number;
    last_page: number;
    limits: { body_min: number; body_max: number };
  };
}

export interface OwnQuestion {
  id: number;
  body: string;
  status: 'pending' | 'approved' | 'rejected';
  moderation_reason: { code: string; label: string } | null;
  product: { name: string; slug: string; image: string | null };
  answered: boolean;
  answers: Array<{ id: number; body: string; answered_by: 'store'; created_at: string }>;
  created_at: string;
  updated_at: string;
}
