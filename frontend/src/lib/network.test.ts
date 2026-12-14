import { describe, expect, it } from 'vitest';
import { backendConnectionError, backendResponseError } from './network';

describe('backend connection errors', () => {
  it('turns browser fetch failures into an actionable message', () => {
    expect(backendConnectionError(new TypeError('Failed to fetch'), '/api/v1/auth/token').message)
      .toContain('Confirm Laravel is running on port 8000 and PostgreSQL is ready');
  });

  it('describes common backend response failures', () => {
    expect(backendResponseError(419, {}, '/api/v1/auth/login').message).toContain('CSRF');
    expect(backendResponseError(422, {}, '/api/v1/auth/login').message).toContain('validation');
    expect(backendResponseError(503, {}, '/api/v1/health').message).toContain('unavailable');
  });
});
