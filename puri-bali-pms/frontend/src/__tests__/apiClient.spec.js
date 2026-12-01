import { describe, it, expect, vi, afterEach } from 'vitest';
import { apiRequest, ApiError } from '@/services/apiClient';

describe('apiClient', () => {
  afterEach(() => {
    vi.restoreAllMocks();
  });

  it('unwraps standardized success envelope and correlation_id', async () => {
    vi.spyOn(globalThis, 'fetch').mockResolvedValue({
      ok: true,
      status: 200,
      headers: { get: (k) => (k === 'X-Correlation-ID' ? 'corr-123' : null) },
      json: async () => ({
        status: 'ok',
        message: 'Application is live.',
        data: { status: 'up' },
        meta: { correlation_id: 'corr-123', api_version: 'v1' },
      }),
    });

    const result = await apiRequest('/health/live');
    expect(result.status).toBe(200);
    expect(result.data.status).toBe('up');
    expect(result.meta.correlation_id).toBe('corr-123');
  });

  it('throws normalized ApiError on HTTP error envelope', async () => {
    vi.spyOn(globalThis, 'fetch').mockResolvedValue({
      ok: false,
      status: 404,
      headers: { get: () => 'corr-404' },
      json: async () => ({
        status: 'error',
        error: { code: 'RESOURCE_NOT_FOUND', message: 'Not found', correlation_id: 'corr-404', details: {} },
      }),
    });

    await expect(apiRequest('/missing')).rejects.toThrow(ApiError);
  });
});
