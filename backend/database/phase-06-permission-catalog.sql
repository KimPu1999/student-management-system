INSERT INTO permissions (name,module,resource,action,description,allowed_scopes,implemented) VALUES
('students.access','students','module','access','Access the student module.',ARRAY['tenant','branch'],true),
('students.directory.view','students','directory','view','View the authorized student directory.',ARRAY['tenant','branch'],true),
('students.view','students','student','view','View an authorized student profile.',ARRAY['tenant','branch'],true),
('students.create','students','student','create','Register a student through an authorized workflow.',ARRAY['tenant','branch'],true),
('students.update','students','student','update','Update permitted student profile fields.',ARRAY['tenant','branch'],true),
('students.documents.view','students','documents','view','View authorized student documents.',ARRAY['tenant','branch'],true),
('students.documents.manage','students','documents','manage','Upload and verify student documents.',ARRAY['tenant','branch'],true),
('students.medical.view','students','medical','view','View restricted medical information.',ARRAY['tenant','branch'],true),
('students.medical.update','students','medical','update','Update restricted medical information.',ARRAY['tenant','branch'],true),
('students.export','students','student','export','Export an authorized minimized student dataset.',ARRAY['tenant','branch'],true),
('admissions.access','students','admissions','access','Access admission workflows.',ARRAY['tenant','branch'],true),
('admissions.review','students','admissions','review','Review admission applications.',ARRAY['tenant','branch'],true),
('admissions.approve','students','admissions','approve','Approve applications and register students.',ARRAY['tenant','branch'],true),
('students.discipline.view','students','discipline','view','Future restricted discipline access.',ARRAY['tenant','branch'],false)
ON CONFLICT (name) DO UPDATE SET module=EXCLUDED.module,resource=EXCLUDED.resource,action=EXCLUDED.action,implemented=EXCLUDED.implemented;
