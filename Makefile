# make test: PHPUnit (read-only against the real YOURLS DB); make coverage: same with line coverage summary;
# make lint: PHPCS + PHPStan; make check: all of it with reports (./check-all.sh).
# Needs once: composer install in tests/phpunit, phpcs with WordPress standards in PATH.
PHPCS ?= $(HOME)/.config/composer/vendor/bin/phpcs

test:
	composer --working-dir=tests/phpunit run test

coverage:
	composer --working-dir=tests/phpunit run coverage

lint:
	$(PHPCS)
	tests/phpunit/vendor/bin/phpstan analyse --no-progress --memory-limit=1G

check:
	./check-all.sh

.PHONY: test coverage lint check
