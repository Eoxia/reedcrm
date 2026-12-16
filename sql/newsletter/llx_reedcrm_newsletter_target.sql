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

-- Recipients added to a newsletter by hand, as the recipients of an emailing of Dolibarr: from contacts, third
-- parties, projects, invoices, recurring invoice templates, a call list, addresses typed or a file. They are mailed
-- beside the recipients of the tags.
-- source_type = contact, thirdparty, project, invoice, invoicerec, calllist, manual or file; source_id = the call
-- list, the invoice or the recurring invoice template the recipient comes from
CREATE TABLE llx_reedcrm_newsletter_target(
    rowid         integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
    entity        integer DEFAULT 1 NOT NULL,
    fk_newsletter integer NOT NULL,
    email         varchar(255) NOT NULL,
    lastname      varchar(255),
    firstname     varchar(255),
    fk_contact    integer,
    fk_soc        integer,
    fk_project    integer,
    source_type   varchar(16) NOT NULL,
    source_id     integer,
    date_creation datetime NOT NULL,
    fk_user_creat integer
) ENGINE=innodb;
