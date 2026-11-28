<?php
declare(strict_types=1);

namespace Yireo\CleanModules\Test\Unit\Module;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;
use Yireo\CleanModules\Module\ModuleConfig;

class ModuleConfigTest extends TestCase
{
    /**
     * @return array<string, array{mixed}>
     */
    public static function getInvalidModulesSections(): array
    {
        return [
            'null' => [null],
            'false' => [false],
            'empty array' => [[]],
            'string' => ['Magento_Store'],
        ];
    }

    /**
     * @dataProvider getInvalidModulesSections
     */
    #[DataProvider('getInvalidModulesSections')]
    public function testGetModulesFailsWithoutValidModulesSection(mixed $modules): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('No valid "modules" section');

        $this->createModuleConfig($modules)->getModules();
    }

    /**
     * @return array<string, array{array<mixed>}>
     */
    public static function getInvalidModuleEntries(): array
    {
        return [
            'array status' => [['Magento_Store' => [1]]],
            'object status' => [['Magento_Store' => new \stdClass()]],
            'null status' => [['Magento_Store' => null]],
            'integer key' => [[0 => 1]],
        ];
    }

    /**
     * @dataProvider getInvalidModuleEntries
     * @param array<mixed> $modules
     */
    #[DataProvider('getInvalidModuleEntries')]
    public function testGetModulesFailsWithInvalidEntry(array $modules): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Invalid entry');

        $this->createModuleConfig($modules)->getModules();
    }

    public function testGetModulesCastsStatusesToIntegers(): void
    {
        $moduleConfig = $this->createModuleConfig([
            'Foo_StringOne' => '1',
            'Foo_True' => true,
            'Foo_One' => 1,
            'Foo_StringZero' => '0',
            'Foo_False' => false,
            'Foo_Zero' => 0,
        ]);

        $this->assertSame([
            'Foo_StringOne' => 1,
            'Foo_True' => 1,
            'Foo_One' => 1,
            'Foo_StringZero' => 0,
            'Foo_False' => 0,
            'Foo_Zero' => 0,
        ], $moduleConfig->getModules());
    }

    public function testGetMissingModulesReturnsOnlyEnabledUnregisteredModules(): void
    {
        $moduleConfig = $this->createModuleConfig(null, ['Foo_Registered']);

        $missingModules = $moduleConfig->getMissingModules([
            'Foo_Registered' => 1,
            'Foo_MissingEnabled' => 1,
            'Foo_MissingDisabled' => 0,
        ]);

        $this->assertSame(['Foo_MissingEnabled'], $missingModules);
    }

    public function testGetMissingModulesIncludesDisabledModulesWhenRequested(): void
    {
        $moduleConfig = $this->createModuleConfig(null, ['Foo_Registered']);

        $missingModules = $moduleConfig->getMissingModules([
            'Foo_Registered' => 0,
            'Foo_MissingEnabled' => 1,
            'Foo_MissingDisabled' => 0,
        ], true);

        $this->assertSame(['Foo_MissingEnabled', 'Foo_MissingDisabled'], $missingModules);
    }

    public function testGetMissingModulesKeepsOrderOfConfig(): void
    {
        $moduleConfig = $this->createModuleConfig(null, ['Foo_B']);

        $missingModules = $moduleConfig->getMissingModules(['Foo_C' => 1, 'Foo_B' => 1, 'Foo_A' => 1]);

        $this->assertSame(['Foo_C', 'Foo_A'], $missingModules);
    }

    public function testGetMissingModulesTreatsOtherStatusesAsDisabled(): void
    {
        $moduleConfig = $this->createModuleConfig(null);

        $this->assertSame([], $moduleConfig->getMissingModules(['Foo_Two' => 2, 'Foo_Negative' => -1]));
        $this->assertSame(
            ['Foo_Two', 'Foo_Negative'],
            $moduleConfig->getMissingModules(['Foo_Two' => 2, 'Foo_Negative' => -1], true)
        );
    }

    public function testGetMissingModulesWithEmptyRegistry(): void
    {
        $moduleConfig = $this->createModuleConfig(null);

        $this->assertSame(['Foo_One', 'Foo_Two'], $moduleConfig->getMissingModules(['Foo_One' => 1, 'Foo_Two' => 1]));
        $this->assertSame([], $moduleConfig->getMissingModules([]));
    }

    /**
     * @param string[] $registeredModules
     */
    private function createModuleConfig(mixed $modules, array $registeredModules = []): ModuleConfig
    {
        $deploymentConfig = $this->createMock(DeploymentConfig::class);
        $deploymentConfig->method('get')->with('modules')->willReturn($modules);

        $paths = [];
        foreach ($registeredModules as $moduleName) {
            $paths[$moduleName] = '/tmp/' . $moduleName;
        }

        $componentRegistrar = $this->createMock(ComponentRegistrarInterface::class);
        $componentRegistrar->method('getPaths')->with(ComponentRegistrar::MODULE)->willReturn($paths);

        return new ModuleConfig($deploymentConfig, $componentRegistrar);
    }
}
