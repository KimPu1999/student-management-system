export type WidgetAvailability = 'available' | 'unavailable' | 'not_configured' | 'permission_denied';
export type MetricValue = { label: string; value?: number | string; formatted?: string; status: WidgetAvailability; updatedAt?: string; reason?: string };
export type DashboardWidgetDefinition = { key: string; titleKey: string; descriptionKey: string; kind: 'kpi'|'list'|'chart'|'checklist'; permission?: string; entitlement?: string; workspaces: string[]; availability: WidgetAvailability };
