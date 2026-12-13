INSERT INTO permissions (name,module,resource,action,description,allowed_scopes,implemented) VALUES
('timetable.access','timetable','module','access','Access timetable management.',ARRAY['tenant','branch'],true),
('timetable.bell_schedules.manage','timetable','bell_schedules','manage','Manage bell schedules and versions.',ARRAY['tenant','branch'],true),
('timetable.periods.manage','timetable','periods','manage','Manage teaching periods and slots.',ARRAY['tenant','branch'],true),
('timetable.view','timetable','timetable','view','View authorized published timetables.',ARRAY['tenant','branch'],true),
('timetable.edit','timetable','timetable','edit','Edit authorized draft timetables.',ARRAY['tenant','branch'],true),
('timetable.generate','timetable','timetable','generate','Generate bounded timetable candidates.',ARRAY['tenant','branch'],true),
('timetable.validate','timetable','timetable','validate','Validate timetable constraints.',ARRAY['tenant','branch'],true),
('timetable.approve','timetable','timetable','approve','Approve timetable versions.',ARRAY['tenant'],true),
('timetable.publish','timetable','timetable','publish','Publish authorized timetable versions.',ARRAY['tenant'],true),
('timetable.exceptions.manage','timetable','exceptions','manage','Manage dated timetable exceptions.',ARRAY['tenant','branch'],true),
('timetable.substitutes.manage','timetable','substitutes','manage','Manage substitute teacher assignments.',ARRAY['tenant','branch'],true),
('timetable.reports.view','timetable','reports','view','View authorized timetable reports.',ARRAY['tenant','branch'],true),
('calendar.access','calendar','module','access','Access academic calendar views.',ARRAY['tenant','branch'],true),
('calendar.manage','calendar','events','manage','Manage authorized academic calendar events.',ARRAY['tenant','branch'],true)
ON CONFLICT (name) DO UPDATE SET module=EXCLUDED.module,resource=EXCLUDED.resource,action=EXCLUDED.action,implemented=EXCLUDED.implemented;
