export type AnalyticsStatus = 'final' | 'provisional' | 'stale' | 'unavailable';

export interface AnalyticsFreshness {
  sourceCutoff: string | null;
  refreshedAt: string | null;
  metricVersion: number;
  timezone: string;
  currency: string | null;
  status: AnalyticsStatus;
}

export interface MetricDefinition {
  key: string;
  version: number;
  label: string;
  description?: string;
  unit: string;
  privacyClassification: 'public' | 'ordinary' | 'confidential' | 'restricted';
  insufficientData: boolean;
}

export interface AnalyticsValue {
  metric: MetricDefinition;
  value: number | null;
  target?: number | null;
  freshness: AnalyticsFreshness;
}

export interface ReportRunSummary {
  id: string;
  status: 'queued' | 'running' | 'completed' | 'failed' | 'expired';
  sourceCutoff: string | null;
  expiresAt: string | null;
  downloadUrl?: string;
}

export interface AssistantMessage {
  id: string;
  role: 'user' | 'assistant' | 'tool';
  content: string;
  citations: Array<{ title: string; reference: string }>;
  safetyStatus: 'pending' | 'approved' | 'refused' | 'needs_review';
}
