INSERT INTO permissions (name,module,resource,action,description,allowed_scopes,implemented) VALUES
('communication.access','communication','module','access','Access authorized school communication features.',ARRAY['tenant','branch'],true),
('communication.conversations.manage','communication','conversations','manage','Manage authorized conversations and memberships.',ARRAY['tenant','branch'],true),
('communication.messages.send','communication','messages','send','Send messages within authorized conversations.',ARRAY['conversation'],true),
('communication.announcements.manage','communication','announcements','manage','Create, approve, publish, and acknowledge announcements.',ARRAY['tenant','branch'],true),
('communication.emergency.broadcast','communication','emergency','broadcast','Issue approved emergency broadcasts.',ARRAY['tenant'],true),
('communication.notifications.manage','communication','notifications','manage','Manage templates, preferences, scheduling, and campaigns.',ARRAY['tenant','user'],true),
('communication.moderate','communication','moderation','manage','Review communication reports and moderation cases.',ARRAY['tenant','branch'],true),
('communication.meetings.manage','communication','meetings','manage','Manage parent-teacher meetings and appointments.',ARRAY['tenant','branch'],true),
('communication.safeguarding.audit','communication','safeguarding','audit','Review authorized communication access and disclosure evidence.',ARRAY['tenant'],true),
('communication.reports.view','communication','reports','view','View authorized communication metrics and reports.',ARRAY['tenant','branch'],true),
('communication.export','communication','data','export','Export authorized communication records.',ARRAY['tenant'],true)
ON CONFLICT (name) DO UPDATE SET module=EXCLUDED.module,resource=EXCLUDED.resource,action=EXCLUDED.action,implemented=EXCLUDED.implemented;
