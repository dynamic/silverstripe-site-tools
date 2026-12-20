# Silverstripe Site Tools

Opt-in extensions for Silverstripe CMS pages, blogs and DataObjects, plus a `HeaderImage` model for page headers.

[![CI](https://github.com/dynamic/silverstripe-site-tools/actions/workflows/ci.yml/badge.svg)](https://github.com/dynamic/silverstripe-site-tools/actions/workflows/ci.yml) [![Sponsors](https://img.shields.io/badge/GitHub-Sponsors-ff69b4?logo=github)](https://github.com/sponsors/dynamic)

[![Latest Stable Version](https://poser.pugx.org/dynamic/silverstripe-site-tools/v/stable)](https://packagist.org/packages/dynamic/silverstripe-site-tools)
[![Total Downloads](https://poser.pugx.org/dynamic/silverstripe-site-tools/downloads)](https://packagist.org/packages/dynamic/silverstripe-site-tools)
[![Latest Unstable Version](https://poser.pugx.org/dynamic/silverstripe-site-tools/v/unstable)](https://packagist.org/packages/dynamic/silverstripe-site-tools)
[![License](https://poser.pugx.org/dynamic/silverstripe-site-tools/license)](https://packagist.org/packages/dynamic/silverstripe-site-tools)

## Requirements

* PHP ^8.3
* silverstripe/recipe-cms ^6
* silverstripe/linkfield ^5.0
* silvershop/silverstripe-hasonefield ^5.0
* symbiote/silverstripe-gridfieldextensions ^5
* unclecheese/display-logic ^4.0

Composer installs all of these with the module. `BlogDataExtension` and `BlogPostDataExtension` also need [silverstripe/blog](https://github.com/silverstripe/silverstripe-blog), which the module does not require. Install it separately to use them.

## Installation

```
composer require dynamic/silverstripe-site-tools
```

## Usage

The module does not apply any of its extensions. Add the ones you need in your project's YAML config, then run `vendor/bin/sake db:build --flush`.

| Extension | Apply to | Adds |
| --- | --- | --- |
| [`HeaderImageExtension`](#header-images) | Page classes | A header image, inherited from parent pages |
| [`PreviewExtension`](#previews) | Pages or DataObjects | A title, abstract and image for listings |
| [`ContactDataExtension`](#contact-details) | Any DataObject | Phone, fax and email fields |
| [`BlogDataExtension`](#blog) | `Blog` | Canonical links for filtered, archive and paginated listings |
| [`BlogPostDataExtension`](#blog) | `BlogPost` | A subtitle, related posts and a canonical link on paginated comment pages |
| [`ReviewContentDataExtension`](#review-content) | `SiteConfig` | A switch for placeholder content |
| [`DataobjectPermissionExtension`](#open-permissions) | Any DataObject | View, create, edit and delete access for everyone, including visitors |

All extensions are in the `Dynamic\SiteTools\Extension` namespace.

### Header images

```yaml
Page:
  extensions:
    - Dynamic\SiteTools\Extension\HeaderImageExtension
```

The extension adds a `HeaderImage` relation to the page and a button in the CMS to create one, select an existing one, or edit it. A `Dynamic\SiteTools\Model\HeaderImage` has a title, content, a link and an image (jpg, jpeg, gif or png). Header images are not versioned: saving one updates every published page that shows it, without publishing the page.

`$PageHeaderImage` returns the page's own header image, or the one from its nearest ancestor that has one. The module includes a template that renders it:

```
<% include PageHeaderImage %>
```

The template overlays a heading and text when the header image has a title, content or link, or when the page has content. The page's own title and content fill in for whichever the header image lacks. If there is no header image, it renders the page's `$SlideShow` list when the page provides one. To change the markup, add `templates/Includes/PageHeaderImage.ss` to your theme.

Permissions on a header image come from the pages that use it, on draft or live:

* A member can view or edit the image only if they can edit every one of those pages, and delete it only if they can delete every one.
* An image that no page uses is open to members with site-wide page edit access.
* A member cannot link a page to an existing image that they are not allowed to edit.

### Previews

```yaml
Page:
  extensions:
    - Dynamic\SiteTools\Extension\PreviewExtension
  preview_thumbnail_field_title: 'Card image'
  preview_thumbnail_field_description: 'Shown on listing pages'
```

The extension adds `PreviewTitle`, `Abstract` and `PreviewImage`, grouped under "Custom Preview" on the Main tab. In templates, use the methods that include a fallback:

| Method | Returns | Fallback |
| --- | --- | --- |
| `$PreviewHeadline` | `PreviewTitle` | `Title` |
| `$PreviewAbstract` | `Abstract` | First paragraph of `Content` |
| `$PreviewThumb` | `PreviewImage` | The record's `Image` relation, if it has one |

Both config keys are optional and are set on the class that has the extension. They change the label and description of the image field. If `preview_thumbnail_field_description` is not set, the description comes from the `customThumbnailTitle` config key, then from a built-in default.

To change the preview fields, define `updatePreviewFields(FieldList $fields)` on the class and return the field list.

### Contact details

```yaml
App\Model\Location:
  extensions:
    - Dynamic\SiteTools\Extension\ContactDataExtension
  contact_tab_name: 'Contact details'
```

The extension adds `Phone`, `Phone2`, `Fax` and `Email` on their own CMS tab. The tab is named "Contact" by default. Set `contact_tab_name` on the class, as above, to rename it there, or on `ContactDataExtension` to change the default for every class.

### Blog

These two extensions need `silverstripe/blog`.

```yaml
SilverStripe\Blog\Model\Blog:
  extensions:
    - Dynamic\SiteTools\Extension\BlogDataExtension
SilverStripe\Blog\Model\BlogPost:
  extensions:
    - Dynamic\SiteTools\Extension\BlogPostDataExtension
```

`BlogDataExtension` adds a `<link rel="canonical">` tag to a filtered listing, such as a tag, category, author profile or date archive, and to any listing with a `start` pagination parameter. The tag names the listing's own URL:

* a date archive keeps its year, month and day
* a page after the first keeps `?start=N`, and the first page uses the URL without it
* other query parameters are left out

The blog's main listing gets no tag unless the URL has a `start` parameter.

`BlogPostDataExtension`:

* adds a `SubTitle` field, removes the custom summary field, and places the featured image field before the content, with uploads going to `Uploads/Blog`
* provides `$RelatedPosts`, the other posts in the same blog
* provides `$FirstContent`: the HTML of the first content block if the post uses [Elemental](https://github.com/silverstripe/silverstripe-elemental) (empty if it has none), or the post's `Content` if it does not use Elemental
* adds a `<link rel="canonical">` tag with the post's URL when the URL has a comment pagination parameter (`commentsstartN`, from `silverstripe/comments`)

### Review content

```yaml
SilverStripe\SiteConfig\SiteConfig:
  extensions:
    - Dynamic\SiteTools\Extension\ReviewContentDataExtension
```

The extension adds a "Show Review Content" checkbox to the Advanced tab in Settings. Check `$SiteConfig.ReviewContent` in your templates to show placeholder content while a site is being built. The `PageHeaderImage` template uses it to show placeholder text when the header image has a title or link but neither it nor the page has content.

### Open permissions

```yaml
App\Model\Location:
  extensions:
    - Dynamic\SiteTools\Extension\DataobjectPermissionExtension
```

The extension returns `true` for `canView`, `canCreate`, `canEdit` and `canDelete`, whoever the member is, including visitors who are not logged in. Another extension on the same class can still deny access. Methods that the class overrides without calling `parent` or `extendedCan()` are not affected.

## Deprecated

These are deprecated as of 6.1.0 and will be removed in 7.0.0, with no replacement:

* `Dynamic\SiteTools\Extension\ElementListLayoutExtension`
* `Dynamic\SiteTools\Extension\PrevNextExtension`
* `Dynamic\SiteTools\Traits\OutputTrait`
* `Dynamic\SiteTools\Traits\YieldTrait`

## Maintainers

 *  [Dynamic](https://www.dynamicagency.com) (<dev@dynamicagency.com>)

## Bugtracker

Bugs are tracked in the issues section of this repository. Before submitting an issue please read over existing issues to ensure yours is unique.

If the issue does look like a new bug:

 - Create a new issue
 - Describe the steps required to reproduce your issue, and the expected outcome. Unit tests, screenshots and screencasts can help here.
 - Describe your environment as detailed as possible: SilverStripe version, Browser, PHP version, Operating System, any installed SilverStripe modules.

Please report security issues to the module maintainers directly. Please don't file security issues in the bugtracker.

## Development and contribution

If you would like to make contributions to the module please ensure you raise a pull request and discuss with the module maintainers.

## License

See [License](LICENSE.md)
