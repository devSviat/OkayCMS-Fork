<?php


namespace Okay\Admin\Controllers;


use Okay\Admin\Helpers\BackendFeedbacksHelper;

use Okay\Admin\Helpers\BackendNotifyHelper;
use Okay\Admin\Requests\BackendFeedbacksRequest;

class FeedbacksAdmin extends IndexAdmin
{
    
    public function fetch(
        BackendFeedbacksRequest $feedbacksRequest,
        BackendNotifyHelper     $backendNotifyHelper,
        BackendFeedbacksHelper  $backendFeedbacksHelper
    ){
        // Обробка дій
        $ids    = $feedbacksRequest->postCheck();
        $action = $feedbacksRequest->postAction();
        if (!empty($ids)) {
            switch ($action) {
                case 'delete': {
                    $backendFeedbacksHelper->delete($ids);
                    break;
                }
            }
        }

        /*Відповідь адміністратора на заявку з форми зворотного зв'язку*/
        if ($feedbacksRequest->postFeedbackAnswer()) {
            $answerFeedback = $feedbacksRequest->postFeedback();
            $answerFeedback = $backendFeedbacksHelper->prepareAddAnswer($answerFeedback);
            $answerFeedbackId = $backendFeedbacksHelper->addAnswer($answerFeedback);

            if (!empty($answerFeedbackId)) {
                $backendNotifyHelper->feedbackAnswerNotify($answerFeedbackId);
            }
        }

        // F5 після відповіді повторював POST: друга відповідь і другий лист.
        if ($this->request->method('post')) {
            $this->postRedirectGet->redirect();
        }
        
        // Отображение
        $filter = $backendFeedbacksHelper->buildFilter();

        if (isset($filter['current_limit'])) {
            $this->design->assign('current_limit', $filter['current_limit']);
        }

        if (isset($filter['keyword'])) {
            $this->design->assign('keyword', $filter['keyword']);
        }

        if ($status = $backendFeedbacksHelper->getFilterStatus($filter)) {
            $this->design->assign('status', $status);
        }

        $feedbacks      = $backendFeedbacksHelper->findFeedbacks($filter);
        $adminAnswers   = $backendFeedbacksHelper->selectAnswers($feedbacks);
        $feedbacksCount = $backendFeedbacksHelper->count($filter);

        $this->design->assign('admin_answer',    $adminAnswers);
        $this->design->assign('pages_count',     ceil($feedbacksCount/$filter['limit']));
        $this->design->assign('current_page',    $filter['page']);
        $this->design->assign('feedbacks',       $feedbacks);
        $this->design->assign('feedbacks_count', $feedbacksCount);

        $this->response->setContent($this->design->fetch('feedbacks.tpl'));
    }
    
}
