-- Copyright (C) 2026 EVARISK <technique@evarisk.com>
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--
-- This program is distributed in the hope that it will be useful,
-- but WITHOUT ANY WARRANTY; without even the implied warranty of
-- MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
-- GNU General Public License for more details.
--
-- You should have received a copy of the GNU General Public License
-- along with this program.  If not, see https://www.gnu.org/licenses/.

-- A newsletter to projects sent after the creation mails each project, no longer each address once: the
-- dedupe key of its log becomes md5(address|project), as for the reminders on projects (see
-- ReedcrmNewsletter::getDedupeKey()). Without this update, the recipients already served by such a
-- newsletter would not find their line any more and would be mailed a second time.
-- The address is stored trimmed, fk_project is NULL for a recipient without project (key '|0').
-- Re-running the module activation is harmless: the key computed again is the same, and run_sql accepts
-- DB_ERROR_NOSUCHTABLE on a fresh install where sql/migration/ is loaded before sql/newsletter/.

UPDATE llx_reedcrm_newsletter_send SET dedupe_key = MD5(CONCAT(LOWER(TRIM(email)), '|', COALESCE(fk_project, 0))) WHERE fk_newsletter IN (SELECT n.rowid FROM llx_reedcrm_newsletter as n WHERE n.target_type = 'project' AND n.mail_type = 'newsletter' AND n.send_trigger = 'creation');
