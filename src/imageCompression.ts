const MAX_SOURCE_BYTES = 20 * 1024 * 1024;
const MAX_OUTPUT_BYTES = 5 * 1024 * 1024;

/** Normalize uploaded photos to a small WebP before they reach Supabase Storage. */
export async function compressImageToWebP(file: File): Promise<File> {
  if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
    throw new Error('فقط تصویر JPG، PNG یا WebP قابل بارگذاری است.');
  }
  if (file.size <= 0 || file.size > MAX_SOURCE_BYTES) {
    throw new Error('حجم تصویر اولیه باید کمتر از ۲۰ مگابایت باشد.');
  }

  let source: CanvasImageSource;
  let sourceWidth: number;
  let sourceHeight: number;
  let release = () => {};
  if (typeof createImageBitmap === 'function') {
    const bitmap = await createImageBitmap(file);
    source = bitmap; sourceWidth = bitmap.width; sourceHeight = bitmap.height;
    release = () => bitmap.close();
  } else {
    const url = URL.createObjectURL(file);
    try {
      const image = new Image();
      await new Promise<void>((resolve, reject) => {
        image.onload = () => resolve();
        image.onerror = () => reject(new Error('خواندن تصویر انتخاب‌شده ممکن نشد.'));
        image.src = url;
      });
      source = image; sourceWidth = image.naturalWidth; sourceHeight = image.naturalHeight;
    } catch (error) { URL.revokeObjectURL(url); throw error; }
    release = () => URL.revokeObjectURL(url);
  }
  try {
    const maxSide = 2400;
    const scale = Math.min(1, maxSide / Math.max(sourceWidth, sourceHeight));
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(sourceWidth * scale));
    canvas.height = Math.max(1, Math.round(sourceHeight * scale));
    const context = canvas.getContext('2d');
    if (!context) throw new Error('امکان فشرده‌سازی تصویر در این دستگاه وجود ندارد.');
    context.drawImage(source, 0, 0, canvas.width, canvas.height);

    for (const quality of [0.84, 0.72, 0.6, 0.48]) {
      const blob = await new Promise<Blob | null>(resolve => canvas.toBlob(resolve, 'image/webp', quality));
      if (!blob || blob.type !== 'image/webp') throw new Error('مرورگر این دستگاه خروجی WebP را پشتیبانی نمی‌کند.');
      if (blob.size <= MAX_OUTPUT_BYTES) {
        const name = `${file.name.replace(/\.[^.]+$/, '') || 'image'}.webp`;
        return new File([blob], name, { type: 'image/webp', lastModified: Date.now() });
      }
    }
    throw new Error('تصویر پس از فشرده‌سازی هنوز بزرگ است؛ لطفاً تصویر کوچک‌تری انتخاب کنید.');
  } finally {
    release();
  }
}
