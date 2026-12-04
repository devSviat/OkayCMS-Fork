<?php


namespace Okay\Helpers;


use Okay\Core\EntityFactory;
use Okay\Core\Modules\Extender\ExtenderFacade;
use Okay\Core\Request;
use Okay\Core\Response;
use Okay\Core\Router;
use Okay\Core\Settings;
use Okay\Entities\BlogEntity;
use Okay\Entities\BrandsEntity;
use Okay\Entities\CategoriesEntity;
use Okay\Entities\PagesEntity;
use Okay\Entities\ProductsEntity;

class SiteMapHelper
{
    
    private $entityFactory;
    private $response;
    private $settings;
    private $filterHelper;
    private $metaRobotsHelper;
    private $canonicalHelper;
    private $brandFeatureLandingsHelper;

    private $language;
    private $siteMapIndex = 1;
    private $urlIndex = 0;
    private $params = [];

    const MAX_URLS = 50000;

    /**
     * Сторінки, які мають рядок у `__pages`, але віддаються з noindex: авторизація
     * (UserController) і порівняння з обраним — їхній вміст живе в сесії
     * відвідувача, робот бачить порожню сторінку. У мапі сайту вони
     * перетворюються на помилку «Submitted URL marked noindex».
     *
     * user/logout сюди не входить: він лише редиректить, сторінки не рендерить
     * і рядка в поставці не має.
     */
    const NOINDEX_PAGES = [
        'user/login',
        'user/register',
        'user/password_remind',
        'comparison',
        'wishlist',
    ];

    /**
     * Налаштування бренд-фільтра дивляться лише на кількість обраних брендів,
     * тож для перевірки вистачає масиву з одного будь-якого елемента.
     */
    private const array ONE_BRAND_SELECTED = [0];

    public function __construct(
        EntityFactory $entityFactory,
        Response $response,
        MainHelper $mainHelper,
        Settings $settings,
        FilterHelper $filterHelper,
        MetaRobotsHelper $metaRobotsHelper,
        CanonicalHelper $canonicalHelper,
        BrandFeatureLandingsHelper $brandFeatureLandingsHelper
    ) {
        $this->entityFactory = $entityFactory;
        $this->response = $response;
        $this->settings = $settings;
        $this->filterHelper = $filterHelper;
        $this->metaRobotsHelper = $metaRobotsHelper;
        $this->canonicalHelper = $canonicalHelper;
        $this->brandFeatureLandingsHelper = $brandFeatureLandingsHelper;
        $this->language = $mainHelper->getCurrentLanguage();

        $argv = Request::getArgv();
        $this->params['output'] = self::outputMode(PHP_SAPI, $argv);
        if ($this->params['output'] == 'file') {
            $this->params['root_url'] = preg_replace("~^(https?://[^/]+)/.*$~", "$1", $argv['root_url']);
        } else {
            $this->params['root_url'] = Request::getRootUrl();
        }
        $this->params['lang_label'] = '_'.$this->language->label;
        if ($this->params['output'] == 'file') {
            $this->removeSiteMap();
        }
    }
    
    /**
     * Запис файлів стирає й перезаписує sitemap у корені сайту, тож доступний
     * лише з CLI. З вебу $argv не береться до уваги: при register_argc_argv = On
     * веб-SAPI заповнює його з query string.
     *
     * @return string 'file' або 'browser'
     */
    public static function outputMode(string $sapi, array $argv): string
    {
        return $sapi === 'cli' && $argv ? 'file' : 'browser';
    }

    public function writeHead()
    {
        $this->writeString("<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n");
        $this->writeString("<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n");
    }
    
    public function writeFooter()
    {
        $this->writeString("</urlset>\n");
        // Якщо пишемо у файл, створимо один підсумковий файл із посиланнями на всі сайтмапи
        if ($this->params['output'] == 'file') {
            $last_modify = date("Y-m-d");
            $file = 'sitemap'.$this->params['lang_label'].'.xml';
            file_put_contents($file, "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n");
            file_put_contents($file, "<sitemapindex xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n", FILE_APPEND);
            for ($i = 1; $i <= $this->siteMapIndex; $i++) {
                $url = $this->params['root_url'].'/sitemap'.$this->params['lang_label'].'_'.$i.'.xml';
                file_put_contents($file, "\t<sitemap>"."\n", FILE_APPEND);
                file_put_contents($file, "\t\t<loc>$url</loc>"."\n", FILE_APPEND);
                file_put_contents($file, "\t\t<lastmod>$last_modify</lastmod>"."\n", FILE_APPEND);
                file_put_contents($file, "\t</sitemap>"."\n", FILE_APPEND);
            }
            file_put_contents($file, '</sitemapindex>'."\n", FILE_APPEND);
            return;
        }
    }

