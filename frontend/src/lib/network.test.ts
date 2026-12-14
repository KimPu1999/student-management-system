import { describe, expect, it } from 'vitest';
import { backendConnectionError } from './network';

describe('backend connection errors', () => {
  it('turns browser fetch failures into an actionable message', () => {
    expect(backendConnectionError(new TypeError('Failed to fetch'), '/api/v1/auth/token').message)
      .toContain('Confirm Laravel is running on port 8000 and PostgreSQL is ready');
  });
});
