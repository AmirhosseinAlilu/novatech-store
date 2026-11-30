import { clsx, type ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

/**
 * Class names, merged.
 *
 * `clsx` handles conditional logic (`cn('base', condition && 'extra')`),
 * `tailwind-merge` resolves Tailwind conflicts (`px-2 px-4` → `px-4`) so a
 * variant class can override a base class without both landing on the element.
 */
export function cn(...inputs: ClassValue[]): string {
  return twMerge(clsx(inputs));
}
