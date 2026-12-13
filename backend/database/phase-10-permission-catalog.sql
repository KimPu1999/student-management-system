INSERT INTO permissions (name,module,resource,action,description,allowed_scopes,implemented) VALUES
('attendance.access','attendance','module','access','Access attendance management.',ARRAY['tenant','branch'],true),
('attendance.student.view','attendance','student_attendance','view','View authorized student attendance.',ARRAY['tenant','branch','child'],true),
('attendance.student.record','attendance','student_attendance','record','Record attendance for assigned eligible rosters.',ARRAY['tenant','branch'],true),
('attendance.student.approve','attendance','student_attendance','approve','Approve or finalize student attendance.',ARRAY['tenant','branch'],true),
('attendance.employee.view','attendance','employee_attendance','view','View authorized employee attendance.',ARRAY['tenant','branch'],true),
('attendance.employee.record','attendance','employee_attendance','record','Record employee attendance.',ARRAY['tenant','branch'],true),
('attendance.corrections.approve','attendance','corrections','approve','Approve attendance corrections.',ARRAY['tenant','branch'],true),
('attendance.locks.manage','attendance','locks','manage','Lock or reopen attendance through controlled workflow.',ARRAY['tenant','branch'],true),
('attendance.anomalies.manage','attendance','anomalies','manage','Review attendance anomalies.',ARRAY['tenant','branch'],true),
('attendance.devices.manage','attendance','scanner_devices','manage','Manage authorized attendance devices.',ARRAY['tenant','branch'],true),
('attendance.reports.view','attendance','reports','view','View authorized attendance reports.',ARRAY['tenant','branch','child'],true),
('leave.access','leave','module','access','Access leave management.',ARRAY['tenant','branch'],true),
('leave.request.create','leave','requests','create','Submit an eligible leave request.',ARRAY['tenant','branch'],true),
('leave.request.view','leave','requests','view','View authorized leave requests.',ARRAY['tenant','branch'],true),
('leave.request.approve','leave','requests','approve','Approve leave requests within scope.',ARRAY['tenant','branch'],true),
('leave.policies.manage','leave','policies','manage','Manage leave policies and types.',ARRAY['tenant'],true),
('leave.balances.view','leave','balances','view','View authorized leave balances.',ARRAY['tenant','branch'],true)
ON CONFLICT (name) DO UPDATE SET module=EXCLUDED.module,resource=EXCLUDED.resource,action=EXCLUDED.action,implemented=EXCLUDED.implemented;
