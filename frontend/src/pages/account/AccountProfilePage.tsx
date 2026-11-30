import { useState, useEffect } from 'react';
import { Link } from 'react-router';
import { useCurrentUser, authKeys } from '@/features/auth/queries';
import { messagingApi } from '@/features/messaging/api';
import { useQueryClient } from '@tanstack/react-query';
import { Seo } from '@/components/common/Seo';
import { Card } from '@/components/ui/Card';
import { Button, LinkButton } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { FormField } from '@/components/ui/FormField';
import { Badge } from '@/components/ui/Badge';
import { toastStore } from '@/stores/toastStore';
import { formatDate } from '@/lib/formatters';
import { paths } from '@/routes/paths';
import {
  User as UserIcon,
  Mail,
  Phone,
  Calendar,
  ShieldCheck,
  CheckCircle2,
  ChevronRight,
} from 'lucide-react';

export default function AccountProfilePage() {
  const { data: user } = useCurrentUser();
  const queryClient = useQueryClient();

  const [name, setName] = useState('');
  const [isSubmitting, setIsSubmitting] = useState(false);

  useEffect(() => {
    if (user?.name) {
      setName(user.name);
    }
  }, [user?.name]);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    const trimmed = name.trim();
    if (!trimmed) {
      toastStore.getState().error('Please enter your full name.');
      return;
    }

    setIsSubmitting(true);
    try {
      await messagingApi.updateCredentials({ name: trimmed });
      await queryClient.invalidateQueries({ queryKey: authKeys.me });
      toastStore.getState().success('Profile details saved successfully.');
    } catch (err: unknown) {
      const message = err instanceof Error ? err.message : 'Failed to save changes.';
      toastStore.getState().error(message);
    } finally {
      setIsSubmitting(false);
    }
  };

  const roleLabel =
    user?.role === 'admin' ? 'Admin' : user?.role === 'support' ? 'Support' : 'Customer';

  return (
    <div className="flex flex-col gap-6">
      <Seo title="Account Profile" />

      <div>
        <h1 className="text-2xl font-bold tracking-tight text-foreground">Account Profile</h1>
        <p className="mt-1 text-sm text-muted-foreground">
          Manage your personal details and contact preferences here.
        </p>
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
        {/* Main Details Form */}
        <div className="lg:col-span-2">
          <Card className="p-6">
            <h2 className="mb-4 text-base font-bold text-foreground">Personal Details</h2>

            <form onSubmit={handleSubmit} className="flex flex-col gap-4">
              <FormField label="Full Name" htmlFor="name" required>
                <Input
                  id="name"
                  value={name}
                  onChange={(e) => setName(e.target.value)}
                  placeholder="e.g. Alex Johnson"
                  disabled={isSubmitting}
                />
              </FormField>

              <div className="mt-2 flex justify-end">
                <Button type="submit" loading={isSubmitting} disabled={isSubmitting}>
                  Save Name Changes
                </Button>
              </div>
            </form>

            <hr className="my-6 border-border" />

            <h2 className="mb-4 text-base font-bold text-foreground">Contact &amp; Login Details</h2>

            <div className="flex flex-col gap-4">
              {/* Phone item */}
              <div className="flex flex-col gap-2 rounded-lg border border-border p-4 sm:flex-row sm:items-center sm:justify-between">
                <div className="flex items-center gap-3">
                  <div className="rounded-lg bg-muted p-2 text-muted-foreground">
                    <Phone className="h-5 w-5" />
                  </div>
                  <div>
                    <span className="text-xs text-muted-foreground">Phone Number</span>
                    <div className="flex items-center gap-2">
                      <span className="font-mono text-sm font-semibold text-foreground">
                        {user?.verified_phone || 'Not set'}
                      </span>
                      {user?.verified_phone ? (
                        <Badge variant="success" className="text-[10px]">
                          Verified
                        </Badge>
                      ) : (
                        <Badge variant="warning" className="text-[10px]">
                          Unverified
                        </Badge>
                      )}
                    </div>
                  </div>
                </div>

                <LinkButton to={paths.accountSecurity()} variant="secondary" size="sm">
                  Manage Number
                  <ChevronRight className="ms-1 h-3.5 w-3.5" />
                </LinkButton>
              </div>

              {/* Email item */}
              <div className="flex flex-col gap-2 rounded-lg border border-border p-4 sm:flex-row sm:items-center sm:justify-between">
                <div className="flex items-center gap-3">
                  <div className="rounded-lg bg-muted p-2 text-muted-foreground">
                    <Mail className="h-5 w-5" />
                  </div>
                  <div>
                    <span className="text-xs text-muted-foreground">Email Address</span>
                    <div className="flex items-center gap-2">
                      <span className="font-mono text-sm font-semibold text-foreground">
                        {user?.email || 'Not set'}
                      </span>
                      {user?.email && (
                        <Badge variant="success" className="text-[10px]">
                          Active
                        </Badge>
                      )}
                    </div>
                  </div>
                </div>

                <LinkButton to={paths.accountSecurity()} variant="secondary" size="sm">
                  Change Password &amp; Email
                  <ChevronRight className="ms-1 h-3.5 w-3.5" />
                </LinkButton>
              </div>
            </div>
          </Card>
        </div>

        {/* Sidebar Summary Card */}
        <div className="lg:col-span-1">
          <Card className="flex flex-col gap-4 p-6">
            <div className="flex items-center gap-3 border-b border-border pb-4">
              <div className="flex h-12 w-12 items-center justify-center rounded-full bg-brand-100 text-brand-700 dark:bg-brand-950 dark:text-brand-300">
                <UserIcon className="h-6 w-6" />
              </div>
              <div>
                <p className="font-bold text-foreground">{user?.name || 'Valued Customer'}</p>
                <span className="text-xs text-muted-foreground">{roleLabel}</span>
              </div>
            </div>

            <div className="flex flex-col gap-3 text-xs">
              <div className="flex items-center justify-between text-muted-foreground">
                <span className="flex items-center gap-1.5">
                  <Calendar className="h-4 w-4" />
                  Member since:
                </span>
                <span className="font-medium text-foreground">
                  {user?.created_at ? formatDate(user.created_at) : '—'}
                </span>
              </div>

              <div className="flex items-center justify-between text-muted-foreground">
                <span className="flex items-center gap-1.5">
                  <ShieldCheck className="h-4 w-4" />
                  Account status:
                </span>
                <span className="flex items-center gap-1 font-medium text-emerald-600 dark:text-emerald-400">
                  <CheckCircle2 className="h-3.5 w-3.5" />
                  Active
                </span>
              </div>
            </div>

            <hr className="border-border" />

            <div className="flex flex-col gap-2">
              <Link
                to={paths.accountSecurity()}
                className="flex items-center gap-2 rounded-md px-3 py-2 text-xs font-medium text-neutral-700 hover:bg-neutral-100 transition-colors"
              >
                <ShieldCheck className="h-4 w-4 text-muted-foreground" />
                Security Settings
              </Link>
              <Link
                to={paths.accountPreferences()}
                className="flex items-center gap-2 rounded-md px-3 py-2 text-xs font-medium text-neutral-700 hover:bg-neutral-100 transition-colors"
              >
                <Mail className="h-4 w-4 text-muted-foreground" />
                Messaging &amp; Notifications
              </Link>
            </div>
          </Card>
        </div>
      </div>
    </div>
  );
}
