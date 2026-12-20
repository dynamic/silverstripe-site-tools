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
        $start = $request->getVar($var);

        if (!($action && $id) && $start === null) {
            return;
        }

        // The page's own URL: an archive keeps its month and day, and a listing past page 1 keeps
        // its pagination var. Other query vars are left out.
        $segments = [$this->owner->Link($action), $id];
        if ($action === 'archive') {
            $segments[] = $request->param('OtherID');
            $segments[] = $request->param('Day');
        }
        $link = Director::absoluteURL(Controller::join_links($segments));
        $offset = is_numeric($start) ? (int) $start : 0;
        if ($offset > 0) {
            $link = Controller::join_links($link, "?{$var}={$offset}");
        }

        $tags['canonical'] = [
            'tag' => 'link',
            'attributes' => [
                'rel' => 'canonical',
                'href' => $link,
            ],
        ];
    }
}
