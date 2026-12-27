#!/usr/bin/env bash
set -euo pipefail

if [[ ${1:-} != --disposable-magento || ! -f bin/magento || ! -f app/etc/env.php ]]; then
    echo 'Run from an installed disposable Magento root: bash path/to/cli.sh --disposable-magento' >&2
    exit 2
fi

sandbox=$(mktemp -d)
trap 'rm -rf -- "$sandbox"' EXIT
cp app/etc/{config.php,env.php,di.xml} "$sandbox/"
cp app/etc/config.php "$sandbox/installation-config.php"
export CLEAN_MODULES_TEST_CONFIG="$sandbox/config.php"
unset MAGENTO_DC__OVERRIDE

cat > "$sandbox/cli-bootstrap.php" <<'PHP'
<?php
$_SERVER['MAGE_DIRS']['base']['path'] = getcwd();
$_SERVER['MAGE_DIRS']['etc']['path'] = __DIR__;
PHP

php <<'PHP'
<?php
$file = getenv('CLEAN_MODULES_TEST_CONFIG');
$config = require $file;
if (($config['modules']['Yireo_CleanModules'] ?? 0) !== 1) {
    exit(2);
}
$config['modules']['Yireo_CleanModulesAcceptanceMissing'] = 1;
$config['modules']['Yireo_CleanModulesAcceptanceDisabled'] = 0;
file_put_contents($file, '<?php return ' . var_export($config, true) . ";\n");
PHP

cp "$sandbox/config.php" "$sandbox/original.php"
expect() {
    local expected=$1 status=0
    shift
    output=$(php -d "auto_prepend_file=$sandbox/cli-bootstrap.php" bin/magento "$@" 2>&1) || status=$?
    if [[ $status != "$expected" ]]; then
        printf 'Expected exit %s, got %s: %s\n%s\n' "$expected" "$status" "$*" "$output" >&2
        return 1
    fi
}

expect 1 yireo:modules:check
if ! grep -Fq 'Module does not exist: Yireo_CleanModulesAcceptanceMissing' <<< "$output"; then
    printf 'Missing module not reported:\n%s\n' "$output" >&2
    exit 1
fi
[[ $output != *Yireo_CleanModulesAcceptanceDisabled* ]]
expect 0 yireo:modules:clean --dry-run --remove
grep -Fq 'Module does not exist: Yireo_CleanModulesAcceptanceDisabled' <<< "$output"
expect 1 yireo:modules:clean --no-interaction
grep -Fq 'Non-interactive mode requires --force' <<< "$output"
cmp "$sandbox/original.php" "$sandbox/config.php"
compgen -G "$sandbox/config.php.bak-*" >/dev/null && exit 1

expect 0 yireo:modules:clean --force
grep -Fq 'Disabled module: Yireo_CleanModulesAcceptanceMissing' <<< "$output"
backups=("$sandbox"/config.php.bak-*)
[[ ${#backups[@]} == 1 ]]
cmp "$sandbox/original.php" "${backups[0]}"
cp "$sandbox/config.php" "$sandbox/disabled.php"
expect 0 yireo:modules:check
expect 0 yireo:modules:clean --force --remove
grep -Fq 'Removed module: Yireo_CleanModulesAcceptanceDisabled' <<< "$output"
backups=("$sandbox"/config.php.bak-*)
[[ ${#backups[@]} == 2 ]]
cmp -s "$sandbox/disabled.php" "${backups[0]}" || cmp "$sandbox/disabled.php" "${backups[1]}"
php -r '
    $folder = dirname(getenv("CLEAN_MODULES_TEST_CONFIG"));
    $original = require "$folder/original.php";
    $disabled = require "$folder/disabled.php";
    $removed = require "$folder/config.php";
    $original["modules"]["Yireo_CleanModulesAcceptanceMissing"] = 0;
    if ($disabled !== $original) {
        exit(1);
    }
    unset($original["modules"]["Yireo_CleanModulesAcceptanceMissing"]);
    unset($original["modules"]["Yireo_CleanModulesAcceptanceDisabled"]);
    exit($removed === $original ? 0 : 1);
'
expect 0 yireo:modules:clean --force --remove
grep -Fq 'No missing modules found' <<< "$output"
backups=("$sandbox"/config.php.bak-*)
[[ ${#backups[@]} == 2 ]]
cmp "$sandbox/installation-config.php" app/etc/config.php
echo 'CleanModules CLI acceptance passed: check, preview, refusal, disable, remove, and backups.'
