<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Security;

\defined('_JEXEC') or die;

/** Visibility is the intersection of the form and every parent category. */
final class FormAccessPolicy
{
    /**
     * @param list<int> $levels
     * @param list<array<string, mixed>> $categories Root-to-leaf category path
     */
    public static function allows(int $formAccess, array $levels, array $categories): bool
    {
        if ($categories === [] || ($formAccess > 0 && !in_array($formAccess, $levels, true))) {
            return false;
        }

        foreach ($categories as $category) {
            if ((int) $category['published'] !== 1 || !in_array((int) $category['access'], $levels, true)) {
                return false;
            }
        }

        return true;
    }
}
