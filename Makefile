.PHONY: help bump test test-matrix build

help:
	@echo "make bump                 Bump the version (asks for major, minor, patch or a version)"
	@echo "make bump VERSION=patch   Bump without asking (major, minor, patch or X.Y.Z)"
	@echo "make test                 Run the PHPUnit suite in Docker"
	@echo "make test-matrix          Run it on every WordPress version from 6.4 to 7.1"
	@echo "make test-matrix VERSIONS=\"6.9 7.1\"   Only these versions"
	@echo "make build                Build dist/newsletter-wp-plugin.zip"

bump:
	@bin/bump-version.sh $(VERSION)

test:
	@bin/test.sh

test-matrix:
	@bin/test-matrix.sh $(VERSIONS)

build:
	@bin/build-zip.sh
