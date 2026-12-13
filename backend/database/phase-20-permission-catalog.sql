INSERT INTO permissions (name,module,resource,action,description,allowed_scopes,implemented) VALUES
('transport.access','transport','module','access','Access transport operations.',ARRAY['tenant','branch'],true),
('transport.fleet.manage','transport','fleet','manage','Manage vehicles, documents, capacity, and maintenance.',ARRAY['tenant','branch'],true),
('transport.drivers.manage','transport','drivers','manage','Manage drivers, licenses, and crew assignments.',ARRAY['tenant','branch'],true),
('transport.routes.manage','transport','routes','manage','Manage route versions, stops, and schedules.',ARRAY['tenant','branch'],true),
('transport.subscriptions.manage','transport','subscriptions','manage','Manage applications, subscriptions, and student assignments.',ARRAY['tenant','branch'],true),
('transport.trips.manage','transport','trips','manage','Manage daily trips, manifests, boarding, and handover.',ARRAY['tenant','branch'],true),
('transport.tracking.view','transport','tracking','view','View authorized vehicle tracking data.',ARRAY['tenant','branch'],true),
('transport.tracking.manage','transport','tracking','manage','Manage tracking authorization, devices, and geofences.',ARRAY['tenant'],true),
('transport.incidents.manage','transport','incidents','manage','Manage transport incidents and emergency escalation.',ARRAY['tenant','branch'],true),
('transport.billing.manage','transport','billing','manage','Manage transport billing and finance integrations.',ARRAY['tenant'],true),
('transport.reports.view','transport','reports','view','View authorized transport reports.',ARRAY['tenant','branch'],true),
('transport.import-export','transport','data','manage','Manage controlled transport imports and exports.',ARRAY['tenant'],true)
ON CONFLICT (name) DO UPDATE SET module=EXCLUDED.module,resource=EXCLUDED.resource,action=EXCLUDED.action,implemented=EXCLUDED.implemented;
