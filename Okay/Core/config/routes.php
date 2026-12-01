<?php

/**
 *
 * 'ім'я_роута' => [
 *     'slug' => 'урл_роута{$іменований_параметр}', - якщо в слагу роута є іменований параметр, то його згодом можна буде піймати як аргумент
 *                                                     методу класу контролера. Ім'я іменованого параметра і змінної, яка використовується в аргументі контролера,
 *                                                     мають збігатися. Якщо ж вам потрібен необов'язковий іменований параметр у роуті, ви можете описати його на
 *                                                     рівні регулярного виразу в блоці "patterns" і ловити в методі контролера за допомогою змінної зі
 *                                                     значенням за замовчуванням. Реалізацію необов'язкового параметра можна побачити на прикладі роута "search" нижче
 *     'patterns' => [
 *         '{$іменований_параметр}' => 'регулярний_вираз_параметра' - зазначення паттернів не є обов'язковим. Якщо ви не вказуєте паттерн для конкретного
 *                                                                         параметра, то підставиться регулярний вираз за замовчуванням такого виду "([^/]+)"
 *     ],
 *     'params' => [
 *         'controller' => 'ім'я_класу_контролера_що_використовується', - якщо ім'я класу вказано без просторів імен, то використовуватиметься простір імен за замовчуванням
 *                                                                   такого виду "\Okay\Controllers\"
 *         'method'     => 'ім'я_методу_контролера_що_викликається',
 *     ],
 *     'defaults' => [
 *         '{$ім'я_параметра_за_замовчуванням}' => 'значення_параметра_за_замовчуванням', - у цьому блоці вказуються параметри, які не потрапляють у слаг роута, але використовуються всередині методу класу
 *                                                                                 контролера  для  різних  цілей.  Ці  параметри  можна  піймати  аналогічно  іменованому параметру,
 *                                                                                 який   використовується   в  слагу,  а саме за  ім'ям  параметра і змінної в  аргументі  методу класу
 *                                                                                 контролера, які мають збігатися
 *     ],
 *     'to_front' => true|false, - чи потрібен цей роут як JS-змінна на фронті. У JS його можна буде побачити як okay.router['<route_name>']
 *     'overwrite' => true|false, - чи може цей роут перевизначати роут, розташований вище, за однакових назв
 *     'always_active' => true|false, - завжди активний. Коли встановлено true, цей роут буде активний навіть за вимкнення сайту
 * ],
 *
 */

use Okay\Core\Routes\ProductRoute;
use Okay\Core\Routes\CategoryRoute;
use Okay\Core\Routes\BrandRoute;
use Okay\Core\Routes\BlogCategoryRoute;
use Okay\Core\Routes\AllBlogRoute;
use Okay\Core\Routes\AllBrandsRoute;
use Okay\Core\Routes\PageRoute;
use Okay\Core\Routes\PostRoute;

$productRouteParams   = new ProductRoute()->generateRouteParams();
$categoryRouteParams  = new CategoryRoute()->generateRouteParams();
$brandRouteParams     = new BrandRoute()->generateRouteParams();
$blogCategoryRouteParams = new BlogCategoryRoute()->generateRouteParams();
$postRouteParams      = new PostRoute()->generateRouteParams();
$allBlogRouteParams   = new AllBlogRoute()->generateRouteParams();
$allBrandsRouteParams = new AllBrandsRoute()->generateRouteParams();
$pageRouteParams      = new PageRoute()->generateRouteParams();

