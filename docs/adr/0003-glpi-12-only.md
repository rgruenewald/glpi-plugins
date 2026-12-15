# ADR 0003: GLPI 12.0.x only from Ticketmailer 3.0.0

Status: accepted by the project owner. Supersedes ADR 0002 for Ticketmailer 3.x.

Ticketmailer and the separately packaged Superpowers plugin now target GLPI 12.0.x only. Maintaining two host lifecycles and two sets of packaged tests no longer justifies keeping the GLPI 11 template fallback. This is a deliberate compatibility break, not a known delivery failure on 11.

- Ticketmailer declares GLPI 12.0.0 through 12.0.99 and PHP 8.3 or later, subject to the host's supported PHP versions. GLPI 12.0.3 enforces 8.3 in its public entry point.
- The packaged gate uses the pinned GLPI 12.0.x release and Mailpit. Keep all browser scenarios, migration checks and the PHP 8.3–8.5 unit matrix. A target is not a test result.
- 2.11.0 is the last GLPI 11 package. Do not rewrite published assets, evidence or catalog history. No parallel maintenance branch is implied.
- Back up first. On GLPI 11 deactivate Ticketmailer, upgrade the host and PHP, then update Ticketmailer in place. Do not uninstall. There is no new database migration from 2.11.0.
- Neither plugin requires the other. Release authorization and local CI policy remain unchanged.
