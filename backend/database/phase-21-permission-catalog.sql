INSERT INTO permissions (name,module,resource,action,description,allowed_scopes,implemented) VALUES
('hostel.access','hostel','module','access','Access hostel and accommodation features.',ARRAY['tenant','branch'],true),
('hostel.locations.manage','hostel','locations','manage','Manage hostels, buildings, rooms, beds, and facilities.',ARRAY['tenant','branch'],true),
('hostel.applications.manage','hostel','applications','manage','Manage accommodation applications and waiting lists.',ARRAY['tenant','branch'],true),
('hostel.allocations.manage','hostel','allocations','manage','Manage reservations, allocations, transfers, and residencies.',ARRAY['tenant','branch'],true),
('hostel.attendance.manage','hostel','attendance','manage','Manage roll calls, attendance corrections, leave, and outpasses.',ARRAY['tenant','branch'],true),
('hostel.visitors.manage','hostel','visitors','manage','Manage visitor authorization and guardian handovers.',ARRAY['tenant','branch'],true),
('hostel.safety.manage','hostel','safety','manage','Manage incidents, emergencies, and muster records.',ARRAY['tenant','branch'],true),
('hostel.operations.manage','hostel','operations','manage','Manage maintenance, housekeeping, inspections, inventory, and dining.',ARRAY['tenant','branch'],true),
('hostel.finance.manage','hostel','finance','manage','Manage hostel fees, deposits, and finance integrations.',ARRAY['tenant'],true),
('hostel.reports.view','hostel','reports','view','View authorized hostel reports.',ARRAY['tenant','branch'],true),
('hostel.import-export','hostel','data','manage','Manage controlled hostel imports and exports.',ARRAY['tenant'],true)
ON CONFLICT (name) DO UPDATE SET module=EXCLUDED.module,resource=EXCLUDED.resource,action=EXCLUDED.action,implemented=EXCLUDED.implemented;
