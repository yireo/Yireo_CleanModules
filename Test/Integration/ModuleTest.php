<?php
declare(strict_types=1);

namespace Yireo\CleanModules\Test\Integration;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Component\ComponentRegistrarInterface;
use Magento\Framework\Module\ModuleListInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

class ModuleTest extends TestCase
{
    private const MODULE_NAME = 'Yireo_CleanModules';

    public function testModuleIsEnabled(): void
    {
        $moduleList = Bootstrap::getObjectManager()->get(ModuleListInterface::class);

        $this->assertTrue($moduleList->has(self::MODULE_NAME));
    }

    public function testModuleDoesNotShipStorefrontCspConfiguration(): void
    {
        $modulePath = Bootstrap::getObjectManager()->get(ComponentRegistrarInterface::class)
            ->getPath(ComponentRegistrar::MODULE, self::MODULE_NAME);

        $this->assertNotEmpty($modulePath);
        $this->assertFileDoesNotExist($modulePath . '/etc/config.xml');
        $this->assertFileDoesNotExist($modulePath . '/etc/csp_whitelist.xml');
    }

    public function testStorefrontCspReportUriIsNotThirdParty(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        if (!$objectManager->get(ModuleListInterface::class)->has('Magento_Csp')) {
            $this->markTestSkipped('Magento_Csp is not enabled');
        }

        $reportUri = (string)$objectManager->get(ScopeConfigInterface::class)
            ->getValue('csp/mode/storefront/report_uri');

        $this->assertStringNotContainsString('uriports.com', $reportUri);
    }
}
