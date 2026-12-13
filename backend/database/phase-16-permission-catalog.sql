INSERT INTO permissions (name,module,resource,action,description,allowed_scopes,implemented) VALUES
('finance.access','finance','module','access','Access school finance features.',ARRAY['tenant','branch'],true),
('finance.settings.manage','finance','settings','manage','Manage currencies, policies, and provider configuration references.',ARRAY['tenant'],true),
('finance.fees.manage','finance','fees','manage','Manage fee types, structures, assignments, and schedules.',ARRAY['tenant','branch'],true),
('finance.invoices.manage','finance','invoices','manage','Generate and manage invoice obligations.',ARRAY['tenant','branch'],true),
('finance.payments.collect','finance','payments','collect','Collect and record authorized payments.',ARRAY['tenant','branch'],true),
('finance.payments.verify','finance','payments','verify','Verify payment attempts and proofs.',ARRAY['tenant','branch'],true),
('finance.payments.allocate','finance','payments','allocate','Allocate confirmed funds to invoices.',ARRAY['tenant','branch'],true),
('finance.receipts.issue','finance','receipts','issue','Issue receipts for confirmed payments.',ARRAY['tenant','branch'],true),
('finance.adjustments.manage','finance','adjustments','manage','Manage discounts, credits, waivers, refunds, and reversals.',ARRAY['tenant'],true),
('finance.scholarships.manage','finance','scholarships','manage','Manage scholarship and assistance decisions.',ARRAY['tenant','branch'],true),
('finance.cashier.manage','finance','cashier','manage','Manage registers, shifts, and reconciliations.',ARRAY['tenant','branch'],true),
('finance.reconciliation.manage','finance','reconciliation','manage','Run settlement and financial reconciliation.',ARRAY['tenant'],true),
('finance.statements.view','finance','statements','view','View authorized student financial statements.',ARRAY['tenant','branch','student','child'],true),
('finance.reports.view','finance','reports','view','View authorized finance reports.',ARRAY['tenant','branch'],true)
ON CONFLICT (name) DO UPDATE SET module=EXCLUDED.module,resource=EXCLUDED.resource,action=EXCLUDED.action,implemented=EXCLUDED.implemented;
