# make test: PHPUnit (read-only against the real YOURLS DB); make coverage: same with line coverage summary;
# make lint: PHPCS + PHPStan; make check: all of it with reports (./check-all.sh); make dist: minified release folder dist/insane-statistics/.
# Needs once: composer install in tests/phpunit, phpcs with WordPress standards in PATH, esbuild for make dist.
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

# Release folder: runtime files only (no tests, tools, reports), folder name = plugin slug (insane-statistics), stats.js/stats.css minified
# (needs esbuild in PATH: npm i -g esbuild). plugin.php stays readable: YOURLS reads the plugin header from its comment.
ESBUILD ?= esbuild
dist:
	rm -rf dist && mkdir -p dist/insane-statistics/assets
	cp -r plugin.php includes README.md CHANGELOG.md LICENSE dist/insane-statistics/
	cp -r assets/vendor dist/insane-statistics/assets/
	$(ESBUILD) assets/stats.js --minify --format=esm --target=es2022 --outfile=dist/insane-statistics/assets/stats.js --log-level=warning
	$(ESBUILD) assets/stats.css --minify --target=chrome120,firefox120,safari17 --outfile=dist/insane-statistics/assets/stats.css --log-level=warning
	@find dist/insane-statistics -type f | wc -l | xargs echo "files in dist/insane-statistics:"; du -sh dist/insane-statistics

.PHONY: test coverage lint check dist
