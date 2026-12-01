import assert from 'node:assert/strict';
import test from 'node:test';
import { accountClient, ApiError, resourceId } from '../staging/account/client.mjs';

const response = (value, status = 200) => Response.json(value, { status });

test('account client sends same-origin, uncached requests and relies on browser cookies', async () => {
  const calls = [];
  const request = accountClient(async (...args) => {
    calls.push(args);
    return response({ user_id: 'sample' });
  });
  assert.deepEqual(await request('/auth/me'), { user_id: 'sample' });
  await request('/auth/tenant-selection', { body: { tenant_id: 'test' }, csrf: 'session-csrf' });
  assert.equal(calls[0][0], '/api/v1/auth/me');
  assert.equal(calls[0][1].method, 'GET');
  for (const [, requestOptions] of calls) {
    assert.equal(requestOptions.cache, 'no-store');
    assert.equal(requestOptions.credentials, 'same-origin');
    assert.equal(requestOptions.redirect, 'error');
    assert.ok(!('Authorization' in requestOptions.headers));
  }
  assert.equal(calls[1][1].headers['X-CSRF-Token'], 'session-csrf');
  assert.deepEqual(JSON.parse(calls[1][1].body), { tenant_id: 'test' });
});

test('account client honors empty responses and distinguishes an API error from the webserver challenge', async () => {
  const logout = accountClient(async () => new Response(null, { status: 204 }));
  assert.equal(await logout('/auth/logout', { body: {} }), null);
  const apiError = accountClient(async () => response({ error: { code: 'UNAUTHENTICATED' } }, 401));
  const edgeError = accountClient(async () => new Response('Unauthorized', { status: 401 }));
  await assert.rejects(apiError('/auth/me'), error => error instanceof ApiError && error.code === 'UNAUTHENTICATED');
  await assert.rejects(edgeError('/auth/me'), error => error instanceof ApiError && error.code === 'UNAVAILABLE');
});

test('account client rejects absolute URLs and path injection before fetching', async () => {
  const request = accountClient(async () => assert.fail('Unexpected fetch'));
  await assert.rejects(request('https://example.test/'), TypeError);
  await assert.rejects(request('/../auth/me'), TypeError);
  assert.throws(() => resourceId('../tenant'), TypeError);
  assert.equal(resourceId('12345678-9abc-4def-8123-456789abcdef'), '12345678-9abc-4def-8123-456789abcdef');
});
