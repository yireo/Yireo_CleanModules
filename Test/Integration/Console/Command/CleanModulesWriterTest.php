<?php
declare(strict_types=1);

namespace Yireo\CleanModules\Test\Integration\Console\Command;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\DeploymentConfig\Reader;
use Magento\Framework\App\DeploymentConfig\Writer;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\TestFramework\Helper\Bootstrap;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\CleanModules\Console\Command\CleanModules;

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
        $commandTester = $this->execute(self::CONFIG['modules'], ['--force' => true]);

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
        $commandTester = $this->execute(self::CONFIG['modules'], ['--remove' => true, '--force' => true]);

        $this->assertSame(Command::SUCCESS, $commandTester->getStatusCode());

        $config = $this->readConfigFile();
        $this->assertSame(['Magento_Store' => 1], $config['modules']);
        $this->assertSame(self::CONFIG['themes'], $config['themes']);
    }

    public function testBackupContainsOriginalConfig(): void
    {
        $original = (string)file_get_contents($this->configDirectory . '/config.php');

        $this->execute(self::CONFIG['modules'], ['--force' => true]);

        $backupFiles = glob($this->configDirectory . '/config.php.bak-*') ?: [];
        $this->assertCount(1, $backupFiles);
        $this->assertSame($original, file_get_contents($backupFiles[0]));
        $this->assertNotSame($original, file_get_contents($this->configDirectory . '/config.php'));
    }

    /**
     * @param array<string, int> $modules
     * @param array<string, mixed> $input
     */
    private function execute(array $modules, array $input): CommandTester
    {
        $objectManager = Bootstrap::getObjectManager();
        $directoryList = new DirectoryList(
            $this->configDirectory,
            [DirectoryList::CONFIG => [DirectoryList::PATH => $this->configDirectory]]
        );
        $filesystem = $objectManager->create(Filesystem::class, ['directoryList' => $directoryList]);

        $writer = $objectManager->create(Writer::class, [
            'reader' => $objectManager->create(Reader::class, ['dirList' => $directoryList]),
            'filesystem' => $filesystem,
            'deploymentConfig' => $this->createMock(DeploymentConfig::class),
        ]);

        $command = $objectManager->create(CleanModules::class, [
            'moduleConfig' => $this->createModuleConfig($modules),
            'writer' => $writer,
            'filesystem' => $filesystem,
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
