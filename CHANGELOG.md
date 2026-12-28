# Changelog
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.0.0] - 28 December 2026
### Changed
- BREAKING: `ModuleConfig` and `CleanModules` now take a `ConfigFile` dependency; manual instantiations and argument overrides must be updated
- Detection now reads the module list from `app/etc/config.php` instead of the merged deployment configuration, so runtime overrides no longer cause unrelated settings to be persisted
- `yireo:modules:clean` replaces `app/etc/config.php` atomically: unrelated settings are preserved, a unique private backup is created first, and the write is refused if the file changed in the meantime or is a symlink
- `--dry-run` now previews removals as well as disabling; combine `--dry-run --remove` to preview removal

### Fixed
- A failed write could leave an incomplete `app/etc/config.php`
- Read and write failures are now reported as command errors with exit code 1 instead of an unhandled exception

### Added
- README documents exit codes, requirements, recovery from a backup and verification steps

## [0.0.5] - 10 December 2026
### Changed
- `phpunit/phpunit` (^9.5|^10.5) is now a dev dependency, so the module's unit and integration tests can be run standalone

## [0.0.4] - 26 November 2026
### Added
- Add --remove option to delete missing modules from config.php
### Added
- `yireo:modules:clean` has a `--remove` option to delete missing modules from `app/etc/config.php` instead of disabling them

## [0.0.3] - 25 November 2026
### Added
- `yireo:modules:clean` has a `--dry-run` option to preview which modules would be disabled, and a `--force` option to skip the confirmation and safety checks

### Changed
- `yireo:modules:clean` now asks for confirmation, refuses to disable `Magento_` core modules or more than 10 modules at once without `--force`, and writes a backup of `app/etc/config.php` before changing it
- `yireo:modules:check` now exits with a failure code when modules are missing

### Removed
- Support for PHP 8.1 and Magento framework versions older than 103.0.6 (now requires PHP 8.2 to 8.5)

### Fixed
- Storefront CSP violation reports, including full page URLs with password reset tokens, were sent to a third-party uriports.com endpoint
- Google, Google Tag Manager and PayPal hosts were globally allowed in the storefront CSP policy
- `app/etc/config.php` could get corrupted, because it was read with `include` and rewritten by string replacement instead of through Magento's deployment config
- Missing modules are now detected via the component registrar and module names are escaped in console output

## [0.0.1] - 10 April 2025
### Fixed
- Initial release
