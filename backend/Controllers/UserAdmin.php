<?php


namespace Okay\Admin\Controllers;


use Okay\Admin\Helpers\BackendUsersHelper;
use Okay\Admin\Helpers\BackendValidateHelper;
use Okay\Admin\Requests\BackendUsersRequest;

class UserAdmin extends IndexAdmin
{
    
    public function fetch(
        BackendUsersRequest   $backendUsersRequest,
        BackendValidateHelper $backendValidateHelper,
        BackendUsersHelper    $backendUsersHelper
    ) {
        
        /*Приймання даних про користувача*/
        if ($this->request->method('post')) {
            $user = $backendUsersRequest->postUser();
            
            /*Не допустити однакових email користувачів*/
            if ($error = $backendValidateHelper->getUsersValidateError($user)) {
                $this->design->assign('message_error', $error);
            } else {
                // Сторінка відкривається і без id - як форма створення покупця.
                // update() з порожнім id не оновлює жодного рядка, тож новий
                // покупець просто зникав: ні запису, ні повідомлення.
                if (empty($user->id)) {
                    $preparedUser = $backendUsersHelper->prepareAdd($user);
                    $preparedUser->id = $backendUsersHelper->add($preparedUser);
                    $this->postRedirectGet->requireAdded($preparedUser->id);

                    $this->postRedirectGet->storeMessageSuccess('added');
                    $this->postRedirectGet->storeNewEntityId($preparedUser->id);
                } else {
                    $preparedUser = $backendUsersHelper->prepareUpdate($user);
                    $backendUsersHelper->update($preparedUser->id, $preparedUser);

                    $this->postRedirectGet->storeMessageSuccess('updated');
                }

                $this->postRedirectGet->redirect();
            }
        }

        $userId = $this->request->get('id', 'integer');
        $user   = $backendUsersHelper->getUser($userId);
        $groups = $backendUsersHelper->getAllGroups();

        $this->design->assign('groups', $groups);
        $this->design->assign('user',   $user);

        $this->response->setContent($this->design->fetch('user.tpl'));
    }
    
}
