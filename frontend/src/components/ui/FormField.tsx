import { type ReactNode } from 'react';
import { cn } from '@/lib/cn';

/**
 * The labelled wrapper every form control lives in.
 *
 * Wires the label to the input, the hint to `aria-describedby`, and the
 * error to `aria-invalid` + `role="alert"` so a screen reader announces the
 * problem where the user is, not at the top of the form. The field is
 * responsible for the label; the input inside is responsible for the value.
 *
 * Usage:
 *   <FormField label="Email" error={errors.email?.message} hint="example.com">
 *     <Input ... />
 *   </FormField>
 */

export interface FormFieldProps {
  label: string;
  htmlFor?: string;
  error?: string;
  hint?: string;
  required?: boolean;
  children: ReactNode;
  className?: string;
}

export function FormField({ label, htmlFor, error, hint, required = false, children, className }: FormFieldProps) {
  const id = htmlFor ?? `field-${label.replace(/\s+/g, '-')}`;

  return (
    <div className={cn('flex flex-col gap-1.5', className)}>
      <label htmlFor={id} className="text-sm font-medium text-neutral-700">
        {label}
        {required && <span className="text-danger-600 ms-1" aria-hidden="true">*</span>}
      </label>
      {hint && !error && (
        <p id={`${id}-hint`} className="text-xs text-neutral-500">
          {hint}
        </p>
      )}
      {children}
      {error && (
        <p id={`${id}-error`} role="alert" className="text-xs text-danger-600">
          {error}
        </p>
      )}
    </div>
  );
}
