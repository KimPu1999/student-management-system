INSERT INTO permissions (name,module,resource,action,description,allowed_scopes,implemented) VALUES
('hr.access','hr','module','access','Access human resources features.',ARRAY['tenant','branch'],true),
('hr.employees.manage','hr','employees','manage','Manage employment, onboarding, offboarding, and documents.',ARRAY['tenant','branch'],true),
('hr.recruitment.manage','hr','recruitment','manage','Manage vacancies, applications, interviews, and offers.',ARRAY['tenant','branch'],true),
('hr.salary.manage','hr','salary','manage','Manage versioned salary structures and assignments.',ARRAY['tenant'],true),
('hr.salary.view','hr','salary','view','View authorized employee salary records.',ARRAY['tenant','employee'],true),
('hr.payroll.calculate','hr','payroll','calculate','Calculate payroll from approved inputs.',ARRAY['tenant'],true),
('hr.payroll.approve','hr','payroll','approve','Approve payroll runs through maker-checker workflow.',ARRAY['tenant'],true),
('hr.payroll.pay','hr','payroll','pay','Initiate authorized salary payment batches.',ARRAY['tenant'],true),
('hr.payslips.view','hr','payslips','view','View authorized payslips.',ARRAY['tenant','employee'],true),
('hr.loans.manage','hr','loans','manage','Manage employee loans and salary advances.',ARRAY['tenant'],true),
('hr.performance.manage','hr','performance','manage','Manage performance reviews and promotions.',ARRAY['tenant','branch'],true),
('hr.accounting.integrate','hr','accounting','integrate','Integrate approved payroll with accounting.',ARRAY['tenant'],true),
('hr.reports.view','hr','reports','view','View authorized HR and payroll reports.',ARRAY['tenant','branch'],true)
ON CONFLICT (name) DO UPDATE SET module=EXCLUDED.module,resource=EXCLUDED.resource,action=EXCLUDED.action,implemented=EXCLUDED.implemented;
