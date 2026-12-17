-- Copyright (C) 2026 EVARISK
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

-- Openings and clicks of the newsletters: the log of the mails keeps whether a mail was measured, its first
-- opening and first click and how many of each. The mails sent before have tracking = 0 and stay out of the
-- rates. The clicks themselves are in llx_reedcrm_newsletter_click, created by sql/newsletter/.
-- Re-running the module activation is harmless: run_sql accepts DB_ERROR_COLUMN_ALREADY_EXISTS, and
-- DB_ERROR_NOSUCHTABLE on a fresh install where sql/migration/ is loaded before sql/newsletter/.

ALTER TABLE llx_reedcrm_newsletter_send ADD COLUMN tracking smallint DEFAULT 0 NOT NULL;
ALTER TABLE llx_reedcrm_newsletter_send ADD COLUMN date_open datetime;
ALTER TABLE llx_reedcrm_newsletter_send ADD COLUMN nb_open integer DEFAULT 0 NOT NULL;
ALTER TABLE llx_reedcrm_newsletter_send ADD COLUMN date_click datetime;
ALTER TABLE llx_reedcrm_newsletter_send ADD COLUMN nb_click integer DEFAULT 0 NOT NULL;
