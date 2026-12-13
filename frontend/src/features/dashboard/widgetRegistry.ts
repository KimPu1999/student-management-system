import type {DashboardWidgetDefinition} from '../../types/dashboard';

export const dashboardWidgetRegistry: DashboardWidgetDefinition[] = [
  {key:'school.setup',titleKey:'dashboard.widgets.schoolSetup.title',descriptionKey:'dashboard.widgets.schoolSetup.description',kind:'checklist',permission:'school.profile.view',workspaces:['school','platform'],availability:'available'},
  {key:'school.branches',titleKey:'dashboard.widgets.branches.title',descriptionKey:'dashboard.widgets.branches.description',kind:'kpi',permission:'school.branches.view',workspaces:['school'],availability:'available'},
  {key:'school.members',titleKey:'dashboard.widgets.members.title',descriptionKey:'dashboard.widgets.members.description',kind:'kpi',permission:'school.members.view',workspaces:['school'],availability:'available'},
  {key:'platform.schools',titleKey:'dashboard.widgets.schools.title',descriptionKey:'dashboard.widgets.schools.description',kind:'kpi',permission:'platform.schools.view',workspaces:['platform'],availability:'available'},
  {key:'future.students',titleKey:'dashboard.widgets.students.title',descriptionKey:'dashboard.widgets.students.description',kind:'kpi',permission:'students.access',entitlement:'students',workspaces:['school'],availability:'unavailable'},
  {key:'future.finance',titleKey:'dashboard.widgets.finance.title',descriptionKey:'dashboard.widgets.finance.description',kind:'chart',permission:'finance.access',entitlement:'finance',workspaces:['school'],availability:'unavailable'},
];
