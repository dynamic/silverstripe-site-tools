<?php

namespace Dynamic\SiteTools\Tests\Extension;

use Dynamic\SiteTools\Extension\ElementListLayoutExtension;
use Dynamic\SiteTools\Tests\TestOnly\DeprecationNoticeCapture;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Forms\FieldList;
use SilverStripe\ORM\DataObject;

/**
 * Class ElementListLayoutExtensionTest
 *
 * Covers the 6.1.0 deprecation notice, the field the extension adds, which the notice does not change, and the
 * default value of that field.
 */
class ElementListLayoutExtensionTest extends SapphireTest
{
    use DeprecationNoticeCapture;

    /**
     * @var bool
     */
    protected $usesDatabase = true;

    /**
     * @var array
     */
    protected static $required_extensions = [
        \Page::class => [
            ElementListLayoutExtension::class,
        ],
    ];

    /**
     * getCMSFields() raises the notice and still adds the Columns dropdown it has always added.
     */
    public function testUpdateCMSFieldsRaisesDeprecationNotice(): void
    {
        $notices = $this->withCapturedNotices(function () {
            return Injector::inst()->create(\Page::class)->getCMSFields();
        });
        $this->assertDeprecationNoticeRaised($notices, 'ElementListLayoutExtension is deprecated.');
    }

    /**
     * The notice wraps the hook without changing what it produces.
     */
    public function testUpdateCMSFieldsAddsColumnsField(): void
    {
        $fields = Injector::inst()->create(\Page::class)->getCMSFields();
        $this->assertInstanceOf(FieldList::class, $fields);
        $this->assertNotNull($fields->dataFieldByName('Columns'));
    }

    /**
     * A new owner record passes validation with the default, and the default is what gets stored. The database
     * column's own default is '3' (the first Enum value), so '12' can only come from $defaults.
     */
    public function testNewOwnerRecordIsWrittenWithDefaultColumns(): void
    {
        $page = Injector::inst()->create(\Page::class);
        $page->Title = 'Columns default';
        $id = $page->write();

        DataObject::flush_and_destroy_cache();

        $this->assertSame('12', \Page::get()->byID($id)->Columns);
    }
}
