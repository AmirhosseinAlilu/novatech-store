import '@testing-library/jest-dom/vitest';
import { cleanup } from '@testing-library/react';
import { afterEach } from 'vitest';

// jsdom does not implement HTMLDialogElement's show/close API — polyfill it
// so the Dialog component's showModal() calls do not blow up in tests.
if (typeof HTMLDialogElement !== 'undefined') {
  HTMLDialogElement.prototype.showModal = function showModal() {
    this.open = true;
  };
  HTMLDialogElement.prototype.close = function close() {
    this.open = false;
  };
}

const originalError = console.error;
const originalWarn = console.warn;

const ALLOWED_WARNINGS: (string | RegExp)[] = [
  /React Router Future Flag Warning/,
];

function isAllowed(message: string, patterns: (string | RegExp)[]): boolean {
  return patterns.some(pattern =>
    typeof pattern === 'string' ? message.includes(pattern) : pattern.test(message)
  );
}

console.error = (...args: unknown[]) => {
  const message = args.map(a => (typeof a === 'string' ? a : (a instanceof Error ? a.message : JSON.stringify(a)))).join(' ');
  if (isAllowed(message, ALLOWED_WARNINGS)) {
    originalError(...args);
    return;
  }
  originalError(...args);
  throw new Error(`Unhandled console.error during test: ${message}`);
};

console.warn = (...args: unknown[]) => {
  const message = args.map(a => (typeof a === 'string' ? a : (a instanceof Error ? a.message : JSON.stringify(a)))).join(' ');
  if (isAllowed(message, ALLOWED_WARNINGS)) {
    originalWarn(...args);
    return;
  }
  originalWarn(...args);
  throw new Error(`Unhandled console.warn during test: ${message}`);
};

afterEach(() => {
  cleanup();
});
