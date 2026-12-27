%title: Protect and recover deployment configuration
%status: complete
---

**As a** Magento operator,\
**I want to** keep the exact pre-change config and avoid overwriting newer edits,\
**So that** I can recover or retry safely.

## Acceptance criteria

### when-cleanup-succeeds-more-than-once

**Given** two separate cleanups each modify the file\
**When** both finish\
**Then** each reports a distinct backup containing the exact bytes from before its change.

Evidence: `CleanModulesTest::testForceReportsBackupPath`, `CleanModulesWriterTest::testBackupContainsOriginalConfig`,
`testSubsequentCleanupKeepsBothBackups`, and `Test/Acceptance/cli.sh`.

### when-config-changes-during-cleanup

**Given** the config file changes after the command reads it\
**When** the command attempts to apply cleanup\
**Then** it exits `1` and leaves the newer contents untouched.

Evidence: `CleanConfigFileTest::testLeavesChangedFileAlone`.

### when-a-file-operation-fails

**Given** a backup cannot be created or the staged replacement cannot be published\
**When** the command attempts to save\
**Then** it exits `1`, reports a failure, and leaves the active config unchanged.

Evidence: `CleanConfigFileTest::testDoesNotReplaceConfigWhenBackupFails` and `testKeepsOriginalAndBackupWhenPublishingFails`.
