import { describe, expect, it } from 'vitest';
import type { AnalyticsFreshness, MetricDefinition } from './analytics';

describe('analytics contracts', () => {
  it('represents unavailable data without inventing a value', () => {
    const metric: MetricDefinition = {
      key: 'attendance.rate', version: 1, label: 'Attendance rate', unit: 'percent',
      privacyClassification: 'ordinary', insufficientData: true,
    };
    const freshness: AnalyticsFreshness = {
      sourceCutoff: null, refreshedAt: null, metricVersion: metric.version,
      timezone: 'Asia/Yangon', currency: null, status: 'unavailable',
    };
    expect(freshness.status).toBe('unavailable');
    expect(freshness.sourceCutoff).toBeNull();
    expect(metric.insufficientData).toBe(true);
  });
});
