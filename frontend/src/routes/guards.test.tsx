import { describe, expect, it } from 'vitest';
import { render, screen, waitFor } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { MemoryRouter, Route, Routes } from 'react-router';
import { RequireAuth, RequireGuest, RequirePermission, RequireRole } from './guards';
import { authKeys } from '@/features/auth/queries';
import { adminKeys } from '@/features/admin/queries';
import type { AdminMe } from '@/features/admin/types';
import type { User } from '@/features/auth/types';

const customer: User = {
  id: 1,
  name: 'Customer',
  email: 'customer@example.com',
  role: 'customer',
  email_verified_at: null,
  created_at: '',
  updated_at: '',
};

const admin: User = { ...customer, id: 2, name: 'Admin', role: 'admin' };

function renderGuard(guard: React.ReactNode, user: User | null, route = '/', adminMe?: AdminMe | null) {
  const queryClient = new QueryClient();
  queryClient.setQueryData(authKeys.me, user);
  if (adminMe !== undefined) {
    queryClient.setQueryData(adminKeys.me, adminMe);
  }

  return render(
    <QueryClientProvider client={queryClient}>
      <MemoryRouter initialEntries={[route]}>
        <Routes>
          <Route path="/" element={guard} />
          <Route path="/login" element={<div>login page</div>} />
          <Route path="/403" element={<div>forbidden page</div>} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  );
}

describe('RequireAuth', () => {
  it('renders children for a signed-in user', () => {
    renderGuard(
      <RequireAuth>
        <div>protected content</div>
      </RequireAuth>,
      customer,
    );

    expect(screen.getByText('protected content')).toBeInTheDocument();
  });

  it('redirects a guest to login', async () => {
    renderGuard(
      <RequireAuth>
        <div>protected content</div>
      </RequireAuth>,
      null,
    );

    await waitFor(() => {
      expect(screen.getByText('login page')).toBeInTheDocument();
    });
  });
});

describe('RequireGuest', () => {
  it('renders children for a guest', () => {
    renderGuard(
      <RequireGuest>
        <div>public content</div>
      </RequireGuest>,
      null,
    );

    expect(screen.getByText('public content')).toBeInTheDocument();
  });

  it('redirects a signed-in user away', async () => {
    renderGuard(
      <RequireGuest>
        <div>public content</div>
      </RequireGuest>,
      customer,
    );

    await waitFor(() => {
      expect(screen.queryByText('public content')).not.toBeInTheDocument();
    });
  });
});

describe('RequireRole', () => {
  it('renders for an allowed role', () => {
    renderGuard(
      <RequireRole roles={['admin']}>
        <div>admin content</div>
      </RequireRole>,
      admin,
    );

    expect(screen.getByText('admin content')).toBeInTheDocument();
  });

  it('forbids a disallowed role', async () => {
    renderGuard(
      <RequireRole roles={['admin']}>
        <div>admin content</div>
      </RequireRole>,
      customer,
    );

    await waitFor(() => {
      expect(screen.getByText('forbidden page')).toBeInTheDocument();
    });
  });

  it('redirects a guest to login', async () => {
    renderGuard(
      <RequireRole roles={['admin']}>
        <div>admin content</div>
      </RequireRole>,
      null,
    );

    await waitFor(() => {
      expect(screen.getByText('login page')).toBeInTheDocument();
    });
  });
});

describe('RequirePermission', () => {
  const orderManager: AdminMe = {
    user: { ...admin, role: 'support' },
    permissions: ['dashboard.view', 'orders.view', 'orders.update', 'users.view'],
    roles: ['order_manager'],
  };

  it('renders for a held permission', () => {
    renderGuard(
      <RequirePermission permission="orders.view">
        <div>orders content</div>
      </RequirePermission>,
      { ...admin, role: 'support' }, '/', orderManager,
    );
    expect(screen.getByText('orders content')).toBeInTheDocument();
  });

  it('renders when any listed permission is held', () => {
    renderGuard(
      <RequirePermission permission={['settings.manage', 'orders.view']}>
        <div>orders content</div>
      </RequirePermission>,
      { ...admin, role: 'support' }, '/', orderManager,
    );
    expect(screen.getByText('orders content')).toBeInTheDocument();
  });

  it('forbids a missing permission', async () => {
    renderGuard(
      <RequirePermission permission="settings.manage">
        <div>settings content</div>
      </RequirePermission>,
      { ...admin, role: 'support' }, '/', orderManager,
    );
    await waitFor(() => expect(screen.getByText('forbidden page')).toBeInTheDocument());
  });

  it('forbids when admin identity is unavailable', async () => {
    renderGuard(
      <RequirePermission permission="orders.view">
        <div>orders content</div>
      </RequirePermission>,
      { ...admin, role: 'support' }, '/', null,
    );
    await waitFor(() => expect(screen.getByText('forbidden page')).toBeInTheDocument());
  });

  it('redirects a guest to login', async () => {
    renderGuard(
      <RequirePermission permission="orders.view">
        <div>orders content</div>
      </RequirePermission>,
      null,
    );
    await waitFor(() => expect(screen.getByText('login page')).toBeInTheDocument());
  });
});
