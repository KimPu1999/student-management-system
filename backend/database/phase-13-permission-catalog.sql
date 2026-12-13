INSERT INTO permissions (name,module,resource,action,description,allowed_scopes,implemented) VALUES
('grading.access','grading','module','access','Access grading and academic results.',ARRAY['tenant','branch'],true),
('grading.policies.manage','grading','policies','manage','Manage versioned grading policies and scales.',ARRAY['tenant'],true),
('grading.components.manage','grading','components','manage','Manage assessment components and weights.',ARRAY['tenant','branch'],true),
('grading.calculate','grading','grades','calculate','Calculate grades from approved score snapshots.',ARRAY['tenant','branch'],true),
('grading.results.view','grading','results','view','View authorized academic results.',ARRAY['tenant','branch','student','child'],true),
('grading.results.moderate','grading','results','moderate','Moderate calculated results.',ARRAY['tenant','branch'],true),
('grading.results.correct','grading','results','correct','Request or approve grade corrections.',ARRAY['tenant','branch'],true),
('grading.results.approve','grading','results','approve','Approve academic results.',ARRAY['tenant'],true),
('grading.results.publish','grading','results','publish','Publish approved academic results.',ARRAY['tenant'],true),
('grading.results.lock','grading','results','lock','Lock or reopen results through controlled workflow.',ARRAY['tenant'],true),
('grading.reports.view','grading','reports','view','View authorized result reports.',ARRAY['tenant','branch','child'],true),
('grading.transcripts.issue','grading','transcripts','issue','Issue authorized academic transcripts.',ARRAY['tenant'],true),
('grading.graduation.manage','grading','graduation','manage','Manage graduation eligibility and records.',ARRAY['tenant'],true),
('grading.certificates.issue','grading','certificates','issue','Issue official certificates.',ARRAY['tenant'],true),
('grading.certificates.verify','grading','certificates','verify','Verify certificate references.',ARRAY['platform','tenant'],true),
('grading.certificates.revoke','grading','certificates','revoke','Revoke issued certificates.',ARRAY['tenant'],true)
ON CONFLICT (name) DO UPDATE SET module=EXCLUDED.module,resource=EXCLUDED.resource,action=EXCLUDED.action,implemented=EXCLUDED.implemented;
