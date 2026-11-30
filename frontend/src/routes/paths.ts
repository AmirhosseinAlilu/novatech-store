/**
 * The one place a route path lives.
 *
 * A link is `to={paths.product(slug)}`, never a string literal — a path change
 * in one place is a link change everywhere, and a typo is a compile error
 * instead of a 404.
 */

export const paths = {
  home: () => '/',
  products: () => '/products',
  product: (slug: string) => `/products/${slug}`,
  category: (slug: string) => `/category/${slug}`,
  search: () => '/search',

  cart: () => '/cart',
  checkout: () => '/checkout',
  checkoutShipping: () => '/checkout/shipping',
  checkoutReview: () => '/checkout/review',
  checkoutResult: (orderNumber: string) => `/checkout/result/${orderNumber}`,
  paymentMock: (authority: string) =>
    import.meta.env.DEV || import.meta.env.VITE_ENABLE_MOCK_PAYMENT === 'true' || import.meta.env.MODE === 'e2e'
      ? `/payment/mock/${authority}`
      : '/',
  orders: () => '/orders',
  order: (id: number | string) => `/orders/${id}`,
  wishlist: () => '/wishlist',
  compare: () => '/compare',

  account: () => '/account',
  accountOrders: () => '/account/orders',
  accountReviews: () => '/account/reviews',
  accountQuestions: () => '/account/questions',
  accountAddresses: () => '/account/addresses',
  accountNotifications: () => '/account/notifications',
  accountPreferences: () => '/account/preferences',
  accountSecurity: () => '/account/security',
  accountComments: () => '/account/comments',
  accountReturns: () => '/account/returns',
  accountReturnDetail: (number: string) => `/account/returns/${number}`,
  accountReturnReceipt: (number: string) => `/account/returns/${number}/receipt`,
  accountProfile: () => '/account/profile',

  unsubscribe: (token: string) => `/unsubscribe/${token}`,

  blog: () => '/blog',
  blogPost: (slug: string) => `/blog/${slug}`,
  blogCategory: (slug: string) => `/blog/category/${slug}`,
  blogTag: (slug: string) => `/blog/tag/${slug}`,

  orderDetail: (number: string) => `/orders/${number}`,
  orderInvoice: (number: string) => `/orders/${number}/invoice`,
  orderReturn: (number: string) => `/orders/${number}/return`,

  login: () => '/login',
  register: () => '/register',
  forgotPassword: () => '/forgot-password',

  admin: () => '/admin',
  adminProducts: () => '/admin/products',
  adminOrders: () => '/admin/orders',
  adminReturns: () => '/admin/returns',
  adminReturnDetail: (number: string) => `/admin/returns/${number}`,
  adminRefunds: () => '/admin/refunds',
  adminUsers: () => '/admin/users',
  adminBlogPosts: () => '/admin/blog/posts',
  adminBlogPostEdit: (id: number | string) => `/admin/blog/posts/${id}`,
  adminBlogPostCreate: () => '/admin/blog/posts/create',
  adminBlogCategories: () => '/admin/blog/categories',
  adminBlogTags: () => '/admin/blog/tags',
  adminComments: () => '/admin/comments',
  adminSeoRedirects: () => '/admin/seo/redirects',
  adminIntegrations: () => '/admin/integrations',
  adminDrafts: () => '/admin/drafts',
  adminMessaging: () => '/admin/messaging',
  adminSearch: () => '/admin/search',
} as const;
