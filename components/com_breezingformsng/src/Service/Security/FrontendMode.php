<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Security;

\defined('_JEXEC') or die;

use Joomla\CMS\Access\Exception\NotAllowed;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Language\Text;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

final class FrontendMode
{
    /** @var array<int, string> Server-authorised contexts for this request only. */
    private static array $tokens = [];

    public static function validate(mixed $value): string
    {
        if (!in_array($value, ['inherit', 'direct', 'embed', 'menu'], true)) {
            throw new \InvalidArgumentException('Invalid form access mode.');
        }

        return $value;
    }

    /** @param list<array<string, mixed>> $path */
    public static function resolve(string $mode, array $path): string
    {
        foreach (array_reverse($path) as $category) {
            if ($mode !== 'inherit') {
                break;
            }
            $params = json_decode(Cast::string(($category['params'] ?? '') ?: '{}'), true, 512, JSON_THROW_ON_ERROR);
            $mode = Cast::string(is_array($params) ? ($params['bf_mode'] ?? 'inherit') : 'inherit');
        }

        return $mode === 'inherit' ? 'direct' : self::validate($mode);
    }

    private static function menu(CMSApplication $app, int $id, string $name): bool
    {
        if (!$app->isClient('site') || $id <= 0) {
            return false;
        }
        $item = $app->getMenu()->getItem($id);

        return $item !== null && $item->component === 'com_breezingformsng'
            && $app->getMenu()->authorise($id)
            && trim((string) $item->getParams()->get('ff_com_name')) === $name;
    }

    public static function check(CMSApplication $app, FormAccess $access, \stdClass|\Vcmb\Component\BreezingformsNG\Site\Table\FormTable $form, string $embedded = '', ?string $upload = null): void
    {
        $id = (int) $form->id;
        $mode = self::resolve($form->bf_mode, $access->categories((int) $form->catid));
        unset(self::$tokens[$id]);
        if ($mode === 'direct') {
            return;
        }

        $session = $app->getSession();
        $input = $app->getInput();
        $identity = $app->getIdentity() ?? throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        $user = (int) $identity->id;
        $contexts = array_filter(
            (array) $session->get('bfng.contexts', []),
            static fn(mixed $entry): bool => is_array($entry)
                && ($entry['until'] ?? 0) > time() && ($entry['user'] ?? null) === $user
        );
        $menu = $app->isClient('site') ? (int) ($app->getMenu()->getActive()->id ?? 0) : 0;
        $name = (string) $form->name;

        if ($upload === null && self::menu($app, $menu, $name)) {
            $source = $menu;
        } elseif (
            $upload === null && $mode === 'embed' && $embedded !== ''
            && ($embedded === 'name:' . $name || $embedded === 'id:' . $id)
        ) {
            $source = 0;
        } else {
            $token = $upload === null ? $input->getString('bfng_context', '')
                : Cast::string(((array) $session->get('bfng.uploadContexts', []))[$upload] ?? '');
            $entry = is_array($contexts[$token] ?? null) ? $contexts[$token] : null;
            $entryMenu = $entry['menu'] ?? null;
            if (
                !$entry || $entry['form'] !== $id || $entry['category'] !== (int) $form->catid
                || ($entryMenu === 0 ? $mode !== 'embed' : !is_int($entryMenu) || !self::menu($app, $entryMenu, $name))
                || ($upload === null && $input->getMethod() !== 'POST' && !$input->getInt('ff_frame'))
            ) {
                throw new NotAllowed(Text::_('JERROR_ALERTNOAUTHOR'), 403);
            }
            self::$tokens[$id] = $token;
            return;
        }

        $token = bin2hex(random_bytes(24));
        $contexts[$token] = ['form' => $id, 'category' => (int) $form->catid, 'user' => $user,
            'menu' => $source, 'until' => time() + 7200];
        $session->set('bfng.contexts', array_slice($contexts, -100, null, true));
        self::$tokens[$id] = $token;
    }

    public static function token(int $id): string
    {
        return self::$tokens[$id] ?? '';
    }

    public static function bindUpload(CMSApplication $app, int $id, string $ticket): void
    {
        if (self::token($id) !== '') {
            $session = $app->getSession();
            $links = (array) $session->get('bfng.uploadContexts', []);
            $links[$ticket] = self::token($id);
            $session->set('bfng.uploadContexts', array_slice($links, -200, null, true));
        }
    }
}
