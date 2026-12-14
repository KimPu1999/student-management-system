import { describe, expect, it } from 'vitest';
import { formDataToObject } from './formData';

describe('form data serialization', () => {
  it('preserves repeated fields and file values instead of silently dropping them', () => {
    const data = new FormData();
    data.append('tag', 'attendance');
    data.append('tag', 'late');
    data.append('document', new File(['proof'], 'proof.txt', { type: 'text/plain' }));

    const payload = formDataToObject(data);
    expect(payload.tag).toEqual(['attendance', 'late']);
    expect(payload.document).toBeInstanceOf(File);
    expect((payload.document as File).name).toBe('proof.txt');
  });
});
