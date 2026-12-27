# Atomically replace file-backed module configuration

- Date: 2026-12-27
- Status: Accepted

## Context

The cleanup command persists settings in `app/etc/config.php`. Reading the merged deployment
configuration could unintentionally persist overrides. Writing to the destination directly could
leave an incomplete file on failure.

## Decision

`ModuleConfig::getModules()` reads the application config file via `ConfigFile::load()`.
`CleanModules` gives `ConfigFile::save()` the original bytes and the entries approved for change.
The writer preserves unrelated settings, checks for intervening edits, and creates a unique backup
before publishing a staged file with a same-directory rename. A symlinked destination is refused.
The commands remain Magento CLI commands, not an offline recovery mechanism.

## Consequences

- Command names and options do not change. Detection now reflects the file rather than runtime deployment overrides.
- Constructor injection for `ModuleConfig` and `CleanModules` now uses `ConfigFile`. Manual instantiations and argument overrides must be updated.
- Writes require permission to replace files in the config directory. The replacement must have the same owner and group as the original. Coordinate with deployments that write the same file; per-file ACLs are not copied.
- Backups contain the previous file verbatim and are readable only by the file owner by default.
