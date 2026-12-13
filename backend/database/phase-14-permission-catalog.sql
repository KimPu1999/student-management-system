INSERT INTO permissions (name,module,resource,action,description,allowed_scopes,implemented) VALUES
('lms.access','lms','module','access','Access learning management features.',ARRAY['tenant','branch'],true),
('lms.courses.manage','lms','courses','manage','Create and manage course identities and versions.',ARRAY['tenant','branch'],true),
('lms.curriculum.manage','lms','curriculum','manage','Build and reorder course curriculum.',ARRAY['tenant','branch'],true),
('lms.lessons.manage','lms','lessons','manage','Author and version lesson content.',ARRAY['tenant','branch'],true),
('lms.media.manage','lms','media','manage','Upload and process private learning media.',ARRAY['tenant','branch'],true),
('lms.publish','lms','courses','publish','Review and publish course versions.',ARRAY['tenant'],true),
('lms.assign','lms','enrollments','assign','Assign courses to authorized academic groups.',ARRAY['tenant','branch'],true),
('lms.enroll','lms','enrollments','manage','Manage authorized course enrollments.',ARRAY['tenant','branch','student'],true),
('lms.progress.view','lms','progress','view','View authorized learning progress.',ARRAY['tenant','branch','student','child'],true),
('lms.discussions.moderate','lms','discussions','moderate','Moderate course discussions.',ARRAY['tenant','branch'],true),
('lms.assessments.manage','lms','assessments','manage','Manage formative learning assessments.',ARRAY['tenant','branch'],true),
('lms.completions.approve','lms','completions','approve','Approve course completion evidence.',ARRAY['tenant','branch'],true),
('lms.offline.sync','lms','offline','sync','Synchronize authorized offline learning events.',ARRAY['student'],true),
('lms.reports.view','lms','reports','view','View authorized learning reports.',ARRAY['tenant','branch'],true)
ON CONFLICT (name) DO UPDATE SET module=EXCLUDED.module,resource=EXCLUDED.resource,action=EXCLUDED.action,implemented=EXCLUDED.implemented;
