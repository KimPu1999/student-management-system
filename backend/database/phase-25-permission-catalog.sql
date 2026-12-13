INSERT INTO permissions (name,module,resource,action,description,allowed_scopes,implemented) VALUES
('website.access','website','module','access','Access public website and CMS management.',ARRAY['tenant','branch'],true),
('website.settings.manage','website','settings','manage','Manage verified website settings, branding, themes, and domains.',ARRAY['tenant'],true),
('website.content.manage','website','content','manage','Author and version public CMS content.',ARRAY['tenant','branch'],true),
('website.content.approve','website','content','approve','Approve public content before publication.',ARRAY['tenant'],true),
('website.content.publish','website','content','publish','Publish approved public content.',ARRAY['tenant'],true),
('website.media.manage','website','media','manage','Manage sanitized public media and storage.',ARRAY['tenant'],true),
('admissions.manage','admissions','applications','manage','Manage campaigns, forms, applications, reviews, and offers.',ARRAY['tenant','branch'],true),
('admissions.review','admissions','applications','review','Review applicant records and documents.',ARRAY['tenant','branch'],true),
('admissions.convert','admissions','applications','convert','Convert approved applications through the canonical student workflow.',ARRAY['tenant'],true),
('admissions.applicant','admissions','applications','self-service','Manage the authenticated applicant application.',ARRAY['applicant'],true),
('website.inquiries.manage','website','inquiries','manage','Manage public website inquiries.',ARRAY['tenant','branch'],true),
('website.reports.view','website','reports','view','View authorized website and admissions reports.',ARRAY['tenant','branch'],true)
ON CONFLICT (name) DO UPDATE SET module=EXCLUDED.module,resource=EXCLUDED.resource,action=EXCLUDED.action,implemented=EXCLUDED.implemented;