    /**
     * Метод за замовчуванням нічого не робить, але модулі можуть через нього щось своє додати
     */
    public function writeCustomProcedure()
    {
        ExtenderFacade::execute(__METHOD__, null, func_get_args());
    }
    
    public function writePagesProcedure()
    {
        /** @var PagesEntity $pagesEntity */
        $pagesEntity = $this->entityFactory->get(PagesEntity::class);
        
        /** @var BlogEntity $blogEntity */
        $blogEntity = $this->entityFactory->get(BlogEntity::class);

        // Головна сторінка
        $page = [
            'url' => Router::generateUrl('main', [], true),
            'changefreq' => 'daily',
            'priority' => '1.0',
        ];

        $page = ExtenderFacade::execute(__METHOD__, $page, func_get_args());
        $this->write($page, true);
        
        foreach ($pagesEntity->find(['visible'=>1]) as $p) {
            if ($p->url && $p->url != '404' && !in_array($p->url, self::NOINDEX_PAGES, true)) {
                $lastModify = [];
                if ($p->url == 'blog') {
                    $lastModify = $blogEntity->cols(['last_modify'])->order('last_modify_desc')->find(['limit'=>1]);
                    $lastModify[] = $this->settings->get('lastModifyPosts');
                }
                $lastModify[] = $p->last_modify;
                $lastModify = max($lastModify);
                $lastModify = substr($lastModify, 0, 10);
                
                $page = [
                    'url' => Router::generateUrl('page', ['url' => $p->url], true),
                    'lastmod' => $lastModify,
                    'changefreq' => 'daily',
                    'priority' => '1.0',
                ];

                $page = ExtenderFacade::execute(__METHOD__, $page, func_get_args());
                $this->write($page, true);
            }
        }
    }

    public function writeBlogProcedure()
    {
        /** @var BlogEntity $blogEntity */
        $blogEntity = $this->entityFactory->get(BlogEntity::class);
        
        $postsCount = $blogEntity->count(['visible'=>1]);
        foreach ($blogEntity->find(['visible'=>1, 'limit'=>$postsCount]) as $p) {
            $url = Router::generateUrl('post', ['url' => $p->url], true);
            $lastModify = substr($p->last_modify, 0, 10);

            $post = [
                'url' => $url,
                'lastmod' => $lastModify,
                'changefreq' => 'daily',
                'priority' => '1.0',
            ];

            $post = ExtenderFacade::execute(__METHOD__, $post, func_get_args());
            $this->write($post, true);
        }
    }

    public function writeCategoriesProcedure()
    {
        /** @var ProductsEntity $productsEntity */
        $productsEntity = $this->entityFactory->get(ProductsEntity::class);

        foreach ($this->getSitemapCategories() as $c) {
            $url = Router::generateUrl('category', ['url' => $c->url], true);
            $lastModify = $productsEntity->cols(['last_modify'])->order('last_modify_desc')->find([
                'category_id' => $c->children,
                'limit'=>1,
            ]);

            $lastModify[] = $c->last_modify;
            $lastModify = substr(max($lastModify), 0, 10);

            $category = [
                'url' => $url,
                'lastmod' => $lastModify,
                'changefreq' => 'daily',
                'priority' => '1.0',
            ];

            $category = ExtenderFacade::execute(__METHOD__, $category, func_get_args());
            $this->write($category, true);
        }
    }

    /**
     * Категорії для карти сайту: досяжні й з товарами в лістингу. Порожня категорія
     * віддає noindex (MetaRobotsHelper::getCatalogRobots()), тож у карті вона була б
     * помилкою «Submitted URL marked noindex».
     *
     * @return object[]
     */
    public function getSitemapCategories(): array
    {
        /** @var CategoriesEntity $categoriesEntity */
        $categoriesEntity = $this->entityFactory->get(CategoriesEntity::class);

        $categories = [];
        foreach ($categoriesEntity->find() as $c) {
            if ($this->categoryIsReachable($c) && $this->hasListedProducts(['category_id' => $c->children])) {
                $categories[] = $c;
            }
        }

        return ExtenderFacade::execute(__METHOD__, $categories, func_get_args());
    }

    public function writeBrandsProcedure()
    {
        /** @var ProductsEntity $productsEntity */
        $productsEntity = $this->entityFactory->get(ProductsEntity::class);

        foreach ($this->getSitemapBrands() as $b) {
            $url = Router::generateUrl('brand', ['url' => $b->url], true);
            $lastModify = $productsEntity->cols(['last_modify'])->order('last_modify_desc')->find([
                'brand_id' => $b->id,
                'limit'=>1,
            ]);
            $lastModify[] = $b->last_modify;
            $lastModify = substr(max($lastModify), 0, 10);
            $brand = [
                'url' => $url,
                'lastmod' => $lastModify,
                'changefreq' => 'daily',
                'priority' => '1.0',
            ];

            $brand = ExtenderFacade::execute(__METHOD__, $brand, func_get_args());
            $this->write($brand, true);
        }
    }

