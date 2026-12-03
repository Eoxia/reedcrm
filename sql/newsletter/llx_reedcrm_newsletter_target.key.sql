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

ALTER TABLE llx_reedcrm_newsletter_target ADD UNIQUE INDEX uk_reedcrm_newsletter_target_email (fk_newsletter, email);
ALTER TABLE llx_reedcrm_newsletter_target ADD INDEX idx_reedcrm_newsletter_target_fk_contact (fk_contact);
ALTER TABLE llx_reedcrm_newsletter_target ADD INDEX idx_reedcrm_newsletter_target_fk_soc (fk_soc);
ALTER TABLE llx_reedcrm_newsletter_target ADD CONSTRAINT fk_reedcrm_newsletter_target_fk_newsletter FOREIGN KEY (fk_newsletter) REFERENCES llx_reedcrm_newsletter(rowid);
