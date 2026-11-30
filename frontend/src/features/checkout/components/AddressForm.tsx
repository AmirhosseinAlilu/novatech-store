import { useEffect, useMemo, useState } from 'react';
import { useProvinces, useCities } from '@/features/checkout/queries';
import { FormField } from '@/components/ui/FormField';
import { Input } from '@/components/ui/Input';
import { Button } from '@/components/ui/Button';
import { toLatinDigits } from '@/lib/formatters';
import type { AddressPayload } from '../types';

/**
 * International shipping address form — two-level State / Region -> City
 * selector backed by /api/v1/provinces with international ZIP/postal code
 * and E.164/US phone validation.
 */
interface AddressFormProps {
  initialValues?: Partial<AddressPayload>;
  serverErrors?: Record<string, string[]>;
  submitting?: boolean;
  submitLabel?: string;
  onSubmit: (payload: AddressPayload) => void;
  onCancel?: () => void;
}

function isValidInternationalPhone(raw: string): boolean {
  const cleaned = toLatinDigits(raw).replace(/[\s\-().]/g, '');
  return /^(?:\+?[1-9]\d{6,14}|00[1-9]\d{6,14}|[2-9]\d{9})$/.test(cleaned);
}

export function AddressForm({
  initialValues,
  serverErrors,
  submitting = false,
  submitLabel = 'Save Address',
  onSubmit,
  onCancel,
}: AddressFormProps) {
  const { data: provincesData } = useProvinces();
  const provinces = provincesData?.data ?? [];

  const [recipientName, setRecipientName] = useState(initialValues?.recipient_name ?? '');
  const [recipientPhone, setRecipientPhone] = useState(initialValues?.recipient_phone ?? '');
  const [provinceId, setProvinceId] = useState<number | null>(initialValues?.province_id ?? null);
  const [cityId, setCityId] = useState<number | null>(initialValues?.city_id ?? null);
  const [addressLine, setAddressLine] = useState(initialValues?.address_line ?? '');
  const [postalCode, setPostalCode] = useState(initialValues?.postal_code ?? '');
  const [plaque, setPlaque] = useState(initialValues?.plaque ?? '');
  const [unit, setUnit] = useState(initialValues?.unit ?? '');
  const [isDefault, setIsDefault] = useState(initialValues?.is_default ?? false);
  const [errors, setErrors] = useState<Record<string, string>>({});

  const { data: citiesData, isPending: citiesLoading } = useCities(provinceId);
  const cities = useMemo(() => citiesData?.data ?? [], [citiesData]);

  // A picked city must belong to the picked state/region — reset on change.
  useEffect(() => {
    setCityId((current) => (cities.some((c) => c.id === current) ? current : null));
  }, [cities]);

  useEffect(() => {
    if (serverErrors) {
      const next: Record<string, string> = {};
      for (const [field, messages] of Object.entries(serverErrors)) {
        if (messages[0]) next[field] = messages[0];
      }
      setErrors(next);
    }
  }, [serverErrors]);

  const validate = (): boolean => {
    const next: Record<string, string> = {};
    const phone = toLatinDigits(recipientPhone).trim();
    const postal = toLatinDigits(postalCode).trim();

    if (!recipientName.trim()) next.recipient_name = 'Recipient full name is required.';
    if (!isValidInternationalPhone(phone)) {
      next.recipient_phone = 'Enter a valid US or E.164 phone number (e.g. +1 555 234 5678).';
    }
    if (!provinceId) next.province_id = 'Please select a state or region.';
    if (!cityId) next.city_id = 'Please select a city.';
    if (addressLine.trim().length < 5) {
      next.address_line = 'Street address must be at least 5 characters.';
    }
    if (!/^[A-Za-z0-9\s-]{3,12}$/.test(postal)) {
      next.postal_code = 'Enter a valid ZIP or postal code (3–12 characters, e.g. 94104).';
    }

    setErrors(next);
    return Object.keys(next).length === 0;
  };

  const submit = (e: React.FormEvent) => {
    e.preventDefault();
    if (!validate()) return;

    onSubmit({
      recipient_name: recipientName.trim(),
      recipient_phone: toLatinDigits(recipientPhone).trim(),
      province_id: provinceId!,
      city_id: cityId!,
      address_line: addressLine.trim(),
      postal_code: toLatinDigits(postalCode).trim(),
      plaque: plaque.trim() || null,
      unit: unit.trim() || null,
      is_default: isDefault,
    });
  };

  return (
    <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
      <div className="grid gap-4 sm:grid-cols-2">
        <FormField label="Recipient Name" required error={errors.recipient_name}>
          <Input
            value={recipientName}
            onChange={(e) => setRecipientName(e.target.value)}
            placeholder="Alex Morgan"
          />
        </FormField>

        <FormField label="Phone Number" required error={errors.recipient_phone} hint="e.g. +1 (555) 234-5678">
          <Input
            value={recipientPhone}
            onChange={(e) => setRecipientPhone(e.target.value)}
            inputMode="tel"
            ltr
            placeholder="+1 (555) 234-5678"
          />
        </FormField>
      </div>

      <div className="grid gap-4 sm:grid-cols-2">
        <FormField label="State / Region" required error={errors.province_id}>
          <select
            value={provinceId ?? ''}
            onChange={(e) => {
              setProvinceId(e.target.value ? Number(e.target.value) : null);
              setCityId(null);
            }}
            className="w-full rounded-md border border-neutral-300 bg-white px-3 py-2 text-sm outline-none transition-colors focus:border-brand-500 focus:ring-2 focus:ring-brand-100"
          >
            <option value="">Select state / region…</option>
            {provinces.map((p) => (
              <option key={p.id} value={p.id}>
                {p.name}
              </option>
            ))}
          </select>
        </FormField>

        <FormField label="City" required error={errors.city_id}>
          <select
            value={cityId ?? ''}
            onChange={(e) => setCityId(e.target.value ? Number(e.target.value) : null)}
            disabled={!provinceId || citiesLoading}
            className="w-full rounded-md border border-neutral-300 bg-white px-3 py-2 text-sm outline-none transition-colors focus:border-brand-500 focus:ring-2 focus:ring-brand-100 disabled:cursor-not-allowed disabled:bg-neutral-50"
          >
            <option value="">
              {provinceId ? (citiesLoading ? 'Loading cities…' : 'Select city…') : 'Select a state / region first'}
            </option>
            {cities.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>
        </FormField>
      </div>

      <FormField label="Street Address" required error={errors.address_line}>
        <textarea
          value={addressLine}
          onChange={(e) => setAddressLine(e.target.value)}
          rows={2}
          className="w-full rounded-md border border-neutral-300 px-3 py-2 text-sm outline-none transition-colors focus:border-brand-500 focus:ring-2 focus:ring-brand-100"
          placeholder="548 Market Street, Suite 400"
        />
      </FormField>

      <div className="grid gap-4 sm:grid-cols-3">
        <FormField label="ZIP / Postal Code" required error={errors.postal_code} hint="e.g. 94104 or SW1A 1AA">
          <Input
            value={postalCode}
            onChange={(e) => setPostalCode(e.target.value)}
            maxLength={20}
            ltr
            placeholder="94104"
          />
        </FormField>

        <FormField label="Building / Suite" error={errors.plaque}>
          <Input value={plaque} onChange={(e) => setPlaque(e.target.value)} placeholder="Optional" ltr />
        </FormField>

        <FormField label="Apt / Unit" error={errors.unit}>
          <Input value={unit} onChange={(e) => setUnit(e.target.value)} placeholder="Optional" ltr />
        </FormField>
      </div>

      <label className="flex items-center gap-2 text-sm text-neutral-700">
        <input
          type="checkbox"
          checked={isDefault}
          onChange={(e) => setIsDefault(e.target.checked)}
          className="size-4 rounded border-neutral-300 text-brand-600 focus:ring-brand-500"
        />
        Save as default shipping address
      </label>

      <div className="flex gap-3 pt-2">
        <Button type="submit" loading={submitting} fullWidth={!onCancel}>
          {submitLabel}
        </Button>
        {onCancel && (
          <Button type="button" variant="ghost" onClick={onCancel} disabled={submitting}>
            Cancel
          </Button>
        )}
      </div>
    </form>
  );
}
