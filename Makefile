.PHONY: help bump test build

help:
	@echo "make bump                 Bump the version (asks for major, minor, patch or a version)"
	@echo "make bump VERSION=patch   Bump without asking (major, minor, patch or X.Y.Z)"
	@echo "make test                 Run the PHPUnit suite in Docker"
	@echo "make build                Build dist/newsletter-wp-plugin.zip"

bump:
	@bin/bump-version.sh $(VERSION)

test:
	@bin/test.sh

build:
	@bin/build-zip.sh
