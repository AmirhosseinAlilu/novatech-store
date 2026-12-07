import { useState, useEffect } from 'react';
import { usePreferences, useUpdatePreferences } from '@/features/messaging/queries';
import { Container } from '@/components/layout/Container';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Seo } from '@/components/common/Seo';
import { toastStore } from '@/stores/toastStore';
import type { PreferenceItem } from '@/features/messaging/types';

export default function PreferencesPage() {
  const { data: preferences, isLoading } = usePreferences();
  const updateMutation = useUpdatePreferences();

  const [items, setItems] = useState<PreferenceItem[]>([]);

  useEffect(() => {
    if (preferences) {
      if (Array.isArray(preferences)) {
        setItems(preferences);
      } else if (typeof preferences === 'object' && 'preferences' in (preferences as Record<string, unknown>)) {
        const list = (preferences as { preferences: PreferenceItem[] }).preferences;
        if (Array.isArray(list)) {
          setItems(list);
        }
      }
    }
  }, [preferences]);

  const handleToggle = (channel: string, purpose: string) => {
    setItems((prev) =>
      (Array.isArray(prev) ? prev : []).map((item) =>
        item.channel === channel && item.purpose === purpose && !item.read_only
          ? { ...item, granted: !item.granted }
          : item,
      ),
    );
  };

  const handleSave = async () => {
    try {
      const payload = (Array.isArray(items) ? items : [])
        .filter((i) => !i.read_only)
        .map((i) => ({
          channel: i.channel,
          purpose: i.purpose,
          granted: i.granted,
        }));

      await updateMutation.mutateAsync(payload);
      toastStore.getState().success('Notification preferences updated.');
    } catch (err: unknown) {
      const message = err instanceof Error ? err.message : 'Failed to save preferences.';
      toastStore.getState().error(message);
    }
  };

  return (
    <Container size="md" className="py-8">
      <Seo title="Messaging & Notifications" />
      <div className="mb-6">
        <h1 className="text-2xl font-bold tracking-tight">Messaging &amp; Notifications</h1>
        <p className="mt-1 text-sm text-muted-foreground">
          Manage which messages and channels you receive from our store.
        </p>
      </div>

      <Card className="divide-y divide-border overflow-hidden">
        {isLoading ? (
          <div className="p-8 text-center text-sm text-muted-foreground">Loading preferences...</div>
        ) : Array.isArray(items) && items.length > 0 ? (
          items.map((item) => (
            <div
              key={`${item.channel}-${item.purpose}`}
              className="flex items-center justify-between p-4 sm:p-6"
            >
              <div className="flex flex-col gap-1 pe-2">
                <div className="flex items-center gap-2">
                  <span className="font-semibold text-foreground text-sm sm:text-base">
                    {item.title}
                  </span>
                  {item.read_only && (
                    <span className="rounded-full bg-muted px-2 py-0.5 text-[11px] font-medium text-muted-foreground">
                      Required
                    </span>
                  )}
                </div>
                <p className="text-xs text-muted-foreground sm:text-sm">{item.description}</p>
              </div>

              <div className="flex items-center">
                {item.read_only ? (
                  <span className="text-xs font-medium text-emerald-800 dark:text-emerald-300">
                    Always on
                  </span>
                ) : (
                  <label className="relative inline-flex cursor-pointer items-center">
                    <input
                      type="checkbox"
                      aria-label={item.title}
                      checked={item.granted}
                      onChange={() => handleToggle(item.channel, item.purpose)}
                      className="peer sr-only"
                    />
                    <div className="h-6 w-11 rounded-full bg-muted peer-checked:bg-primary-600 after:absolute after:top-[2px] after:start-[2px] after:h-5 after:w-5 after:rounded-full after:bg-white after:transition-all after:content-[''] peer-checked:after:translate-x-full peer-focus:outline-none dark:bg-muted/80"></div>
                  </label>
                )}
              </div>
            </div>
          ))
        ) : (
          <div className="p-8 text-center text-sm text-muted-foreground">No preferences found.</div>
        )}
      </Card>

      <div className="mt-6 flex justify-end">
        <Button
          onClick={handleSave}
          loading={updateMutation.isPending}
          disabled={isLoading || updateMutation.isPending}
        >
          Save Changes
        </Button>
      </div>
    </Container>
  );
}
