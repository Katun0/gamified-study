#!/bin/sh
set -eu
php bin/console lexik:jwt:generate-keypair --skip-if-exists --no-interaction
php deploy/local-init.php
exec "$@"
