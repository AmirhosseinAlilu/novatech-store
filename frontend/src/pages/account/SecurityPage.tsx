import { useState } from 'react';
import { useCurrentUser } from '@/features/auth/queries';
import { messagingApi } from '@/features/messaging/api';
import { OtpInput } from '@/features/auth/components/OtpInput';
import { Container } from '@/components/layout/Container';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Input } from '@/components/ui/Input';
import { FormField } from '@/components/ui/FormField';
import { Dialog } from '@/components/ui/Dialog';
import { Seo } from '@/components/common/Seo';
import { toLatinDigits } from '@/lib/formatters';
import { toastStore } from '@/stores/toastStore';
import { useQueryClient } from '@tanstack/react-query';
import { authKeys } from '@/features/auth/queries';

function isValidInternationalPhone(raw: string): boolean {
  const cleaned = toLatinDigits(raw).replace(/[\s\-().]/g, '');
  return /^(?:\+?[1-9]\d{6,14}|00[1-9]\d{6,14}|[2-9]\d{9})$/.test(cleaned);
}

export default function SecurityPage() {
  const { data: user } = useCurrentUser();
  const queryClient = useQueryClient();

  // Phone Change Dialog State
  const [isPhoneModalOpen, setIsPhoneModalOpen] = useState(false);
  const [phoneStep, setPhoneStep] = useState<'request' | 'confirm'>('request');
  const [newPhone, setNewPhone] = useState('');
  const [phoneOtpCode, setPhoneOtpCode] = useState('');
  const [stepUpPassword, setStepUpPassword] = useState('');
  const [isSubmitting, setIsSubmitting] = useState(false);

  // Unlink Dialog State
  const [isUnlinkModalOpen, setIsUnlinkModalOpen] = useState(false);

  const hasEmailAndPassword = Boolean(user?.email); // Phone unlink check
  const hasVerifiedPhone = Boolean(user?.verified_phone);

  const handleRequestPhoneOtp = async (e: React.FormEvent) => {
    e.preventDefault();
    const cleanPhone = toLatinDigits(newPhone).trim();
    if (!isValidInternationalPhone(cleanPhone)) {
      toastStore.getState().error('Enter a valid US or E.164 phone number (e.g. +1 555 234 5678).');
      return;
    }

    setIsSubmitting(true);
    try {
      await messagingApi.requestPhoneOtp(cleanPhone);
      setPhoneStep('confirm');
      toastStore.getState().success('Verification code sent to your new phone number.');
    } catch (err: unknown) {
      const message = err instanceof Error ? err.message : 'Failed to send verification code.';
      toastStore.getState().error(message);
    } finally {
      setIsSubmitting(false);
    }
  };

  const handleConfirmPhoneChange = async (e: React.FormEvent) => {
    e.preventDefault();
    if (phoneOtpCode.length !== 6) {
      toastStore.getState().error('Please enter the 6-digit verification code.');
      return;
    }

    setIsSubmitting(true);
    try {
      await messagingApi.confirmPhoneChange({
        code: phoneOtpCode,
        step_up_method: stepUpPassword ? 'password' : undefined,
        password: stepUpPassword || undefined,
      });
      queryClient.invalidateQueries({ queryKey: authKeys.me });
      setIsPhoneModalOpen(false);
      setPhoneStep('request');
      setNewPhone('');
      setPhoneOtpCode('');
      setStepUpPassword('');
      toastStore.getState().success('Phone number updated successfully.');
    } catch (err: unknown) {
      const message = err instanceof Error ? err.message : 'Failed to verify phone number.';
      toastStore.getState().error(message);
    } finally {
      setIsSubmitting(false);
    }
  };

  const handleUnlinkPhone = async () => {
    setIsSubmitting(true);
    try {
      await messagingApi.unlinkPhone();
      queryClient.invalidateQueries({ queryKey: authKeys.me });
      setIsUnlinkModalOpen(false);
      toastStore.getState().success('Phone number removed from your account.');
    } catch (err: unknown) {
      const message = err instanceof Error ? err.message : 'Failed to remove phone number.';
      toastStore.getState().error(message);
    } finally {
      setIsSubmitting(false);
    }
  };

  return (
    <Container size="md" className="py-8">
      <Seo title="Security & Sign-in" />
      <div className="mb-6">
        <h1 className="text-2xl font-bold tracking-tight">Security &amp; Sign-in</h1>
        <p className="mt-1 text-sm text-muted-foreground">
          Manage your sign-in credentials, phone number, and password.
        </p>
      </div>

      <div className="flex flex-col gap-6">
        {/* Phone Section */}
        <Card className="p-6">
          <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
              <h2 className="text-base font-semibold text-foreground">Phone Number</h2>
              <p className="mt-1 text-xs text-muted-foreground sm:text-sm">
                For quick SMS sign-in and real-time order notifications
              </p>
              <div className="mt-2 flex items-center gap-2">
                {hasVerifiedPhone ? (
                  <>
                    <span className="font-mono text-sm font-semibold text-foreground">
                      {user?.verified_phone || ''}
                    </span>
                    <span className="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-400">
                      Verified
                    </span>
                  </>
                ) : (
                  <span className="text-xs text-amber-800 dark:text-amber-300">
                    No phone number added
                  </span>
                )}
              </div>
            </div>

            <div className="flex items-center gap-2">
              <Button
                variant="secondary"
                size="sm"
                onClick={() => {
                  setPhoneStep('request');
                  setIsPhoneModalOpen(true);
                }}
              >
                {hasVerifiedPhone ? 'Change Phone Number' : 'Add Phone Number'}
              </Button>

              {hasVerifiedPhone && (
                <Button
                  variant="secondary"
                  size="sm"
                  className="text-red-600 hover:bg-red-50 hover:text-red-700 dark:text-red-400 dark:hover:bg-red-950/30"
                  disabled={!hasEmailAndPassword}
                  title={
                    !hasEmailAndPassword
                      ? 'You must set an email and password before unlinking your phone number.'
                      : undefined
                  }
                  onClick={() => setIsUnlinkModalOpen(true)}
                >
                  Remove Phone
                </Button>
              )}
            </div>
          </div>
        </Card>

        {/* Email & Password Info */}
        <Card className="p-6">
          <div className="flex flex-col gap-2">
            <h2 className="text-base font-semibold text-foreground">Email &amp; Password</h2>
            <p className="text-xs text-muted-foreground sm:text-sm">
              Registered email:{' '}
              <strong className="text-foreground font-mono">
                {user?.email || 'No email set (SMS sign-in only)'}
              </strong>
            </p>
          </div>
        </Card>
      </div>

      {/* Change/Add Phone Dialog */}
      <Dialog
        open={isPhoneModalOpen}
        onClose={() => setIsPhoneModalOpen(false)}
        title={hasVerifiedPhone ? 'Change Phone Number' : 'Add Phone Number'}
      >
        {phoneStep === 'request' ? (
          <form onSubmit={handleRequestPhoneOtp} className="flex flex-col gap-4">
            <p className="text-xs text-muted-foreground">
              Enter your new phone number. A verification code will be sent to it.
            </p>
            <FormField label="New Phone Number" htmlFor="new-phone" required>
              <Input
                id="new-phone"
                type="tel"
                ltr
                placeholder="+1 555 234 5678"
                value={newPhone}
                onChange={(e) => setNewPhone(e.target.value)}
                autoFocus
              />
            </FormField>

            <div className="mt-2 flex justify-end gap-2">
              <Button
                type="button"
                variant="secondary"
                onClick={() => setIsPhoneModalOpen(false)}
              >
                Cancel
              </Button>
              <Button type="submit" loading={isSubmitting}>
                Send Verification Code
              </Button>
            </div>
          </form>
        ) : (
          <form onSubmit={handleConfirmPhoneChange} className="flex flex-col gap-4">
            <p className="text-xs text-muted-foreground">
              Enter the 6-digit code sent to <span className="font-mono">{toLatinDigits(newPhone)}</span>.
            </p>
            <div className="flex flex-col items-center gap-2">
              <OtpInput
                value={phoneOtpCode}
                onChange={setPhoneOtpCode}
                length={6}
                disabled={isSubmitting}
              />
            </div>

            {hasEmailAndPassword && (
              <FormField label="Current Account Password (Identity Verification)" htmlFor="stepup-pwd">
                <Input
                  id="stepup-pwd"
                  type="password"
                  ltr
                  placeholder="Your password"
                  value={stepUpPassword}
                  onChange={(e) => setStepUpPassword(e.target.value)}
                />
              </FormField>
            )}

            <div className="mt-2 flex justify-end gap-2">
              <Button
                type="button"
                variant="secondary"
                onClick={() => setPhoneStep('request')}
              >
                Back
              </Button>
              <Button
                type="submit"
                loading={isSubmitting}
                disabled={phoneOtpCode.length !== 6}
              >
                Verify &amp; Save
              </Button>
            </div>
          </form>
        )}
      </Dialog>

      {/* Unlink Phone Dialog */}
      <Dialog
        open={isUnlinkModalOpen}
        onClose={() => setIsUnlinkModalOpen(false)}
        title="Remove Phone Number"
      >
        <div className="flex flex-col gap-4">
          <p className="text-sm text-foreground">
            Are you sure you want to remove the phone number from your account? After removing it, you can only
            sign in with your email and password, and SMS notifications will stop.
          </p>

          <div className="flex justify-end gap-2">
            <Button
              type="button"
              variant="secondary"
              onClick={() => setIsUnlinkModalOpen(false)}
            >
              Cancel
            </Button>
            <Button
              variant="secondary"
              className="bg-red-600 text-white hover:bg-red-700"
              onClick={handleUnlinkPhone}
              loading={isSubmitting}
            >
              Confirm Removal
            </Button>
          </div>
        </div>
      </Dialog>
    </Container>
  );
}
