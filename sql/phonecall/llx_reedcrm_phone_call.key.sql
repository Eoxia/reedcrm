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

-- Two notifications of the same call may be processed at the same time: the second insert fails here, then updates
ALTER TABLE llx_reedcrm_phone_call ADD UNIQUE INDEX uk_reedcrm_phone_call_ref (entity, line_number, call_ref);
ALTER TABLE llx_reedcrm_phone_call ADD INDEX idx_reedcrm_phone_call_date_start (entity, date_start);
ALTER TABLE llx_reedcrm_phone_call ADD INDEX idx_reedcrm_phone_call_dialog_ref (dialog_ref);
ALTER TABLE llx_reedcrm_phone_call ADD INDEX idx_reedcrm_phone_call_fk_soc (fk_soc);
ALTER TABLE llx_reedcrm_phone_call ADD INDEX idx_reedcrm_phone_call_other_number (entity, other_number);
