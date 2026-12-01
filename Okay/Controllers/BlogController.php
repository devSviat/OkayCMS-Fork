<?php


namespace Okay\Controllers;


use Okay\Core\Router;
use Okay\Entities\BlogCategoriesEntity;
use Okay\Entities\BlogEntity;
use Okay\Helpers\BlogHelper;
use Okay\Helpers\CommentsHelper;
use Okay\Helpers\MetadataHelpers\BlogCategoryMetadataHelper;
use Okay\Helpers\MetadataHelpers\PostMetadataHelper;
use Okay\Helpers\RelatedProductsHelper;

class BlogController extends AbstractController
{
    
    public function fetchPost(
        BlogEntity $blogEntity,
        RelatedProductsHelper $relatedProductsHelper,
        BlogCategoriesEntity $blogCategoriesEntity,
        CommentsHelper $commentsHelper,
        PostMetadataHelper $postMetadataHelper,
        BlogHelper $blogHelper,
        $url
    ) {
        $post = $blogEntity->findOne(['url' => $url]);

        //метод можна розширювати і скасувати або перевизначити подальшу логіку роботи контролера
        if (($setPost = $blogHelper->setPost($post)) !== null) {
            return $setPost;
        }
        
        $this->response->setHeaderLastModify($post->last_modify);

        // Коментарі до посту
        $commentsHelper->addCommentProcedure('post', $post->id);
        $commentsFilter = $commentsHelper->getCommentsFilter('post', $post->id);
        $commentsSort = $commentsHelper->getCurrentSort();
        $comments = $commentsHelper->getList($commentsFilter, $commentsSort);
        $comments = $commentsHelper->attachAnswers($comments);
        $this->design->assign('comments', $comments);

        // Пов'язані товари
        $relatedProducts = $relatedProductsHelper->getRelatedProductsList($blogEntity, ['post_id' => $post->id]);
        $this->design->assign('related_products', $relatedProducts);
        
        if (!empty($post->main_category_id)) {
            $category = $blogCategoriesEntity->findOne(['id' => $post->main_category_id]);
            $this->design->assign('category', $category);
        }

        $post = $blogHelper->attachPostData($post);

        if ($post->show_table_content && !empty($post->description)) {
            $result = $blogHelper->getTableOfContent($post->description);
            $post->description = $result[0];
            
            // Виводимо зміст лише якщо там більше трьох пунктів
            if (count($result[1]) > 3) {
                $this->design->assign('table_of_content', $result[1]);
            }
        }
        
        $this->design->assign('post', $post);
        
        // Сусідні записи
        if (!empty($category)) {
            $neighborsProducts = $blogEntity->getNeighborsPosts($category->id, $post->date);
            $this->design->assign('next_post', $neighborsProducts['next']);
            $this->design->assign('prev_post', $neighborsProducts['prev']);
        }

        $this->design->assign('canonical', Router::generateUrl('post', ['url' => $post->url], true));

        $postMetadataHelper->setUp($post);
        $this->setMetadataHelper($postMetadataHelper);

        $this->response->setContent('post.tpl');
    }
    
    public function fetchBlog(
        BlogEntity $blogEntity,
        BlogHelper $blogHelper,
        BlogCategoriesEntity $blogCategoriesEntity,
        BlogCategoryMetadataHelper $categoryMetadataHelper,
        $url
    ) {

        $filter = $blogHelper->getPostsFilter();

        $category = null;

        $prefixRoute = $this->settings->get('all_blog_routes_template__default');
        if (empty($prefixRoute)) {
            $prefixRoute = 'all-posts';
        }

        if (!empty($url) && ($url != $prefixRoute)) {
            $category = $blogCategoriesEntity->findOne(['url' => $url]);
            if (($setCategory = $blogHelper->setBlogCategory($category)) !== null) {
                return $setCategory;
            }
        }

        if (!empty($category)) {
            $filter['category_id'] = $category->children;
            $this->design->assign('category', $category);
        }
        
        //lastModify
        $lastModify[] = $blogEntity->cols(['last_modify'])->order('last_modify_desc')->findOne($filter);
        if (!empty($category)) {
            $lastModify[] = $category->last_modify;
        }
        if ($this->page) {
            $lastModify[] = $this->page->last_modify;
        }
        $this->response->setHeaderLastModify(max($lastModify));
        
        $paginate = $blogHelper->paginate(
            $this->settings->get('posts_num'),
            $this->request->get('page'),
            $filter,
            $this->design
        );

        if (!$paginate) {
            return false;
        }

        // Пости
        $currentSort = $blogHelper->getCurrentSort();
        $posts = $blogHelper->getList($filter, $currentSort);
        
        // Передаємо в шаблон
        $this->design->assign('posts', $posts);

        if (!empty($category)) {
            $canonical = Router::generateUrl('blog_category', ['url' => $category->url], true);
        } else {
            // Слаг роута — голий плейсхолдер {$url}, а префікс живе в patterns,
            // які застосовуються лише при матчингу. Без явного параметра
            // generateUrl() зрізає плейсхолдер і віддає головну, а не блог.
            $canonical = Router::generateUrl('blog', ['url' => $prefixRoute], true);
        }

        if (!empty($currentSort)) {
            $this->design->assign('noindex_follow', true);
        }

        $this->design->assign('canonical', $canonical);

        if (!empty($category)) {
            $categoryMetadataHelper->setUp($category, $this->design->getVar('is_all_pages'), $this->design->getVar('current_page_num'));
            $this->setMetadataHelper($categoryMetadataHelper);
        }
        
        $this->response->setContent('blog.tpl');
    }


    
}
