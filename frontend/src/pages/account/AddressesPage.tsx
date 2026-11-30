import { useState } from 'react';
import { useAddresses, useDestroyAddress, useStoreAddress, useUpdateAddress } from '@/features/checkout/queries';
import { AddressForm } from '@/features/checkout/components/AddressForm';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Dialog } from '@/components/ui/Dialog';
import { Skeleton } from '@/components/ui/Skeleton';
import { EmptyState } from '@/components/common/EmptyState';
import { toastStore } from '@/stores/toastStore';
import { ApiError } from '@/lib/http';
import type { Address } from '@/features/checkout/types';
import { MapPin, Pencil, Plus, Star, Trash2 } from 'lucide-react';

/**
 * The account's address book — the same CRUD the checkout's address step
 * uses, but standalone so a customer can manage addresses outside a
 * purchase.
 */
export default function AddressesPage() {
  const { data, isPending } = useAddresses();
  const storeAddress = useStoreAddress();
  const updateAddress = useUpdateAddress();
  const destroy = useDestroyAddress();
  const [showForm, setShowForm] = useState(false);
  const [editing, setEditing] = useState<Address | null>(null);
  const [removing, setRemoving] = useState<Address | null>(null);
  const [serverErrors, setServerErrors] = useState<Record<string, string[]> | undefined>();

  const addresses = data?.data ?? [];
  const saving = storeAddress.isPending || updateAddress.isPending;

  const save = (payload: Parameters<typeof storeAddress.mutate>[0]) => {
    setServerErrors(undefined);
    const done = {
      onSuccess: () => {
        setShowForm(false);
        setEditing(null);
        toastStore.getState().success(editing ? 'Address updated.' : 'Address saved.');
      },
      onError: (error: unknown) => {
        if (error instanceof ApiError && error.status === 422) {
          setServerErrors(error.fieldErrors);
        } else {
          toastStore.getState().error('Failed to save address.');
        }
      },
    };

    if (editing) {
      updateAddress.mutate({ id: editing.id, payload }, done);
    } else {
      storeAddress.mutate(payload, done);
    }
  };

  const setDefault = (address: Address) => {
    if (address.is_default) return;
    updateAddress.mutate(
      { id: address.id, payload: { is_default: true } },
      {
        onSuccess: () => toastStore.getState().success('Default address updated.'),
        onError: () => toastStore.getState().error('Failed to update default address.'),
      },
    );
  };

  return (
    <div className="flex flex-col gap-4">
      <div className="flex items-center justify-between">
        <h1 className="text-xl font-bold">My Addresses</h1>
        {!showForm && (
          <Button size="sm" onClick={() => { setEditing(null); setShowForm(true); setServerErrors(undefined); }}>
            <Plus className="size-4" aria-hidden="true" />
            New Address
          </Button>
        )}
      </div>

      {showForm && (
        <Card className="border-neutral-200 p-4">
          <h2 className="mb-4 font-medium">{editing ? 'Edit Address' : 'New Address'}</h2>
          <AddressForm
            initialValues={editing ?? undefined}
            serverErrors={serverErrors}
            submitting={saving}
            submitLabel={editing ? 'Save Changes' : 'Save Address'}
            onSubmit={save}
            onCancel={() => { setShowForm(false); setEditing(null); setServerErrors(undefined); }}
          />
        </Card>
      )}

      {isPending ? (
        <div className="flex flex-col gap-3">
          {Array.from({ length: 3 }).map((_, i) => (
            <Skeleton key={i} className="h-24 w-full rounded-lg" />
          ))}
        </div>
      ) : addresses.length === 0 ? (
        <EmptyState
          icon={<MapPin className="size-10" />}
          title="No addresses saved yet"
          description="Save an address for faster checkout."
        />
      ) : (
        <div className="grid gap-3 sm:grid-cols-2">
          {addresses.map((address) => (
            <Card key={address.id} className="flex flex-col justify-between p-4">
              <div>
                <div className="flex items-center gap-2">
                  <p className="font-medium">{address.recipient_name}</p>
                  {address.is_default && (
                    <span className="flex items-center gap-1 rounded-full bg-brand-50 px-2 py-0.5 text-xs text-brand-700">
                      <Star className="size-3" aria-hidden="true" />
                      Default
                    </span>
                  )}
                </div>
                <p className="mt-1 text-sm text-neutral-600">
                  {address.address_line}, {address.city.name}, {address.province.name}
                </p>
                <p className="mt-1 text-xs text-neutral-500">
                  {address.recipient_phone} · ZIP {address.postal_code}
                </p>
              </div>
              <div className="mt-3 flex items-center justify-between border-t border-neutral-100 pt-3">
                {!address.is_default ? (
                  <button
                    type="button"
                    onClick={() => setDefault(address)}
                    className="text-xs text-brand-600 hover:underline"
                  >
                    Set as default
                  </button>
                ) : (
                  <span />
                )}
                <div className="flex gap-1">
                  <button
                    type="button"
                    onClick={() => { setEditing(address); setShowForm(true); setServerErrors(undefined); }}
                    className="rounded p-1.5 text-neutral-500 hover:bg-neutral-100 hover:text-neutral-700"
                    aria-label="Edit address"
                  >
                    <Pencil className="size-4" aria-hidden="true" />
                  </button>
                  <button
                    type="button"
                    onClick={() => setRemoving(address)}
                    className="rounded p-1.5 text-neutral-500 hover:bg-danger-50 hover:text-danger-600"
                    aria-label="Delete address"
                  >
                    <Trash2 className="size-4" aria-hidden="true" />
                  </button>
                </div>
              </div>
            </Card>
          ))}
        </div>
      )}

      <Dialog open={removing !== null} onClose={() => setRemoving(null)} title="Delete Address">
        <p className="text-sm text-neutral-600">Are you sure you want to delete this address?</p>
        <div className="mt-4 flex justify-end gap-3">
          <Button variant="ghost" onClick={() => setRemoving(null)}>Cancel</Button>
          <Button
            variant="danger"
            loading={destroy.isPending}
            onClick={() => {
              if (!removing) return;
              destroy.mutate(removing.id, {
                onSuccess: () => { setRemoving(null); toastStore.getState().success('Address deleted.'); },
                onError: () => toastStore.getState().error('Failed to delete address.'),
              });
            }}
          >
            Delete
          </Button>
        </div>
      </Dialog>
    </div>
  );
}
