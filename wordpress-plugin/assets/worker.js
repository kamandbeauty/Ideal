const shell = '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>مدبوکینگ آفلاین</title><body style="font:1.15rem Tahoma,sans-serif;background:#f3fbfa;color:#105a5c;padding:2rem"><main><h1>اتصال اینترنت قطع است</h1><p>برای مشاهده یا تغییر نوبت، اینترنت را وصل کنید.</p><a href="">تلاش دوباره</a></main></body></html>';

self.addEventListener('fetch', (event) => {
  const request = event.request;
  if (request.method !== 'GET' || request.mode !== 'navigate'
      || request.url !== self.registration.scope) return;

  event.respondWith(fetch(request, { cache: 'no-store' }).catch(() =>
    new Response(shell, { headers: { 'Content-Type': 'text/html; charset=UTF-8', 'Cache-Control': 'no-store' } })));
});
