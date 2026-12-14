import { describe, expect, it } from 'vitest';
import { navigationRegistry } from './navigationRegistry';

describe('enterprise navigation registry', () => {
  it('contains the complete authorized group inventory', () => {
    expect(navigationRegistry.map((group) => group.key)).toEqual([
      'overview', 'organization', 'people', 'academic', 'attendance', 'examinations',
      'lms', 'admissions', 'finance', 'accounting', 'hr', 'library', 'transport',
      'hostel', 'inventory', 'assets', 'health', 'communication', 'website', 'reports',
      'ai', 'administration',
    ]);
    const items = navigationRegistry.flatMap((group) => group.children || []);
    expect(items).toHaveLength(132);
    expect(items.map((item) => item.key)).toEqual(expect.arrayContaining(['dashboard', 'students', 'payments', 'website-pages', 'security', 'rag-integration']));
    expect(items.filter((item) => !item.implemented).map((item) => item.key)).toEqual(['ai-assistant', 'rag-integration']);
    expect(items.filter((item) => item.implemented)).toHaveLength(130);
  });
});
