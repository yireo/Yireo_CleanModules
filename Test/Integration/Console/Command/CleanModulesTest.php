<?php
declare(strict_types=1);

namespace Yireo\CleanModules\Test\Integration\Console\Command;

use Magento\Framework\Console\CommandListInterface;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Phrase;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\CleanModules\Console\Command\CleanModules;
use Yireo\CleanModules\Module\ConfigFile;

class CleanModulesTest extends AbstractCommandTestCase
{
    /** @var ConfigFile&MockObject */
    private ConfigFile $configFile;

    protected function setUp(): void
    {
        $this->configFile = $this->createMock(ConfigFile::class);
    }

    public function testCommandIsRegistered(): void
    {
        $commands = Bootstrap::getObjectManager()->get(CommandListInterface::class)->getCommands();
        $command = $commands['Yireo_CleanModules::cleanModules'] ?? null;

        $this->assertInstanceOf(CleanModules::class, $command);
        $this->assertSame('yireo:modules:clean', $command->getName());
    }

    public function testDoesNothingWithoutMissingModules(): void
    {
        $this->configFile->expects($this->never())->method('save');

        $commandTester = $this->execute(['Magento_Store' => 1], ['--force' => true]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertStringContainsString('No missing modules found', $commandTester->getDisplay());
    }

    public function testDryRunDoesNotWrite(): void
    {
        $this->configFile->expects($this->never())->method('save');

        $commandTester = $this->execute(['Magento_Store' => 1, 'Yireo_Missing' => 1], ['--dry-run' => true]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertStringContainsString('Module does not exist: Yireo_Missing', $commandTester->getDisplay());
    }

    public function testNonInteractiveWithoutForceAborts(): void
    {
        $this->configFile->expects($this->never())->method('save');

        $commandTester = $this->execute(['Yireo_Missing' => 1], [], ['interactive' => false]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('Non-interactive mode requires --force', $commandTester->getDisplay());
    }

    public function testDeclinedConfirmationAborts(): void
    {
        $this->configFile->expects($this->never())->method('save');

        $commandTester = $this->execute(['Yireo_Missing' => 1], [], ['interactive' => true], ['n']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('Aborted:', $commandTester->getDisplay());
    }

    public function testConfirmationDisablesOnlyMissingModules(): void
    {
        $this->expectSavedModules(['Yireo_Missing']);

        $commandTester = $this->execute(
            ['Magento_Store' => 1, 'Yireo_Missing' => 1, 'Yireo_Disabled' => 0],
            [],
            ['interactive' => true],
            ['y']
        );

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertStringContainsString('Disabled module: Yireo_Missing', $commandTester->getDisplay());
        $this->assertStringContainsString('Backup written to: config.php.bak-test', $commandTester->getDisplay());
    }

    public function testForceReportsBackupPath(): void
    {
        $this->expectSavedModules(['Yireo_Missing']);

        $commandTester = $this->execute(['Magento_Store' => 1, 'Yireo_Missing' => 1], ['--force' => true]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertStringContainsString('Backup written to: config.php.bak-test', $commandTester->getDisplay());
    }

    public function testRefusesToDisableCoreModuleWithoutForce(): void
    {
        $this->configFile->expects($this->never())->method('save');

        $commandTester = $this->execute(['Magento_DoesNotExist' => 1], [], ['interactive' => true], ['y']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('Refusing to disable core modules', $commandTester->getDisplay());
    }

    public function testRefusesToDisableTooManyModulesWithoutForce(): void
    {
        $this->configFile->expects($this->never())->method('save');

        $modules = [];
        for ($i = 0; $i <= CleanModules::MAX_MODULES_WITHOUT_FORCE; $i++) {
            $modules['Yireo_Missing' . $i] = 1;
        }

        $commandTester = $this->execute($modules, [], ['interactive' => true], ['y']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('Refusing to disable more than', $commandTester->getDisplay());
    }

    public function testRemoveDeletesMissingModules(): void
    {
        $this->expectSavedModules(['Yireo_Missing', 'Yireo_OldMissing'], true);

        $commandTester = $this->execute(
            ['Magento_Store' => 1, 'Yireo_Missing' => 1, 'Yireo_OldMissing' => 0],
            ['--remove' => true, '--force' => true]
        );

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertStringContainsString('Removed module: Yireo_Missing', $commandTester->getDisplay());
        $this->assertStringContainsString('Removed module: Yireo_OldMissing', $commandTester->getDisplay());
        $this->assertStringContainsString('Backup written to: config.php.bak-test', $commandTester->getDisplay());
    }

    public function testRemoveKeepsExistingDisabledModules(): void
    {
        $this->expectSavedModules(['Yireo_Missing'], true);

        $commandTester = $this->execute(
            ['Magento_Store' => 0, 'Yireo_Missing' => 1],
            ['--remove' => true, '--force' => true]
        );

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
    }

    public function testRemoveDryRunDoesNotWrite(): void
    {
        $this->configFile->expects($this->never())->method('save');

        $commandTester = $this->execute(['Yireo_OldMissing' => 0], ['--remove' => true, '--dry-run' => true]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertStringContainsString('Module does not exist: Yireo_OldMissing', $commandTester->getDisplay());
    }

    public function testRemoveRefusesCoreModuleWithoutForce(): void
    {
        $this->configFile->expects($this->never())->method('save');

        $commandTester = $this->execute(
            ['Magento_DoesNotExist' => 0],
            ['--remove' => true],
            ['interactive' => true],
            ['y']
        );

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('Refusing to remove core modules', $commandTester->getDisplay());
    }

    public function testFailsWithInvalidConfig(): void
    {
        $this->configFile->expects($this->never())->method('save');

        $commandTester = $this->execute(false, ['--force' => true]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('No valid "modules" section', $commandTester->getDisplay());
    }

    public function testOptionsAreDefinedWithoutValues(): void
    {
        $definition = Bootstrap::getObjectManager()->get(CleanModules::class)->getDefinition();

        foreach (['dry-run', 'remove', 'force'] as $optionName) {
            $this->assertTrue($definition->hasOption($optionName), 'Option ' . $optionName);
            $this->assertFalse($definition->getOption($optionName)->acceptValue(), 'Option ' . $optionName);
        }
    }

    public function testMaximumNumberOfModulesIsAllowedWithoutForce(): void
    {
        $modules = [];
        for ($i = 1; $i <= CleanModules::MAX_MODULES_WITHOUT_FORCE; $i++) {
            $modules['Yireo_Missing' . $i] = 1;
        }

        $this->expectSavedModules(array_keys($modules));

        $commandTester = $this->execute($modules, [], ['interactive' => true], ['y']);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertStringContainsString(
            'Disable ' . CleanModules::MAX_MODULES_WITHOUT_FORCE . ' module(s) in app/etc/config.php? [y/N]',
            $commandTester->getDisplay()
        );
    }

    public function testForceDisablesCoreModule(): void
    {
        $this->expectSavedModules(['Magento_DoesNotExist']);

        $commandTester = $this->execute(['Magento_DoesNotExist' => 1], ['--force' => true]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertStringContainsString('Disabled module: Magento_DoesNotExist', $commandTester->getDisplay());
    }

    public function testForceDisablesMoreThanMaximumNumberOfModules(): void
    {
        $modules = [];
        for ($i = 0; $i <= CleanModules::MAX_MODULES_WITHOUT_FORCE; $i++) {
            $modules['Yireo_Missing' . $i] = 1;
        }

        $this->expectSavedModules(array_keys($modules));

        $commandTester = $this->execute($modules, ['--force' => true]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
    }

    public function testDryRunDoesNotAskForConfirmation(): void
    {
        $this->configFile->expects($this->never())->method('save');

        $commandTester = $this->execute(['Yireo_Missing' => 1], ['--dry-run' => true], ['interactive' => true]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        $this->assertStringNotContainsString('[y/N]', $commandTester->getDisplay());
        $this->assertStringContainsString('Dry run: app/etc/config.php was not modified', $commandTester->getDisplay());
    }

    public function testRemoveAsksRemoveConfirmation(): void
    {
        $this->configFile->expects($this->never())->method('save');

        $commandTester = $this->execute(['Yireo_Missing' => 1], ['--remove' => true], ['interactive' => true], ['n']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString(
            'Remove 1 module(s) from app/etc/config.php? [y/N]',
            $commandTester->getDisplay()
        );
        $this->assertStringContainsString('Aborted: app/etc/config.php was not modified', $commandTester->getDisplay());
    }

    public function testEmptyAnswerDefaultsToNo(): void
    {
        $this->configFile->expects($this->never())->method('save');

        $commandTester = $this->execute(['Yireo_Missing' => 1], [], ['interactive' => true], ['']);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('Aborted:', $commandTester->getDisplay());
    }

    public function testSafetyCheckRunsBeforeConfirmation(): void
    {
        $this->configFile->expects($this->never())->method('save');

        $commandTester = $this->execute(['Magento_DoesNotExist' => 1], [], ['interactive' => true], ['y']);

        $this->assertStringNotContainsString('[y/N]', $commandTester->getDisplay());
    }

    public function testEscapesModuleNamesInOutput(): void
    {
        $moduleName = 'Yireo_Missing<info>Foo</info>';
        $this->expectSavedModules([$moduleName]);

        $commandTester = $this->execute([$moduleName => 1], ['--force' => true]);

        $display = $commandTester->getDisplay();
        $this->assertStringContainsString('Module does not exist: ' . $moduleName, $display);
        $this->assertStringContainsString('Disabled module: ' . $moduleName, $display);
    }

    public function testEscapesModuleNamesInRemoveOutput(): void
    {
        $moduleName = 'Yireo_Missing<comment>Foo</comment>';
        $this->expectSavedModules([$moduleName], true);

        $commandTester = $this->execute([$moduleName => 0], ['--remove' => true, '--force' => true]);

        $this->assertStringContainsString('Removed module: ' . $moduleName, $commandTester->getDisplay());
    }

    public function testFailsWhenReadingTheOriginalFails(): void
    {
        $this->configFile->method('getContents')->willThrowException(new FileSystemException(new Phrase('Missing')));
        $this->configFile->expects($this->never())->method('save');

        $commandTester = $this->execute(['Yireo_Missing' => 1], ['--force' => true]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringNotContainsString('Disabled module', $commandTester->getDisplay());
        $this->assertStringNotContainsString('Backup written', $commandTester->getDisplay());
    }

    public function testFailsWhenWriteFails(): void
    {
        $this->configFile->method('save')->willThrowException(new FileSystemException(new Phrase('Not writable')));

        $commandTester = $this->execute(['Yireo_Missing' => 1], ['--force' => true]);

        $this->assertSame(Command::FAILURE, $commandTester->getStatusCode());
        $this->assertStringContainsString('Not writable', $commandTester->getDisplay());
    }

    /**
     * @param string[] $modules
     */
    private function expectSavedModules(array $modules, bool $remove = false): void
    {
        $this->configFile->expects($this->once())
            ->method('save')
            ->with($modules, $remove, '')
            ->willReturn('config.php.bak-test');
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, mixed> $options
     * @param string[] $inputs
     */
    private function execute(
        mixed $modules,
        array $input,
        array $options = ['interactive' => false],
        array $inputs = []
    ): CommandTester {
        $objectManager = Bootstrap::getObjectManager();
        $command = $objectManager->create(CleanModules::class, [
            'moduleConfig' => $this->createModuleConfig($modules),
            'configFile' => $this->configFile,
        ]);

        $commandTester = new CommandTester($command);
        $commandTester->setInputs($inputs);
        $commandTester->execute($input, $options + ['decorated' => false]);

        return $commandTester;
    }
}
