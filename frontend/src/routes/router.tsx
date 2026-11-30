import { createBrowserRouter } from 'react-router';
import { lazy, Suspense } from 'react';
import { RootLayout } from '@/layouts/RootLayout';
import { CheckoutLayout } from '@/layouts/CheckoutLayout';
import { InvoiceLayout } from '@/layouts/InvoiceLayout';
import { AccountLayout } from '@/layouts/AccountLayout';
import { AdminLayout } from '@/layouts/AdminLayout';
import { RequireAuth, RequireGuest, RequirePermission } from './guards';
import { paths } from './paths';
import { Spinner } from '@/components/ui/Spinner';
import { Container } from '@/components/layout/Container';
import { NotFoundPage } from '@/pages/errors/NotFoundPage';
import { ForbiddenPage } from '@/pages/errors/ForbiddenPage';
import { ErrorPage } from '@/pages/errors/ErrorPage';
import { ComingSoonPage } from '@/pages/ComingSoonPage';

/**
 * The route table.
 *
 * Every route in the app lives here, and every page is lazy-loaded so the
 * first paint carries only what the landing page needs — the storefront's
 * shell, its own page, and nothing else. The `paths` constants are the
 * single source of truth for the URLs; a page's `path` prop is a string only
 * here, never a literal in a component.
 *
 * The `errorElement` on each layout route is the catch — a page that throws
 * lands on the ErrorPage rather than a white screen, and the layout keeps
 * its chrome so the user still has somewhere to go.
 */

function withSuspense(element: React.ReactNode) {
  return (
    <Suspense
      fallback={
        <Container className="flex items-center justify-center py-24">
          <Spinner className="size-8 text-brand-600" />
        </Container>
      }
    >
      {element}
    </Suspense>
  );
}

