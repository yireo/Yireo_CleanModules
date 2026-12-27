%title: Check for stale module entries
%status: complete
---

**As a** Magento operator,\
**I want to** find enabled module entries with no registered package,\
**So that** I can investigate deployment drift without changing config.

## Acceptance criteria

### when-an-enabled-module-is-missing

**Given** `app/etc/config.php` lists an enabled, unregistered module\
**When** I run `yireo:modules:check`\
**Then** its name is reported, the status is `1`, and the config is not changed.

Evidence: `CheckModulesTest::testFailsWithMissingModuleAndEscapesOutput` and `Test/Acceptance/cli.sh`.

### when-only-disabled-modules-are-missing

**Given** only disabled entries lack a registered module\
**When** I run `yireo:modules:check`\
**Then** the status is `0` and those entries are not reported.

Evidence: `CheckModulesTest::testSucceedsWhenOnlyDisabledModulesAreMissing` and `Test/Acceptance/cli.sh`.

### when-the-module-list-is-invalid

**Given** the module list is invalid\
**When** I run `yireo:modules:check`\
**Then** an error is reported with status `1`.

Evidence: `CheckModulesTest::testFailsWithInvalidConfig` and `testFailsWithInvalidEntry`.
