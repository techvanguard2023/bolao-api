#!/bin/sh
set -e

php artisan migrate --force
php artisan optimize

# O agendador roda ao lado do servidor: ele busca os resultados da Caixa todo dia.
php artisan schedule:work &

exec frankenphp run --config /etc/frankenphp/Caddyfile
