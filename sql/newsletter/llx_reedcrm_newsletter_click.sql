-- Copyright (C) 2026 EVARISK
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.

-- One line per click on a link of a newsletter mail: the links most clicked of each newsletter.
-- url_hash = md5 of the address, to group the clicks of one link without an index on the whole address
CREATE TABLE llx_reedcrm_newsletter_click(
    rowid         integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
    entity        integer DEFAULT 1 NOT NULL,
    fk_newsletter integer NOT NULL,
    fk_send       integer NOT NULL,
    url           text NOT NULL,
    url_hash      varchar(32) NOT NULL,
    date_click    datetime NOT NULL
) ENGINE=innodb;
