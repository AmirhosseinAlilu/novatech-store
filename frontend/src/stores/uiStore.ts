import { create } from 'zustand';
import { persist } from 'zustand/middleware';

/**
 * The UI's client-side state — things the browser owns, never the server.
 *
 * Server state lives in TanStack Query; this store holds only what the API
 * cannot know: whether the mobile drawer is open, which toast is showing,
 * the user's theme preference. Nothing in here is a copy of API data.
 */
interface UiState {
  mobileMenuOpen: boolean;
  searchOverlayOpen: boolean;
  theme: 'light' | 'dark';

  openMobileMenu: () => void;
  closeMobileMenu: () => void;
  toggleMobileMenu: () => void;

  openSearchOverlay: () => void;
  closeSearchOverlay: () => void;

  setTheme: (theme: 'light' | 'dark') => void;
}

export const useUiStore = create<UiState>()(
  persist(
    (set) => ({
      mobileMenuOpen: false,
      searchOverlayOpen: false,
      theme: 'light',

      openMobileMenu: () => set({ mobileMenuOpen: true }),
      closeMobileMenu: () => set({ mobileMenuOpen: false }),
      toggleMobileMenu: () => set((s) => ({ mobileMenuOpen: !s.mobileMenuOpen })),

      openSearchOverlay: () => set({ searchOverlayOpen: true }),
      closeSearchOverlay: () => set({ searchOverlayOpen: false }),

      setTheme: (theme) => set({ theme }),
    }),
    {
      name: 'shop-ui',
      partialize: (state) => ({ theme: state.theme }),
    },
  ),
);
