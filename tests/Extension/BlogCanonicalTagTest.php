<?php

namespace Dynamic\SiteTools\Tests\Extension;

use Dynamic\SiteTools\Extension\BlogDataExtension;
use Dynamic\SiteTools\Extension\BlogPostDataExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use SilverStripe\CMS\Model\SiteTree;
use SilverStripe\Control\Controller;
use SilverStripe\Control\Director;
use SilverStripe\Control\HTTPRequest;
use SilverStripe\Control\Session;
use SilverStripe\Dev\SapphireTest;

/**
 * Renders the canonical tag through SiteTree::MetaTags(), so it covers the hook being called as
 * well as the markup. SiteTree stands in for Blog and BlogPost: silverstripe/blog is not required.
 */
class BlogCanonicalTagTest extends SapphireTest
{
    /**
     * @var bool
     */
    protected $usesDatabase = false;

    public static function provideCanonicalTag(): array
    {
        return [
            // A listing past page 1 names itself with its pagination var. On page 1 (start=0, negative or
            // non-numeric) the canonical drops the var.
            'blog, page 2' => [BlogDataExtension::class, ['start' => 10], [], 'a-page?start=10'],
            'blog, page 1' => [BlogDataExtension::class, ['start' => 0], [], 'a-page'],
            'blog, first page' => [BlogDataExtension::class, [], [], null],
            'blog, non-numeric pagination var' => [BlogDataExtension::class, ['start' => ['x']], [], 'a-page'],
            'blog, negative pagination var' => [BlogDataExtension::class, ['start' => -10], [], 'a-page'],
            'blog, page 2 and an unrelated query var' => [
                BlogDataExtension::class,
                ['start' => 10, 'utm_source' => 'x'],
                [],
                'a-page?start=10',
            ],
            'blog, only an unrelated query var' => [BlogDataExtension::class, ['utm_source' => 'x'], [], null],
            'blog, action and ID' => [
                BlogDataExtension::class,
                [],
                ['Action' => 'tag', 'ID' => 'news'],
                'a-page/tag/news',
            ],
            'blog, action, ID and page 2' => [
                BlogDataExtension::class,
                ['start' => 10],
                ['Action' => 'tag', 'ID' => 'news'],
                'a-page/tag/news?start=10',
            ],
            'blog, action, ID and an unrelated query var' => [
                BlogDataExtension::class,
                ['utm_source' => 'x'],
                ['Action' => 'tag', 'ID' => 'news'],
                'a-page/tag/news',
            ],
            'blog, tag with OtherID' => [
                BlogDataExtension::class,
                [],
                ['Action' => 'tag', 'ID' => 'news', 'OtherID' => 'rss'],
                'a-page/tag/news',
            ],
            // Params as the CMS route and the blog's archive/$Year!/$Month/$Day route set them.
            'blog, year archive' => [
                BlogDataExtension::class,
                [],
                ['Action' => 'archive', 'ID' => '2026', 'Year' => '2026'],
                'a-page/archive/2026',
            ],
            'blog, month archive' => [
                BlogDataExtension::class,
                [],
                ['Action' => 'archive', 'ID' => '2026', 'OtherID' => '05', 'Year' => '2026', 'Month' => '05'],
                'a-page/archive/2026/05',
            ],
            'blog, day archive' => [
                BlogDataExtension::class,
                [],
                [
                    'Action' => 'archive',
                    'ID' => '2026',
                    'OtherID' => '05',
                    'Year' => '2026',
                    'Month' => '05',
                    'Day' => '02',
                ],
                'a-page/archive/2026/05/02',
            ],
            'blog, month archive page 2' => [
                BlogDataExtension::class,
                ['start' => 10],
                ['Action' => 'archive', 'ID' => '2026', 'OtherID' => '05', 'Year' => '2026', 'Month' => '05'],
                'a-page/archive/2026/05?start=10',
            ],
            'blog, action without ID' => [BlogDataExtension::class, [], ['Action' => 'rss'], null],
            'blog, action without ID and page 2' => [
                BlogDataExtension::class,
                ['start' => 10],
                ['Action' => 'rss'],
                'a-page/rss?start=10',
            ],
            'post, paginated comments' => [BlogPostDataExtension::class, ['commentsstart12' => 10], [], 'a-page'],
            'post, first page' => [BlogPostDataExtension::class, [], [], null],
        ];
    }