    /**
     * Видимі бренди з товарами в лістингу; причина та сама, що в getSitemapCategories().
     *
     * @return object[]
     */
    public function getSitemapBrands(): array
    {
        /** @var BrandsEntity $brandsEntity */
        $brandsEntity = $this->entityFactory->get(BrandsEntity::class);

        $brands = [];
        $brandsCount = $brandsEntity->count(['visible'=>1]);
        foreach ($brandsEntity->find(['visible'=>1, 'limit'=>$brandsCount]) as $b) {
            if ($this->hasListedProducts(['brand_id' => [$b->id]])) {
                $brands[] = $b;
            }
        }

        return ExtenderFacade::execute(__METHOD__, $brands, func_get_args());
    }

    /** Умови товарів ті самі, що в CatalogHelper::paginate() сторінки категорії чи бренду. */
    private function hasListedProducts(array $filter): bool
    {
        /** @var ProductsEntity $productsEntity */
        $productsEntity = $this->entityFactory->get(ProductsEntity::class);

        $filter['visible'] = 1;
        if ($this->settings->get('missing_products') === MISSING_PRODUCTS_HIDE) {
            $filter['in_stock'] = true;
        }

        return $productsEntity->count($filter) > 0;
    }

    /**
     * Адреси виду /catalog/{категорія}/brand-{бренд}.
     *
     * Без lastmod: він коштував би запиту на кожну комбінацію замість одного
     * на категорію. Фільтри по властивостях сюди не входять — їх кількість це
     * категорії × значення властивостей, тобто десятки тисяч адрес.
     */
    public function writeCategoryBrandsProcedure()
    {
        if (!$this->brandFiltersAreOwnPages()) {
            return;
        }

        /** @var CategoriesEntity $categoriesEntity */
        $categoriesEntity = $this->entityFactory->get(CategoriesEntity::class);

        foreach ($categoriesEntity->find() as $c) {
            if (!$this->categoryIsReachable($c)) {
                continue;
            }

            $brandsFilter = $this->filterHelper->prepareFilterGetBrands([
                'category_id' => $c->children,
            ]);

            // getBrands() віддає порожньо, коли бренд у категорії один: такий
            // фільтр показав би саму категорію. Власний запит це загубить.
            $brands = $this->filterCategoryBrandsByMinProducts($c, $this->filterHelper->getBrands($brandsFilter));

            foreach ($brands as $brand) {
                // Без url фільтр випав би з адреси, лишивши дублікат категорії.
                if (empty($brand->url)) {
                    continue;
                }

                $categoryBrand = [
                    'url' => Router::generateUrl('category', [
                        'url'        => $c->url,
                        'filtersUrl' => ['brand' => $brand->url],
                    ], true),
                    'changefreq' => 'weekly',
                    'priority' => '0.5',
                ];

                $categoryBrand = ExtenderFacade::execute(__METHOD__, $categoryBrand, func_get_args());
                $this->write($categoryBrand, true);
            }
        }
    }

    /**
     * Бренди категорії без тих, чий бренд-фільтр має менше товарів, ніж
     * MetaRobotsHelper::getCategoryBrandMinProducts(): така сторінка віддає noindex.
     * Товари рахуються одним запитом на категорію з умовами paginate() сторінки
     * категорії; без порогу запиту немає.
     *
     * @param array<int, object> $brands результат FilterHelper::getBrands()
     * @return array<int, object>
     */
    public function filterCategoryBrandsByMinProducts(object $category, array $brands): array
    {
        if (!empty($brands) && $this->metaRobotsHelper->getCategoryBrandMinProducts() > 0) {
            /** @var ProductsEntity $productsEntity */
            $productsEntity = $this->entityFactory->get(ProductsEntity::class);

            $counts = [];
            $filter = $this->brandFeatureLandingsHelper->getCountFilter(array_map(intval(...), (array)$category->children));
            foreach ($productsEntity->countGroupedByBrand($filter) as $row) {
                $counts[(int)$row->brand_id] = (int)$row->count;
            }

            $brands = array_filter(
                $brands,
                fn(object $brand) => !$this->metaRobotsHelper->isBelowCategoryBrandMinProducts($counts[(int)$brand->id] ?? 0)
            );
        }

        return ExtenderFacade::execute(__METHOD__, $brands, func_get_args());
    }

    /**
     * Посадкові «бренд + значення властивості», які BrandFeatureLandingsHelper відкриває
     * для індексу. Без позначених властивостей — жодної адреси.
     */
    public function writeBrandFeatureLandingsProcedure()
    {
        foreach ($this->brandFeatureLandingsHelper->getSitemapLandings() as $landing) {
            $item = [
                'url' => $landing->url,
                'changefreq' => 'weekly',
                'priority' => '0.5',
            ];

            $item = ExtenderFacade::execute(__METHOD__, $item, func_get_args());
            $this->write($item, true);
        }
    }

