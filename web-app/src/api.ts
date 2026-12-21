export type Config = { root: string; nonce: string; login: string; worker?: string; doctorAgenda?: boolean; doctorManage?: boolean };

export function endpoint(root: string, route: string) {
  const url = new URL(root, window.location.origin);
  const restRoute = url.searchParams.get('rest_route');
  if (restRoute) {
    url.searchParams.set('rest_route', restRoute.replace(/\/$/, '') + '/' + route);
  } else {
    url.pathname = url.pathname.replace(/\/$/, '') + '/' + route;
  }
  return url;
}

export async function request<T>(config: Config, route: string, body?: object, query?: Record<string, string>): Promise<T> {
  const headers = new Headers({ Accept: 'application/json' });
  if (config.nonce) headers.set('X-WP-Nonce', config.nonce);
  if (body) headers.set('Content-Type', 'application/json');
  const url = endpoint(config.root, route);
  for (const [key, value] of Object.entries(query ?? {})) url.searchParams.set(key, value);
  const response = await fetch(url, {
    method: body ? 'POST' : 'GET',
    headers, credentials: 'same-origin', cache: 'no-store',
    body: body ? JSON.stringify(body) : undefined,
  });
  const result = await response.json().catch(() => null);
  if (!response.ok || result === null) {
    throw new Error(typeof result?.message === 'string' ? result.message : 'ارتباط با سامانه برقرار نشد.');
  }
  return result as T;
}

export function formatDate(utc: string) {
  return new Intl.DateTimeFormat('fa-IR-u-ca-persian', {
    dateStyle: 'full', timeStyle: 'short', timeZone: 'Asia/Tehran',
  }).format(new Date(utc.replace(' ', 'T') + 'Z'));
}
