<?php

namespace Dynamic\SiteTools\Tests\Extension;

use Dynamic\SiteTools\Extension\HeaderImageExtension;
use Dynamic\SiteTools\Model\HeaderImage;
use Dynamic\SiteTools\Tests\TestOnly\Page\TestPage;
use SilverStripe\Assets\Image;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Forms\FieldList;
use SilverShop\HasOneField\HasOneButtonField;
use SilverStripe\LinkField\Models\ExternalLink;
use SilverStripe\LinkField\Models\Link;
use SilverStripe\Versioned\Versioned;

/**
 * Class HeaderImageDataExtensionTest.
 */
class HeaderImageExtensionTest extends SapphireTest
{
    /**
     * @var array
     */
    protected static $fixture_file = array(
        '../fixtures.yml',
    );

    /**
     * @var array
     */
    protected static $required_extensions = [
        \Page::class => [
            HeaderImageExtension::class,
        ]
    ];

    /**
     *
     */
    public function testUpdateCMSFields()
    {
        $object = Injector::inst()->create(\Page::class);
        $fields = $object->getCMSFields();

        $this->assertInstanceOf(FieldList::class, $fields);
        $this->assertNotNull($fields->dataFieldByName('HeaderImage'));
    }

    /**
     * The scaffolded HeaderImageID dropdown and the extension's HasOneButtonField edit the same
     * relation, so only the button field may be in the form. FieldList has no replace() of its
     * own, so the old replace('HeaderImageID', ...) call was a no-op and both fields showed.
     */
    public function testUpdateCMSFieldsReplacesTheScaffoldedHeaderImageField()
    {
        $fields = Injector::inst()->create(\Page::class)->getCMSFields();

        $this->assertNull(
            $fields->dataFieldByName('HeaderImageID'),
            'The scaffolded HeaderImageID dropdown is removed.'
        );

        $field = $fields->dataFieldByName('HeaderImage');
        $this->assertInstanceOf(HasOneButtonField::class, $field);

        $count = 0;
        foreach ($fields->getDataFields() as $field) {
            if (in_array($field->getName(), ['HeaderImage', 'HeaderImageID'], true)) {
                $count++;
            }
        }

        $this->assertSame(
            1,
            $count,
            'Exactly one header image field is in the CMS form.'
        );
    }

    /**
     *
     */
    public function testGetPageHeaderImage()
    {
        $page = Injector::inst()->create(\Page::class);
        $subpage = Injector::inst()->create(\Page::class);
        $subpage->ParentID = $page->ID;
        $image = $this->objFromFixture(HeaderImage::class, 'header');

        $this->assertNull($subpage->getPageHeaderImage());

        $page->HeaderImageID = $image->ID;
        $page->write();

        $this->assertInstanceOf(HeaderImage::class, $page->getPageHeaderImage());

        $subpage->HeaderImageID = $image->ID;
        $subpage->write();
        $this->assertInstanceOf(HeaderImage::class, $subpage->getPageHeaderImage());
    }

    /**
     * A header link is versioned, so it only renders on a published page once the header
     * image has published it alongside itself.
     */
    public function testHeaderLinkIsPublishedWithItsHeaderImage()
    {
        $link = ExternalLink::create();
        $link->ExternalUrl = 'https://example.com';
        $link->write();

        $headerImage = HeaderImage::create();
        $headerImage->Title = 'Linked header';
        $headerImage->HeaderLinkID = $link->ID;
        $headerImage->write();
        $headerImage->publishRecursive();

        $this->assertNotNull(
            Versioned::get_by_stage(Link::class, Versioned::DRAFT)->byID($link->ID),
            'The link is still available on the draft stage.'
        );

        $this->assertNotNull(
            Versioned::get_by_stage(Link::class, Versioned::LIVE)->byID($link->ID),
            'Publishing the header image publishes the link it points at.'
        );

        Versioned::withVersionedMode(function () use ($headerImage) {
            Versioned::set_stage(Versioned::LIVE);

            $liveHeaderImage = HeaderImage::get()->byID($headerImage->ID);
            $this->assertNotNull($liveHeaderImage);
            $this->assertTrue(
                $liveHeaderImage->HeaderLink()->exists(),
                'The live header image resolves its header link.'
            );
        });
    }
}
