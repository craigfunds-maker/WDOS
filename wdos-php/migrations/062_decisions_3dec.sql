-- v109.69: decisions given by Azeez Olayinka (IT Lead) on 3 Dec 2026, recorded so WDOS stops showing them as open.
--  D01: WNNN country leaders are Country Lead and Deputy Country Lead (the diaspora keeps Country Representative for both networks).
--  D03: every chapter has a minimum of 30 and a maximum of 50 members.
--  Re-engagement messages and monthly recognition switched on; leadership kits sent to every serving leader who has none.
-- Rollback: delete the two decisions rows and the policy_rules row dated today; set app_settings ofw_reengage_on and
-- ofw_recognise_on to ''. Letters and notifications already sent cannot be recalled.
INSERT INTO policy_rules (rule_key,rule_value,effective_from,note,changed_by,created_at)
  SELECT 'wnnn_country_title','Country Lead',UTC_DATE(),'Decision D01, Azeez Olayinka (IT Lead), 3 Dec 2026',(SELECT MIN(id) FROM users WHERE is_owner=1),UTC_TIMESTAMP()
  FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM decisions WHERE code='D01');
UPDATE positions SET title_wnnn='Country Lead' WHERE code='country_rep';
UPDATE positions SET title_wnnn='Deputy Country Lead' WHERE code='deputy_country_rep';
INSERT INTO decisions (code,decision,approver,approved_on,version,recorded_by,created_at)
  SELECT 'D01','WNNN country leaders in Africa are Country Lead and Deputy Country Lead. The diaspora keeps Country Representative and Deputy for both networks.','Azeez Olayinka, IT Lead','2026-12-03',1,COALESCE((SELECT MIN(id) FROM users WHERE is_owner=1),1),UTC_TIMESTAMP()
  FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM decisions WHERE code='D01');
INSERT INTO decisions (code,decision,approver,approved_on,version,recorded_by,created_at)
  SELECT 'D03','Every chapter has a minimum of 30 and a maximum of 50 members, in every country.','Azeez Olayinka, IT Lead','2026-12-03',1,COALESCE((SELECT MIN(id) FROM users WHERE is_owner=1),1),UTC_TIMESTAMP()
  FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM decisions WHERE code='D03');
REPLACE INTO app_settings (k,v) VALUES ('ofw_reengage_on','1');
REPLACE INTO app_settings (k,v) VALUES ('ofw_recognise_on','1');
INSERT IGNORE INTO app_settings (k,v) VALUES ('ofw_kits_all','pending');
INSERT INTO policy_rules (rule_key,rule_value,effective_from,note,changed_by,created_at)
  SELECT 'chapter_min_active','30',UTC_DATE(),'Decision D03, 3 Dec 2026',(SELECT MIN(id) FROM users WHERE is_owner=1),UTC_TIMESTAMP() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM policy_rules WHERE note='Decision D03, 3 Dec 2026');
INSERT INTO policy_rules (rule_key,rule_value,effective_from,note,changed_by,created_at)
  SELECT 'chapter_capacity','50',UTC_DATE(),'Decision D03, 3 Dec 2026 (maximum)',(SELECT MIN(id) FROM users WHERE is_owner=1),UTC_TIMESTAMP() FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM policy_rules WHERE note='Decision D03, 3 Dec 2026 (maximum)');
