import { Capacitor } from '@capacitor/core';

export function isAppleMobile(): boolean {
  return /iPhone|iPad|iPod/i.test(navigator.userAgent) ||
    (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
}

export function isInstalledWebApp(): boolean {
  return Boolean((navigator as Navigator & { standalone?: boolean }).standalone)
    || window.matchMedia?.('(display-mode: standalone)').matches === true;
}

export function registerPwa(): void {
  if (!import.meta.env.PROD || Capacitor.isNativePlatform() || !('serviceWorker' in navigator) || !window.isSecureContext) return;
  const start = () => {
    navigator.serviceWorker.register('/sw.js', { scope: '/', updateViaCache: 'none' }).then(registration => {
      // Do not interrupt a financial form by reloading or activating an update.
      // The next visit or fresh launch will load the new application build.
      window.addEventListener('pageshow', () => void registration.update().catch(() => {}));
    }).catch(() => { /* The online application remains usable. */ });
  };
  if (document.readyState === 'complete') start();
  else window.addEventListener('load', start, { once: true });
}
