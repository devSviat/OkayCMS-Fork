<?php


namespace Okay\Controllers;


use Okay\Core\Router;
use Okay\Entities\PagesEntity;
use Okay\Helpers\PagesHelper;

class PageController extends AbstractController
{

    /*Відображення сторінок сайту*/
    public function render(
        PagesEntity $pagesEntity,
        PagesHelper $pagesHelper,
        $url
    ) {
        $page = $pagesEntity->get($url);

        //метод можна розширювати і скасувати або перевизначити подальшу логіку роботи контролера
        if (($setPage = $pagesHelper->setPage($page, $url)) !== null) {
            return $setPage;
        }
        
        //lastModify
        $this->response->setHeaderLastModify($page->last_modify);
        
        $this->design->assign('page', $page);
        $this->design->assign('canonical', Router::generateUrl('page', ['url' => $page->url], true));
        
        $this->response->setContent('page.tpl');
    }
}
