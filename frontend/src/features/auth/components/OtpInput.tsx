import React, { useEffect, useRef } from 'react';
import { toLatinDigits } from '@/lib/formatters';

interface OtpInputProps {
  value: string;
  onChange: (value: string) => void;
  length?: number;
  disabled?: boolean;
  autoFocus?: boolean;
  hasError?: boolean;
}

export function OtpInput({
  value,
  onChange,
  length = 6,
  disabled = false,
  autoFocus = true,
  hasError = false,
}: OtpInputProps) {
  const inputRefs = useRef<(HTMLInputElement | null)[]>([]);

  // Split value into array of single characters
  const digits = Array.from({ length }, (_, i) => value[i] || '');

  useEffect(() => {
    if (autoFocus && inputRefs.current[0]) {
      inputRefs.current[0].focus();
    }
  }, [autoFocus]);

  const handleChange = (index: number, e: React.ChangeEvent<HTMLInputElement>) => {
    const rawVal = e.target.value;
    const normalized = toLatinDigits(rawVal).replace(/\D/g, '');

    if (!normalized) {
      // Empty/delete
      const newDigits = [...digits];
      newDigits[index] = '';
      onChange(newDigits.join(''));
      return;
    }

    if (normalized.length > 1) {
      // Multiple characters pasted into single field
      handlePasted(normalized);
      return;
    }

    const newChar = normalized.slice(-1);
    const newDigits = [...digits];
    newDigits[index] = newChar;
    const combined = newDigits.join('');
    onChange(combined);

    // Focus next box
    if (index < length - 1 && inputRefs.current[index + 1]) {
      inputRefs.current[index + 1]?.focus();
    }
  };

  const handleKeyDown = (index: number, e: React.KeyboardEvent<HTMLInputElement>) => {
    if (e.key === 'Backspace' && !digits[index] && index > 0) {
      // Focus previous input on backspace if current is empty
      inputRefs.current[index - 1]?.focus();
    } else if (e.key === 'ArrowLeft' && index < length - 1) {
      inputRefs.current[index + 1]?.focus();
    } else if (e.key === 'ArrowRight' && index > 0) {
      inputRefs.current[index - 1]?.focus();
    }
  };

  const handlePasted = (pastedText: string) => {
    const cleaned = toLatinDigits(pastedText).replace(/\D/g, '').slice(0, length);
    onChange(cleaned);
    const targetIndex = Math.min(cleaned.length, length - 1);
    inputRefs.current[targetIndex]?.focus();
  };

  const onPaste = (e: React.ClipboardEvent<HTMLInputElement>) => {
    e.preventDefault();
    const pasted = e.clipboardData.getData('text');
    handlePasted(pasted);
  };

  return (
    <div
      className="flex items-center justify-center gap-2.5 dir-ltr"
      dir="ltr"
      role="group"
      aria-label="6-digit verification code"
    >
      {digits.map((digit, idx) => (
        <input
          key={idx}
          ref={(el) => {
            inputRefs.current[idx] = el;
          }}
          type="text"
          inputMode="numeric"
          pattern="[0-9]*"
          maxLength={1}
          value={digit}
          disabled={disabled}
          onChange={(e) => handleChange(idx, e)}
          onKeyDown={(e) => handleKeyDown(idx, e)}
          onPaste={onPaste}
          className={`h-12 w-11 rounded-lg border text-center text-xl font-bold transition-all focus:outline-none focus:ring-2 sm:h-14 sm:w-12 sm:text-2xl ${
            hasError
              ? 'border-red-500 text-red-600 focus:border-red-500 focus:ring-red-200 dark:border-red-500/80 dark:focus:ring-red-950/50'
              : digit
                ? 'border-primary-600 bg-primary-50/20 text-foreground focus:border-primary-600 focus:ring-primary-200 dark:border-primary-500 dark:focus:ring-primary-950/50'
                : 'border-border bg-card text-foreground focus:border-primary-500 focus:ring-primary-100 dark:focus:ring-primary-950/30'
          } ${disabled ? 'cursor-not-allowed opacity-50' : ''}`}
          aria-label={`Digit ${idx + 1}`}
        />
      ))}
    </div>
  );
}
