import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { messagingApi } from './api';

export const messagingKeys = {
  preferences: ['messaging', 'preferences'] as const,
  stockAlerts: ['messaging', 'stockAlerts'] as const,
  adminOverview: ['admin', 'messaging', 'overview'] as const,
  adminSettings: ['admin', 'messaging', 'settings'] as const,
  adminOutbox: (params?: Record<string, unknown>) => ['admin', 'messaging', 'outbox', params] as const,
  adminSuppressions: (params?: Record<string, unknown>) => ['admin', 'messaging', 'suppressions', params] as const,
};

// Preferences
export function usePreferences() {
  return useQuery({
    queryKey: messagingKeys.preferences,
    queryFn: messagingApi.getPreferences,
  });
}

export function useUpdatePreferences() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: messagingApi.updatePreferences,
    onSuccess: (data) => {
      queryClient.setQueryData(messagingKeys.preferences, data);
    },
  });
}

// Stock Alerts
export function useStockAlerts() {
  return useQuery({
    queryKey: messagingKeys.stockAlerts,
    queryFn: messagingApi.getStockAlerts,
  });
}

export function useSubscribeStockAlert() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({
      productId,
      phone,
      variantId,
    }: {
      productId: number;
      phone?: string;
      variantId?: number;
    }) => messagingApi.subscribeStockAlert(productId, phone, variantId),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: messagingKeys.stockAlerts });
    },
  });
}

export function useDeleteStockAlert() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => messagingApi.deleteStockAlert(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: messagingKeys.stockAlerts });
    },
  });
}

// Unsubscribe
export function useUnsubscribeStatus(token: string) {
  return useQuery({
    queryKey: ['unsubscribe', token],
    queryFn: () => messagingApi.getUnsubscribeStatus(token),
    enabled: Boolean(token),
  });
}

export function useConfirmUnsubscribe() {
  return useMutation({
    mutationFn: (token: string) => messagingApi.confirmUnsubscribe(token),
  });
}

// Admin Messaging
export function useAdminMessagingOverview() {
  return useQuery({
    queryKey: messagingKeys.adminOverview,
    queryFn: messagingApi.getAdminOverview,
    refetchInterval: 30_000,
  });
}

export function useAdminMessagingSettings() {
  return useQuery({
    queryKey: messagingKeys.adminSettings,
    queryFn: messagingApi.getAdminSettings,
  });
}

export function useUpdateAdminMessagingSettings() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: messagingApi.updateAdminSettings,
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: messagingKeys.adminSettings });
      queryClient.invalidateQueries({ queryKey: messagingKeys.adminOverview });
    },
  });
}

export function useAdminOutbox(params?: Record<string, unknown>) {
  return useQuery({
    queryKey: messagingKeys.adminOutbox(params),
    queryFn: () => messagingApi.getAdminOutbox(params),
  });
}

export function useResendSms() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => messagingApi.resendSms(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['admin', 'messaging', 'outbox'] });
    },
  });
}

export function useAdminSuppressions(params?: Record<string, unknown>) {
  return useQuery({
    queryKey: messagingKeys.adminSuppressions(params),
    queryFn: () => messagingApi.getAdminSuppressions(params),
  });
}

export function useStoreAdminSuppression() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({
      channel,
      recipient,
      reason,
    }: {
      channel: string;
      recipient: string;
      reason?: string;
    }) => messagingApi.storeAdminSuppression(channel, recipient, reason),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['admin', 'messaging', 'suppressions'] });
      queryClient.invalidateQueries({ queryKey: messagingKeys.adminOverview });
    },
  });
}

export function useDeleteAdminSuppression() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: (id: number) => messagingApi.deleteAdminSuppression(id),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['admin', 'messaging', 'suppressions'] });
      queryClient.invalidateQueries({ queryKey: messagingKeys.adminOverview });
    },
  });
}

export function useAdminUnlinkUserPhone() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ userId, reason }: { userId: number; reason: string }) =>
      messagingApi.adminUnlinkUserPhone(userId, reason),
    onSuccess: () => {
      queryClient.invalidateQueries({ queryKey: ['admin', 'users'] });
    },
  });
}
