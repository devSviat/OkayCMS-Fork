<?php


namespace Okay\Entities;


use Okay\Core\Entity\Entity;
use Okay\Core\Modules\Extender\ExtenderFacade;

class MenuItemsEntity extends Entity
{

    // Список вказівників на елементи меню в дереві елементів меню (ключ = id елемента меню)
    private $allMenuItems;
    // Дерево елементів меню
    private $menuItemsTree;

    protected static $fields = [
        'id',
        'menu_id',
        'parent_id',
        'url',
        'is_target_blank',
        'visible',
        'position',
    ];

    protected static $langFields = [
        'name',
    ];

    protected static $defaultOrderFields = [
        'parent_id',
        'position',
    ];

    protected static $table = '__menu_items';
    protected static $langObject = 'menu_item';
    protected static $langTable = 'menu_items';
    protected static $tableAlias = 'it';

    public function getMenuItemsTree($menuId = 0)
    {
        if (!isset($this->menuItemsTree)) {
            $this->initMenuItems();
        }

        if ($menuId <= 0) {
            return ExtenderFacade::execute([static::class, __FUNCTION__], $this->menuItemsTree, func_get_args());
        }

        if (!isset($this->menuItemsTree[$menuId])) {
            return ExtenderFacade::execute([static::class, __FUNCTION__], [], func_get_args());
        }

        return ExtenderFacade::execute([static::class, __FUNCTION__], $this->menuItemsTree[$menuId], func_get_args());
    }

    public function getMenuItems()
    {
        if (!isset($this->menuItemsTree)) {
            $this->initMenuItems();
        }

        return ExtenderFacade::execute([static::class, __FUNCTION__], $this->allMenuItems, func_get_args());
    }

    public function add($menuItem)
    {
        $id = parent::add($menuItem);
        unset($this->menuItemsTree);
        unset($this->allMenuItems);
        return $id;
    }

    public function update($id, $menuItem)
    {
        $id = parent::update($id, $menuItem);
        unset($this->menuItemsTree);
        unset($this->allMenuItems);
        return (int)$id;
    }

    private function initMenuItems()
    {
        $menuItems = $this->menuItemsTree = $this->allMenuItems = [];
        
        $items = $this->find();
        
        foreach ($items as $item) {
            $menuItems[$item->menu_id] ??= [];
            $menuItems[$item->menu_id][] = $item;
        }

        foreach ($menuItems as $menu_id => $items) {
            // Дерево елементів меню
            $tree = new \stdClass();
            $tree->submenus = [];

            // Вказівники на вузли дерева
            $pointers = [];
            $pointers[0] = &$tree;
            $pointers[0]->path = [];
            $pointers[0]->level = 0;

            $finish = false;
            // Не закінчуємо, поки не закінчаться елементи або поки жодний із тих, що залишилися, нікуди приткнути
            while (!empty($items) && !$finish) {
                $flag = false;
                // Проходимо всі вибрані елементи
                foreach ($items as $k => $item) {
                    if (isset($pointers[$item->parent_id])) {
                        // У дерево елементів меню (через вказівник) додаємо поточний елемент
                        $pointers[$item->id] = $pointers[$item->parent_id]->submenus[] = $item;

                        // Шлях до поточного елемента
                        $curr = $pointers[$item->id];
                        $pointers[$item->id]->path = array_merge((array)$pointers[$item->parent_id]->path, [$curr]);

                        // Рівень вкладеності елементів
                        $pointers[$item->id]->level = 1 + $pointers[$item->parent_id]->level;

                        // Прибираємо використаний елемент з масиву
                        unset($items[$k]);
                        $flag = true;
                    }
                }
                if (!$flag) $finish = true;
            }

            // Для кожного елемента дізнаємося id усіх його діток
            $ids = array_reverse(array_keys($pointers));
            foreach ($ids as $id) {
                if ($id > 0) {
                    $pointers[$id]->children[] = $id;

                    if (isset($pointers[$pointers[$id]->parent_id]->children)) {
                        $pointers[$pointers[$id]->parent_id]->children = array_merge($pointers[$id]->children, $pointers[$pointers[$id]->parent_id]->children);
                    } else {
                        $pointers[$pointers[$id]->parent_id]->children = $pointers[$id]->children;
                    }
                }
            }
            unset($pointers[0]);
            unset($ids);
            $this->menuItemsTree[$menu_id] = $tree->submenus;
            $this->allMenuItems = $this->allMenuItems+$pointers;
        }

        ExtenderFacade::execute([static::class, __FUNCTION__], null, func_get_args());
    }
    
}
