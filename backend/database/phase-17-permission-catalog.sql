INSERT INTO permissions (name,module,resource,action,description,allowed_scopes,implemented) VALUES
('accounting.access','accounting','module','access','Access school accounting features.',ARRAY['tenant','branch'],true),
('accounting.chart.manage','accounting','chart-of-accounts','manage','Manage books, account types, and chart of accounts.',ARRAY['tenant'],true),
('accounting.periods.manage','accounting','periods','manage','Manage fiscal years, periods, and locks.',ARRAY['tenant'],true),
('accounting.journals.create','accounting','journals','create','Create journal drafts and versions.',ARRAY['tenant','branch'],true),
('accounting.journals.approve','accounting','journals','approve','Approve journals through maker-checker workflow.',ARRAY['tenant'],true),
('accounting.journals.post','accounting','journals','post','Post balanced journals to the general ledger.',ARRAY['tenant'],true),
('accounting.journals.reverse','accounting','journals','reverse','Reverse posted journals through controlled workflow.',ARRAY['tenant'],true),
('accounting.subledgers.manage','accounting','subledgers','manage','Manage receivable, payable, supplier, and revenue subledgers.',ARRAY['tenant','branch'],true),
('accounting.bank.manage','accounting','banking','manage','Manage bank statements and reconciliations.',ARRAY['tenant','branch'],true),
('accounting.budgets.manage','accounting','budgets','manage','Manage budgets, approvals, and transfers.',ARRAY['tenant','branch'],true),
('accounting.close','accounting','closing','manage','Close accounting periods and fiscal years.',ARRAY['tenant'],true),
('accounting.reports.view','accounting','reports','view','View authorized ledger and financial statements.',ARRAY['tenant','branch'],true),
('accounting.import-export','accounting','data','manage','Manage controlled accounting imports and exports.',ARRAY['tenant'],true)
ON CONFLICT (name) DO UPDATE SET module=EXCLUDED.module,resource=EXCLUDED.resource,action=EXCLUDED.action,implemented=EXCLUDED.implemented;
