INSERT INTO permissions (name,module,resource,action,description,allowed_scopes,implemented) VALUES
('employees.access','employees','module','access','Access employee management.',ARRAY['tenant','branch'],true),
('employees.directory.view','employees','directory','view','View authorized employee directory records.',ARRAY['tenant','branch'],true),
('employees.view','employees','employee','view','View an authorized employee profile.',ARRAY['tenant','branch'],true),
('employees.create','employees','employee','create','Register an employee.',ARRAY['tenant','branch'],true),
('employees.update','employees','employee','update','Update permitted employee fields.',ARRAY['tenant','branch'],true),
('employees.employment.manage','employees','employment','manage','Manage employment periods and assignments.',ARRAY['tenant','branch'],true),
('employees.qualifications.manage','employees','qualifications','manage','Manage qualifications and certifications.',ARRAY['tenant','branch'],true),
('employees.documents.manage','employees','documents','manage','Manage restricted employee documents.',ARRAY['tenant','branch'],true),
('employees.contracts.view','employees','contracts','view','View authorized employment contracts.',ARRAY['tenant'],true),
('employees.contracts.manage','employees','contracts','manage','Manage employment contract versions.',ARRAY['tenant'],true),
('employees.teaching.assign','employees','teaching_assignments','assign','Assign eligible teachers to academic work.',ARRAY['tenant','branch'],true),
('employees.performance.view','employees','performance','view','View authorized performance reviews.',ARRAY['tenant','branch'],true),
('employees.performance.manage','employees','performance','manage','Manage authorized performance reviews.',ARRAY['tenant','branch'],true),
('employees.suspend','employees','employee','suspend','Suspend an employee through lifecycle workflow.',ARRAY['tenant'],true),
('employees.separate','employees','employee','separate','Manage separation workflows.',ARRAY['tenant'],true),
('employees.export','employees','employee','export','Export an authorized minimized employee dataset.',ARRAY['tenant','branch'],true)
ON CONFLICT (name) DO UPDATE SET module=EXCLUDED.module,resource=EXCLUDED.resource,action=EXCLUDED.action,implemented=EXCLUDED.implemented;
