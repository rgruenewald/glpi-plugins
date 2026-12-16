# Knowledge Base

[English handbook](https://github.com/rgruenewald/glpi-superpowers/wiki/Knowledgebase-EN) · [Deutsches Handbuch](https://github.com/rgruenewald/glpi-superpowers/wiki/Knowledgebase-DE)

Knowledge Base adjusts the reading view of articles and FAQs in GLPI **12.0.x**. If the article body contains an H1, the native title is hidden. Update information appears below the content. The plugin uses CSS only for these changes. It does not edit articles or grant access to them.

## Installation

Place the extracted knowledgebase/ directory under GLPI's plugins/ directory. From the GLPI root, run the following as the web server user, replacing ADMIN with a GLPI administrator login:

    php bin/console plugin:install knowledgebase --username=ADMIN
    php bin/console plugin:activate knowledgebase

No other plugin is required. The reading option is **off by default**. With configuration update permission, open Setup → Plugins → Knowledge Base, enable the switch and save. Reload open articles. Deactivation keeps the setting; uninstall removes it.
