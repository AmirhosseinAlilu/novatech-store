import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router';
import {
  useAddresses,
  useDestroyAddress,
  useStoreAddress,
  useUpdateAddress,
} from '@/features/checkout/queries';
import { useCheckoutStore } from '@/stores/checkoutStore';
import { AddressForm } from '@/features/checkout/components/AddressForm';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Dialog } from '@/components/ui/Dialog';
import { Skeleton } from '@/components/ui/Skeleton';
import { EmptyState } from '@/components/common/EmptyState';
import { toastStore } from '@/stores/toastStore';
import { ApiError } from '@/lib/http';
import type { Address, AddressPayload } from '@/features/checkout/types';
import { MapPin, Pencil, Plus, Star, Trash2 } from 'lucide-react';

/**
 * The checkout's address step — pick a saved address or write a new one.
 *
 * The store's `addressId` is the answer the step produces; the summary
 * picks it up on the next render.
 */
export default function AddressStepPage() {
  const navigate = useNavigate();
  const { data, isPending } = useAddresses();
  const setAddressId = useCheckoutStore((s) => s.setAddressId);
  const setStep = useCheckoutStore((s) => s.setStep);
  const addressId = useCheckoutStore((s) => s.addressId);
  const destroy = useDestroyAddress();
  const storeAddress = useStoreAddress();
  const updateAddress = useUpdateAddress();
  const [showForm, setShowForm] = useState(false);
  const [editing, setEditing] = useState<Address | null>(null);
  const [removing, setRemoving] = useState<Address | null>(null);
  const [serverErrors, setServerErrors] = useState<Record<string, string[]> | undefined>();

  const addresses = data?.data ?? [];

  useEffect(() => {
    if (!addressId && addresses.length > 0) {
      const defaultAddr = addresses.find((a) => a.is_default) ?? addresses[0];
      if (defaultAddr) {
        setAddressId(defaultAddr.id);
      }
    }
  }, [addressId, addresses, setAddressId]);

  const saveAddress = (payload: AddressPayload) => {
    setServerErrors(undefined);
    const done = {
      onSuccess: (res: { success: boolean; data?: { id: number } | null }) => {
        const id = res && 'data' in res && res.data ? res.data.id : null;
        if (id) setAddressId(id);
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
      updateAddress.mutate({ id: editing.id, payload }, done as never);
    } else {
      storeAddress.mutate(payload, done as never);
    }
  };

  const continueToShipping = () => {
    if (!addressId) {
      toastStore.getState().error('Please select an address first.');
      return;
    }
    setStep('shipping');
    navigate('/checkout/shipping');
  };

  return (
    <div className="flex flex-col gap-4">
      {isPending ? (
        <div className="flex flex-col gap-3">
          {Array.from({ length: 2 }).map((_, i) => (
            <Skeleton key={i} className="h-24 w-full rounded-lg" />
          ))}
        </div>
      ) : addresses.length === 0 && !showForm ? (
        <EmptyState
          icon={<MapPin className="size-10" />}
          title="No addresses saved yet"
          description="Add a shipping address to continue with your order."
          action={
            <Button onClick={() => setShowForm(true)}>
              <Plus className="size-4" aria-hidden="true" />
              Add Address
            </Button>
          }
        />
      ) : (
        <>
          <div className="flex flex-col gap-3" role="radiogroup" aria-label="Select shipping address">
            {addresses.map((address) => {
              const selected = addressId === address.id;
              return (
                <Card
                  key={address.id}
                  role="radio"
                  aria-checked={selected}
                  tabIndex={0}
                  onClick={() => setAddressId(address.id)}
                  onKeyDown={(e) => {
                    if (e.key === 'Enter' || e.key === ' ') {
                      e.preventDefault();
                      setAddressId(address.id);
                    }
                  }}
                  className={
                    'cursor-pointer border-2 p-4 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 ' +
                    (selected
                      ? 'border-brand-500 bg-brand-50'
                      : 'border-neutral-200 hover:border-neutral-300')
                  }
                >
                  <div className="flex items-start justify-between gap-4">
                    <div className="min-w-0 flex-1">
                      <div className="flex items-center gap-2">
                        <p className="font-medium">{address.recipient_name}</p>
                        {address.is_default && (
                          <span className="flex items-center gap-1 rounded-full bg-neutral-100 px-2 py-0.5 text-xs text-neutral-600">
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
                    <div className="flex shrink-0 gap-1">
                      <button
                        type="button"
                        onClick={(e) => {
                          e.stopPropagation();
                          setEditing(address);
                          setShowForm(true);
                        }}
                        className="rounded p-1.5 text-neutral-500 hover:bg-neutral-100 hover:text-neutral-700"
                        aria-label="Edit address"
                      >
                        <Pencil className="size-4" aria-hidden="true" />
                      </button>
                      <button
                        type="button"
                        onClick={(e) => {
                          e.stopPropagation();
                          setRemoving(address);
                        }}
                        className="rounded p-1.5 text-neutral-500 hover:bg-danger-50 hover:text-danger-600"
                        aria-label="Delete address"
                      >
                        <Trash2 className="size-4" aria-hidden="true" />
                      </button>
                    </div>
                  </div>
                </Card>
              );
            })}
          </div>

          {!showForm && (
            <Button
              variant="secondary"
              onClick={() => {
                setEditing(null);
                setShowForm(true);
              }}
              className="self-start"
            >
              <Plus className="size-4" aria-hidden="true" />
              New Address
            </Button>
          )}
        </>
      )}

      {showForm && (
        <Card className="border-neutral-200 p-4">
          <h2 className="mb-4 font-medium">{editing ? 'Edit Address' : 'New Address'}</h2>
          <AddressForm
            initialValues={editing ?? undefined}
            serverErrors={serverErrors}
            submitting={storeAddress.isPending || updateAddress.isPending}
            submitLabel={editing ? 'Save Changes' : 'Save Address'}
            onSubmit={saveAddress}
            onCancel={() => {
              setShowForm(false);
              setEditing(null);
              setServerErrors(undefined);
            }}
          />
        </Card>
      )}

      <div className="mt-4 flex justify-end">
        <Button onClick={continueToShipping} disabled={!addressId}>
          Continue to Shipping
        </Button>
      </div>

      <Dialog open={removing !== null} onClose={() => setRemoving(null)} title="Delete Address">
        <p className="text-sm text-neutral-600">Are you sure you want to delete this address?</p>
        <div className="mt-4 flex justify-end gap-3">
          <Button variant="ghost" onClick={() => setRemoving(null)}>
            Cancel
          </Button>
          <Button
            variant="danger"
            loading={destroy.isPending}
            onClick={() => {
              if (!removing) return;
              destroy.mutate(removing.id, {
                onSuccess: () => {
                  if (addressId === removing.id) setAddressId(null);
                  setRemoving(null);
                  toastStore.getState().success('Address deleted.');
                },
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
