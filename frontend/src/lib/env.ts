import { z } from 'zod';

/**
 * Environment validation — fail loudly on missing or invalid vars at startup.
 */
const envSchema = z.object({
  VITE_API_BASE_URL: z.string().min(1),
  VITE_APP_NAME: z.string().min(1).default('NovaTech Store'),
  VITE_DEMO_MODE: z.enum(['true', 'false']).optional().default('false'),
  VITE_ENABLE_MOCK_PAYMENT: z.enum(['true', 'false']).optional().default('false'),
});

type Env = z.infer<typeof envSchema>;

function loadEnv(): Env {
  const parsed = envSchema.safeParse({
    VITE_API_BASE_URL: import.meta.env.VITE_API_BASE_URL,
    VITE_APP_NAME: import.meta.env.VITE_APP_NAME,
    VITE_DEMO_MODE: import.meta.env.VITE_DEMO_MODE,
    VITE_ENABLE_MOCK_PAYMENT: import.meta.env.VITE_ENABLE_MOCK_PAYMENT,
  });

  if (!parsed.success) {
    const issues = parsed.error.issues
      .map((i) => `${i.path.join('.')}: ${i.message}`)
      .join(', ');
    throw new Error(`Environment validation failed: ${issues}`);
  }

  return parsed.data;
}

export const env = loadEnv();
