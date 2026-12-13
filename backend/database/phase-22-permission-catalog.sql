INSERT INTO permissions (name,module,resource,action,description,allowed_scopes,implemented) VALUES
('operations.access','operations','module','access','Access inventory, assets, health, and campus operations.',ARRAY['tenant','branch'],true),
('inventory.manage','operations','inventory','manage','Manage items, warehouses, stock, counts, and adjustments.',ARRAY['tenant','branch'],true),
('procurement.manage','operations','procurement','manage','Manage requisitions, quotations, orders, receipts, and returns.',ARRAY['tenant','branch'],true),
('assets.manage','operations','assets','manage','Manage fixed assets, custody, depreciation, verification, and disposal.',ARRAY['tenant','branch'],true),
('health.access','operations','health','access','Access restricted student health records.',ARRAY['tenant','clinic'],true),
('health.clinical.manage','operations','health','manage','Manage authorized clinical observations and medication records.',ARRAY['clinic'],true),
('health.audit.view','operations','health','audit','View health access and disclosure audit records.',ARRAY['tenant'],true),
('facilities.manage','operations','facilities','manage','Manage facilities, bookings, maintenance, cleaning, and inspections.',ARRAY['tenant','branch'],true),
('operations.finance.manage','operations','finance','manage','Manage operations billing, expenses, and accounting integrations.',ARRAY['tenant'],true),
('operations.reports.view','operations','reports','view','View authorized operations reports.',ARRAY['tenant','branch'],true),
('operations.import-export','operations','data','manage','Manage controlled operations imports and exports.',ARRAY['tenant'],true)
ON CONFLICT (name) DO UPDATE SET module=EXCLUDED.module,resource=EXCLUDED.resource,action=EXCLUDED.action,implemented=EXCLUDED.implemented;
