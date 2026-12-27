<?php
declare(strict_types=1);

namespace Yireo\CleanModules\Test\Eris;

use Eris\Generators;
use Eris\TestTrait;
use Magento\Framework\Component\ComponentRegistrarInterface;
use PHPUnit\Runner\Version;
use PHPUnit\Framework\TestCase;
use Yireo\CleanModules\Module\ConfigFile;
use Yireo\CleanModules\Module\ModuleConfig;

class ModuleSelectionTest extends TestCase
{
    use TestTrait {
        getTestCaseAttributes as private readErisAttributes;
    }

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        if (version_compare(Version::id(), '10.0', '<')) {
            self::erisSetupBeforeClass();
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (version_compare(Version::id(), '10.0', '<')) {
            $this->erisSetup();
        }
    }

    /** @return array<string, mixed> */
    public function getTestCaseAttributes(): array
    {
        return version_compare(Version::id(), '10.0', '<')
            ? ['method' => [], 'class' => []]
            : $this->readErisAttributes();
    }

    public function testDisablingTheReportedModulesLeavesOnlyDisabledMissingEntries(): void
    {
        $this->forAll(Generators::seq(Generators::elements('enabled', 'disabled', 'registered')))
            ->then(function (array $states): void {
                $modules = $registered = $missing = [];
                foreach ($states as $index => $state) {
                    $name = 'Example_Module' . $index;
                    $modules[$name] = $state === 'disabled' ? 0 : 1;
                    if ($state === 'registered') {
                        $registered[$name] = '/example/' . $name;
                    } else {
                        $missing[] = $name;
                    }
                }

                $registrar = $this->createStub(ComponentRegistrarInterface::class);
                $registrar->method('getPaths')->willReturn($registered);
                $config = new ModuleConfig($this->createStub(ConfigFile::class), $registrar);
                self::assertSame($missing, $config->getMissingModules($modules, true));

                foreach ($config->getMissingModules($modules) as $name) {
                    self::assertSame(1, $modules[$name]);
                    self::assertArrayNotHasKey($name, $registered);
                    $modules[$name] = 0;
                }

                foreach ($missing as $name) {
                    self::assertSame(0, $modules[$name]);
                }
                self::assertSame([], $config->getMissingModules($modules));
                self::assertSame($missing, $config->getMissingModules($modules, true));
            });
    }
}
