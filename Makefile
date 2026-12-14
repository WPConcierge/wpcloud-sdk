.PHONY: *

install:
	composer install

check: cs quality test

audit:
	composer audit --locked --no-dev

quality:
	vendor/bin/phpstan --memory-limit=2G analyse

cs:
	vendor/bin/phpcs

cs-fix:
	vendor/bin/phpcbf

test:
	vendor/bin/phpunit