const HomePage = lazy(() => import('@/pages/HomePage'));
const LoginPage = lazy(() => import('@/pages/auth/LoginPage'));
const ProductsPage = lazy(() => import('@/pages/ProductsPage'));
const ProductDetailPage = lazy(() => import('@/pages/ProductDetailPage'));
const CategoryPage = lazy(() => import('@/pages/CategoryPage'));
const SearchPage = lazy(() => import('@/pages/SearchPage'));
const CartPage = lazy(() => import('@/pages/CartPage'));
const AddressStepPage = lazy(() => import('@/pages/checkout/AddressStepPage'));
const ShippingStepPage = lazy(() => import('@/pages/checkout/ShippingStepPage'));
const ReviewStepPage = lazy(() => import('@/pages/checkout/ReviewStepPage'));
const OrderResultPage = lazy(() => import('@/pages/checkout/OrderResultPage'));
const AddressesPage = lazy(() => import('@/pages/account/AddressesPage'));
const NotificationsPage = lazy(() => import('@/pages/account/NotificationsPage'));
const ReviewsPage = lazy(() => import('@/pages/account/ReviewsPage'));
const AccountQuestionsPage = lazy(() => import('@/pages/account/QuestionsPage'));
const OrdersPage = lazy(() => import('@/pages/orders/OrdersPage'));
const OrderDetailPage = lazy(() => import('@/pages/orders/OrderDetailPage'));
const InvoicePage = lazy(() => import('@/pages/orders/InvoicePage'));
const WishlistPage = lazy(() => import('@/pages/WishlistPage'));
const ComparePage = lazy(() => import('@/pages/ComparePage'));
const BlogListPage = lazy(() => import('@/features/blog/pages/BlogListPage'));
const BlogPostPage = lazy(() => import('@/features/blog/pages/BlogPostPage'));
const AccountCommentsPage = lazy(() => import('@/features/blog/pages/AccountCommentsPage'));
const AdminBlogPostsPage = lazy(() => import('@/features/blog/pages/admin/AdminBlogPostsPage'));
const AdminBlogPostEditPage = lazy(() => import('@/features/blog/pages/admin/AdminBlogPostEditPage'));
const AdminBlogCategoriesPage = lazy(() => import('@/features/blog/pages/admin/AdminBlogCategoriesPage'));
const AdminCommentsPage = lazy(() => import('@/features/blog/pages/admin/AdminCommentsPage'));
const AdminSeoRedirectsPage = lazy(() => import('@/features/blog/pages/admin/AdminSeoRedirectsPage'));
const AdminIntegrationsPage = lazy(() => import('@/features/integrations/pages/AdminIntegrationsPage'));
const AdminDraftsPage = lazy(() => import('@/features/integrations/pages/AdminDraftsPage'));
const PreferencesPage = lazy(() => import('@/pages/account/PreferencesPage'));
const SecurityPage = lazy(() => import('@/pages/account/SecurityPage'));
const UnsubscribePage = lazy(() => import('@/pages/UnsubscribePage'));
const AdminMessagingPage = lazy(() => import('@/pages/admin/AdminMessagingPage'));
const ReturnWizardPage = lazy(() => import('@/pages/orders/ReturnWizardPage'));
const AccountReturnsPage = lazy(() => import('@/pages/account/AccountReturnsPage'));
const ReturnDetailPage = lazy(() => import('@/pages/account/ReturnDetailPage'));
const ReturnReceiptPage = lazy(() => import('@/pages/account/ReturnReceiptPage'));
const AccountDashboardPage = lazy(() => import('@/pages/account/AccountDashboardPage'));
const AccountProfilePage = lazy(() => import('@/pages/account/AccountProfilePage'));
const AdminReturnsPage = lazy(() => import('@/pages/admin/AdminReturnsPage'));
const AdminReturnDetailPage = lazy(() => import('@/pages/admin/AdminReturnDetailPage'));
const AdminRefundsPage = lazy(() => import('@/pages/admin/AdminRefundsPage'));
const AdminSearchPage = lazy(() => import('@/pages/admin/AdminSearchPage'));
const AdminDashboardPage = lazy(() => import('@/pages/admin/AdminDashboardPage'));
const AdminProductsPage = lazy(() => import('@/pages/admin/AdminProductsPage'));
const AdminOrdersPage = lazy(() => import('@/pages/admin/AdminOrdersPage'));
const AdminUsersPage = lazy(() => import('@/pages/admin/AdminUsersPage'));

const comingSoon = (title: string, phase: string, description?: string) =>
  withSuspense(<ComingSoonPage title={title} phase={phase} description={description} />);

