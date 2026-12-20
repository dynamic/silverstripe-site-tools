<?php

namespace Dynamic\SiteTools\Extension;

use SilverStripe\Control\Controller;
use SilverStripe\Control\Director;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\Core\Extension;
use SilverStripe\Model\List\PaginatedList;

/**
 * Class \Dynamic\SiteTools\Extension\BlogDataExtension
 *
 * @property BlogDataExtension $owner
 */
class BlogDataExtension extends Extension
{
    /**
     * @param $tags
     */
    public function updateMetaComponents(&$tags)
    {
        $controller = Controller::curr();
        if (!$controller) {
            return;
        }

        $request = $controller->getRequest();
        $action = $request->param('Action');
        $id = $request->param('ID');
        $var = PaginatedList::create(ArrayList::create())->getPaginationGetVar();

        if (($action && $id) || $request->getVar($var)) {
            $link = Controller::join_links(Director::absoluteBaseURL(), $this->owner->Link($action), $id);

            $tags['canonical'] = [
                'tag' => 'link',
                'attributes' => [
                    'rel' => 'canonical',
                    'href' => $link,
                ],
            ];
        }
    }
}
