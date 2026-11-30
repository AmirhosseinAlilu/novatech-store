# Blog API Specification (Phase 13)

Base URL: `/api/v1`  
Envelope: Standard API Envelope `{ "success": true, "data": ..., "meta": ... }`  
Authentication: Laravel Sanctum Bearer Token (for authenticated and admin endpoints)  
Skills Applied: `rest-api-expert`

---

## 1. Public Blog Endpoints

### 1.1 List Blog Posts
- **Method & Path**: `GET /api/v1/blog/posts`
- **Description**: Returns paginated published blog posts ordered by `published_at DESC, id DESC`.
- **Query Parameters**:
  - `category` (string, optional): Filter by category slug.
  - `tag` (string, optional): Filter by tag slug.
  - `q` (string, optional): Search query matched against title and excerpt.
  - `page` (integer, default: 1): Page number.
  - `per_page` (integer, default: 12, max: 50): Number of items per page.
- **Response (200 OK)**:
  ```json
  {
    "success": true,
    "data": [
      {
        "id": 10,
        "title": "Developer Laptop Buying Guide 2026",
        "slug": "laptop-buying-guide-2026",
        "excerpt": "A comprehensive guide to the hardware specifications you need...",
        "featured_image": "http://localhost:8000/storage/blog/featured.webp",
        "featured_image_alt": "Laptop on a developer desk",
        "published_at": "2026-10-25T14:00:00.000000Z",
        "reading_minutes": 5,
        "comments_count": 8,
        "category": {
          "id": 2,
          "name": "Buying Guides",
          "slug": "buying-guide"
        },
        "tags": [
          { "id": 5, "name": "Laptop", "slug": "laptop" }
        ],
        "author": {
          "id": 1,
          "name": "Alex"
        }
      }
    ],
    "meta": {
      "current_page": 1,
      "last_page": 4,
      "per_page": 12,
      "total": 42
    }
  }
  ```

### 1.2 Get Blog Post Detail
- **Method & Path**: `GET /api/v1/blog/posts/{slug}`
- **Description**: Returns complete details of a published blog post, including structured blocks and SEO metadata.
- **Response (200 OK)**:
  ```json
  {
    "success": true,
    "data": {
      "id": 10,
      "title": "Developer Laptop Buying Guide 2026",
      "slug": "laptop-buying-guide-2026",
      "excerpt": "...",
      "featured_image": "...",
      "featured_image_alt": "...",
      "published_at": "2026-10-25T14:00:00.000000Z",
      "reading_minutes": 5,
      "comments_count": 8,
      "comments_enabled": true,
      "category": { ... },
      "tags": [ ... ],
      "author": { ... },
      "blocks": [
        {
          "type": "heading",
          "level": 2,
          "text": "Key CPU Selection Criteria",
          "id": "cpu-criteria"
        },
        {
          "type": "paragraph",
          "text": "For modern software engineering workflows, at least a 6-core processor is recommended..."
        },
        {
          "type": "quote",
          "text": "Good hardware is a direct investment in daily productivity.",
          "author": "Linus Torvalds"
        }
      ],
      "seo": {
        "title": "Developer Laptop Buying Guide 2026 | NovaTech Store",
        "description": "A comprehensive guide to the hardware specifications you need...",
        "canonical": "http://localhost:5173/blog/laptop-buying-guide-2026",
        "robots": "index,follow",
        "og": { ... },
        "twitter": { ... },
        "breadcrumbs": [ ... ],
        "json_ld": [ ... ]
      }
    }
  }
  ```
- **Error (404 Not Found)**: If slug does not exist or status is not published.

### 1.3 List Blog Categories & Tags
- `GET /api/v1/blog/categories` -> Returns active categories with `posts_count`.
- `GET /api/v1/blog/tags` -> Returns tags with `posts_count`.

### 1.4 Post Comments
- **Method & Path**: `GET /api/v1/blog/posts/{slug}/comments`
- **Description**: Returns paginated approved comments for the post.
- **Create Comment**:
  - `POST /api/v1/blog/posts/{slug}/comments`
  - Auth: Required (Customer)
  - Rate limit: 5 submissions per minute.
  - Body: `{ "body": "Comment body (max 1000 characters)" }`
  - Response: `201 Created` with comment object (`status: pending`).

---

## 2. Customer Account Endpoints

### 2.1 My Comments
- `GET /api/v1/account/comments`
- Auth: Required (`auth:sanctum`)
- Returns the authenticated user's comments across blog posts with current status (`pending`, `approved`, `rejected`) and rejection reason if rejected.
- `DELETE /api/v1/account/comments/{id}` -> Soft-deletes user's own comment.

---

## 3. Admin Endpoints (`/api/v1/admin/blog/...`)

Permission: `blog.manage` (Admin, Manager, Content Manager)

### 3.1 Posts Management
- `GET /api/v1/admin/blog/posts` (Filter by `status`, `category_id`, `tag_id`, `q`, `page`)
- `POST /api/v1/admin/blog/posts` (Create post with validated `blocks`)
- `GET /api/v1/admin/blog/posts/{id}` (Get draft/published post)
- `PUT /api/v1/admin/blog/posts/{id}` (Update post; records slug redirect if slug changes)
- `DELETE /api/v1/admin/blog/posts/{id}` (Soft delete)
- `POST /api/v1/admin/blog/posts/{id}/restore`
- `POST /api/v1/admin/blog/posts/{id}/publish`
- `POST /api/v1/admin/blog/posts/{id}/unpublish`
- `POST /api/v1/admin/blog/posts/{id}/featured-image` (Multipart `image` upload processed by `ImageProcessor` blog profile: WebP, max side 1600, strip EXIF)

### 3.2 Category & Tag Management
- `POST /api/v1/admin/blog/categories`
- `PUT /api/v1/admin/blog/categories/{id}`
- `DELETE /api/v1/admin/blog/categories/{id}` (Returns `409 Conflict` if category contains posts)
- `POST /api/v1/admin/blog/tags`
- `PUT /api/v1/admin/blog/tags/{id}`
- `DELETE /api/v1/admin/blog/tags/{id}`

### 3.3 Comment Moderation (`/api/v1/admin/comments`)
Permission: `comments.moderate`
- `GET /api/v1/admin/comments?status={pending|approved|rejected|all}`
- `POST /api/v1/admin/comments/{id}/approve`
- `POST /api/v1/admin/comments/{id}/reject` (Body: `{ "reason": "..." }`)
- `DELETE /api/v1/admin/comments/{id}`
- `POST /api/v1/admin/comments/bulk` (Body: `{ "action": "approve"|"reject"|"delete", "ids": [1, 2], "reason": "..." }`)
