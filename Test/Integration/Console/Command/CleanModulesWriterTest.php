<?php
declare(strict_types=1);

namespace Yireo\CleanModules\Test\Integration\Console\Command;

use Magento\Framework\App\DeploymentConfig\CommentParser;
use Magento\Framework\App\DeploymentConfig\FileReader;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\TestFramework\Helper\Bootstrap;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\CleanModules\Console\Command\CleanModules;
use Yireo\CleanModules\Module\ConfigFile;
use Yireo\CleanModules\Module\ModuleConfig;

class CleanModulesWriterTest extends AbstractCommandTestCase
{
    private const CONFIG = [
        'modules' => [
            'Magento_Store' => 1,
            'Yireo_Missing' => 1,
            'Yireo_OldMissing' => 0,
        ],
        'scopes' => ['websites' => ['admin' => ['code' => 'admin']]],
        'system' => ['default' => ['general' => ['locale' => ['code' => 'en_US']]]],
        'themes' => ['frontend/Magento/luma' => ['code' => 'Magento/luma']],
    ];

    private string $configDirectory;

    protected function setUp(): void
    {
        $this->configDirectory = sys_get_temp_dir() . '/yireo-clean-modules-writer-' . uniqid();
        mkdir($this->configDirectory);
        file_put_contents(
            $this->configDirectory . '/config.php',
            '<?php return ' . var_export(self::CONFIG, true) . ";\n"
        );
    }

    protected function tearDown(): void
    {
        foreach (glob($this->configDirectory . '/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->configDirectory);
    }

    public function testDisableWritesConfigFileAndKeepsOtherSections(): void
    {
        $commandTester = $this->execute(['--force' => true]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());

        $config = $this->readConfigFile();
        $this->assertSame(
            ['Magento_Store' => 1, 'Yireo_Missing' => 0, 'Yireo_OldMissing' => 0],
            $config['modules']
        );
        $this->assertSame(self::CONFIG['scopes'], $config['scopes']);
        $this->assertSame(self::CONFIG['system'], $config['system']);
        $this->assertSame(self::CONFIG['themes'], $config['themes']);
    }

    public function testRemoveDeletesEntriesFromConfigFile(): void
    {
        $commandTester = $this->execute(['--remove' => true, '--force' => true]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());

        $config = $this->readConfigFile();
        $this->assertSame(['Magento_Store' => 1], $config['modules']);
        $this->assertSame(self::CONFIG['themes'], $config['themes']);
    }

    public function testBackupContainsOriginalConfig(): void
    {
        $original = (string)file_get_contents($this->configDirectory . '/config.php');

        $this->execute(['--force' => true]);

        $backupFiles = glob($this->configDirectory . '/config.php.bak-*') ?: [];
        $this->assertCount(1, $backupFiles);
        $this->assertSame($original, file_get_contents($backupFiles[0]));
        $this->assertNotSame($original, file_get_contents($this->configDirectory . '/config.php'));
    }

    public function testSubsequentCleanupKeepsBothBackups(): void
    {
        $original = file_get_contents($this->configDirectory . '/config.php');
        self::assertSame(Command::SUCCESS, $this->execute(['--force' => true])->getStatusCode());
        $disabled = file_get_contents($this->configDirectory . '/config.php');
        self::assertSame(Command::SUCCESS, $this->execute(['--force' => true, '--remove' => true])->getStatusCode());

        $backups = glob($this->configDirectory . '/config.php.bak-*') ?: [];
        self::assertCount(2, $backups);
        $contents = array_map('file_get_contents', $backups);
        self::assertContains($original, $contents);
        self::assertContains($disabled, $contents);
    }

    /**
     * @param array<string, mixed> $input
     */
    private function execute(array $input): CommandTester
    {
        $objectManager = Bootstrap::getObjectManager();
        $directoryList = new DirectoryList(
            $this->configDirectory,
            [DirectoryList::CONFIG => [DirectoryList::PATH => $this->configDirectory]]
        );
        $filesystem = $objectManager->create(Filesystem::class, ['directoryList' => $directoryList]);

        $configFile = $objectManager->create(ConfigFile::class, [
            'reader' => $objectManager->create(FileReader::class, ['dirList' => $directoryList]),
            'filesystem' => $filesystem,
            'comments' => $objectManager->create(CommentParser::class, ['filesystem' => $filesystem]),
        ]);

        $command = $objectManager->create(CleanModules::class, [
            'moduleConfig' => $objectManager->create(ModuleConfig::class, ['configFile' => $configFile]),
            'configFile' => $configFile,
        ]);

        $commandTester = new CommandTester($command);
        $commandTester->execute($input, ['interactive' => false, 'decorated' => false]);

        return $commandTester;
    }

    /**
     * @return array<string, mixed>
     */
    private function readConfigFile(): array
    {
        return include $this->configDirectory . '/config.php';
    }
}
