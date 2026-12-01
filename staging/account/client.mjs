const root = '/api/v1';
const uuid = /^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/i;

export function resourceId(value) {
  if (typeof value !== 'string' || !uuid.test(value)) throw new TypeError('Invalid resource ID');
  return value;
}

export class ApiError extends Error {
  constructor(status, code) {
    super(code);
    this.status = status;
    this.code = code;
  }
}

export function accountClient(fetcher = globalThis.fetch.bind(globalThis)) {
  return async function request(path, { body, csrf } = {}) {
    if (!/^\/[a-z0-9/-]+(?:\?cursor=[a-f0-9-]+)?$/i.test(path)) throw new TypeError('Invalid API path');
    const headers = { Accept: 'application/json' };
    const options = { method: body === undefined ? 'GET' : 'POST',
      cache: 'no-store', credentials: 'same-origin', redirect: 'error', headers };
    if (csrf) headers['X-CSRF-Token'] = csrf;
    if (body !== undefined) {
      headers['Content-Type'] = 'application/json';
      options.body = JSON.stringify(body);
    }
    const response = await fetcher(root + path, options);
    if (response.status === 204) return null;
    const json = response.headers.get('content-type')?.toLowerCase().includes('application/json')
      ? await response.json() : null;
    if (!response.ok || json === null) throw new ApiError(response.status, json?.error?.code ?? 'UNAVAILABLE');
    return json;
  };
}
