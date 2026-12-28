<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Vcmb\Component\BreezingformsNG\Administrator\Mcp;

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/**
 * The page and section changes of a manage-fields call, made on the pages of the tree being saved.
 *
 * @phpstan-type EditablePage array{
 *     attributes: array{class?: string, id: string, mdata?: string},
 *     properties: array<string, mixed>,
 *     children: list<array<string, mixed>>
 * }
 */
final class McpPageSectionEditor
{
    public function __construct(private readonly McpFormInputNormalizer $input)
    {
    }

    /**
     * Appends blank pages after the last one.
     *
     * @param list<EditablePage> $resultPages
     * @return list<EditablePage>
     */
    public function appendBlankPages(array $resultPages, int $pagesToAdd): array
    {
        $highestPageId = 0;
        foreach ($resultPages as $page) {
            preg_match('/^bfQuickModePage([1-9][0-9]*)$/D', $this->input->stringValue($page['attributes']['id'] ?? null), $matches);
            $highestPageId = max($highestPageId, (int) ($matches[1] ?? 0));
        }
        for ($pageIndex = 0; $pageIndex < $pagesToAdd; $pageIndex++) {
            $resultPages[] = [
                'attributes' => [
                    'class' => 'bfQuickModePageClass',
                    'id' => 'bfQuickModePage' . ($highestPageId + $pageIndex + 1),
                    'mdata' => '{"deletable":true,"type":"page"}',
                ],
                'state' => 'open',
                'data' => ['title' => Text::_('COM_BREEZINGFORMSNG_PAGE') . ' ' . ($highestPageId + $pageIndex + 1)],
                'properties' => [
                    'type' => 'page',
                    'pageNumber' => $highestPageId + $pageIndex + 1,
                    'pageIntro' => '',
                ],
                'children' => [],
            ];
        }

        return $resultPages;
    }

    /**
     * Sets the intro text of pages.
     *
     * @param list<EditablePage> $resultPages
     * @param array<int, string> $pageIntroByNumber Intro text by page number.
     * @return array{0: list<EditablePage>, 1: list<int>} The pages and the numbers of the pages changed.
     */
    public function updateIntros(array $resultPages, array $pageIntroByNumber): array
    {
        $pagesUpdated = [];
        foreach ($pageIntroByNumber as $introPage => $intro) {
            $pageNumber = $introPage;
            if (!isset($resultPages[$pageNumber - 1])) {
                throw new ToolException(sprintf('Page %d does not exist.', $pageNumber));
            }
            $resultPages[$pageNumber - 1]['properties']['pageIntro'] = $intro;
            $resultPages[$pageNumber - 1]['properties']['pageNumber'] = $pageNumber;
            $pagesUpdated[] = $pageNumber;
        }

        return [$resultPages, $pagesUpdated];
    }

    /**
     * Renames sections or changes their description.
     *
     * @param list<array{page: int, title: string, new_title?: mixed, description?: mixed}> $sectionUpdates
     *        Checked by McpFormWriter before any change.
     * @param list<EditablePage> $resultPages
     * @param array<string, array<string, mixed>> $sectionNodes
     * @return list<string> The titles of the sections changed.
     * @throws ToolException
     */
    public function updateSections(array $sectionUpdates, array $resultPages, array &$sectionNodes): array
    {
        $sectionsUpdated = [];
        foreach ($sectionUpdates as $sectionUpdate) {
            $sectionId = null;
            foreach ($resultPages[$sectionUpdate['page'] - 1]['children'] as $node) {
                $nodeSection = $node['section'] ?? null;
                if (
                    is_string($nodeSection) && isset($sectionNodes[$nodeSection])
                    && mb_strtolower(Cast::string(
                        (is_array($sectionNodes[$nodeSection]['properties'] ?? null)
                            ? $sectionNodes[$nodeSection]['properties'] : [])['title'] ?? ''
                    )) === mb_strtolower(trim($sectionUpdate['title']))
                ) {
                    $sectionId = $nodeSection;
                    break;
                }
            }
            if ($sectionId === null) {
                throw new ToolException(sprintf('Page %d has no section titled "%s".', $sectionUpdate['page'], $sectionUpdate['title']));
            }
            $section = $sectionNodes[$sectionId];
            $properties = is_array($section['properties'] ?? null) ? $section['properties'] : [];
            if (array_key_exists('new_title', $sectionUpdate)) {
                $newTitle = $this->input->normalizeSectionTitle($sectionUpdate['new_title']);
                if ($newTitle === '') {
                    throw new ToolException('A section needs a title.');
                }
                $properties['title'] = $newTitle;
                $data = is_array($section['data'] ?? null) ? $section['data'] : [];
                $data['title'] = $newTitle;
                $section['data'] = $data;
            }
            if (array_key_exists('description', $sectionUpdate)) {
                $properties['description'] = $this->input->normalizeSectionDescription($sectionUpdate['description']);
            }
            $section['properties'] = $properties;
            $sectionNodes[$sectionId] = $section;
            $sectionsUpdated[] = Cast::string($properties['title'] ?? '');
        }

        return $sectionsUpdated;
    }

    /**
     * Removes empty pages and renumbers the others.
     *
     * @param list<EditablePage> $resultPages
     * @param array<int, true> $removePageSet Numbers of the pages to remove.
     * @return array{0: list<EditablePage>, 1: list<int>} The pages left and the numbers of the pages removed.
     * @throws ToolException
     */
    public function removePages(array $resultPages, array $removePageSet): array
    {
        $pagesRemoved = [];
        foreach ($resultPages as $pageKey => $page) {
            $pageIndex = $pageKey;
            $pageNumber = $pageIndex + 1;
            if (!isset($removePageSet[$pageNumber])) {
                continue;
            }
            if (($page['children'] ?? []) !== []) {
                throw new ToolException(sprintf('Page %d still has fields; move or remove them before deleting the page.', $pageNumber));
            }
            $pagesRemoved[] = $pageNumber;
            unset($resultPages[$pageIndex]);
        }
        if ($pagesRemoved !== []) {
            $resultPages = array_values($resultPages);
            foreach ($resultPages as $pageKey => &$page) {
                $pageIndex = $pageKey;
                $page['attributes']['id'] = 'bfQuickModePage' . ($pageIndex + 1);
                $page['properties']['pageNumber'] = $pageIndex + 1;
            }
            unset($page);
        }

        return [array_values($resultPages), $pagesRemoved];
    }
}
