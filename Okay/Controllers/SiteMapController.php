<?php


namespace Okay\Controllers;


use Okay\Helpers\SiteMapHelper;

class SiteMapController extends AbstractController
{
    
    public function renderXml(SiteMapHelper $siteMapHelper)
    {

        chdir(dirname(__DIR__, 2));

        /*
         * параметри з крону у вигляді key=val
         * доступні пари:
         * root_url=http://domain.com
         *
         * Файли пишуться лише з CLI: браузеру sitemap завжди віддається відповіддю.
         */

        $siteMapHelper->writeHead();

        $siteMapHelper->writePagesProcedure();
        $siteMapHelper->writeBlogProcedure();
        $siteMapHelper->writeCategoriesProcedure();
        $siteMapHelper->writeBrandsProcedure();
        $siteMapHelper->writeCategoryBrandsProcedure();
        $siteMapHelper->writeBrandFeatureLandingsProcedure();
        $siteMapHelper->writeCustomProcedure();
        $siteMapHelper->writeProductsProcedure();

        $siteMapHelper->writeFooter();
    }
}
