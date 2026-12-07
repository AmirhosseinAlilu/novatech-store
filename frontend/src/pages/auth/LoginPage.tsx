import { useState, useEffect } from 'react';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { useLocation, useNavigate, useSearchParams } from 'react-router';
import { z } from 'zod';
import { useLogin, useRegister, useRequestOtp, useVerifyOtp } from '@/features/auth/queries';
import { OtpInput } from '@/features/auth/components/OtpInput';
import { env } from '@/lib/env';
import { getFieldErrors } from '@/lib/http';
import { toLatinDigits } from '@/lib/formatters';
import { paths } from '@/routes/paths';
import { FormField } from '@/components/ui/FormField';
import { Input } from '@/components/ui/Input';
import { Button } from '@/components/ui/Button';
import { Container } from '@/components/layout/Container';
import { Seo } from '@/components/common/Seo';
import { toastStore } from '@/stores/toastStore';
import { Card } from '@/components/ui/Card';
import { KeyRound, Smartphone, UserPlus } from 'lucide-react';

const passwordSchema = z.object({
  email: z.string().min(1, 'Email is required').email('Please enter a valid email address'),
  password: z
    .string()
    .min(1, 'Password is required')
    .min(8, 'Password must be at least 8 characters'),
});

const registerSchema = z
  .object({
    name: z.string().min(2, 'Full name must be at least 2 characters'),
    email: z.string().min(1, 'Email is required').email('Please enter a valid email address'),
    password: z.string().min(8, 'Password must be at least 8 characters'),
    passwordConfirmation: z.string().min(1, 'Please confirm your password'),
  })
  .refine((data) => data.password === data.passwordConfirmation, {
    message: 'Passwords do not match',
    path: ['passwordConfirmation'],
  });

type PasswordFormData = z.infer<typeof passwordSchema>;
type RegisterFormData = z.infer<typeof registerSchema>;

function isValidInternationalPhone(raw: string): boolean {
  const cleaned = toLatinDigits(raw).replace(/[\s\-().]/g, '');
  return /^(?:\+?[1-9]\d{6,14}|00[1-9]\d{6,14}|[2-9]\d{9})$/.test(cleaned);
}

