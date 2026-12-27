%title: Preview and clean stale module entries
%status: complete
---

**As a** Magento operator,\
**I want to** preview and clean stale module entries,\
**So that** I can amend the deployment config without changing unrelated settings.

## Acceptance criteria

### when-previewing-removal

**Given** enabled and disabled entries lack registered modules\
**When** I run `yireo:modules:clean --dry-run --remove`\
**Then** both are listed, the status is `0`, and no config or backup is written.

Evidence: `CleanModulesTest::testRemoveDryRunDoesNotWrite` and `Test/Acceptance/cli.sh`.

### when-a-write-is-not-approved

**Given** the command finds entries to change\
**When** I decline, run non-interactively without `--force`, or hit the core/mass-change guard without `--force`\
**Then** the command exits `1` without changing the file.

Evidence: `CleanModulesTest::testDeclinedConfirmationAborts`, `testNonInteractiveWithoutForceAborts`,
`testRefusesToDisableCoreModuleWithoutForce`, `testRefusesToDisableTooManyModulesWithoutForce`, and `Test/Acceptance/cli.sh`.

### when-disabling-missing-modules

**Given** I confirm the cleanup or pass `--force`\
**When** I run `yireo:modules:clean`\
**Then** only enabled missing entries become disabled and unrelated config retains its values.

Evidence: `CleanModulesTest::testConfirmationDisablesOnlyMissingModules`,
`CleanModulesWriterTest::testDisableWritesConfigFileAndKeepsOtherSections`,
`CleanConfigFileTest::testDoesNotPersistDeploymentOverrides`, and `Test/Acceptance/cli.sh`.

### when-removing-missing-modules

**Given** both enabled and disabled entries lack registered modules\
**When** I authorize `yireo:modules:clean --remove`\
**Then** both missing entries are removed, while registered entries remain.

Evidence: `CleanModulesWriterTest::testRemoveDeletesEntriesFromConfigFile`,
`CleanModulesTest::testRemoveKeepsExistingDisabledModules`, and `Test/Acceptance/cli.sh`.
