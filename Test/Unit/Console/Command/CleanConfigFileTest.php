<?php
declare(strict_types=1);

namespace Yireo\CleanModules\Test\Unit\Console\Command;

use Magento\Framework\App\DeploymentConfig\CommentParser;
use Magento\Framework\App\DeploymentConfig\FileReader;
use Magento\Framework\App\DeploymentConfig\Writer\PhpFormatter;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Config\File\ConfigFilePool;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\ReadFactory;
use Magento\Framework\Filesystem\Directory\WriteFactory;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Filesystem\DriverPool;
use Magento\Framework\Phrase;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Yireo\CleanModules\Console\Command\CleanModules;
use Yireo\CleanModules\Module\ConfigFile;
use Yireo\CleanModules\Module\ModuleConfig;

class CleanConfigFileTest extends TestCase
{
    private const ORIGINAL = "<?php return ['modules' => ['Yireo_Missing' => 1], 'example' => 1];\n";
    private string $path;

    protected function setUp(): void
    {
        $this->path = sys_get_temp_dir() . '/clean-modules-' . uniqid();
        mkdir($this->path);
        file_put_contents($this->path . '/config.php', self::ORIGINAL);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->path . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->path);
    }

    public function testDoesNotPersistDeploymentOverrides(): void
    {
        $previous = getenv('MAGENTO_DC__OVERRIDE');
        putenv('MAGENTO_DC__OVERRIDE={"modules":{"Yireo_Missing":1,"Yireo_Override":1}}');
        try {
            $command = $this->createCommand();
            self::assertSame(0, $command->execute(['--force' => true]));
        } finally {
            putenv($previous === false ? 'MAGENTO_DC__OVERRIDE' : 'MAGENTO_DC__OVERRIDE=' . $previous);
        }
        self::assertSame(['Yireo_Missing' => 0], $this->readConfig()['modules']);
    }

    public function testLeavesChangedFileAlone(): void
    {
        $concurrent = str_replace("'example' => 1", "'example' => 2", self::ORIGINAL);
        $command = $this->createCommand(function () use ($concurrent): array {
            file_put_contents($this->path . '/config.php', $concurrent);
            return [];
        });

        self::assertSame(1, $command->execute(['--force' => true]));
        self::assertSame($concurrent, file_get_contents($this->path . '/config.php'));
        self::assertSame([], glob($this->path . '/config.php.bak-*'));
    }

    public function testDoesNotReplaceConfigWhenBackupFails(): void
    {
        $realDriver = new File();
        $driver = $this->createPartialMock(File::class, ['fileOpen']);
        $driver->expects($this->atLeastOnce())->method('fileOpen')->willReturnCallback(
            static function (string $file, string $mode) use ($realDriver) {
                if (str_contains($file, 'config.php.bak-')) {
                    throw new FileSystemException(new Phrase('Backup unavailable'));
                }
                return $realDriver->fileOpen($file, $mode);
            }
        );
        $command = $this->createCommand(driver: $driver);

        self::assertSame(1, $command->execute(['--force' => true]));
        self::assertStringContainsString('Backup unavailable', $command->getDisplay());
        self::assertSame(self::ORIGINAL, file_get_contents($this->path . '/config.php'));
        self::assertSame([$this->path . '/config.php'], glob($this->path . '/*'));
    }

    public function testKeepsOriginalAndBackupWhenPublishingFails(): void
    {
        $driver = $this->createPartialMock(File::class, ['rename']);
        $driver->expects($this->once())->method('rename')->willReturn(false);
        $command = $this->createCommand(driver: $driver);

        self::assertSame(1, $command->execute(['--force' => true]));
        self::assertSame(self::ORIGINAL, file_get_contents($this->path . '/config.php'));
        $backups = glob($this->path . '/config.php.bak-*') ?: [];
        self::assertCount(1, $backups);
        self::assertSame(self::ORIGINAL, file_get_contents($backups[0]));
        self::assertStringContainsString('Backup: ' . $backups[0], $command->getDisplay());
        self::assertSame([], glob($this->path . '/config.php.tmp-*'));
    }

    public function testLeavesSymlinkedConfigAlone(): void
    {
        rename($this->path . '/config.php', $this->path . '/target.php');
        symlink($this->path . '/target.php', $this->path . '/config.php');
        $command = $this->createCommand();

        self::assertSame(1, $command->execute(['--force' => true]));
        self::assertStringContainsString('Refusing to replace a symlinked', $command->getDisplay());
        self::assertSame($this->path . '/target.php', readlink($this->path . '/config.php'));
        self::assertSame(self::ORIGINAL, file_get_contents($this->path . '/target.php'));
    }

    private function createCommand(?callable $duringDiscovery = null, ?File $driver = null): CommandTester
    {
        $dirs = new DirectoryList($this->path, [DirectoryList::CONFIG => [DirectoryList::PATH => $this->path]]);
        $drivers = new DriverPool($driver === null ? [] : [DriverPool::FILE => $driver]);
        $pool = new ConfigFilePool();
        $filesystem = new Filesystem($dirs, new ReadFactory($drivers), new WriteFactory($drivers));
        $registrar = $this->createStub(ComponentRegistrarInterface::class);
        $registrar->method('getPaths')->willReturnCallback($duringDiscovery ?? static fn (): array => []);
        $configFile = new ConfigFile(
            $filesystem,
            $pool,
            new FileReader($dirs, $drivers, $pool),
            new PhpFormatter(),
            new CommentParser($filesystem, $pool)
        );

        return new CommandTester(new CleanModules(new ModuleConfig($configFile, $registrar), $configFile));
    }

    /** @return array<string, mixed> */
    private function readConfig(): array
    {
        return include $this->path . '/config.php';
    }
}
