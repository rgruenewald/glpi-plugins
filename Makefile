.PHONY: dev test e2e status logs stop ci ci-quick matrix package-check integration release-dry-run release-build wiki-sync
.DEFAULT_GOAL := dev
.PHONY: package catalog test-integration
PLUGIN ?= $(or $(GLPI_PLUGINS),all)
addons := ticketworkspace agentnotifications knowledgebase
ifneq ($(words $(PLUGIN)),1)
$(error Select one plugin or all)
endif
ifeq ($(filter ticketmailer $(addons) all,$(PLUGIN)),)
$(error Expected PLUGIN=ticketmailer, $(addons) or all)
endif
export GLPI_PLUGINS := $(PLUGIN)

dev:
	@./scripts/dev interactive

test:
	@./scripts/dev test

e2e:
	@./scripts/dev e2e

status:
	@./scripts/dev status

logs:
	@./scripts/dev logs

stop:
	@./scripts/dev stop

# Local CI / CD entrypoints
ci:
	@./scripts/ci all

ci-quick:
	@./scripts/ci quick

matrix:
	@./scripts/ci matrix

package-check:
	@./scripts/ci package

integration test-integration:
	@./scripts/ci integration

package:
ifneq ($(filter ticketmailer all,$(PLUGIN)),)
	@python3 scripts/release/release.py build
	@python3 scripts/release/release.py verify
endif
ifneq ($(PLUGIN),ticketmailer)
	@python3 scripts/release/plugins.py build $(if $(filter all,$(PLUGIN)),,--plugin $(PLUGIN))
	@python3 scripts/release/plugins.py verify $(if $(filter all,$(PLUGIN)),,--plugin $(PLUGIN))
endif

catalog:
ifeq ($(PLUGIN),ticketmailer)
	@python3 scripts/release/catalog.py
else
	@echo "Specify PLUGIN=ticketmailer. Other plugins have no published catalog yet." >&2; exit 2
endif

release-dry-run:
	@python3 scripts/release/publish.py --dry-run

release-build:
	@python3 scripts/release/release.py build && python3 scripts/release/release.py verify

wiki-sync:
	@./scripts/sync-wiki --dry-run
