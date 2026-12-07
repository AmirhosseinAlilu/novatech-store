import { execSync } from 'child_process';
import path from 'path';
import { fileURLToPath } from 'url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));

export default async function globalSetup() {
  const backendDir = path.resolve(__dirname, '../../../backend');
  console.log('\n[GlobalSetup] Resetting E2E database...');
  try {
    execSync('php artisan e2e:reset --env=e2e', {
      cwd: backendDir,
      stdio: 'inherit',
      timeout: 60_000,
    });
    console.log('[GlobalSetup] E2E database reset complete.\n');
  } catch (error) {
    console.error('[GlobalSetup] Warning: Could not run e2e:reset automatically:', error);
  }
}
