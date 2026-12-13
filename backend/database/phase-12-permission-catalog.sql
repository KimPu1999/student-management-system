INSERT INTO permissions (name,module,resource,action,description,allowed_scopes,implemented) VALUES
('examinations.access','examinations','module','access','Access examination management.',ARRAY['tenant','branch'],true),
('examinations.manage','examinations','examinations','manage','Configure examinations and sessions.',ARRAY['tenant','branch'],true),
('examinations.register','examinations','registrations','manage','Manage eligible student registrations.',ARRAY['tenant','branch'],true),
('examinations.schedule','examinations','schedule','manage','Schedule examinations and resources.',ARRAY['tenant','branch'],true),
('examinations.seating.manage','examinations','seating','manage','Manage examination seating plans.',ARRAY['tenant','branch'],true),
('examinations.invigilators.manage','examinations','invigilators','manage','Assign eligible invigilators.',ARRAY['tenant','branch'],true),
('examinations.approve','examinations','examinations','approve','Approve examination configuration/publication.',ARRAY['tenant'],true),
('examinations.question_bank.view','examinations','question_bank','view','View authorized question banks.',ARRAY['tenant','branch'],true),
('examinations.question_bank.manage','examinations','question_bank','manage','Manage question versions and reviews.',ARRAY['tenant','branch'],true),
('examinations.papers.manage','examinations','question_papers','manage','Manage confidential question papers.',ARRAY['tenant'],true),
('examinations.attempts.take','examinations','attempts','take','Take an authorized examination attempt.',ARRAY['student'],true),
('examinations.attempts.view','examinations','attempts','view','View authorized examination attempts.',ARRAY['tenant','branch','student','child'],true),
('examinations.mark','examinations','markings','mark','Mark authorized examination responses.',ARRAY['tenant','branch'],true),
('examinations.moderate','examinations','moderation','manage','Moderate examination evaluations.',ARRAY['tenant'],true),
('examinations.results.publish','examinations','results','publish','Publish approved assessment score snapshots.',ARRAY['tenant'],true),
('examinations.incidents.manage','examinations','incidents','manage','Manage examination incidents.',ARRAY['tenant','branch'],true),
('examinations.reports.view','examinations','reports','view','View authorized examination reports.',ARRAY['tenant','branch','child'],true)
ON CONFLICT (name) DO UPDATE SET module=EXCLUDED.module,resource=EXCLUDED.resource,action=EXCLUDED.action,implemented=EXCLUDED.implemented;