export const router = createBrowserRouter([
  {
    element: <RootLayout />,
    errorElement: <ErrorPage />,
    children: [
      { path: paths.home(), element: withSuspense(<HomePage />) },
      { path: paths.products(), element: withSuspense(<ProductsPage />) },
      { path: paths.product(':slug'), element: withSuspense(<ProductDetailPage />) },
      { path: paths.category(':slug'), element: withSuspense(<CategoryPage />) },
      { path: paths.search(), element: withSuspense(<SearchPage />) },
      { path: paths.cart(), element: withSuspense(<CartPage />) },
      {
        path: paths.checkout(),
        element: withSuspense(
          <RequireAuth>
            <CheckoutLayout />
          </RequireAuth>,
        ),
        children: [
          { index: true, element: withSuspense(<AddressStepPage />) },
          { path: 'shipping', element: withSuspense(<ShippingStepPage />) },
          { path: 'review', element: withSuspense(<ReviewStepPage />) },
        ],
      },
      {
        path: '/checkout/result/:orderNumber',
        element: withSuspense(
          <RequireAuth>
            <OrderResultPage />
          </RequireAuth>
        ),
      },
      {
        path: paths.orders(),
        element: withSuspense(
          <RequireAuth>
            <OrdersPage />
          </RequireAuth>,
        ),
      },
      {
        path: paths.order(':orderNumber'),
        element: withSuspense(
          <RequireAuth>
            <OrderDetailPage />
          </RequireAuth>,
        ),
      },
      {
        path: paths.orderReturn(':number'),
        element: withSuspense(
          <RequireAuth>
            <ReturnWizardPage />
          </RequireAuth>,
        ),
      },
      {
        path: paths.accountReturnReceipt(':number'),
        element: withSuspense(
          <RequireAuth>
            <ReturnReceiptPage />
          </RequireAuth>,
        ),
      },
      { path: paths.wishlist(), element: withSuspense(<RequireAuth><WishlistPage /></RequireAuth>) },
      { path: paths.compare(), element: withSuspense(<ComparePage />) },
      { path: paths.blog(), element: withSuspense(<BlogListPage />) },
      { path: paths.blogCategory(':slug'), element: withSuspense(<BlogListPage />) },
      { path: paths.blogTag(':slug'), element: withSuspense(<BlogListPage />) },
      { path: paths.blogPost(':slug'), element: withSuspense(<BlogPostPage />) },
      { path: paths.unsubscribe(':token'), element: withSuspense(<UnsubscribePage />) },
      { path: '/403', element: <ForbiddenPage /> },
      { path: '*', element: <NotFoundPage /> },
    ],
  },
  {
    element: <RootLayout />,
    errorElement: <ErrorPage />,
    children: [
      {
        path: paths.login(),
        element: withSuspense(
          <RequireGuest>
            <LoginPage />
          </RequireGuest>,
        ),
      },
      {
        path: paths.register(),
        element: withSuspense(
          <RequireGuest>
            <LoginPage />
          </RequireGuest>,
        ),
      },
      {
        path: paths.forgotPassword(),
        element: comingSoon('Password Recovery', '7', 'Reset Password'),
      },
    ],
  },
  {
    // The invoice lives outside RootLayout's chrome — a printable document
    // must not carry the storefront's header, footer or bottom nav.
    element: (
      <RequireAuth>
        <InvoiceLayout />
      </RequireAuth>
    ),
    errorElement: <ErrorPage />,
    children: [
      {
        path: '/orders/:orderNumber/invoice',
        element: withSuspense(<InvoicePage />),
      },
    ],
  },
  {
    element: (
      <RequireAuth>
        <AccountLayout />
      </RequireAuth>
    ),
    errorElement: <ErrorPage />,
    children: [
      { path: paths.account(), element: withSuspense(<AccountDashboardPage />) },
      { path: paths.accountOrders(), element: withSuspense(<OrdersPage />) },
      { path: paths.accountReviews(), element: withSuspense(<ReviewsPage />) },
      { path: paths.accountQuestions(), element: withSuspense(<AccountQuestionsPage />) },
      { path: paths.accountComments(), element: withSuspense(<AccountCommentsPage />) },
      { path: paths.accountAddresses(), element: withSuspense(<AddressesPage />) },
      { path: paths.accountNotifications(), element: withSuspense(<NotificationsPage />) },
      { path: paths.accountPreferences(), element: withSuspense(<PreferencesPage />) },
      { path: paths.accountSecurity(), element: withSuspense(<SecurityPage />) },
      { path: paths.accountReturns(), element: withSuspense(<AccountReturnsPage />) },
      { path: paths.accountReturnDetail(':number'), element: withSuspense(<ReturnDetailPage />) },
      { path: paths.accountProfile(), element: withSuspense(<AccountProfilePage />) },
    ],
  },
  {
    element: (
      <RequireAuth>
        <AdminLayout />
      </RequireAuth>
    ),
    errorElement: <ErrorPage />,
    children: [
      {
        path: paths.admin(),
        element: withSuspense(
          <RequirePermission permission="dashboard.view">
            <AdminDashboardPage />
          </RequirePermission>,
        ),
      },
      {
        path: paths.adminProducts(),
        element: withSuspense(
          <RequirePermission permission="products.view">
            <AdminProductsPage />
          </RequirePermission>,
        ),
      },
      {
        path: paths.adminOrders(),
        element: withSuspense(
          <RequirePermission permission="orders.view">
            <AdminOrdersPage />
          </RequirePermission>,
        ),
      },
      {
        path: paths.adminUsers(),
        element: withSuspense(
          <RequirePermission permission="users.view">
            <AdminUsersPage />
          </RequirePermission>,
        ),
      },
      {
        path: paths.adminBlogPosts(),
        element: withSuspense(
          <RequirePermission permission="blog.manage">
            <AdminBlogPostsPage />
          </RequirePermission>,
        ),
      },
      {
        path: paths.adminBlogPostCreate(),
        element: withSuspense(
          <RequirePermission permission="blog.manage">
            <AdminBlogPostEditPage />
          </RequirePermission>,
        ),
      },
      {
        path: paths.adminBlogPostEdit(':id'),
        element: withSuspense(
          <RequirePermission permission="blog.manage">
            <AdminBlogPostEditPage />
          </RequirePermission>,
        ),
      },
      {
        path: paths.adminBlogCategories(),
        element: withSuspense(
          <RequirePermission permission="blog.manage">
            <AdminBlogCategoriesPage />
          </RequirePermission>,
        ),
      },
      {
        path: paths.adminComments(),
        element: withSuspense(
          <RequirePermission permission="comments.moderate">
            <AdminCommentsPage />
          </RequirePermission>,
        ),
      },
      {
        path: paths.adminSeoRedirects(),
        element: withSuspense(
          <RequirePermission permission="seo.manage">
            <AdminSeoRedirectsPage />
          </RequirePermission>,
        ),
      },
      {
        path: paths.adminIntegrations(),
        element: withSuspense(
          <RequirePermission permission="integrations.manage">
            <AdminIntegrationsPage />
          </RequirePermission>,
        ),
      },
      {
        path: paths.adminDrafts(),
        element: withSuspense(
          <RequirePermission permission="drafts.review">
            <AdminDraftsPage />
          </RequirePermission>,
        ),
      },
      {
        path: paths.adminMessaging(),
        element: withSuspense(
          <RequirePermission permission="messaging.view">
            <AdminMessagingPage />
          </RequirePermission>,
        ),
      },
      {
        path: paths.adminReturns(),
        element: withSuspense(
          <RequirePermission permission="returns.view">
            <AdminReturnsPage />
          </RequirePermission>,
        ),
      },
      {
        path: paths.adminReturnDetail(':number'),
        element: withSuspense(
          <RequirePermission permission="returns.view">
            <AdminReturnDetailPage />
          </RequirePermission>,
        ),
      },
      {
        path: paths.adminRefunds(),
        element: withSuspense(
          <RequirePermission permission="refunds.view">
            <AdminRefundsPage />
          </RequirePermission>,
        ),
      },
      {
        path: paths.adminSearch(),
        element: withSuspense(
          <RequirePermission permission="search.view">
            <AdminSearchPage />
          </RequirePermission>,
        ),
      },
    ],
  },
  // DEV-only component gallery
  ...(import.meta.env.DEV
    ? (() => {
        const DevGallery = lazy(() =>
          import('@/pages/dev/ComponentsGalleryPageLazy').then((m) => ({ default: m.DevGallery })),
        );
        return [
          {
            path: '/__dev/components',
            element: <RootLayout />,
            children: [{ index: true, element: withSuspense(<DevGallery />) }],
          },
        ];
      })()
    : []),
  // DEV, Demo Mode, or E2E mode with simulated checkout enabled
  ...((import.meta.env.DEV ||
    import.meta.env.VITE_DEMO_MODE === 'true' ||
    import.meta.env.VITE_ENABLE_MOCK_PAYMENT === 'true' ||
    import.meta.env.MODE === 'e2e')
    ? (() => {
        const MockPaymentPage = lazy(() => import('@/pages/payment/MockPaymentPage'));
        return [
          {
            path: '/payment/mock/:authority',
            element: <RootLayout />,
            children: [{ index: true, element: withSuspense(<MockPaymentPage />) }],
          },
        ];
      })()
    : []),
]);
