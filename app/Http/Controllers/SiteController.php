<?php

namespace App\Http\Controllers;

use App\Models\Website;
use Illuminate\Http\Request;

class SiteController extends Controller
{
    public function __invoke(Request $request, Website $site)
    {
        $user = $request->user();
        abort_unless($user->isSuperAdmin() || ($site->is_active && $user->hasWebsitePermission($site, 'view_website')), 403);

        $domain = trim($site->domain);
        $url = preg_match('~^https?://~i', $domain) ? $domain : 'https://'.$domain;
        $publicUrl = filter_var($url, FILTER_VALIDATE_URL) && parse_url($url, PHP_URL_USER) === null ? $url : null;

        $canReadCatalog = $user->hasWebsitePermission($site, 'read_catalog');
        $canReadArticles = $user->hasWebsitePermission($site, 'read_article');
        $canViewPublications = $user->hasWebsitePermission($site, 'view_own_activity');

        return view('sites.show', compact('site', 'publicUrl', 'canReadCatalog', 'canReadArticles', 'canViewPublications'));
    }
}
