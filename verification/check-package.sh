#!/bin/sh
set -eu
cases=${1:?Pass the TSV produced by verification/reference-cases.sh}
case "$cases" in /*) ;; *) cases="$PWD/$cases";; esac
output=${2:-}
case "$output" in ''|/*) ;; *) output="$PWD/$output";; esac
root=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
cd "$root"
composer validate --strict
composer archive --format=tar --file=imaging --dir="$work"
mkdir "$work/consumer"
cd "$work/consumer"
# A private package repository gives this archive a local version for the install.
php <<'PHP'
<?php
$archive = realpath('../imaging.tar');
$tar = new PharData($archive);
foreach (['composer.json', 'README.md', 'LICENSE', 'src/ImageProbe.php'] as $file) {
    if (!isset($tar[$file])) {
        throw new RuntimeException("Missing from package: $file");
    }
}
foreach (['vendor', 'tests', 'verification', '.git', '.github', 'composer.lock'] as $entry) {
    if (isset($tar[$entry])) {
        throw new RuntimeException("Unexpected package entry: $entry");
    }
}
$package = json_decode($tar['composer.json']->getContent(), true, flags: JSON_THROW_ON_ERROR);
$package['version'] = 'dev-verification';
$package['dist'] = ['type' => 'tar', 'url' => $archive, 'shasum' => sha1_file($archive)];
$manifest = [
    'name' => 'verification/consumer',
    'repositories' => [['type' => 'package', 'package' => $package]],
    'require' => ['aspose/imaging-foss' => 'dev-verification'],
];
file_put_contents('composer.json', json_encode($manifest, JSON_THROW_ON_ERROR));
PHP
composer install --no-dev --prefer-dist --no-interaction --no-progress
composer check-platform-reqs --no-dev
php "$root/verification/consumer.php" "$cases"
if [ -n "$output" ]; then
    cp "$work/imaging.tar" "$output"
fi
