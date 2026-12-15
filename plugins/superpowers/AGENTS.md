# Superpowers

Read CONTEXT.md, README.md, the affected module in src/ and its tests/ before changing behavior. Preserve independent installation and disabled defaults. Keep the GLPI plugin identity superpowers and namespace GlpiPlugin\Superpowers. Never migrate, disable or edit other plugins or their rules as part of normal activation.

Update locales/superpowers.pot, en_GB.po, de_DE.po and compiled catalogs together for UI changes. Maintain both docs/wiki/Superpowers-EN.md and Superpowers-DE.md. Use synthetic data and an isolated queue for delivery checks. Run relevant tests under plugins/superpowers/tests/ from the repository root; package tooling lives in scripts/release/superpowers.py.
