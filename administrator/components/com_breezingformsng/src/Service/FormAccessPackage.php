<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Administrator\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Access\Access;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;
use Vcmb\Component\BreezingformsNG\Site\Service\Security\FormAccess;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/** Portable access policy: group paths and audiences, never site-local numeric ids. */
final class FormAccessPackage
{
    public const FIELD = 'form_access';

    /** @var array<int, array<string, mixed>>|null */
    private ?array $groups = null;
    /** @var list<array<string, mixed>>|null */
    private ?array $levels = null;

    public function __construct(private readonly DatabaseInterface $db)
    {
    }

    /** @param array<string, mixed> $row */
    public function export(array $row): string
    {
        $category = $this->category(Cast::int($row['catid']));
        $own = json_decode(Cast::string($row['acl_rules'] ?? '{}'), true, 512, JSON_THROW_ON_ERROR);

        return json_encode([
            'version' => 1,
            'mode' => \Vcmb\Component\BreezingformsNG\Site\Service\Security\FrontendMode::validate($row['bf_mode'] ?? 'inherit'),
            'access' => Cast::int($row['access']) === 0 ? null : $this->level(Cast::int($row['access'])),
            'actions' => $this->actions($own),
            'category' => $category,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    /**
     * A public source category can inherit the destination's restrictions. A restricted
     * source needs an existing category with the same path and effective restrictions.
     * Unknown groups, audiences or category policies refuse the import, never broaden it.
     *
     * @return array<string, int|string>
     */
    public function import(string $json): array
    {
        $policy = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (
            !is_array($policy) || ($policy['version'] ?? null) !== 1
            || !array_key_exists('access', $policy) || !is_array($policy['actions'] ?? null)
            || array_diff(array_keys($policy['actions']), FormAccess::ACTIONS) !== []
            || !is_array($policy['category'] ?? null)
        ) {
            $this->unresolved();
        }

        $data = [
            'bf_mode' => \Vcmb\Component\BreezingformsNG\Site\Service\Security\FrontendMode::validate($policy['mode'] ?? 'inherit'),
            'access' => $policy['access'] === null ? 0 : $this->resolveLevel($policy['access']),
            'acl_rules' => FormAccessSettings::encodeRules(array_map($this->resolveRules(...), $policy['actions'])),
        ];
        $category = $policy['category'];
        if (!self::isPublicCategory($category)) {
            $path = $category['path'] ?? [];
            if (!is_array($path) || $path === [] || !is_string($path[array_key_last($path)])) {
                $this->unresolved();
            }
            $alias = $path[array_key_last($path)];
            $extension = 'com_breezingformsng';
            $query = $this->db->createQuery()->select($this->db->quoteName('id'))
                ->from($this->db->quoteName('#__categories'))
                ->where($this->db->quoteName('alias') . ' = :alias')
                ->where($this->db->quoteName('extension') . ' = :extension')
                ->bind(':alias', $alias)->bind(':extension', $extension);
            $matches = [];
            foreach ($this->db->setQuery($query)->loadColumn() as $id) {
                if ($this->category((int) $id) === $category) {
                    $matches[] = (int) $id;
                }
            }
            if (count($matches) !== 1) {
                $this->unresolved();
            }
            $data['catid'] = $matches[0];
        }

        return $data;
    }

    /** Whether a package carries only the normal inherited public policy. */
    public static function isPublic(string $json): bool
    {
        $policy = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        return is_array($policy) && ($policy['version'] ?? null) === 1
            && ($policy['mode'] ?? 'inherit') === 'inherit'
            && array_key_exists('access', $policy) && $policy['access'] === null
            && ($policy['actions'] ?? null) === [] && is_array($policy['category'] ?? null)
            && self::isPublicCategory($policy['category']);
    }

    /** @param array<mixed> $category */
    private static function isPublicCategory(array $category): bool
    {
        if (
            ($category['mode'] ?? 'direct') !== 'direct'
            || !is_array($category['access'] ?? null) || $category['access'] === []
            || !is_array($category['published'] ?? null) || $category['published'] === []
            || !is_array($category['actions'] ?? null)
        ) {
            return false;
        }
        foreach ($category['published'] as $published) {
            if ($published !== 1) {
                return false;
            }
        }
        foreach ($category['access'] as $groups) {
            if (!is_array($groups) || !in_array([], $groups, true)) {
                return false;
            }
        }
        $public = [['group' => [], 'allow' => true]];

        return $category['actions'] === [FormAccess::UPLOAD => $public, FormAccess::PAY => $public];
    }

    /**
     * @return array<string, mixed>
     */
    private function actions(mixed $rules): array
    {
        $result = [];
        foreach (FormAccess::ACTIONS as $action) {
            if (is_array($rules) && !empty($rules[$action])) {
                $result[$action] = $this->portableRules((array) $rules[$action]);
            }
        }

        return $result;
    }

    /** @return array<string, mixed> */
    private function category(int $id): array
    {
        $path = (new FormAccess($this->db))->categories($id);
        if ($path === []) {
            $this->unresolved();
        }
        $leaf = $path[array_key_last($path)];
        $rules = json_decode((string) Access::getAssetRules(Cast::int($leaf['asset_id']), true), true, 512, JSON_THROW_ON_ERROR);

        return [
            'path' => array_column($path, 'alias'),
            'mode' => \Vcmb\Component\BreezingformsNG\Site\Service\Security\FrontendMode::resolve('inherit', $path),
            'published' => array_map(static fn(array $row): int => Cast::int($row['published']), $path),
            'access' => array_map(fn(array $row): array => $this->level(Cast::int($row['access']))['groups'], $path),
            'actions' => $this->actions($rules),
        ];
    }

    /** @return array{title: string, groups: list<list<string>>} */
    private function level(int $id): array
    {
        foreach ($this->levels() as $level) {
            if (Cast::int($level['id']) === $id) {
                $ids = json_decode(Cast::string($level['rules']), true, 512, JSON_THROW_ON_ERROR);
                $groups = array_map(fn($group): array => $this->groupPath(Cast::int($group)), (array) $ids);
                usort($groups, static fn(array $a, array $b): int => strcmp(json_encode($a, JSON_THROW_ON_ERROR), json_encode($b, JSON_THROW_ON_ERROR)));

                return ['title' => Cast::string($level['title']), 'groups' => $groups];
            }
        }
        $this->unresolved();
    }

    /** @param mixed $descriptor */
    private function resolveLevel(mixed $descriptor): int
    {
        if (!is_array($descriptor) || !is_array($descriptor['groups'] ?? null)) {
            $this->unresolved();
        }
        foreach ($descriptor['groups'] as $group) {
            $this->resolveGroup($group);
        }
        foreach ($this->levels() as $level) {
            if ($this->level(Cast::int($level['id']))['groups'] === $descriptor['groups']) {
                return Cast::int($level['id']);
            }
        }
        $this->unresolved();
    }

    /**
     * @param array<int|string, mixed> $rules
     * @return list<array{group: list<string>, allow: bool}>
     */
    private function portableRules(array $rules): array
    {
        $portable = [];
        foreach ($rules as $id => $grant) {
            $portable[] = ['group' => $this->groupPath((int) $id), 'allow' => (bool) $grant];
        }
        usort($portable, static fn(array $a, array $b): int => strcmp(json_encode($a['group'], JSON_THROW_ON_ERROR), json_encode($b['group'], JSON_THROW_ON_ERROR)));

        return $portable;
    }

    /**
     * @return array<int, bool>
     */
    private function resolveRules(mixed $rules): array
    {
        if (!is_array($rules)) {
            $this->unresolved();
        }
        $result = [];
        foreach ($rules as $rule) {
            if (!is_array($rule) || !is_bool($rule['allow'] ?? null)) {
                $this->unresolved();
            }
            $result[$this->resolveGroup($rule['group'] ?? null)] = $rule['allow'];
        }

        return $result;
    }

    /** @return list<string> Public is the canonical empty path, independent of its translated title. */
    private function groupPath(int $id): array
    {
        $groups = $this->groups();
        $path = [];
        $seen = [];
        while ($id !== 1) {
            if ($id < 1 || !isset($groups[$id]) || isset($seen[$id])) {
                $this->unresolved();
            }
            $seen[$id] = true;
            array_unshift($path, Cast::string($groups[$id]['title']));
            $id = Cast::int($groups[$id]['parent_id']);
        }

        return $path;
    }

    private function resolveGroup(mixed $path): int
    {
        if (!is_array($path) || !array_is_list($path)) {
            $this->unresolved();
        }
        $matches = [];
        foreach ($this->groups() as $id => $group) {
            if ($this->groupPath($id) === $path) {
                $matches[] = $id;
            }
        }
        if (count($matches) !== 1) {
            $this->unresolved();
        }

        return $matches[0];
    }

    /** @return array<int, array<string, mixed>> */
    private function groups(): array
    {
        if ($this->groups === null) {
            $query = $this->db->createQuery()->select($this->db->quoteName(['id', 'parent_id', 'title']))
                ->from($this->db->quoteName('#__usergroups'));
            $this->groups = [];
            foreach ($this->db->setQuery($query)->loadAssocList() as $group) {
                $this->groups[(int) $group['id']] = $group;
            }
        }

        return $this->groups;
    }

    /** @return list<array<string, mixed>> */
    private function levels(): array
    {
        if ($this->levels === null) {
            $query = $this->db->createQuery()->select($this->db->quoteName(['id', 'title', 'rules']))
                ->from($this->db->quoteName('#__viewlevels'))->order($this->db->quoteName('id'));
            $this->levels = array_values($this->db->setQuery($query)->loadAssocList() ?? []);
        }

        return $this->levels;
    }

    private function unresolved(): never
    {
        throw new \RuntimeException(Text::_('COM_BREEZINGFORMSNG_PACKAGE_ACCESS_UNRESOLVED'));
    }
}
