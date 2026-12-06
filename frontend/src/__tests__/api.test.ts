import { afterEach, describe, expect, it, vi } from 'vitest';
import { api, ApiError, getCsrfToken, setCsrfToken } from '@/lib/api';

describe('API client (CSRF, cookies, error handling)', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('captures csrf_token from GET response and sends X-CSRF-Token on POST', async () => {
    const fetchMock = vi
      .fn()
      .mockResolvedValueOnce({
        ok: true,
        status: 200,
        text: async () => JSON.stringify({ ok: true, csrf_token: 'tok-abc-123' }),
      })
      .mockResolvedValueOnce({
        ok: true,
        status: 200,
        text: async () => JSON.stringify({ ok: true, message: 'Saved' }),
      });

    vi.stubGlobal('fetch', fetchMock);

    await api.get('/api/v1/auth/me');
    expect(getCsrfToken()).toBe('tok-abc-123');

    await api.post('/api/v1/products', { name: 'Almonds' });
    const [, postInit] = fetchMock.mock.calls[1];
    expect(postInit.credentials).toBe('include');
    const headers = postInit.headers as Headers;
    expect(headers.get('X-CSRF-Token')).toBe('tok-abc-123');
    expect(headers.get('Content-Type')).toBe('application/json');
  });

  it('throws ApiError with server message and errors array on 422', async () => {
    setCsrfToken('tok-test');
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValueOnce({
        ok: false,
        status: 422,
        text: async () =>
          JSON.stringify({ ok: false, message: 'Validation failed', errors: ['Name required'] }),
      })
    );

    await expect(api.post('/api/v1/products', {})).rejects.toMatchObject({
      name: 'ApiError',
      status: 422,
      message: 'Validation failed',
      errors: ['Name required'],
    });
  });

  it('throws ApiError on non-JSON unexpected response', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValueOnce({
        ok: false,
        status: 500,
        text: async () => '<html>Server Error</html>',
      })
    );

    await expect(api.get('/api/v1/dashboard')).rejects.toBeInstanceOf(ApiError);
  });
});
