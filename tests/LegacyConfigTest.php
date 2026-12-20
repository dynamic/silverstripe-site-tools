<?php

namespace Dynamic\SiteTools\Tests;

use Dynamic\SiteTools\Model\HeaderImage;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\Command\DbBuild;
use SilverStripe\Dev\SapphireTest;

/**
 * Class LegacyConfigTest.
 */
class LegacyConfigTest extends SapphireTest
{
    /**
     * dev/build only remaps the class names configured on DbBuild itself.
     */
    public function testLegacyHeaderImageClassNameIsRemappedByDbBuild()
    {
        $remapping = Config::inst()->get(DbBuild::class, 'classname_value_remapping');

        $this->assertArrayHasKey('Dynamic\CoreTools\Model\HeaderImage', $remapping);
        $this->assertSame(HeaderImage::class, $remapping['Dynamic\CoreTools\Model\HeaderImage']);
    }
}
