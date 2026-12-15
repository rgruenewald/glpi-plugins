.PHONY: dev test e2e status logs stop ci ci-quick matrix package-check integration release-dry-run release-build wiki-sync
.DEFAULT_GOAL := dev
.PHONY: package catalog test-integration
PLUGIN ?= $(or $(GLPI_PLUGINS),both)
ifeq ($(PLUGIN),ticketmailer)
builders := release
else ifeq ($(PLUGIN),superpowers)
builders := superpowers
else ifeq ($(PLUGIN),both)
builders := release superpowers
else
$(error Expected PLUGIN=ticketmailer, superpowers or both)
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
	@set -e; for builder in $(builders); do \
		python3 scripts/release/$$builder.py build; \
		python3 scripts/release/$$builder.py verify; \
	done

catalog:
ifeq ($(PLUGIN),ticketmailer)
	@python3 scripts/release/catalog.py
else
	@echo "Specify PLUGIN=ticketmailer. Superpowers has no published catalog yet." >&2; exit 2
endif

release-dry-run:
	@python3 scripts/release/publish.py --dry-run

release-build:
	@python3 scripts/release/release.py build && python3 scripts/release/release.py verify

wiki-sync:
	@./scripts/sync-wiki --dry-run
