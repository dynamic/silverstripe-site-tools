<?php

namespace Dynamic\SiteTools\Tests\Extension;

use Dynamic\SiteTools\Extension\BlogDataExtension;
use Dynamic\SiteTools\Extension\BlogPostDataExtension;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SilverStripe\Core\Extension;
use SilverStripe\Dev\SapphireTest;

/**
 * Silverstripe CMS 6.0 renamed 22 extension hooks. An Extension that still declares an old name
 * loads without error and is never called, so nothing else reports it.
 */
class SS6HookNamesTest extends SapphireTest
{
    /**
     * Old name => new name, from "Changes to some extension hook names" in the CMS 6.0.0 changelog.
     *
     * @see https://docs.silverstripe.org/en/6/changelogs/6.0.0/#hooks-renamed
     */
    private const RENAMED_HOOKS = [
        'afterMemberLoggedIn' => 'onAfterMemberLoggedIn',
        'afterMemberLoggedOut' => 'onAfterMemberLoggedOut',
        'authenticationFailed' => 'onAuthenticationFailed',
        'authenticationFailedUnknownUser' => 'onAuthenticationFailedUnknownUser',
        'authenticationSucceeded' => 'onAuthenticationSucceeded',
        'beforeMemberLoggedIn' => 'onBeforeMemberLoggedIn',
        'beforeMemberLoggedOut' => 'onBeforeMemberLoggedOut',
        'init' => 'onInit',
        'flushCache' => 'onFlushCache',
        'forgotPassword' => 'onForgotPassword',
        'getDefaultRecords' => 'updateDefaultRecords',
        'MetaComponents' => 'updateMetaComponents',
        'MetaTags' => 'updateMetaTags',
        'populateDefaults' => 'onAfterPopulateDefaults',
        'registerFailedLogin' => 'onRegisterFailedLogin',
        'requireDefaultRecords' => 'onRequireDefaultRecords',
        'validate' => 'updateValidate',
        'updateLinkPageAdd' => 'updateLinkRecordAdd',
        'updateSiteTreeAsUL' => 'updateTreeAsUL',
        'updateSiteTreeHints' => 'updateTreeHints',
        'updateCurrentPageID' => 'updateCurrentRecordID',
        'onAfterRenewToken' => 'onAfterRenewSession',
    ];

    /**
     * @var bool
     */
    protected $usesDatabase = false;

    public function testNoExtensionDeclaresARenamedHook(): void
    {
        $dead = [];
        foreach ($this->getExtensionClasses() as $class) {
            $reflection = new ReflectionClass($class);
            foreach (self::RENAMED_HOOKS as $old => $new) {
                if ($reflection->hasMethod($old)) {
                    $dead[] = sprintf('%s::%s() is never called, rename it to %s()', $class, $old, $new);
                }
            }
        }

        $this->assertSame([], $dead, implode("\n", $dead));
    }

    /**
     * The guard passes on an empty list, so prove the scan finds the extensions.
     * BlogPostDataExtension refers to a silverstripe/blog class, which this module does not require.
     */
    public function testScanCoversTheBlogExtensions(): void
    {
        $classes = $this->getExtensionClasses();

        $this->assertContains(BlogDataExtension::class, $classes);
        $this->assertContains(BlogPostDataExtension::class, $classes);
    }

    /**
     * Every Extension subclass in src/. Walks the files rather than the class manifest, and fails
     * on a file whose class does not load, so that no extension can drop out of the scan unnoticed.
     *
     * @return string[]
     */
    private function getExtensionClasses(): array
    {
        $src = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'src';
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS)
        );

        $classes = [];
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $relative = substr($file->getPathname(), strlen($src) + 1, -strlen('.php'));
            $class = 'Dynamic\\SiteTools\\' . str_replace(DIRECTORY_SEPARATOR, '\\', $relative);
            $this->assertTrue(
                class_exists($class) || trait_exists($class) || interface_exists($class) || enum_exists($class),
                "{$file->getPathname()} does not declare {$class}"
            );

            if (is_subclass_of($class, Extension::class)) {
                $classes[] = $class;
            }
        }
        sort($classes);

        return $classes;
    }
}
