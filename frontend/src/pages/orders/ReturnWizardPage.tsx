import React, { useEffect, useState } from 'react';
import { useNavigate, useParams, Link } from 'react-router';
import { useQuery } from '@tanstack/react-query';
import {
  AlertCircle,
  ArrowLeft,
  ArrowRight,
  Check,
  CheckCircle2,
  Trash2,
  Upload,
} from 'lucide-react';
import { returnsApi } from '@/features/returns/api';
import {
  RETURN_CONDITION_LABELS,
  RETURN_REASON_LABELS,
  type ReturnCondition,
  type ReturnReasonCode,
} from '@/features/returns/types';
import { useReturnDraftStore } from '@/features/returns/useReturnDraftStore';
import { extractApiErrorMessage } from '@/lib/http';
import { paths } from '@/routes/paths';

export const ReturnWizardPage: React.FC = () => {
  const { number: orderNumber } = useParams<{ number: string }>();
  const navigate = useNavigate();

  const {
    step,
    setStep,
    items,
    selectItem,
    removeItem,
    updateItemQuantity,
    updateItemReason,
    updateItemCondition,
    customerNote,
    setCustomerNote,
    draftReturn,
    setDraftReturn,
    images,
    addImage,
    removeImage,
    isSubmitting,
    setIsSubmitting,
    reset,
  } = useReturnDraftStore();

  const [uploadError, setUploadError] = useState<string | null>(null);
  const [isUploading, setIsUploading] = useState(false);
  const [submitError, setSubmitError] = useState<string | null>(null);

  useEffect(() => {
    return () => {
      // Clean reset on unmount if left incomplete
    };
  }, []);

  const {
    data: eligibility,
    isLoading: isLoadingEligibility,
    error: eligibilityError,
  } = useQuery({
    queryKey: ['returns', 'eligibility', orderNumber],
    queryFn: () => returnsApi.getEligibility(orderNumber!),
    enabled: Boolean(orderNumber),
  });

  const selectedCount = Object.keys(items).length;
  const requiresEvidence = Object.values(items).some((item) =>
    [
      'defective',
      'damaged_in_transit',
      'wrong_item',
      'missing_parts',
      'not_as_described',
    ].includes(item.reason_code)
  );

  const handleCreateDraftAndNext = async () => {
    if (selectedCount === 0 || !orderNumber) return;
    setIsSubmitting(true);
    setSubmitError(null);

    try {
      const draftPayload = {
        order_number: orderNumber,
        customer_note: customerNote || undefined,
        items: Object.values(items).map((item) => ({
          order_item_id: item.order_item_id,
          quantity: item.quantity,
          reason_code: item.reason_code,
          condition: item.condition,
        })),
      };

      const draft = await returnsApi.createDraft(draftPayload);
      setDraftReturn(draft);
      setStep(2);
    } catch (err: unknown) {
      setSubmitError(
        extractApiErrorMessage(err, 'Failed to create return draft. Please try again.')
      );
    } finally {
      setIsSubmitting(false);
    }
  };

  const handleFileUpload = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file || !draftReturn) return;

    if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
      setUploadError('Only JPEG, PNG, and WebP image formats are allowed.');
      return;
    }

    if (file.size > 10 * 1024 * 1024) {
      setUploadError('Maximum allowed image size is 10 MB.');
      return;
    }

    setIsUploading(true);
    setUploadError(null);

    try {
      const uploaded = await returnsApi.uploadImage(draftReturn.number, file);
      addImage(uploaded);
    } catch (err: unknown) {
      setUploadError(
        extractApiErrorMessage(err, 'Failed to upload image.')
      );
    } finally {
      setIsUploading(false);
      e.target.value = '';
    }
  };

  const handleFinalSubmit = async () => {
    if (!draftReturn) return;
    setIsSubmitting(true);
    setSubmitError(null);

    try {
      await returnsApi.submit(draftReturn.number);
      reset();
      navigate(paths.accountReturnDetail(draftReturn.number));
    } catch (err: unknown) {
      setSubmitError(
        extractApiErrorMessage(err, 'Failed to submit return request. Please try again.')
      );
    } finally {
      setIsSubmitting(false);
    }
  };

  if (isLoadingEligibility) {
    return (
      <div className="mx-auto max-w-4xl px-4 py-12 text-center">
        <div className="inline-block h-8 w-8 animate-spin rounded-full border-4 border-primary border-t-transparent" />
        <p className="mt-4 text-sm text-slate-500">Checking order return eligibility...</p>
      </div>
    );
  }

  if (eligibilityError || !eligibility) {
    return (
      <div className="mx-auto max-w-2xl px-4 py-12 text-center">
        <div className="rounded-xl border border-rose-200 bg-rose-50 p-6 text-rose-800">
          <AlertCircle className="mx-auto h-8 w-8 text-rose-600" />
          <h2 className="mt-2 text-lg font-bold">Failed to Load Return Details</h2>
          <p className="mt-1 text-sm">Unable to check return eligibility for this order.</p>
          <Link
            to={orderNumber ? paths.orderDetail(orderNumber) : paths.accountOrders()}
            className="mt-4 inline-flex items-center gap-2 rounded-lg bg-rose-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-rose-700"
          >
            Back to Order
          </Link>
        </div>
      </div>
    );
  }

  if (!eligibility.eligible) {
    return (
      <div className="mx-auto max-w-2xl px-4 py-12">
        <div className="rounded-2xl border border-amber-200 bg-amber-50 p-6">
          <div className="flex items-start gap-3">
            <AlertCircle className="h-6 w-6 shrink-0 text-amber-600" />
            <div>
              <h2 className="text-base font-bold text-amber-900">
                This order is currently not eligible for a return
              </h2>
              <ul className="mt-3 list-inside list-disc space-y-1 text-xs text-amber-800">
                {eligibility.reasons.map((r, i) => (
                  <li key={i}>{r}</li>
                ))}
              </ul>
              <div className="mt-6">
                <Link
                  to={paths.orderDetail(orderNumber!)}
                  className="inline-flex items-center gap-2 rounded-lg border border-amber-300 bg-white px-4 py-2 text-xs font-medium text-amber-900 shadow-sm transition hover:bg-amber-100/50"
                >
                  <ArrowLeft className="h-4 w-4" />
                  Back to Order Details
                </Link>
              </div>
            </div>
          </div>
        </div>
      </div>
    );
  }

  return (
    <div className="mx-auto max-w-4xl px-4 py-8">
      {/* Wizard Header & Stepper */}
      <div className="mb-8">
        <div className="flex items-center justify-between">
          <div>
            <h1 className="text-xl font-bold text-slate-900">Return Request</h1>
            <p className="text-xs text-slate-500">Order #{orderNumber}</p>
          </div>
          <Link
            to={paths.orderDetail(orderNumber!)}
            className="text-xs text-slate-500 transition hover:text-slate-800"
          >
            Cancel &amp; Go Back
          </Link>
        </div>

        {/* Stepper Progress */}
        <div className="mt-6 flex items-center justify-between border-y border-slate-200/80 py-4">
          <div className="flex items-center gap-2">
            <span
              className={`flex h-7 w-7 items-center justify-center rounded-full text-xs font-bold ${
                step >= 1 ? 'bg-primary text-white' : 'bg-slate-100 text-slate-500'
              }`}
            >
              {step > 1 ? <Check className="h-4 w-4" /> : '1'}
            </span>
            <span className={`text-xs font-medium ${step >= 1 ? 'text-slate-900' : 'text-slate-400'}`}>
              Select Items &amp; Reason
            </span>
          </div>

          <div className="h-[2px] flex-1 bg-slate-200 mx-3" />

          <div className="flex items-center gap-2">
            <span
              className={`flex h-7 w-7 items-center justify-center rounded-full text-xs font-bold ${
                step >= 2 ? 'bg-primary text-white' : 'bg-slate-100 text-slate-500'
              }`}
            >
              {step > 2 ? <Check className="h-4 w-4" /> : '2'}
            </span>
            <span className={`text-xs font-medium ${step >= 2 ? 'text-slate-900' : 'text-slate-400'}`}>
              Photos &amp; Details
            </span>
          </div>

          <div className="h-[2px] flex-1 bg-slate-200 mx-3" />

          <div className="flex items-center gap-2">
            <span
              className={`flex h-7 w-7 items-center justify-center rounded-full text-xs font-bold ${
                step >= 3 ? 'bg-primary text-white' : 'bg-slate-100 text-slate-500'
              }`}
            >
              3
            </span>
            <span className={`text-xs font-medium ${step >= 3 ? 'text-slate-900' : 'text-slate-400'}`}>
              Review &amp; Submit
            </span>
          </div>
        </div>
      </div>

      {submitError && (
        <div className="mb-6 rounded-xl border border-rose-200 bg-rose-50 p-4 text-xs text-rose-800">
          {submitError}
        </div>
      )}

      {/* STEP 1: Select Items & Reasons */}
      {step === 1 && (
        <div className="space-y-6">
          <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 className="text-sm font-bold text-slate-900 mb-4">
              Which items would you like to return?
            </h2>

            <div className="divide-y divide-slate-100">
              {eligibility.items.map((item) => {
                const isSelected = Boolean(items[item.order_item_id]);
                const draftItem = items[item.order_item_id];

                return (
                  <div key={item.order_item_id} className="py-4 first:pt-0 last:pb-0">
                    <div className="flex items-start gap-4">
                      <input
                        type="checkbox"
                        id={`item-${item.order_item_id}`}
                        disabled={!item.is_returnable || item.remaining_returnable_quantity <= 0}
                        checked={isSelected}
                        onChange={(e) => {
                          if (e.target.checked) {
                            selectItem({
                              order_item_id: item.order_item_id,
                              product_name: item.product_name,
                              unit_price: 0,
                              max_quantity: item.remaining_returnable_quantity,
                              quantity: 1,
                              reason_code: 'defective',
                              condition: 'opened_unused',
                            });
                          } else {
                            removeItem(item.order_item_id);
                          }
                        }}
                        className="mt-1 h-4 w-4 rounded border-slate-300 text-primary focus:ring-primary"
                      />

                      <div className="flex-1">
                        <label
                          htmlFor={`item-${item.order_item_id}`}
                          className="text-sm font-semibold text-slate-900 cursor-pointer"
                        >
                          {item.product_name}
                        </label>

                        {!item.is_returnable || item.remaining_returnable_quantity <= 0 ? (
                          <div className="mt-1 space-y-0.5">
                            {item.ineligible_reasons.map((reason, idx) => (
                              <p key={idx} className="text-xs text-rose-600">
                                • {reason}
                              </p>
                            ))}
                          </div>
                        ) : (
                          <p className="mt-1 text-xs text-slate-500">
                            Returnable quantity: {item.remaining_returnable_quantity} (of{' '}
                            {item.purchased_quantity} purchased)
                          </p>
                        )}

                        {/* If selected, render quantity, reason and condition controls */}
                        {isSelected && draftItem && (
                          <div className="mt-4 grid grid-cols-1 sm:grid-cols-3 gap-3 rounded-lg border border-slate-100 bg-slate-50/60 p-3">
                            <div>
                              <label className="block text-xs text-slate-600 mb-1">
                                Return Quantity:
                              </label>
                              <select
                                value={draftItem.quantity}
                                onChange={(e) =>
                                  updateItemQuantity(
                                    item.order_item_id,
                                    parseInt(e.target.value, 10)
                                  )
                                }
                                className="w-full rounded-md border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-800"
                              >
                                {Array.from(
                                  { length: item.remaining_returnable_quantity },
                                  (_, i) => i + 1
                                ).map((n) => (
                                  <option key={n} value={n}>
                                    {n}
                                  </option>
                                ))}
                              </select>
                            </div>

                            <div>
                              <label className="block text-xs text-slate-600 mb-1">
                                Return Reason:
                              </label>
                              <select
                                value={draftItem.reason_code}
                                onChange={(e) =>
                                  updateItemReason(
                                    item.order_item_id,
                                    e.target.value as ReturnReasonCode
                                  )
                                }
                                className="w-full rounded-md border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-800"
                              >
                                {Object.entries(RETURN_REASON_LABELS).map(([code, label]) => (
                                  <option key={code} value={code}>
                                    {label}
                                  </option>
                                ))}
                              </select>
                            </div>

                            <div>
                              <label className="block text-xs text-slate-600 mb-1">
                                Item Condition:
                              </label>
                              <select
                                value={draftItem.condition}
                                onChange={(e) =>
                                  updateItemCondition(
                                    item.order_item_id,
                                    e.target.value as ReturnCondition
                                  )
                                }
                                className="w-full rounded-md border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-800"
                              >
                                {Object.entries(RETURN_CONDITION_LABELS).map(
                                  ([code, label]) => (
                                    <option key={code} value={code}>
                                      {label}
                                    </option>
                                  )
                                )}
                              </select>
                            </div>
                          </div>
                        )}
                      </div>
                    </div>
                  </div>
                );
              })}
            </div>
          </div>

          <div className="flex justify-end">
            <button
              type="button"
              disabled={selectedCount === 0 || isSubmitting}
              onClick={handleCreateDraftAndNext}
              className="inline-flex items-center gap-2 rounded-xl bg-primary px-6 py-2.5 text-xs font-bold text-white shadow-sm transition hover:bg-primary/90 disabled:opacity-50"
            >
              {isSubmitting ? 'Saving...' : 'Next: Photos & Details'}
              <ArrowRight className="h-4 w-4" />
            </button>
          </div>
        </div>
      )}

      {/* STEP 2: Images & Customer Note */}
      {step === 2 && (
        <div className="space-y-6">
          <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 className="text-sm font-bold text-slate-900 mb-2">
              Upload Photos &amp; Documentation
            </h2>
            <p className="text-xs text-slate-500 mb-4">
              {requiresEvidence
                ? 'Because you selected a defect or discrepancy reason, at least one photo of the item or packaging is required.'
                : 'You can optionally upload photos to help speed up the return inspection process.'}
            </p>

            {uploadError && (
              <div className="mb-4 rounded-lg border border-rose-200 bg-rose-50 p-3 text-xs text-rose-700">
                {uploadError}
              </div>
            )}

            {/* Upload Zone */}
            <div className="mb-4 flex flex-col items-center justify-center rounded-xl border-2 border-dashed border-slate-200 p-6 text-center transition hover:border-slate-300">
              <Upload className="h-8 w-8 text-slate-400 mb-2" />
              <label
                htmlFor="file-upload"
                className="cursor-pointer text-xs font-semibold text-primary hover:underline"
              >
                Choose Image (Max 10 MB)
              </label>
              <input
                id="file-upload"
                type="file"
                accept="image/jpeg,image/png,image/webp"
                disabled={isUploading}
                onChange={handleFileUpload}
                className="hidden"
              />
              <p className="mt-1 text-[11px] text-slate-400">JPEG, PNG, WebP</p>
              {isUploading && (
                <p className="mt-2 text-xs text-slate-600 animate-pulse">Uploading...</p>
              )}
            </div>

            {/* Uploaded Thumbnails */}
            {images.length > 0 && (
              <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                {images.map((img) => (
                  <div
                    key={img.id}
                    className="group relative aspect-square overflow-hidden rounded-lg border border-slate-200 bg-slate-50"
                  >
                    <img
                      src={img.preview_url}
                      alt={img.file_name}
                      className="h-full w-full object-cover"
                    />
                    <button
                      type="button"
                      onClick={() => removeImage(img.id)}
                      className="absolute top-1.5 start-1.5 rounded-full bg-rose-600/90 p-1 text-white opacity-0 transition group-hover:opacity-100"
                      title="Remove image"
                    >
                      <Trash2 className="h-3 w-3" />
                    </button>
                  </div>
                ))}
              </div>
            )}

            {/* Customer Note */}
            <div className="mt-6">
              <label className="block text-xs font-semibold text-slate-800 mb-1.5">
                Additional Details (Optional):
              </label>
              <textarea
                rows={3}
                value={customerNote}
                onChange={(e) => setCustomerNote(e.target.value)}
                placeholder="Describe the return reason, packaging condition, or defect..."
                className="w-full rounded-xl border border-slate-200 p-3 text-xs text-slate-800 focus:border-primary focus:ring-1 focus:ring-primary"
              />
            </div>
          </div>

          <div className="flex items-center justify-between">
            <button
              type="button"
              onClick={() => setStep(1)}
              className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
            >
              <ArrowLeft className="h-4 w-4" />
              Previous Step
            </button>

            <button
              type="button"
              disabled={requiresEvidence && images.length === 0}
              onClick={() => setStep(3)}
              className="inline-flex items-center gap-1.5 rounded-xl bg-primary px-6 py-2.5 text-xs font-bold text-white shadow-sm transition hover:bg-primary/90 disabled:opacity-50"
            >
              Next: Review
              <ArrowRight className="h-4 w-4" />
            </button>
          </div>
        </div>
      )}

      {/* STEP 3: Review & Final Confirmation */}
      {step === 3 && (
        <div className="space-y-6">
          <div className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
            <h2 className="text-sm font-bold text-slate-900 mb-4">
              Review &amp; Confirm Return Request
            </h2>

            <div className="space-y-3 divide-y divide-slate-100">
              {Object.values(items).map((item) => (
                <div key={item.order_item_id} className="pt-3 first:pt-0">
                  <div className="flex items-center justify-between">
                    <span className="text-xs font-bold text-slate-800">
                      {item.product_name}
                    </span>
                    <span className="text-xs font-semibold text-slate-700">
                      Qty: {item.quantity}
                    </span>
                  </div>
                  <div className="mt-1 flex gap-4 text-[11px] text-slate-500">
                    <span>Reason: {RETURN_REASON_LABELS[item.reason_code]}</span>
                    <span>Condition: {RETURN_CONDITION_LABELS[item.condition]}</span>
                  </div>
                </div>
              ))}
            </div>

            {images.length > 0 && (
              <div className="mt-4 pt-4 border-t border-slate-100">
                <span className="text-xs font-medium text-slate-600 block mb-2">
                  Uploaded Photos ({images.length}):
                </span>
                <div className="flex gap-2">
                  {images.map((img) => (
                    <img
                      key={img.id}
                      src={img.preview_url}
                      alt={img.file_name}
                      className="h-12 w-12 rounded-lg object-cover border border-slate-200"
                    />
                  ))}
                </div>
              </div>
            )}

            {customerNote && (
              <div className="mt-4 rounded-lg bg-slate-50 p-3 text-xs text-slate-700">
                <span className="font-semibold block mb-0.5">Your Note:</span>
                {customerNote}
              </div>
            )}

            <div className="mt-6 rounded-xl border border-sky-200 bg-sky-50 p-4 text-xs text-sky-800">
              <h3 className="font-bold mb-1">What Happens Next:</h3>
              <ul className="list-inside list-disc space-y-1 text-[11px]">
                <li>Our support team will review your request within 24 to 48 business hours.</li>
                <li>Once approved, warehouse shipping instructions will appear on this page and via SMS/email.</li>
                <li>Refunds are issued to your original payment method after physical inspection.</li>
              </ul>
            </div>
          </div>

          <div className="flex items-center justify-between">
            <button
              type="button"
              disabled={isSubmitting}
              onClick={() => setStep(2)}
              className="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50"
            >
              <ArrowLeft className="h-4 w-4" />
              Previous Step
            </button>

            <button
              type="button"
              disabled={isSubmitting}
              onClick={handleFinalSubmit}
              className="inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-6 py-2.5 text-xs font-bold text-white shadow-sm transition hover:bg-emerald-700 disabled:opacity-50"
            >
              {isSubmitting ? (
                'Submitting...'
              ) : (
                <>
                  <CheckCircle2 className="h-4 w-4" />
                  Submit Return Request
                </>
              )}
            </button>
          </div>
        </div>
      )}
    </div>
  );
};

export default ReturnWizardPage;
