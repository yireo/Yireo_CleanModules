# Yireo_CleanModules

<!-- badges.specs.start -->
<div class="github-specs-badges">

![Magento version](https://img.shields.io/badge/Magento-2.4.6%20%7C%202.4.9-orange)
![PHP version](https://img.shields.io/badge/PHP-8.2%E2%80%938.5-777BB4)
![License](https://img.shields.io/badge/License-OSL--3.0-blue)
![Latest Version](https://img.shields.io/packagist/v/yireo/magento2-clean-modules)

</div>
<!-- badges.specs.end -->


> Detect, disable, or remove stale module entries in Magento's `app/etc/config.php`.

### Installation
Install this package via composer:
```bash
composer require yireo/magento2-clean-modules
```

Next, enable this module:
```bash
bin/magento module:enable Yireo_CleanModules
```

### Usage
```bash
bin/magento yireo:modules:check            # Lists enabled modules that do not exist (exit code 1 if any)
bin/magento yireo:modules:clean --dry-run  # Shows which modules would be disabled
bin/magento yireo:modules:clean            # Asks for confirmation, backs up app/etc/config.php and disables missing modules
bin/magento yireo:modules:clean --remove   # Removes missing modules (enabled or disabled) from app/etc/config.php instead of disabling them
bin/magento yireo:modules:clean --force    # Skips confirmation and the core/mass-change safety checks
```

The commands use the module list in `app/etc/config.php` and compare it with
Magento's registered modules. They do not read module statuses from `env.php`
or deployment overrides, edit package files, or change the database.
Combine `--dry-run --remove` to preview removal, including stale disabled entries.

- `check` exits `0` if no enabled entries are missing, or `1` for missing
  enabled modules or unreadable/invalid config.
- `clean` exits `0` on a successful change, preview, or no-op. It exits `1`
  on refusal, declined confirmation, or a read/write failure. Non-interactive
  changes require `--force`. Use force only after checking the preview and
  verifying that the packages expected on the installation are present.
- Run as the Magento filesystem owner on a writable checkout, outside concurrent
  deployments or config writes. Successful changes preserve other config
  settings and report a unique, private `app/etc/config.php.bak-*` backup.
  Symlinked config files are not modified. Commit the intended change to
  deployment source control if it manages `config.php`.
- Atomic replacement requires a config directory that creates files with the
  same owner and group as `config.php`. For installations with per-file ACLs,
  make the change through the deployment process instead.

### Recovery

If a write is refused because the file changed during the command, inspect the
latest config and run a fresh preview. If a change needs to be undone, inspect
the reported backup and restore it as the Magento filesystem owner:

```bash
backup=app/etc/config.php.bak-REPORTED-SUFFIX
php -l "$backup"
cp -- "$backup" app/etc/config.php
bin/magento yireo:modules:check
```

Replace `REPORTED-SUFFIX` with the actual suffix before running the commands.
Do not restore over newer deployment changes without reviewing the diff. Keep
backups out of source control and remove them when no longer needed.

These commands require a working Magento CLI. If `bin/magento` cannot start,
restore the missing package from the deployment's Composer lock file, or
restore a known-good `app/etc/config.php` from deployment source control or an
appropriate backup. This module does not offer an offline recovery command.

### Verification

See the acceptance stories for [checking](stories/check-missing-modules.md),
[cleaning](stories/clean-missing-modules.md), and
[recovering](stories/recover-config.md). From a disposable, installed Magento
root with the module enabled, run:

```bash
bash /path/to/Yireo_CleanModules/Test/Acceptance/cli.sh --disposable-magento
```

The script is available from the source checkout (tests are excluded from
distribution archives). Composer defines the installation constraints; the CI
compilation matrix and the tests listed in the stories are separate evidence,
not proof that every allowed PHP/Magento combination has been exercised.

## Current status

<!-- badges.test.start -->
<div class="github-pipeline-badges">

![Static Tests](https://img.shields.io/github/actions/workflow/status/yireo/Yireo_CleanModules/static-tests.yml?label=static-tests)
![Unit Tests](https://img.shields.io/github/actions/workflow/status/yireo/Yireo_CleanModules/unit-tests.yml?label=unit-tests)
![Integration Tests](https://img.shields.io/github/actions/workflow/status/yireo/Yireo_CleanModules/integration-tests.yml?label=integration-tests)
![Playwright](https://img.shields.io/github/actions/workflow/status/yireo/Yireo_CleanModules/playwright.yml?label=playwright)
![DI Compilation](https://img.shields.io/github/actions/workflow/status/yireo/Yireo_CleanModules/compile.yml?label=compile)

</div>
<!-- badges.test.end -->
