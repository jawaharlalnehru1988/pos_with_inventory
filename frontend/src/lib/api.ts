let csrfToken = '';

export function setCsrfToken(token: string) {
  if (token) {
    csrfToken = token;
  }
}

export function getCsrfToken(): string {
  return csrfToken;
}

export class ApiError extends Error {
  status: number;
  errors?: string[];

  constructor(message: string, status: number, errors?: string[]) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.errors = errors;
  }
}

async function request<T>(path: string, options: RequestInit = {}): Promise<T> {
  const headers = new Headers(options.headers);
  headers.set('Accept', 'application/json');

  const isPost = (options.method ?? 'GET').toUpperCase() !== 'GET';
  if (isPost) {
    if (!headers.has('Content-Type')) {
      headers.set('Content-Type', 'application/json');
    }
    if (csrfToken) {
      headers.set('X-CSRF-Token', csrfToken);
    }
  }

  const res = await fetch(path, {
    ...options,
    headers,
    credentials: 'include',
  });

  const text = await res.text();
  let json: Record<string, unknown> = {};
  try {
    json = text ? (JSON.parse(text) as Record<string, unknown>) : {};
  } catch {
    throw new ApiError('Unexpected server response.', res.status);
  }

  if (typeof json.csrf_token === 'string' && json.csrf_token) {
    setCsrfToken(json.csrf_token);
  }

  if (!res.ok || json.ok === false) {
    const message = typeof json.message === 'string' ? json.message : `Request failed (${res.status})`;
    const errors = Array.isArray(json.errors) ? (json.errors as string[]) : undefined;
    throw new ApiError(message, res.status, errors);
  }

  return json as T;
}

export const api = {
  get: <T>(path: string) => request<T>(path, { method: 'GET' }),
  post: <T>(path: string, body?: unknown) =>
    request<T>(path, {
      method: 'POST',
      body: body !== undefined ? JSON.stringify(body) : undefined,
    }),
};
