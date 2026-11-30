-- v109.60: the Central Digital Archive and Institutional Knowledge Management System, for WODDI HQ staff (Azeez, 30 Nov 2026,
-- from the WODDI Expanded Archive Framework and the WDOS Archive Developer Handover). Seven pillars, 30 master collections with
-- the framework's names and descriptions, approved subcollections, records with full metadata and immutable references,
-- versions (files kept in WDOS's own document store), links, reviews, per-person access (default: none), saved records, an
-- audit trail, and evidence sets for completeness.
-- Data impact: new tables only; the 30 collections and some subcollections are seeded. No existing table changes.
-- Rollback: DROP TABLE archive_requirements, archive_sets, archive_audit, archive_saved, archive_record_people, archive_access,
--   archive_reviews, archive_links, archive_versions, archive_records, archive_subcollections, archive_collections;
CREATE TABLE IF NOT EXISTS archive_collections (
  code CHAR(2) NOT NULL PRIMARY KEY,
  pillar TINYINT NOT NULL,
  name VARCHAR(190) NOT NULL,
  description TEXT NOT NULL,
  default_specialist VARCHAR(16) NOT NULL DEFAULT '',
  active TINYINT NOT NULL DEFAULT 1,
  sort SMALLINT NOT NULL DEFAULT 0
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS archive_subcollections (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  collection_code CHAR(2) NOT NULL,
  name VARCHAR(190) NOT NULL,
  sort SMALLINT NOT NULL DEFAULT 0,
  active TINYINT NOT NULL DEFAULT 1,
  created_by BIGINT NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY ux_arch_sub (collection_code, name),
  KEY ix_arch_sub (collection_code, sort)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS archive_records (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ref VARCHAR(60) NOT NULL,
  title VARCHAR(255) NOT NULL,
  description TEXT NULL,
  collection_code CHAR(2) NOT NULL,
  subcollection_id INT NULL,
  record_type VARCHAR(8) NOT NULL,
  department VARCHAR(40) NOT NULL,
  network VARCHAR(8) NOT NULL DEFAULT '',
  programme VARCHAR(40) NOT NULL DEFAULT '',
  edition VARCHAR(120) NOT NULL DEFAULT '',
  year SMALLINT NULL,
  country_code CHAR(2) NOT NULL DEFAULT '',
  area VARCHAR(190) NOT NULL DEFAULT '',
  activity_date DATE NULL,
  classification VARCHAR(12) NOT NULL DEFAULT 'department',
  specialist VARCHAR(16) NOT NULL DEFAULT '',
  keywords VARCHAR(500) NOT NULL DEFAULT '',
  source VARCHAR(190) NOT NULL DEFAULT '',
  source_type VARCHAR(30) NULL,
  source_id VARCHAR(60) NULL,
  rights VARCHAR(190) NOT NULL DEFAULT '',
  retention VARCHAR(40) NOT NULL DEFAULT 'permanent',
  language VARCHAR(5) NOT NULL DEFAULT 'en',
  verified TINYINT NOT NULL DEFAULT 1,
  status VARCHAR(12) NOT NULL DEFAULT 'draft',
  current_version INT NOT NULL DEFAULT 0,
  body MEDIUMTEXT NULL,
  search_text MEDIUMTEXT NULL,
  legal_hold TINYINT NOT NULL DEFAULT 0,
  owner_id BIGINT NOT NULL,
  created_by BIGINT NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  approved_by BIGINT NULL,
  approved_at DATETIME NULL,
  review_due DATE NULL,
  retired_reason VARCHAR(500) NOT NULL DEFAULT '',
  UNIQUE KEY ux_arch_ref (ref),
  UNIQUE KEY ux_arch_source (source_type, source_id),
  KEY ix_arch_coll (collection_code, status),
  KEY ix_arch_dept (department, status),
  KEY ix_arch_owner (owner_id),
  KEY ix_arch_created (created_by)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS archive_versions (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  record_id BIGINT NOT NULL,
  version INT NOT NULL,
  file_id BIGINT NULL,
  notes VARCHAR(1000) NOT NULL DEFAULT '',
  status VARCHAR(12) NOT NULL DEFAULT 'draft',
  sha256 CHAR(64) NOT NULL DEFAULT '',
  created_by BIGINT NOT NULL,
  created_at DATETIME NOT NULL,
  approved_by BIGINT NULL,
  approved_at DATETIME NULL,
  UNIQUE KEY ux_arch_ver (record_id, version),
  KEY ix_arch_ver_file (file_id)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS archive_links (
  record_id BIGINT NOT NULL,
  link_type VARCHAR(20) NOT NULL,
  target_id VARCHAR(60) NOT NULL,
  relation VARCHAR(40) NOT NULL DEFAULT 'related',
  created_by BIGINT NOT NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (record_id, link_type, target_id),
  KEY ix_arch_link_target (link_type, target_id)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS archive_reviews (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  record_id BIGINT NOT NULL,
  version INT NOT NULL,
  actor_id BIGINT NOT NULL,
  outcome VARCHAR(16) NOT NULL,
  comment TEXT NULL,
  created_at DATETIME NOT NULL,
  KEY ix_arch_rev (record_id, id)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS archive_access (
  user_id BIGINT NOT NULL PRIMARY KEY,
  department VARCHAR(40) NOT NULL DEFAULT '',
  is_head TINYINT NOT NULL DEFAULT 0,
  is_admin TINYINT NOT NULL DEFAULT 0,
  is_management TINYINT NOT NULL DEFAULT 0,
  specialist VARCHAR(80) NOT NULL DEFAULT '',
  granted_by BIGINT NULL,
  granted_at DATETIME NOT NULL,
  revoked_at DATETIME NULL
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS archive_record_people (
  record_id BIGINT NOT NULL,
  user_id BIGINT NOT NULL,
  added_by BIGINT NOT NULL,
  added_at DATETIME NOT NULL,
  PRIMARY KEY (record_id, user_id),
  KEY ix_arch_people_user (user_id)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS archive_saved (
  user_id BIGINT NOT NULL,
  record_id BIGINT NOT NULL,
  saved_at DATETIME NOT NULL,
  PRIMARY KEY (user_id, record_id)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS archive_audit (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  actor_id BIGINT NULL,
  action VARCHAR(30) NOT NULL,
  record_id BIGINT NULL,
  detail VARCHAR(255) NOT NULL DEFAULT '',
  ip VARCHAR(45) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  KEY ix_arch_audit_rec (record_id, id),
  KEY ix_arch_audit_at (created_at)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS archive_sets (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(190) NOT NULL,
  template_code VARCHAR(30) NOT NULL,
  department VARCHAR(40) NOT NULL,
  programme VARCHAR(40) NOT NULL DEFAULT '',
  edition VARCHAR(120) NOT NULL DEFAULT '',
  year SMALLINT NULL,
  owner_id BIGINT NOT NULL,
  due_on DATE NULL,
  created_by BIGINT NOT NULL,
  created_at DATETIME NOT NULL,
  closed_at DATETIME NULL,
  KEY ix_arch_sets (department, closed_at)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS archive_requirements (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  set_id BIGINT NOT NULL,
  seq SMALLINT NOT NULL,
  title VARCHAR(190) NOT NULL,
  collection_code CHAR(2) NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'missing',
  record_id BIGINT NULL,
  justification VARCHAR(1000) NOT NULL DEFAULT '',
  verified_by BIGINT NULL,
  verified_at DATETIME NULL,
  KEY ix_arch_req (set_id, seq)
) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('01',1,'Founder''s Office & Institutional Legacy','Institutional mandates, approved biographies, speeches, leadership charges, strategic directives, official photographs and recordings, engagements, courtesy visits, awards, Nneoma Inspires, founder-authored publications, official correspondence, interviews, documentaries, philanthropic initiatives and approved legacy projects. Exclude private personal records.','',1);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('02',1,'Corporate Governance & Institutional Administration','Founding documents, registration certificates, constitution, Board of Trustees records, appointments, governance policies, organograms, management committees, approved mission and vision, board resolutions, annual general meetings, governance reviews and delegated authority.','',2);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('03',1,'Strategic Planning & Institutional Performance','Long-term strategies; annual objectives; departmental quarterly and monthly targets; country, state, district and chapter expansion; programme delivery; annual budgets and sustainability; digital development roadmaps; performance reviews and corrective actions. Link 2027 objectives to evidence of delivery.','',3);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('04',1,'Meetings, Decisions & Management Approvals','Invitations, agendas, attendance, slides, authorised recordings, approved minutes, resolutions, actions, owners, deadlines, progress and evidence of completion. Link each decision to WDOS tasks.','',4);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('05',1,'Official Correspondence & Communication Registry','Incoming and outgoing letters, invitations, appointments, designations, acknowledgements, appreciation, partnership proposals, sponsorship requests, memoranda, circulars, official emails, dispatch evidence, responses and follow-up. Index reference, recipient, date, subject, owner and delivery/response status.','',5);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('06',2,'WODDI Good Mother Network (WGMN)','Maintain country, state/region, LGA/district, ward/community cluster and chapter records, adapting geography to local administrative structures. Capture leadership, appointments and acceptance, membership, activities, reports, expansion targets, training, communications, impact and handovers.','',6);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('07',2,'WODDI Nurture Next-Gen Network (WNNN)','Separate network collection for country, regional, district, community, chapter and campus leadership; membership, mentorship, youth development, entrepreneurship, Institute enrolment, appointments, campus engagement and performance. Preserve Lead and Assistant Lead titles where applicable.','',7);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('08',2,'State Envoys & Institutional Representatives','Profiles, designation letters, acceptance, activation kits, orientation, coverage, stakeholder introductions, referrals, engagement reports, courtesy visits, collaboration with both networks, meetings, commitments and handover history. Envoys complement rather than supervise network leadership.','',8);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('09',2,'Membership & Volunteer Management','Members, Network Volunteers, Volunteer Leaders and Event Volunteers: applications, declarations, roles, code of conduct, training, activities, recognition, feedback, role changes and disengagement. Protect personal data and scope access to assigned responsibilities.','',9);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('10',2,'Human Resources & Staff Administration','Restricted recruitment, CVs, employment letters, job descriptions, contracts, attendance, leave, performance, monthly deliverables, development, grievances, disciplinary records, salary-related employment records, exit, handover, asset return and access revocation.','hr',10);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('11',2,'Leadership Development, Succession & Recognition','Screening, referrals, competency criteria, induction, training manuals, commissioning, assessment, awards, vacancies, historical appointments, outgoing handovers and incoming activation. Never overwrite appointment history.','',11);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('12',3,'WODDI Programmes & Projects','Every programme receives a master record for each edition and location, from concept through implementation, expenditure, evaluation and closeout.','',12);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('13',3,'WODDI Institute & Academic Records','Academic Board governance, appointments and minutes; approved curriculum, modules and learning outcomes; faculty; admissions; WGMN and WNNN cohorts; learning materials; assessments, attendance and results; certification and verification; alumni; accreditation; quality assurance. Separate February–April, June–August and September–November cycles and integrate approved results with the Institute platform.','',13);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('14',3,'Beneficiary & Community Development Records','Identification, eligibility, needs assessment, selection, intervention, location, supporting evidence, consent, media permissions, follow-up, feedback, outcomes and community reports. SNARP: house delivery history; WESAP: participation and enterprise development where evidenced. Strict controls for child, health and vulnerable-person records.','safeguarding',14);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('15',3,'Monitoring, Evaluation, Accountability & Learning (MEAL)','Baseline studies, indicators, attendance statistics, surveys, monitoring visits, evaluation reports, data quality reviews, verified impact evidence and lessons learned. Distinguish activity delivery from outcomes.','',15);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('16',3,'Programme Development, Innovation & Special Projects','Concept notes, feasibility studies, proposed interventions, pilot projects, working documents, research, budgets, review comments, approved innovations, rejected proposals and future opportunities. Distinguish proposals from approved commitments.','',16);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('17',4,'Departmental Operations & Staff Accountability','Administration, Network Operations, Network Secretariat, Programmes, IT, Communications & Media, Finance, Quality Assurance & Accreditation, HR and Founder’s Office: annual work plans, monthly priorities, weekly deliverables, assigned tasks, completed work, evidence, performance reviews and outstanding responsibilities. Support annual accountability and target-setting exercises.','',17);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('18',4,'Finance, Budgeting & Financial Accountability','Annual, departmental and programme budgets; revisions; expenditure approvals; payment vouchers; invoices; receipts; reconciliation; bank records; payroll; audited statements; financial policies; tax records; donor expenditure reports; sustainability plans and supporting evidence. Separate approval, payment and reconciliation duties.','finance',18);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('19',4,'Procurement, Vendors & Service Providers','Purchase requests, approvals, quotations, vendor assessment, purchase orders and contracts, delivery and inspection, invoices, payment evidence, asset registration and closeout. Preserve vendor profiles, delivery history, performance, warranties and termination records.','',19);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('20',4,'Assets, Facilities, Inventory & Logistics','Studio cameras, lenses, tripods, consoles, lights and audio; IT devices; office furniture and appliances; facility plans, maintenance and renovation; vehicles; programme supplies; consumables; imported equipment and import documentation. Record unique asset ID, serial number, purchase date, cost, supplier, location, custodian, condition, warranty, maintenance, movements, disposal and stocktaking.','',20);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('21',5,'Media Production & Studio Archive','For Talk That Talk and Harmony Hub, preserve episode concepts, research, invitations, guest profiles, scripts, running orders, raw footage, audio, edited master, clips, thumbnails, subtitles, livestream recordings, publication links, release permissions and performance reports. Include documentaries, interviews, event coverage, testimonials, corporate productions and WODDI TV. Distinguish raw footage from approved final versions.','',21);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('22',5,'Branding, Graphics & Creative Assets','Brand guidelines, logos, colours, typography, letterheads, presentation and social templates, flyers, countdown graphics, banners, certificates, activation kits, brochures, infographics, exhibition and merchandise designs, editable source files where rights allow, approved photos, briefs and revisions. Mark superseded branding.','',22);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('23',5,'Social Media, Marketing & Digital Communications','Annual and quarterly strategy, approved calendars, published captions and assets, campaign budgets and expenditure, reach, impressions, engagement, audience growth, conversions, weekly/monthly/annual performance and optimisation lessons. Preserve important content rather than relying solely on external links.','',23);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('24',5,'WDOS, Websites & Digital Technology','For WDOS, WODDI website, Institute, WIWS, WODDI TV, Global Network Map, archive and communication systems: requirements, UI/UX, architecture, database documentation, roadmaps, source repository references, IP ownership, vendor agreements, QA, deployments, release history, change requests, incidents, maintenance, recovery, integration, domain/hosting ownership and handovers. Store credentials only in a separate secure secrets-management system.','',24);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('25',6,'Partnerships, Stakeholders & External Engagements','Government, international organisations, diplomatic missions, African institutions, NGOs, schools, corporate organisations, foundations, traditional/community institutions, religious organisations and media. Each partner profile records mandate, thematic alignment, programmes, country, official contact channels, engagement history, letters, proposals, meetings, agreements, commitments, owner, follow-up, status and outcomes.','',25);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('26',6,'Grants, Sponsorships, Donations & Resource Mobilisation','Funding calls, proposals, supporting documents, donor profiles, communication, funding agreements, restricted financial evidence, funded activities, donor reports, reconciliation, obligations, deadlines and closeout. Track identified, under review, submitted, approved, declined, active and closed status. Preserve HQ controls over fundraising and financial authority.','',26);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('27',6,'Legal, Accreditation, Compliance, Risk & Safeguarding','Registration and statutory records; agreements; government correspondence; accreditation and CMD/FME/NBTE engagements; ECOSOC application and correspondence; international affiliations; obligations; IP and ISBN records; copyright permissions; privacy policies; safeguarding policies; complaints and incidents; risk registers; insurance; audits; corrective actions and disputes. Separate access for safeguarding, HR, legal and sensitive incident records.','legal',27);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('28',7,'Publications, Research & Intellectual Property','Books, research, conference publications, manuals, Grow Wise series, training guides and other approved intellectual property. Preserve concepts, manuscripts, research, editorial reviews, author approvals, illustrations, design, proofreading, ISBN and rights, final editions, printing, distribution and revisions. Index ownership, author, edition, date and usage rights.','',28);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('29',7,'Institutional Knowledge, SOPs & Resource Library','SOPs, staff onboarding, volunteer manuals, country activation guides, official kits, programme manuals, finance/procurement procedures, media and brand guidelines, WDOS guides, reporting and meeting templates, letters, evaluation frameworks, event checklists, FAQs, troubleshooting and approved best practices. Display current version, effective date, approver and next review date.','',29);
INSERT IGNORE INTO archive_collections (code,pillar,name,description,default_specialist,sort) VALUES ('30',7,'WODDI Heritage, History & Institutional Milestones','Founding history, anniversaries, milestones, approved historical photos and videos, documentaries, verified annual achievements, impact reports, honours and recognition. Publish only curated and approved material in the public library.','',30);
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('12','01 Concept & rationale',1,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('12','02 Research & needs assessment',2,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('12','03 Approvals & implementation',3,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('12','04 Budget & financial approvals',4,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('12','05 Partnerships & sponsorships',5,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('12','06 Invitations & correspondence',6,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('12','07 Registration & participants',7,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('12','08 Speakers & facilitators',8,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('12','09 Logistics & procurement',9,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('12','10 Graphics & promotion',10,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('12','11 Training & presentations',11,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('12','12 Attendance & activities',12,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('12','13 Photos, videos & recordings',13,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('12','14 Monitoring & evaluation',14,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('12','15 Feedback & testimonials',15,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('12','16 Financial reconciliation',16,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('12','17 Final programme report',17,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('12','18 Lessons & recommendations',18,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('12','19 Follow-up & sustainability',19,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('12','20 Closeout & approval',20,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('04','Invitations & agendas',1,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('04','Minutes',2,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('04','Resolutions & decisions',3,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('04','Attendance',4,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('04','Slides & recordings',5,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('04','Action follow-up',6,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('06','Appointment register',1,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('06','Activities & reports',2,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('06','Expansion & targets',3,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('06','Training',4,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('06','Handovers',5,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('07','Appointment register',1,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('07','Campus units',2,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('07','Activities & reports',3,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('07','Mentorship & youth development',4,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('07','Handovers',5,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('11','Succession records',1,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('11','Commissioning',2,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('11','Recognition & awards',3,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('11','Vacancies',4,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('13','Academic Board',1,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('13','Curriculum & modules',2,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('13','Cohorts',3,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('13','Results',4,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('13','Certification register',5,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('13','Accreditation',6,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('15','Inputs',1,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('15','Activities',2,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('15','Outputs',3,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('15','Outcomes',4,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('15','Impact',5,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('18','Budgets',1,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('18','Expenditure approvals',2,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('18','Payment vouchers',3,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('18','Invoices & receipts',4,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('18','Reconciliation',5,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('18','Audited statements',6,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('19','Purchase requests',1,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('19','Quotations',2,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('19','Purchase orders & contracts',3,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('19','Delivery & inspection',4,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('19','Vendor profiles',5,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('20','Asset register',1,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('20','Maintenance',2,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('20','Stocktaking',3,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('20','Disposal',4,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('21','Talk That Talk',1,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('21','Harmony Hub',2,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('21','Documentaries',3,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('21','Event coverage',4,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('21','WODDI TV',5,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('29','SOPs',1,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('29','Templates',2,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('29','Guides & manuals',3,UTC_TIMESTAMP());
INSERT IGNORE INTO archive_subcollections (collection_code,name,sort,created_at) VALUES ('29','FAQs',4,UTC_TIMESTAMP())
