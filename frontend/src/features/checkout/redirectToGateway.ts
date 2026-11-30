import type { PaymentRedirect } from './types';

/**
 * Hand the customer's browser to the gateway.
 *
 * GET redirects navigate directly; POST ones build a hidden form and submit
 * it, because a bank that expects form-encoded input must not see JSON.
 * The page leaves — no SPA navigation, no history entry the customer could
 * bounce back onto mid-payment.
 */
export function redirectToGateway(redirect: PaymentRedirect): void {
  if (redirect.method === 'POST' && redirect.fields) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = redirect.url;
    form.style.display = 'none';

    for (const [name, value] of Object.entries(redirect.fields)) {
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = name;
      input.value = value;
      form.appendChild(input);
    }

    document.body.appendChild(form);
    form.submit();
    return;
  }

  window.location.assign(redirect.url);
}
