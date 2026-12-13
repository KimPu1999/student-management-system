INSERT INTO permissions (name,module,resource,action,description,allowed_scopes,implemented) VALUES
('mobile.access','mobile','application','access','Access the authorized EDUCORE mobile application.',ARRAY['user'],true),
('mobile.devices.manage','mobile','devices','manage','Register, inspect, and revoke the current user mobile devices.',ARRAY['user'],true),
('mobile.sync','mobile','synchronization','sync','Synchronize authorized mobile cache, drafts, and outbox operations.',ARRAY['user','tenant','branch'],true),
('mobile.downloads.manage','mobile','downloads','manage','Manage authorized offline learning and document downloads.',ARRAY['user'],true),
('mobile.features.manage','mobile','features','manage','Manage tenant-scoped mobile feature flags and releases.',ARRAY['tenant'],true),
('mobile.support.view','mobile','support','view','View redacted mobile diagnostics for authorized support workflows.',ARRAY['tenant'],true)
ON CONFLICT (name) DO UPDATE SET module=EXCLUDED.module,resource=EXCLUDED.resource,action=EXCLUDED.action,implemented=EXCLUDED.implemented;
