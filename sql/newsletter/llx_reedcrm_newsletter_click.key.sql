-- Copyright (C) 2026 EVARISK
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.

-- The tab "Statistics" groups the clicks of a newsletter by link, the line of a mail finds its clicks
ALTER TABLE llx_reedcrm_newsletter_click ADD INDEX idx_reedcrm_newsletter_click_link (fk_newsletter, url_hash);
ALTER TABLE llx_reedcrm_newsletter_click ADD INDEX idx_reedcrm_newsletter_click_fk_send (fk_send);
ALTER TABLE llx_reedcrm_newsletter_click ADD CONSTRAINT fk_reedcrm_newsletter_click_fk_newsletter FOREIGN KEY (fk_newsletter) REFERENCES llx_reedcrm_newsletter(rowid);
