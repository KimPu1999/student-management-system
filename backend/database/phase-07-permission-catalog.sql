INSERT INTO permissions (name,module,resource,action,description,allowed_scopes,implemented) VALUES
('academics.access','academics','module','access','Access academic management.',ARRAY['tenant','branch'],true),
('academics.years.view','academics','academic_years','view','View academic years.',ARRAY['tenant','branch'],true),
('academics.years.manage','academics','academic_years','manage','Manage academic year configuration and transitions.',ARRAY['tenant'],true),
('academics.periods.manage','academics','academic_periods','manage','Manage academic periods.',ARRAY['tenant'],true),
('academics.grades.manage','academics','grade_levels','manage','Manage education levels and grades.',ARRAY['tenant'],true),
('academics.programs.manage','academics','programs','manage','Manage academic programs.',ARRAY['tenant'],true),
('academics.classes.view','academics','classes','view','View authorized academic classes.',ARRAY['tenant','branch'],true),
('academics.classes.manage','academics','classes','manage','Manage academic classes and sections.',ARRAY['tenant','branch'],true),
('academics.subjects.manage','academics','subjects','manage','Manage canonical subjects.',ARRAY['tenant'],true),
('academics.curricula.manage','academics','curricula','manage','Manage curriculum versions.',ARRAY['tenant'],true),
('academics.assignments.manage','academics','assignments','manage','Manage teaching and classroom assignments.',ARRAY['tenant','branch'],true),
('academics.enrollments.manage','academics','enrollments','manage','Manage academic enrollment and roll numbers.',ARRAY['tenant','branch'],true),
('academics.promotions.manage','academics','promotions','manage','Manage promotion and rollover workflows.',ARRAY['tenant'],true),
('academics.calendar.manage','academics','calendar','manage','Manage academic calendar and holidays.',ARRAY['tenant','branch'],true),
('academics.reports.view','academics','reports','view','View authorized academic reports.',ARRAY['tenant','branch'],true)
ON CONFLICT (name) DO UPDATE SET module=EXCLUDED.module,resource=EXCLUDED.resource,action=EXCLUDED.action,implemented=EXCLUDED.implemented;
