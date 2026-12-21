import { describe, expect, it, vi } from 'vitest';
import { endpoint, formatDate, request } from './api';

vi.stubGlobal('window', { location: { origin: 'https://example.test' } });

describe('WordPress API URLs', () => {
  it('handles pretty permalinks on a subdirectory', () => {
    expect(endpoint('/site/wp-json/medbooking/v1/', 'appointments/1/cancel').pathname)
      .toBe('/site/wp-json/medbooking/v1/appointments/1/cancel');
  });
  it('handles plain WordPress permalinks', () => {
    const url = endpoint('/index.php?rest_route=/medbooking/v1/', 'doctors');
    expect(url.searchParams.get('rest_route')).toBe('/medbooking/v1/doctors');
  });
  it('converts an appointment to the next day in Tehran when appropriate', () => {
    expect(formatDate('2026-03-20 21:00:00')).toMatch(/فروردین.*۰:۳۰/);
  });
});

it('shows a readable error when a proxy returns HTML instead of JSON', async () => {
  const original = globalThis.fetch;
  vi.stubGlobal('fetch', async () => new Response('<html>Unavailable</html>', { status: 503 }));
  try {
    await expect(request({ root: '/wp-json/medbooking/v1/', nonce: '', login: '/' }, 'doctors'))
      .rejects.toThrow('ارتباط با سامانه برقرار نشد.');
  } finally {
    vi.stubGlobal('fetch', original);
  }
});