    #[DataProvider('provideCanonicalTag')]
    public function testCanonicalTag(string $extension, array $getVars, array $params, ?string $expected): void
    {
        $link = Controller::join_links(Director::absoluteBaseURL(), $expected);
        $this->assertSame(
            $expected === null ? [] : [sprintf('<link rel="canonical" href="%s">', $link)],
            $this->renderCanonicalTags($extension, $getVars, $params)
        );
    }

    public static function provideBaseUrl(): array
    {
        $tag = ['Action' => 'tag', 'ID' => 'news'];
        $comments = ['commentsstart12' => 10];
        $page2 = ['start' => 10];
        $root = 'http://example.com/';
        $sub = 'http://example.com/sub/';

        return [
            'blog, domain root' => [$root, BlogDataExtension::class, [], $tag, "{$root}a-page/tag/news"],
            'blog, subdirectory' => [$sub, BlogDataExtension::class, [], $tag, "{$sub}a-page/tag/news"],
            'blog page 2, subdirectory' => [$sub, BlogDataExtension::class, $page2, [], "{$sub}a-page?start=10"],
            'post, domain root' => [$root, BlogPostDataExtension::class, $comments, [], "{$root}a-page"],
            'post, subdirectory' => [$sub, BlogPostDataExtension::class, $comments, [], "{$sub}a-page"],
        ];
    }

    /**
     * Link() already includes the base path, so it must not be added to the canonical URL again.
     */
    #[DataProvider('provideBaseUrl')]
    public function testCanonicalTagIncludesTheBasePathOnce(
        string $baseUrl,
        string $extension,
        array $getVars,
        array $params,
        string $expected
    ): void {
        Director::config()->set('alternate_base_url', $baseUrl);

        $this->assertSame(
            [sprintf('<link rel="canonical" href="%s">', $expected)],
            $this->renderCanonicalTags($extension, $getVars, $params)
        );
    }

    public static function provideExtensions(): array
    {
        return [
            [BlogDataExtension::class],
            [BlogPostDataExtension::class],
        ];
    }

    /**
     * Tasks and queued jobs can render a page's meta tags with no controller on the stack.
     */
    #[DataProvider('provideExtensions')]
    public function testMetaTagsRenderWithoutACurrentController(string $extension): void
    {
        SiteTree::add_extension($extension);

        $stack = [];
        while ($controller = Controller::curr()) {
            $controller->popCurrent();
            array_unshift($stack, $controller);
        }

        try {
            $metaTags = $this->createPage()->MetaTags();
        } finally {
            foreach ($stack as $controller) {
                $controller->pushCurrent();
            }
        }

        $this->assertStringContainsString('<title>A page</title>', $metaTags);
        $this->assertStringNotContainsString('canonical', $metaTags);
    }

    /**
     * @return string[]
     */
    private function renderCanonicalTags(string $extension, array $getVars, array $params): array
    {
        SiteTree::add_extension($extension);

        $request = new HTTPRequest('GET', 'a-page', $getVars);
        $request->setRouteParams($params);
        $request->setSession(new Session([]));
        $controller = Controller::create();
        $controller->setRequest($request);
        $controller->pushCurrent();

        try {
            $metaTags = $this->createPage()->MetaTags();
        } finally {
            $controller->popCurrent();
        }

        preg_match_all('/<[^>]*canonical[^>]*>/', $metaTags, $matches);

        return $matches[0];
    }

    private function createPage(): SiteTree
    {
        return SiteTree::create(['Title' => 'A page', 'URLSegment' => 'a-page']);
    }
}
