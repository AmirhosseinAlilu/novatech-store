import { describe, expect, it, vi, afterEach } from 'vitest';
import { redirectToGateway } from './redirectToGateway';

describe('redirectToGateway', () => {
  afterEach(() => {
    document.body.innerHTML = '';
  });

  it('submits a hidden form for a POST redirect', () => {
    const submit = vi
      .spyOn(HTMLFormElement.prototype, 'submit')
      .mockImplementation(() => {});
    redirectToGateway({
      url: 'https://bank.example/pay',
      method: 'POST',
      fields: { token: 'abc', amount: '1000' },
    });

    const form = document.querySelector('form');
    expect(form).not.toBeNull();
    expect(form!.method).toBe('post');
    expect(form!.action).toBe('https://bank.example/pay');
    expect((form!.elements.namedItem('token') as HTMLInputElement).value).toBe('abc');
    expect((form!.elements.namedItem('amount') as HTMLInputElement).value).toBe('1000');
    expect(submit).toHaveBeenCalled();
    submit.mockRestore();
  });
});