return [
    'main' => [
        'slug' => '/',
        'params' => [
            'controller' => 'MainController',
            'method' => 'render',
        ],
    ],
    'contact' => [
        'slug' => '/contact',
        'params' => [
            'controller' => 'FeedbackController',
            'method' => 'render',
        ],
    ],
    'cart' => [
        'slug' => '/cart',
        'params' => [
            'controller' => 'CartController',
            'method' => 'render',
        ],
    ],
    'cart_remove_item' => [
        'slug' => '/cart/remove/{$variantId}',
        'params' => [
            'controller' => 'CartController',
            'method' => 'removeItem',
        ],
        'patterns' => [
            '{$variantId}' => '([0-9]+)',
        ],
    ],
    'cart_add_item' => [
        'slug' => '/cart/{$variantId}',
        'params' => [
            'controller' => 'CartController',
            'method' => 'addItem',
        ],
        'patterns' => [
            '{$variantId}' => '([0-9]+)',
        ],
    ],
    'cart_ajax' => [
        'slug' => '/ajax/cart_ajax.php',
        'params' => [
            'controller' => 'CartController',
            'method' => 'cartAjax',
        ],
        'to_front' => true,
    ],
    'ajax_subscribe' => [
        'slug' => '/ajax/subscribe',
        'params' => [
            'controller' => 'SubscribeController',
            'method' => 'ajaxSubscribe',
        ],
        'to_front' => true,
    ],
    'wishlist' => [
        'slug' => '/wishlist',
        'params' => [
            'controller' => 'WishListController',
            'method' => 'render',
        ],
    ],
    'wishlist_ajax' => [
        'slug' => '/ajax/wishlist.php',
        'params' => [
            'controller' => 'WishListController',
            'method' => 'ajaxUpdate',
        ],
        'to_front' => true,
    ],
    'comparison' => [
        'slug' => 'comparison',
        'params' => [
            'controller' => 'ComparisonController',
            'method' => 'render',
        ],
    ],
    'comparison_ajax' => [
        'slug' => '/ajax/comparison.php',
        'params' => [
            'controller' => 'ComparisonController',
            'method' => 'ajaxUpdate',
        ],
        'to_front' => true,
    ],
    'products' => [
        'slug' => '/all-products/?{$filtersUrl}',
        'patterns' => [
            '{$filtersUrl}' => '(.*)',
        ],
        'params' => [
            'controller' => 'ProductsController',
            'method' => 'render',
        ],
    ],
    'products_features' => [
        'slug' => '/products_features/all-products/?{$filtersUrl}',
        'patterns' => [
            '{$filtersUrl}' => '(.*)',
        ],
        'params' => [
            'controller' => 'ProductsController',
            'method' => 'getFilter',
        ],
    ],
    'ajax_search' => [
        'slug' => '/ajax/search_products',
        'params' => [
            'controller' => 'ProductsController',
            'method' => 'ajaxSearch',
        ],
        'to_front' => true,
    ],
    'order' => [
        'slug' => 'order/{$url}',
        'params' => [
            'controller' => 'OrderController',
            'method' => 'render',
        ],
    ],
    'sitemap' => [
        'slug' => 'sitemap.xml',
        'params' => [
            'controller' => 'SiteMapController',
            'method' => 'renderXml',
        ],
    ],
    'opensearch' => [
        'slug' => 'opensearch.xml',
        'params' => [
            'controller' => 'OpenSearchController',
            'method' => 'renderXml',
        ],
    ],
    'opensearch_ajax' => [
        'slug' => 'ajax/opensearch',
        'params' => [
            'controller' => 'OpenSearchController',
            'method' => 'liveSearch',
        ],
    ],
    'user' => [
        'slug' => 'user',
        'params' => [
            'controller' => 'UserController',
            'method' => 'render',
        ],
    ],
    'user_orders' => [
        'slug' => 'user/orders',
        'params' => [
            'controller' => 'UserController',
            'method' => 'render',
        ],
    ],
    'user_comments' => [
        'slug' => 'user/comments',
        'params' => [
            'controller' => 'UserController',
            'method' => 'render',
        ],
    ],
    'user_favorites' => [
        'slug' => 'user/favorites',
        'params' => [
            'controller' => 'UserController',
            'method' => 'render',
        ],
    ],
    'user_browsed' => [
        'slug' => 'user/browsed',
        'params' => [
            'controller' => 'UserController',
            'method' => 'render',
        ],
    ],
    'well_known_change_password' => [
        'slug' => '.well-known/change-password',
        'params' => [
            'controller' => 'UserController',
            'method' => 'wellKnownChangePassword',
        ],
    ],
    'login' => [
        'slug' => '/user/login',
        'params' => [
            'controller' => 'UserController',
            'method' => 'login',
        ],
    ],
    'register' => [
        'slug' => 'user/register',
        'params' => [
            'controller' => 'UserController',
            'method' => 'register',
        ],
    ],
    'password_remind' => [
        'slug' => 'user/password_remind{$code}',
        'params' => [
            'controller' => 'UserController',
            'method' => 'passwordRemind',
        ],
        'patterns' => [
            '{$code}' => '([0-9a-z]+)?',
        ],
    ],
    'logout' => [
        'slug' => 'user/logout',
        'params' => [
            'controller' => 'UserController',
            'method' => 'logout',
        ],
    ],
    'resize' => [
        'slug' => 'files/resized/{$object}/{$filename}',
        'patterns' => [
            '{$object}' => '(.+)',
            '{$filename}' => '(.+)',
        ],
        'params' => [
            'controller' => 'ResizeController',
            'method' => 'resize',
        ],
    ],
    'dynamic_js' => [
        'slug' => 'dynamic_js/{$fileId}.js',
        'params' => [
            'controller' => 'DynamicJsController',
            'method' => 'getJs',
        ],
    ],
    'common_js' => [
        'slug' => 'common_js/{$fileId}.js',
        'params' => [
            'controller' => 'DynamicJsController',
            'method' => 'getCommonJs',
        ],
    ],
    'product' => [
        'slug' => $productRouteParams->getSlug(),
        'patterns' => $productRouteParams->getPatterns(),
        'params' => [
            'controller' => 'ProductController',
            'method' => 'render',
        ],
        'defaults' => $productRouteParams->getDefaults(),
    ],
    'category_features' => [
        'slug' => '/category_features' . $categoryRouteParams->getSlug(),
        'patterns' => $categoryRouteParams->getPatterns(),
        'params' => [
            'controller' => 'CategoryController',
            'method' => 'getFilter',
        ],
        'defaults' => $categoryRouteParams->getDefaults()
    ],
    'category' => [
        'slug' => $categoryRouteParams->getSlug(),
        'patterns' => $categoryRouteParams->getPatterns(),
        'params' => [
            'controller' => 'CategoryController',
            'method' => 'render',
        ],
        'defaults' => $categoryRouteParams->getDefaults()
    ],
    'brand_features' => [
        'slug' => '/brand_features' . $brandRouteParams->getSlug(),
        'patterns' => $brandRouteParams->getPatterns(),
        'params' => [
            'controller' => 'BrandController',
            'method' => 'getFilter',
        ],
        'defaults' => $brandRouteParams->getDefaults()
    ],
    'brand' => [
        'slug' => $brandRouteParams->getSlug(),
        'patterns' => $brandRouteParams->getPatterns(),
        'params' => [
            'controller' => 'BrandController',
            'method' => 'render',
        ],
        'defaults' => $brandRouteParams->getDefaults()
    ],
    'brands_features' => [
        'slug' => '/brands_features' . $allBrandsRouteParams->getSlug(),
        'patterns' => $allBrandsRouteParams->getPatterns(),
        'params' => [
            'controller' => 'BrandsController',
            'method' => 'getFilter',
        ],
        'defaults' => $allBrandsRouteParams->getDefaults()
    ],
    'brands' => [
        'slug' => $allBrandsRouteParams->getSlug(),
        'patterns' => $allBrandsRouteParams->getPatterns(),
        'params' => [
            'controller' => 'BrandsController',
            'method' => 'render',
        ],
        'defaults' => $allBrandsRouteParams->getDefaults(),
    ],
    'author' => [
        'slug' => 'authors/{$url}',
        'params' => [
            'controller' => 'AuthorsController',
            'method' => 'render',
        ],
    ],
    'authors' => [
        'slug' => 'authors',
        'params' => [
            'controller' => 'AuthorsController',
            'method' => 'authorsList',
        ],
    ],
    'blog_category' => [ // Блог з фільтром за категорією
        'slug' => $blogCategoryRouteParams->getSlug(),
        'patterns' => $blogCategoryRouteParams->getPatterns(),
        'params' => [
            'controller' => 'BlogController',
            'method' => 'fetchBlog',
        ],
        'defaults' => $blogCategoryRouteParams->getDefaults()
    ],
    'blog' => [ // загальний розділ блогу, без вибраної категорії
        'slug' => $allBlogRouteParams->getSlug(),
        'patterns' => $allBlogRouteParams->getPatterns(),
        'params' => [
            'controller' => 'BlogController',
            'method' => 'fetchBlog',
        ],
        'defaults' => $allBlogRouteParams->getDefaults(),
    ],
    'post' => [
        'slug' => $postRouteParams->getSlug(),
        'patterns' => $postRouteParams->getPatterns(),
        'params' => [
            'controller' => 'BlogController',
            'method' => 'fetchPost',
        ],
        'defaults' => $postRouteParams->getDefaults()
    ],
    'page' => [
        'slug' => $pageRouteParams->getSlug(),
        'patterns' => $pageRouteParams->getPatterns(),
        'params' => [
            'controller' => 'PageController',
            'method' => 'render',
        ],
        'defaults' => $pageRouteParams->getDefaults(),
    ],
];