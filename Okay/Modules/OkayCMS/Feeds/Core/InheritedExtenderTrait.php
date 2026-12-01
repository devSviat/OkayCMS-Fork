<?php

namespace Okay\Modules\OkayCMS\Feeds\Core;

use Okay\Core\Modules\Extender\ExtenderFacade;

trait InheritedExtenderTrait
{
    /**
     * Розширює метод у двох класах: у якому він задекларований і в якому він був викликаний (якщо метод не було перевизначено).
     * НЕ розширює метод для всіх проміжних класів.
     */
    protected function inheritedExtender($method, $output = null, array $input = [])
    {
        $output = ExtenderFacade::execute([self::class, $method], $output, func_get_args());

        $declaringClass = new \ReflectionMethod(static::class, $method)->getDeclaringClass()->name;
        if ($declaringClass === self::class) {
            $output = ExtenderFacade::execute([static::class, $method], $output, func_get_args());
        }

        return $output;
    }
}