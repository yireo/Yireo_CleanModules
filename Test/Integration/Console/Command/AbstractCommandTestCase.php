<?php
declare(strict_types=1);

namespace Yireo\CleanModules\Test\Integration\Console\Command;

use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;
use Yireo\CleanModules\Module\ConfigFile;
use Yireo\CleanModules\Module\ModuleConfig;

abstract class AbstractCommandTestCase extends TestCase
{
    /**
     * @param mixed $modules
     */
    protected function createModuleConfig(mixed $modules): ModuleConfig
    {
        $configFile = $this->createStub(ConfigFile::class);
        $configFile->method('load')->willReturn(['modules' => $modules]);

        return Bootstrap::getObjectManager()->create(ModuleConfig::class, ['configFile' => $configFile]);
    }
}
