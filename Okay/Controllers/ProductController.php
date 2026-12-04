<?php


namespace Okay\Controllers;


use Okay\Core\BrowsedProducts;
use Okay\Core\Router;
use Okay\Entities\ProductsEntity;
use Okay\Entities\BrandsEntity;
use Okay\Entities\CategoriesEntity;
use Okay\Entities\BlogEntity;
use Okay\Helpers\BlogHelper;
use Okay\Helpers\CommentsHelper;
use Okay\Helpers\MetadataHelpers\ProductMetadataHelper;
use Okay\Helpers\ProductsHelper;
use Okay\Helpers\RelatedProductsHelper;

class ProductController extends AbstractController
{

    /*Відображення товару*/
    public function render(
        ProductsEntity $productsEntity,
        BrandsEntity $brandsEntity,
        CategoriesEntity $categoriesEntity,
        ProductsHelper $productsHelper,
        BlogEntity $blogEntity,
        BlogHelper $blogHelper,
        CommentsHelper $commentsHelper,
        RelatedProductsHelper $relatedProductsHelper,
        ProductMetadataHelper $productMetadataHelper,
        BrowsedProducts $browsedProducts,
        $url,
        $variantId = ''
    ) {
        
        if (empty($url)) {
            return false;
        }
        
        // Вибираємо товар із бази
        $product = $productsEntity->get((string)$url);
        //метод можна розширювати і скасувати або перевизначити подальшу логіку роботи контролера
        if (($setProduct = $productsHelper->setProduct($product)) !== null) {
            return $setProduct;
        }
        
        //lastModify
        $this->response->setHeaderLastModify($product->last_modify);

        $product = $productsHelper->attachProductData($product);
        
        // Варіант за замовчуванням
        if (!empty($variantId)) {
            if (!isset($product->variants[$variantId])) {
                return false;
            }
            $product->variant = $product->variants[$variantId];
        } elseif (($vId = $this->request->get('variant', 'integer')) > 0 && isset($product->variants[$vId])) {
            $product->variant = $product->variants[$vId];
        } else {
            $product->variant = reset($product->variants);
        }

        // Коментарі до товару
        $commentsHelper->addCommentProcedure('product', $product->id);
        $commentsFilter = $commentsHelper->getCommentsFilter('product', $product->id);
        $commentsSort = $commentsHelper->getCurrentSort();
        $comments = $commentsHelper->getList($commentsFilter, $commentsSort);
        $comments = $commentsHelper->attachAnswers($comments);
        $this->design->assign('comments', $comments);
        
        // Пов'язані товари
        $relatedProducts = $relatedProductsHelper->getRelatedProductsList($productsEntity, ['product_id' => $product->id]);
        $this->design->assign('related_products', $relatedProducts);

        //Пов'язані статті для товару
        $relatedPosts = $blogEntity->getRelatedProducts(['product_id' => $product->id]);
        if (!empty($relatedPosts)) {
            $filterPost['visible'] = 1;
            foreach ($relatedPosts as $r_post) {
                $filterPost['id'][] = $r_post->post_id;
            }
            $posts = $blogHelper->getList($filterPost);
            $this->design->assign('related_posts', $posts);
        }

        $this->design->assign('product', $product);
        
        // Категорія та бренд товару
        $brand = $brandsEntity->get(intval($product->brand_id));
        if (!empty($brand) && $brand->visible) {
            $this->design->assign('brand', $brand);
        }
        
        $category = $categoriesEntity->get((int)$product->main_category_id);
        $this->design->assign('category', $category);

        // Сусідні товари
        if (!empty($category)) {
            $neighborsProducts = $productsEntity->getNeighborsProducts($category->id, $product->position);
            $this->design->assign('next_product', $neighborsProducts['next']);
            $this->design->assign('prev_product', $neighborsProducts['prev']);
        }

        $browsedProducts->addItem($product->id);

        $this->design->assign('canonical', Router::generateUrl('product', ['url' => $product->url], true));

        $productMetadataHelper->setUp($product, $category, $brand);
        $this->setMetadataHelper($productMetadataHelper);

        $this->response->setContent('product.tpl');
    }
    
}
