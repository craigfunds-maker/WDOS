UPDATE onboarding_steps SET is_active=0;
INSERT INTO onboarding_steps (code,seq,title,detail,mode,doc_url,href,min_seconds,required,is_active,origin) VALUES
('role',1,'Read my role description and authority limits','','read','/assets/docs/leadership-manual.html','#/onboarding',90,1,1,'import'),
('reporting_line',2,'Confirm my reporting line','','visit','','#/structure',15,1,1,'import'),
('pack',3,'Read the Volunteer Leadership Pack','','read','/assets/docs/leadership-manual.html','#/reporting',60,1,1,'import'),
('conduct',4,'Acknowledge the Code of Conduct','','read','/assets/docs/code-of-conduct.html','',90,1,1,'import'),
('safeguarding',5,'Acknowledge the safeguarding requirements','','read','/assets/docs/volunteer-agreement.html','#/onboarding',60,1,1,'import'),
('confidentiality',6,'Acknowledge the confidentiality requirements','','read','/assets/docs/volunteer-agreement.html','',60,1,1,'import'),
('coi',7,'Complete the Conflict-of-Interest Declaration','','declare','','#/settings',20,1,1,'import'),
('protocol',8,'Read the communication protocol','','read','/assets/docs/leadership-manual.html','#/onboarding',45,1,1,'import')
ON DUPLICATE KEY UPDATE seq=VALUES(seq),mode=VALUES(mode),doc_url=VALUES(doc_url),href=VALUES(href),min_seconds=VALUES(min_seconds),is_active=1;
