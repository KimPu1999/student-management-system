INSERT INTO permissions (name,module,resource,action,description,allowed_scopes,implemented) VALUES
('library.access','library','module','access','Access physical and digital library features.',ARRAY['tenant','branch'],true),
('library.catalog.manage','library','catalog','manage','Manage bibliographic titles, editions, authors, and copies.',ARRAY['tenant','branch'],true),
('library.members.manage','library','members','manage','Manage library memberships and cards.',ARRAY['tenant','branch'],true),
('library.circulation.manage','library','circulation','manage','Check out, return, renew, and reserve physical copies.',ARRAY['tenant','branch'],true),
('library.fines.manage','library','fines','manage','Assess, waive, and integrate library charges.',ARRAY['tenant','branch'],true),
('library.acquisitions.manage','library','acquisitions','manage','Manage acquisitions, donations, inventory, and transfers.',ARRAY['tenant','branch'],true),
('library.digital.manage','library','digital','manage','Manage digital resources, licenses, and entitlements.',ARRAY['tenant'],true),
('library.digital.read','library','digital','read','Read authorized digital resources.',ARRAY['student','employee','child'],true),
('library.reports.view','library','reports','view','View authorized library reports.',ARRAY['tenant','branch'],true),
('library.import-export','library','data','manage','Manage controlled catalog and circulation imports/exports.',ARRAY['tenant'],true)
ON CONFLICT (name) DO UPDATE SET module=EXCLUDED.module,resource=EXCLUDED.resource,action=EXCLUDED.action,implemented=EXCLUDED.implemented;
