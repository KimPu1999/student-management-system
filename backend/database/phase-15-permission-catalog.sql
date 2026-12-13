INSERT INTO permissions (name,module,resource,action,description,allowed_scopes,implemented) VALUES
('assignments.access','assignments','module','access','Access homework, assignments, projects, and quizzes.',ARRAY['tenant','branch'],true),
('assignments.manage','assignments','assignments','manage','Create and version assignments and policies.',ARRAY['tenant','branch'],true),
('assignments.targets.manage','assignments','targets','manage','Target authorized academic groups and recipients.',ARRAY['tenant','branch'],true),
('assignments.submissions.manage','assignments','submissions','manage','Create, submit, and manage authorized submissions.',ARRAY['student','tenant','branch'],true),
('assignments.groups.manage','assignments','groups','manage','Manage controlled assignment groups and snapshots.',ARRAY['tenant','branch'],true),
('assignments.evaluate','assignments','evaluations','evaluate','Evaluate submissions with rubrics and feedback.',ARRAY['tenant','branch'],true),
('assignments.grades.approve','assignments','grades','approve','Approve assignment and quiz grades.',ARRAY['tenant','branch'],true),
('assignments.grades.publish','assignments','grades','publish','Publish approved assignment and quiz marks.',ARRAY['tenant','branch'],true),
('assignments.peer-review.manage','assignments','peer-review','manage','Configure and moderate peer review.',ARRAY['tenant','branch'],true),
('assignments.integrity.manage','assignments','integrity','manage','Review academic integrity cases with human decisions.',ARRAY['tenant','branch'],true),
('assignments.quizzes.manage','assignments','quizzes','manage','Author and version online quizzes.',ARRAY['tenant','branch'],true),
('assignments.quizzes.attempt','assignments','quizzes','attempt','Attempt quizzes within approved policies.',ARRAY['student'],true),
('assignments.reports.view','assignments','reports','view','View authorized assignment and quiz reports.',ARRAY['tenant','branch','student','child'],true)
ON CONFLICT (name) DO UPDATE SET module=EXCLUDED.module,resource=EXCLUDED.resource,action=EXCLUDED.action,implemented=EXCLUDED.implemented;
