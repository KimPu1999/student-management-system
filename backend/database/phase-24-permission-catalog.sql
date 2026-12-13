INSERT INTO permissions (name,module,resource,action,description,allowed_scopes,implemented) VALUES
('portal.access','portal','module','access','Access authorized portal workspaces.',ARRAY['tenant','branch','user'],true),
('portal.switch','portal','workspace','switch','Switch between currently authorized workspaces.',ARRAY['user'],true),
('portal.dashboard.manage','portal','dashboard','manage','Manage authorized personal dashboard layouts and widgets.',ARRAY['user'],true),
('portal.preferences.manage','portal','preferences','manage','Manage personal portal, calendar, privacy, and onboarding preferences.',ARRAY['user'],true),
('portal.child-context.select','portal','children','select','Select an authorized guardian child context.',ARRAY['guardian'],true),
('portal.service-requests.create','portal','service-requests','create','Create portal service requests.',ARRAY['user'],true),
('portal.feedback.create','portal','feedback','create','Submit portal feedback.',ARRAY['user'],true),
('portal.exports.create','portal','exports','create','Create authorized portal exports.',ARRAY['user','tenant'],true),
('portal.access.audit','portal','audit','view','View authorized portal access events.',ARRAY['tenant'],true)
ON CONFLICT (name) DO UPDATE SET module=EXCLUDED.module,resource=EXCLUDED.resource,action=EXCLUDED.action,implemented=EXCLUDED.implemented;
