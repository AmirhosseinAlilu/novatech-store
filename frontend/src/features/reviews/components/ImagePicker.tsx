import { useEffect, useRef, useState } from 'react';
import { Camera, X } from 'lucide-react';
import { toastStore } from '@/stores/toastStore';
import { formatNumber } from '@/lib/formatters';

const ACCEPTED = ['image/jpeg', 'image/png', 'image/webp'];

interface PendingImage {
  file: File;
  preview: string;
  name: string;
}

/**
 * The image picker — up to `maxImages` files, each validated by type and
 * size on the client before it ever reaches the server.
 *
 * `URL.createObjectURL` previews are revoked the moment the image leaves
 * the picker or the component unmounts — an image blob that lingers is
 * memory the page is holding for no reason.
 */
export function ImagePicker({
  maxImages,
  maxKb,
  onChange,
  disabled,
}: {
  maxImages: number;
  maxKb: number;
  onChange: (files: File[]) => void;
  disabled?: boolean;
}) {
  const [images, setImages] = useState<PendingImage[]>([]);
  const inputRef = useRef<HTMLInputElement>(null);

  // Revoke any preview URL on unmount — the remove() path revokes the
  // one being deleted, so this is just the safety net for the rest.
  const imagesRef = useRef(images);
  imagesRef.current = images;
  useEffect(() => {
    return () => {
      imagesRef.current.forEach((img) => URL.revokeObjectURL(img.preview));
    };
  }, []);

  const addFiles = (files: FileList | null) => {
    if (!files || files.length === 0) return;

    const allowed = maxImages - images.length;
    if (allowed <= 0) {
      toastStore.getState().error(`Up to ${formatNumber(maxImages)} photos are allowed.`);
      return;
    }

    const valid: PendingImage[] = [];

    for (const file of Array.from(files).slice(0, allowed)) {
      if (!ACCEPTED.includes(file.type)) {
        toastStore.getState().error(`"${file.name}" is not supported. Only JPEG, PNG, or WebP.`);
        continue;
      }
      if (file.size > maxKb * 1024) {
        toastStore.getState().error(`"${file.name}" exceeds the ${formatNumber(maxKb)} KB limit.`);
        continue;
      }
      valid.push({ file, preview: URL.createObjectURL(file), name: file.name });
    }

    if (valid.length === 0) return;

    const next = [...images, ...valid];
    setImages(next);
    onChange(next.map((i) => i.file));

    if (inputRef.current) {
      inputRef.current.value = '';
    }
  };

  const remove = (index: number) => {
    const img = images[index];
    if (!img) return;
    URL.revokeObjectURL(img.preview);
    const next = images.filter((_, i) => i !== index);
    setImages(next);
    onChange(next.map((i) => i.file));
  };

  return (
    <div className="flex flex-col gap-3">
      <div className="flex flex-wrap items-center gap-2">
        {images.map((img, i) => (
          <div key={i} className="group relative">
            <img
              src={img.preview}
              alt={img.name}
              className="size-20 rounded-md border border-neutral-200 object-cover"
            />
            <button
              type="button"
              onClick={() => remove(i)}
              disabled={disabled}
              aria-label={`Remove photo ${i + 1}`}
              className="absolute -end-1 -top-1 flex size-5 items-center justify-center rounded-full bg-danger-600 text-white shadow transition-opacity focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-danger-500"
            >
              <X className="size-3" aria-hidden="true" />
            </button>
          </div>
        ))}

        {images.length < maxImages && (
          <button
            type="button"
            onClick={() => inputRef.current?.click()}
            disabled={disabled}
            className="flex size-20 flex-col items-center justify-center gap-1 rounded-md border-2 border-dashed border-neutral-300 text-neutral-500 transition-colors hover:border-brand-400 hover:text-brand-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 disabled:opacity-50"
          >
            <Camera className="size-5" aria-hidden="true" />
            <span className="text-xs">Add Photo</span>
          </button>
        )}
      </div>

      <input
        ref={inputRef}
        type="file"
        accept="image/jpeg,image/png,image/webp"
        multiple
        disabled={disabled}
        onChange={(e) => addFiles(e.target.files)}
        className="hidden"
        aria-hidden="true"
        tabIndex={-1}
      />

      <p className="text-xs text-neutral-500">
        Up to {formatNumber(maxImages)} photos, max {formatNumber(maxKb)} KB each
      </p>
    </div>
  );
}