    /**
     * canonical_category_brand за замовчуванням дорівнює CANONICAL_WITHOUT_FILTER:
     * бренд-фільтр канонікалиться на категорію й окремою сторінкою не є.
     * Обидва налаштування вже в памʼяті, тож перевірка не коштує запитів.
     */
    private function brandFiltersAreOwnPages(): bool
    {
        if ($this->metaRobotsHelper->getCatalogRobots('', [], [], self::ONE_BRAND_SELECTED) !== ROBOTS_INDEX_FOLLOW) {
            return false;
        }

        $canonical = $this->canonicalHelper->getCatalogCanonicalData('', [], [], self::ONE_BRAND_SELECTED);

        // false — CANONICAL_ABSENT, тега немає, склеювати нічого.
        if (!is_array($canonical)) {
            return true;
        }

        // Хелпер віддає частини адреси, які треба прибрати; обнулений 'brand'
        // і означає «канонікал веде на категорію».
        return !array_key_exists('brand', $canonical) || $canonical['brand'] !== null;
    }

    /**
     * Прихований предок ховає всю гілку, тож власного visible замало.
     * $category->path містить і саму категорію, і всіх її предків.
     */
    private function categoryIsReachable($category): bool
    {
        // children порожній лише за зламаного дерева, але тоді фільтр по
        // category_id вироджується й віддає весь каталог.
        if (empty($category->children) || empty($category->visible)) {
            return false;
        }

        foreach ((array)$category->path as $ancestor) {
            if (empty($ancestor->visible)) {
                return false;
            }
        }

        return true;
    }

    public function writeProductsProcedure()
    {
        /** @var ProductsEntity $productsEntity */
        $productsEntity = $this->entityFactory->get(ProductsEntity::class);
        $products = $productsEntity->cols([
            'url',
            'last_modify',
        ])->find(['visible' => 1]);
        foreach ($products as $p) {
            $url = Router::generateUrl('product', ['url' => $p->url], true);
            $lastModify = substr($p->last_modify, 0, 10);

            $product = [
                'url' => $url,
                'lastmod' => $lastModify,
                'changefreq' => 'weekly',
                'priority' => '0.5',
            ];

            $product = ExtenderFacade::execute(__METHOD__, $product, func_get_args());
            $this->write($product, true);
        }
    }
    
    private function removeSiteMap()
    {
        if ($this->params['output'] == 'file') {
            $subSiteMaps = glob("sitemap" . $this->params['lang_label'] . "_*.xml");
            if (is_array($subSiteMaps)) {
                foreach ($subSiteMaps as $siteMap) {
                    @unlink($siteMap);
                }
            }
            if (file_exists("sitemap" . $this->params['lang_label'] . ".xml")) {
                @unlink("sitemap" . $this->params['lang_label'] . ".xml");
            }
        }
    }
    
    public function write(array $params, $countUrl = false)
    {
        if (!empty($params)) {
            $str = "\t<url>\n";
            if (!empty($params['url'])) {
                $str .= "\t\t<loc>{$params['url']}</loc>\n";
            }
            if (!empty($params['lastmod'])) {
                $str .= "\t\t<lastmod>{$params['lastmod']}</lastmod>\n";
            }
            if (!empty($params['changefreq'])) {
                $str .= "\t\t<changefreq>{$params['changefreq']}</changefreq>\n";
            }
            if (!empty($params['priority'])) {
                $str .= "\t\t<priority>{$params['priority']}</priority>\n";
            }
            $str .= "\t</url>\n";

            $this->writeString($str, $countUrl);
        }
    }
    
    private function writeString($str, $countUrl = false)
    {
        if ($this->params['output'] == 'file') {
            $this->fileWrite($str, $countUrl);
        } elseif ($this->params['output'] == 'browser') {
            $this->browserWrite($str, $countUrl);
        }
    }
    
    private function fileWrite($str, $countUrl = false)
    {
        $file = 'sitemap'.$this->params['lang_label'].'_'.$this->siteMapIndex.'.xml';
        file_put_contents($file, $str, FILE_APPEND);
        if ($countUrl && ++$this->urlIndex == self::MAX_URLS) {
            file_put_contents($file, '</urlset>'."\n", FILE_APPEND);
            $this->urlIndex=0;
            $this->siteMapIndex++;
            $file = 'sitemap'.$this->params['lang_label'].'_'.$this->siteMapIndex.'.xml';
            file_put_contents($file, "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n");
            file_put_contents($file, "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n", FILE_APPEND);
        }
    }
    
    private function browserWrite($str, $countUrl = false)
    {
        $this->response->setContent($str, RESPONSE_XML);
    }
}