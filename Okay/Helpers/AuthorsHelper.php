<?php


namespace Okay\Helpers;


use Okay\Core\Design;
use Okay\Core\EntityFactory;
use Okay\Core\SocialShare;
use Okay\Core\Modules\Extender\ExtenderFacade;
use Okay\Entities\AuthorsEntity;

class AuthorsHelper implements GetListInterface
{
    
    private $entityFactory;
    
    public function __construct(EntityFactory $entityFactory)
    {
        $this->entityFactory = $entityFactory;
    }

    /**
     * @inheritDoc
     */
    public function getList($filter = [], $sortName = null, $excludedFields = null)
    {
        $excludedFields ??= $this->getExcludeFields();
        
        /** @var AuthorsEntity $authorsEntity */
        $authorsEntity = $this->entityFactory->get(AuthorsEntity::class);

        // Виключаємо колонки, які нам не потрібні
        if (is_array($excludedFields) && !empty($excludedFields)) {
            $authorsEntity->cols(AuthorsEntity::getDifferentFields($excludedFields));
        }
        
        if ($sortName !== null) {
            $authorsEntity->order($sortName, $this->getOrderAuthorsAdditionalData());
        }

        $posts = $authorsEntity->mappedBy('id')->find($filter);
        
        return ExtenderFacade::execute(__METHOD__, $posts, func_get_args());
    }

    public function getSocials($author)
    {
        if (empty($author->socials)) {
            return ExtenderFacade::execute(__METHOD__, [1], func_get_args());
        }
        
        if (is_array($author->socials)) {
            return ExtenderFacade::execute(__METHOD__, $author->socials, func_get_args());
        } elseif ($socials = json_decode($author->socials, true)) {
            foreach ($socials as $k=>$social) {
                $socials[$k]['domain'] = SocialShare::getSocialDomain($social['url']);
            }
            return ExtenderFacade::execute(__METHOD__, $socials, func_get_args());
        }

        return ExtenderFacade::execute(__METHOD__, false, func_get_args());
    }
    
    public function getExcludeFields()
    {
        return ExtenderFacade::execute(__METHOD__, [], func_get_args());
    }

    public function getCurrentSort()
    {
        return ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }
    
    public function getAuthorsFilter()
    {
        // Вибираємо лише активних авторів
        $filter['visible'] = 1;
        
        return ExtenderFacade::execute(__METHOD__, $filter, func_get_args());
    }
    
    public function paginate($itemsPerPage, $currentPage, array &$filter, Design $design)
    {
        /** @var AuthorsEntity $authorsEntity */
        $authorsEntity = $this->entityFactory->get(AuthorsEntity::class);

        // Обчислюємо кількість сторінок
        $authorsCount = $authorsEntity->count($filter);

        // Показати всі сторінки одразу
        $allPages = false;
        if ($currentPage == 'all') {
            $allPages = true;
            $itemsPerPage = min($authorsCount, PAGE_ALL_MAX_ITEMS);
        }

        // Якщо не задана, то дорівнює 1
        $currentPage = max(1, (int)$currentPage);
        $design->assign('current_page_num', $currentPage);
        $design->assign('is_all_pages', $allPages);

        $pagesNum = !empty($itemsPerPage) ? ceil($authorsCount/$itemsPerPage) : 0;

        // page-all для шаблону — одна сторінка: посилання пагінації рахуються
        // по $itemsPerPage з налаштувань, тож віджет показав би менше сторінок,
        // ніж лістинг має насправді.
        if ($allPages && $pagesNum > 1) {
            $pagesNum = 1;
        }
        $design->assign('total_pages_num', $pagesNum);
        $design->assign('total_products_num', $authorsCount);

        $filter['page'] = $currentPage;
        $filter['limit'] = $itemsPerPage;

        $result = true;
        if ($allPages === false && $currentPage > 1 && $currentPage > $pagesNum) {
            $result = false;
        }

        return ExtenderFacade::execute(__METHOD__, $result, func_get_args());
    }

    private function getOrderAuthorsAdditionalData()
    {
        $orderAdditionalData = [];
        return ExtenderFacade::execute(__METHOD__, $orderAdditionalData, func_get_args());
    }
    
}