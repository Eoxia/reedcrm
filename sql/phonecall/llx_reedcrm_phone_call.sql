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

-- One row per call and per telephone line, as Keyyo notifies it: a call ringing five lines makes five rows sharing
-- the same group_ref. Numbers are stored in international format, digits only (33467000000).
CREATE TABLE llx_reedcrm_phone_call(
    rowid          integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
    entity         integer DEFAULT 1 NOT NULL,
    call_ref       varchar(64) NOT NULL,
    group_ref      varchar(64) NOT NULL,
    dialog_ref     varchar(64),
    line_number    varchar(32) NOT NULL,
    direction      varchar(3) NOT NULL,
    other_number   varchar(32),
    forwarded_from varchar(32),
    fk_soc         integer,
    fk_contact     integer,
    date_start     datetime NOT NULL,
    date_connect   datetime,
    date_end       datetime,
    tms            timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=innodb;
