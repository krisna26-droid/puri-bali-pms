import { env } from '@/config/env';

export class ApiError extends Error {
  constructor(message, { status = 0, code = 'NETWORK_ERROR', correlationId = null, details = {} } = {}) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.code = code;
    this.correlationId = correlationId;
    this.details = details;
  }
}

export async function apiRequest(path, options = {}) {
  const normalizedPath = path.startsWith('/') ? path : `/${path}`;
  const url = `${env.apiBaseUrl}${normalizedPath}`;

  const headers = {
    Accept: 'application/json',
    'Content-Type': 'application/json',
    ...(options.headers || {}),
  };

  let response;
  try {
    response = await fetch(url, {
      ...options,
      headers,
      credentials: 'include',
    });
  } catch (err) {
    throw new ApiError('Unable to reach the PMS API server. Check Docker services and network connectivity.', {
      status: 0,
      code: 'NETWORK_UNREACHABLE',
      details: { cause: err?.message || 'fetch failed' },
    });
  }

  let payload = null;
  try {
    payload = await response.json();
  } catch {
    payload = null;
  }

  const correlationId =
    response.headers?.get?.('X-Correlation-ID') ||
    payload?.meta?.correlation_id ||
    payload?.error?.correlation_id ||
    null;

  if (!response.ok) {
    throw new ApiError(
      payload?.error?.message || payload?.message || `API request failed with HTTP ${response.status}`,
      {
        status: response.status,
        code: payload?.error?.code || `HTTP_${response.status}`,
        correlationId,
        details: payload?.error?.details || {},
      }
    );
  }

  return {
    data: payload?.data ?? payload,
    message: payload?.message || 'OK',
    meta: { ...(payload?.meta || {}), correlation_id: correlationId },
    status: response.status,
  };
}
