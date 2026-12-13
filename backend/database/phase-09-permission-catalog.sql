INSERT INTO permissions (name,module,resource,action,description,allowed_scopes,implemented) VALUES
('guardians.access','guardians','module','access','Access guardian management.',ARRAY['tenant','branch'],true),
('guardians.directory.view','guardians','directory','view','View authorized guardian directory records.',ARRAY['tenant','branch'],true),
('guardians.view','guardians','guardian','view','View an authorized guardian profile.',ARRAY['tenant','branch'],true),
('guardians.create','guardians','guardian','create','Create a guardian record through an authorized workflow.',ARRAY['tenant','branch'],true),
('guardians.update','guardians','guardian','update','Update permitted guardian fields.',ARRAY['tenant','branch'],true),
('guardians.verify','guardians','verification','approve','Verify guardian identity and relationships.',ARRAY['tenant','branch'],true),
('guardians.relationships.manage','guardians','relationships','manage','Manage verified student-guardian relationships.',ARRAY['tenant','branch'],true),
('guardians.access_grants.manage','guardians','access_grants','manage','Manage child-specific guardian access grants.',ARRAY['tenant','branch'],true),
('guardians.restrictions.manage','guardians','restrictions','manage','Manage safeguarding and access restrictions.',ARRAY['tenant'],true),
('guardians.pickup.manage','guardians','pickup','manage','Manage authorized student pickup.',ARRAY['tenant','branch'],true),
('guardians.consent.manage','guardians','consent','manage','Manage purpose-specific guardian consent.',ARRAY['tenant','branch'],true),
('guardians.communication.view','guardians','communication','view','View authorized parent-teacher communication.',ARRAY['tenant','branch'],true),
('guardians.communication.manage','guardians','communication','manage','Manage authorized parent-teacher communication.',ARRAY['tenant','branch'],true),
('guardians.export','guardians','guardian','export','Export an authorized minimized guardian dataset.',ARRAY['tenant','branch'],true),
('students.guardian_portal.view','students','guardian_portal','view','View student data through verified child access.',ARRAY['child'],true),
('students.guardian_portal.academic_view','students','guardian_portal','academic_view','View permitted published academic information.',ARRAY['child'],true),
('students.guardian_portal.finance_view','students','guardian_portal','finance_view','View permitted financial information.',ARRAY['child'],true)
ON CONFLICT (name) DO UPDATE SET module=EXCLUDED.module,resource=EXCLUDED.resource,action=EXCLUDED.action,implemented=EXCLUDED.implemented;