export default function LoginPage() {
  const navigate = useNavigate();
  const location = useLocation();
  const [searchParams] = useSearchParams();

  const showDemoAccounts =
    import.meta.env.DEV ||
    env.VITE_DEMO_MODE === 'true' ||
    env.VITE_ENABLE_MOCK_PAYMENT === 'true';

  // Mode: 'password' | 'otp' | 'register'
  const isRegisterRoute = location.pathname === paths.register();
  const [authMode, setAuthMode] = useState<'password' | 'otp' | 'register'>(
    isRegisterRoute ? 'register' : 'password'
  );

  // OTP flow state
  const [phone, setPhone] = useState('');
  const [phoneError, setPhoneError] = useState('');
  const [otpStep, setOtpStep] = useState<'phone' | 'verify'>('phone');
  const [sessionId, setSessionId] = useState('');
  const [otpCode, setOtpCode] = useState('');
  const [otpError, setOtpError] = useState('');
  const [countdown, setCountdown] = useState(120);
  const [marketingConsent, setMarketingConsent] = useState(false);
  const [debugOtpCode, setDebugOtpCode] = useState<string | null>(null);

  const loginMutation = useLogin();
  const registerMutation = useRegister();
  const requestOtpMutation = useRequestOtp();
  const verifyOtpMutation = useVerifyOtp();

  // Password form
  const {
    register: registerPassword,
    handleSubmit: handlePasswordSubmit,
    setValue: setPasswordValue,
    setError: setPasswordError,
    formState: { errors: passwordErrors, isSubmitting: isPasswordSubmitting },
  } = useForm<PasswordFormData>({
    resolver: zodResolver(passwordSchema),
    defaultValues: { email: '', password: '' },
  });

  // Register form
  const {
    register: registerNewUser,
    handleSubmit: handleRegisterSubmit,
    setError: setRegisterError,
    formState: { errors: registerErrors, isSubmitting: isRegisterSubmitting },
  } = useForm<RegisterFormData>({
    resolver: zodResolver(registerSchema),
    defaultValues: { name: '', email: '', password: '', passwordConfirmation: '' },
  });

  // Countdown timer for OTP resend
  useEffect(() => {
    let timer: NodeJS.Timeout;
    if (otpStep === 'verify' && countdown > 0) {
      timer = setInterval(() => {
        setCountdown((prev) => prev - 1);
      }, 1000);
    }
    return () => clearInterval(timer);
  }, [otpStep, countdown]);

  const redirectAfterAuth = (user?: { role?: string }) => {
    const queryRedirect = searchParams.get('redirect');
    const rawFrom = (location.state as { from?: string | { pathname?: string; search?: string } } | null)?.from;
    const from = typeof rawFrom === 'string' ? rawFrom : (rawFrom?.pathname ? `${rawFrom.pathname}${rawFrom.search || ''}` : null);
    const target = queryRedirect || from;

    if (target && target !== paths.login() && target !== paths.register()) {
      navigate(target, { replace: true });
    } else if (user?.role === 'admin' || user?.role === 'support') {
      navigate(paths.admin(), { replace: true });
    } else {
      navigate(paths.home(), { replace: true });
    }
    toastStore.getState().success('Welcome back!');
  };

  // Step 1: Request OTP
  const handleRequestOtp = async (e: React.FormEvent) => {
    e.preventDefault();
    setPhoneError('');
    setDebugOtpCode(null);

    const normalizedPhone = toLatinDigits(phone).trim();
    if (!normalizedPhone) {
      setPhoneError('Phone number is required.');
      return;
    }

    if (!isValidInternationalPhone(normalizedPhone)) {
      setPhoneError('Enter a valid US or E.164 international number (e.g. +15552345678).');
      return;
    }

    try {
      const res = await requestOtpMutation.mutateAsync({ phone: normalizedPhone, purpose: 'login' });
      const currentSessionId = res.challenge_id || res.session_id || '';
      setSessionId(currentSessionId);
      setCountdown(res.resend_available_in || 120);
      setOtpStep('verify');
      setOtpCode('');
      setOtpError('');

      if (res.debug_code) {
        setDebugOtpCode(res.debug_code);
        toastStore.getState().info(`Test verification code: ${res.debug_code}`);
      } else {
        toastStore.getState().success(res.message || 'Verification code sent.');
      }
    } catch (err: unknown) {
      const fieldErrors = getFieldErrors(err);
      if (fieldErrors.phone) {
        setPhoneError(fieldErrors.phone);
      } else {
        const message = err instanceof Error ? err.message : 'Failed to send code. Please try again.';
        setPhoneError(message);
      }
    }
  };

  // Step 2: Verify OTP
  const handleVerifyOtp = async (e: React.FormEvent) => {
    e.preventDefault();
    setOtpError('');

    if (otpCode.length !== 6) {
      setOtpError('Please enter all 6 digits of your verification code.');
      return;
    }

    try {
      const res = await verifyOtpMutation.mutateAsync({
        sessionId,
        code: otpCode,
        marketingConsent,
      });
      redirectAfterAuth(res.user);
    } catch (err: unknown) {
      const message = err instanceof Error ? err.message : 'Invalid or expired verification code.';
      setOtpError(message);
    }
  };

  // Resend OTP
  const handleResendOtp = async () => {
    if (countdown > 0) return;
    try {
      const res = await requestOtpMutation.mutateAsync({
        phone: toLatinDigits(phone).trim(),
        purpose: 'login',
      });
      const currentSessionId = res.challenge_id || res.session_id || '';
      setSessionId(currentSessionId);
      setCountdown(res.resend_available_in || 120);
      setOtpCode('');
      setOtpError('');
      if (res.debug_code) {
        setDebugOtpCode(res.debug_code);
        toastStore.getState().info(`Test verification code: ${res.debug_code}`);
      } else {
        toastStore.getState().success('A new verification code was sent.');
      }
    } catch (err: unknown) {
      const message = err instanceof Error ? err.message : 'Unable to resend verification code.';
      toastStore.getState().error(message);
    }
  };

  // Password Submit
  const onPasswordSubmit = handlePasswordSubmit(async (data) => {
    try {
      const user = await loginMutation.mutateAsync(data);
      redirectAfterAuth(user);
    } catch (error) {
      const fieldErrors = getFieldErrors(error);
      let hasMappedFieldError = false;
      for (const [field, message] of Object.entries(fieldErrors)) {
        if ((field === 'email' || field === 'password') && message) {
          setPasswordError(field, { message });
          hasMappedFieldError = true;
        }
      }
      if (!hasMappedFieldError) {
        toastStore.getState().error('Sign in failed. Please check your email and password.');
      }
    }
  });

  // Register Submit
  const onRegisterSubmit = handleRegisterSubmit(async (data) => {
    try {
      const user = await registerMutation.mutateAsync(data);
      redirectAfterAuth(user);
    } catch (error) {
      const fieldErrors = getFieldErrors(error);
      let hasMappedFieldError = false;
      for (const [field, message] of Object.entries(fieldErrors)) {
        if ((field === 'name' || field === 'email' || field === 'password' || field === 'passwordConfirmation') && message) {
          setRegisterError(field, { message });
          hasMappedFieldError = true;
        }
      }
      if (!hasMappedFieldError) {
        toastStore.getState().error('Registration failed. Please review your details.');
      }
    }
  });

  const formatCountdown = (seconds: number) => {
    const mins = Math.floor(seconds / 60);
    const secs = seconds % 60;
    return `${mins}:${secs.toString().padStart(2, '0')}`;
  };

  return (
    <Container size="sm" className="py-12">
      <Seo title="Sign In or Create Account" />
      <Card className="overflow-hidden p-6 sm:p-8">
        <h1 className="mb-2 text-center text-2xl font-bold">Welcome to NovaTech Store</h1>
        <p className="mb-6 text-center text-sm text-muted-foreground">
          Sign in to manage orders, track shipments, or access the admin dashboard
        </p>

        {/* Tab switcher */}
        <div className="mb-6 flex rounded-xl bg-neutral-100 p-1 text-sm font-medium">
          <button
            type="button"
            onClick={() => {
              setAuthMode('password');
              setPhoneError('');
              setOtpError('');
            }}
            className={`flex flex-1 items-center justify-center gap-1.5 rounded-lg py-2.5 transition-all ${
              authMode === 'password'
                ? 'bg-white text-neutral-900 shadow-sm font-semibold'
                : 'text-neutral-600 hover:text-neutral-900'
            }`}
          >
            <KeyRound className="size-4" />
            <span>Email & Password</span>
          </button>
          <button
            type="button"
            onClick={() => {
              setAuthMode('otp');
              setPhoneError('');
              setOtpError('');
            }}
            className={`flex flex-1 items-center justify-center gap-1.5 rounded-lg py-2.5 transition-all ${
              authMode === 'otp'
                ? 'bg-white text-neutral-900 shadow-sm font-semibold'
                : 'text-neutral-600 hover:text-neutral-900'
            }`}
          >
            <Smartphone className="size-4" />
            <span>SMS Code (OTP)</span>
          </button>
          <button
            type="button"
            onClick={() => {
              setAuthMode('register');
              setPhoneError('');
              setOtpError('');
            }}
            className={`flex flex-1 items-center justify-center gap-1.5 rounded-lg py-2.5 transition-all ${
              authMode === 'register'
                ? 'bg-white text-neutral-900 shadow-sm font-semibold'
                : 'text-neutral-600 hover:text-neutral-900'
            }`}
          >
            <UserPlus className="size-4" />
            <span>Register</span>
          </button>
        </div>

        {/* MODE 1: PASSWORD LOGIN */}
        {authMode === 'password' && (
          <form onSubmit={onPasswordSubmit} noValidate className="flex flex-col gap-4">
            <FormField label="Email" htmlFor="email" error={passwordErrors.email?.message} required>
              <Input
                id="email"
                type="email"
                ltr
                autoComplete="email"
                placeholder="name@example.com"
                invalid={!!passwordErrors.email}
                {...registerPassword('email')}
              />
            </FormField>

            <FormField
              label="Password"
              htmlFor="password"
              error={passwordErrors.password?.message}
              required
            >
              <Input
                id="password"
                type="password"
                ltr
                autoComplete="current-password"
                placeholder="••••••••"
                invalid={!!passwordErrors.password}
                {...registerPassword('password')}
              />
            </FormField>

            <Button
              type="submit"
              loading={isPasswordSubmitting || loginMutation.isPending}
              disabled={isPasswordSubmitting || loginMutation.isPending}
              className="mt-2 w-full"
            >
              Sign In
            </Button>

            {/* Quick Presets for Local Development / Demo Mode */}
            {showDemoAccounts && (
              <div className="mt-4 rounded-lg border border-amber-200 bg-amber-50/70 p-3 text-xs text-amber-900">
                <p className="font-semibold mb-2">Demo Accounts (1-Click Fill):</p>
                <div className="flex flex-wrap gap-2">
                  <button
                    type="button"
                    onClick={() => {
                      setPasswordValue('email', 'admin@example.com', { shouldValidate: true, shouldDirty: true });
                      setPasswordValue('password', 'password', { shouldValidate: true, shouldDirty: true });
                    }}
                    className="rounded bg-white px-2.5 py-1 text-xs border border-amber-300 font-medium hover:bg-amber-100 transition-colors shadow-2xs"
                  >
                    Demo Admin: admin@example.com
                  </button>
                  <button
                    type="button"
                    onClick={() => {
                      setPasswordValue('email', 'customer@example.com', { shouldValidate: true, shouldDirty: true });
                      setPasswordValue('password', 'password', { shouldValidate: true, shouldDirty: true });
                    }}
                    className="rounded bg-white px-2.5 py-1 text-xs border border-amber-300 font-medium hover:bg-amber-100 transition-colors shadow-2xs"
                  >
                    Demo Customer: customer@example.com
                  </button>
                </div>
              </div>
            )}
          </form>
        )}

        {/* MODE 2: OTP (SMS) */}
        {authMode === 'otp' && (
          otpStep === 'phone' ? (
            /* OTP Step 1: Phone input */
            <form onSubmit={handleRequestOtp} noValidate className="flex flex-col gap-4">
              <FormField label="Phone Number" htmlFor="phone" error={phoneError} required>
                <Input
                  id="phone"
                  type="tel"
                  ltr
                  autoFocus
                  placeholder="+1 (555) 234-5678"
                  value={phone}
                  onChange={(e) => setPhone(e.target.value)}
                  invalid={!!phoneError}
                  autoComplete="tel"
                />
              </FormField>

              <label className="flex items-center gap-2 cursor-pointer text-xs text-muted-foreground mt-1">
                <input
                  type="checkbox"
                  checked={marketingConsent}
                  onChange={(e) => setMarketingConsent(e.target.checked)}
                  className="rounded border-border text-primary-600 focus:ring-primary-500"
                />
                <span>Receive promotional SMS alerts and exclusive member offers.</span>
              </label>

              <Button
                type="submit"
                loading={requestOtpMutation.isPending}
                disabled={requestOtpMutation.isPending}
                className="mt-2 w-full"
              >
                Send Verification Code
              </Button>
            </form>
          ) : (
            /* OTP Step 2: Code verification */
            <form onSubmit={handleVerifyOtp} noValidate className="flex flex-col gap-5">
              <div className="flex items-center justify-between rounded-lg bg-neutral-100 p-3 text-xs">
                <span className="text-neutral-700">
                  Code sent to:{' '}
                  <strong className="font-mono text-neutral-900 font-semibold">
                    {phone}
                  </strong>
                </span>
                <button
                  type="button"
                  onClick={() => setOtpStep('phone')}
                  className="text-brand-600 hover:underline font-medium"
                >
                  Change number
                </button>
              </div>

              {/* Demo mode debug OTP helper */}
              {debugOtpCode && (
                <div className="rounded-lg border border-emerald-300 bg-emerald-50 p-3 text-center text-xs text-emerald-900">
                  <p className="font-medium mb-1.5">Test Verification Code (Demo / Local Mode):</p>
                  <div className="flex items-center justify-center gap-2">
                    <span className="font-mono text-lg font-bold tracking-widest text-emerald-700 bg-white px-3 py-1 rounded border border-emerald-200">
                      {debugOtpCode}
                    </span>
                    <button
                      type="button"
                      onClick={() => setOtpCode(debugOtpCode)}
                      className="rounded bg-emerald-800 px-2.5 py-1 text-white font-medium hover:bg-emerald-900 text-xs transition-colors"
                    >
                      Auto-fill Code
                    </button>
                  </div>
                </div>
              )}

              <div className="flex flex-col items-center gap-2">
                <label className="text-sm font-medium">Enter the 6-digit verification code</label>
                <OtpInput
                  value={otpCode}
                  onChange={(val) => {
                    setOtpCode(val);
                    if (otpError) setOtpError('');
                  }}
                  length={6}
                  hasError={!!otpError}
                  disabled={verifyOtpMutation.isPending}
                />
                {otpError && (
                  <p className="mt-1 text-xs font-medium text-red-500 text-center" role="alert">
                    {otpError}
                  </p>
                )}
              </div>

              <div className="flex items-center justify-center text-xs text-muted-foreground">
                {countdown > 0 ? (
                  <span>Resend code in: {formatCountdown(countdown)}</span>
                ) : (
                  <button
                    type="button"
                    onClick={handleResendOtp}
                    disabled={requestOtpMutation.isPending}
                    className="font-medium text-brand-600 hover:underline"
                  >
                    Resend verification code
                  </button>
                )}
              </div>

              <Button
                type="submit"
                loading={verifyOtpMutation.isPending}
                disabled={verifyOtpMutation.isPending || otpCode.length !== 6}
                className="w-full"
              >
                Verify & Sign In
              </Button>
            </form>
          )
        )}

        {/* MODE 3: REGISTER */}
        {authMode === 'register' && (
          <form onSubmit={onRegisterSubmit} noValidate className="flex flex-col gap-4">
            <FormField label="Full Name" htmlFor="name" error={registerErrors.name?.message} required>
              <Input
                id="name"
                type="text"
                placeholder="Alex Morgan"
                invalid={!!registerErrors.name}
                {...registerNewUser('name')}
              />
            </FormField>

            <FormField label="Email" htmlFor="reg-email" error={registerErrors.email?.message} required>
              <Input
                id="reg-email"
                type="email"
                ltr
                autoComplete="email"
                placeholder="name@example.com"
                invalid={!!registerErrors.email}
                {...registerNewUser('email')}
              />
            </FormField>

            <FormField label="Password" htmlFor="reg-password" error={registerErrors.password?.message} required>
              <Input
                id="reg-password"
                type="password"
                ltr
                autoComplete="new-password"
                placeholder="At least 8 characters"
                invalid={!!registerErrors.password}
                {...registerNewUser('password')}
              />
            </FormField>

            <FormField
              label="Confirm Password"
              htmlFor="reg-passwordConfirmation"
              error={registerErrors.passwordConfirmation?.message}
              required
            >
              <Input
                id="reg-passwordConfirmation"
                type="password"
                ltr
                autoComplete="new-password"
                placeholder="Confirm your password"
                invalid={!!registerErrors.passwordConfirmation}
                {...registerNewUser('passwordConfirmation')}
              />
            </FormField>

            <Button
              type="submit"
              loading={isRegisterSubmitting || registerMutation.isPending}
              disabled={isRegisterSubmitting || registerMutation.isPending}
              className="mt-2 w-full"
            >
              Create Account & Sign In
            </Button>
          </form>
        )}
      </Card>
    </Container>
  );
}
