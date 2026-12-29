<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2024-2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Site\Service\Callback;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\ParameterType;
use Joomla\Database\DatabaseInterface;
use Joomla\Filesystem\File;
use Joomla\Input\Input;
use Vcmb\Component\BreezingformsNG\Site\Service\Upload\TemporaryUploadDirectory;
use Vcmb\Component\BreezingformsNG\Site\Service\Upload\FlashChunkAssembler;
use Vcmb\Component\BreezingformsNG\Site\Service\Upload\FlashUploadSizeValidator;
use Vcmb\Component\BreezingformsNG\Site\Service\Upload\UploadDirectoryProtection;
use Vcmb\Component\BreezingformsNG\Site\Service\Upload\UploadExtensionPolicy;
use Vcmb\Component\BreezingformsNG\Administrator\Helper\Cast;

/**
 * Chunked upload endpoint of the file fields (flashUpload=1). A stored chunk, or a removed file, is
 * acknowledged by the X-BreezingForms-Upload header: an answer without it means nothing was done.
 */
final class FlashUploadCallback
{
    private ?FlashChunkAssembler $chunkAssemblerService = null;

    public function __construct(
        private readonly CMSApplication $application,
        private readonly DatabaseInterface $database,
        private readonly FlashUploadSizeValidator $uploadSizeValidator,
    ) {
    }

    public function handle(): void
    {
        $db = $this->database;

        if (ob_get_level() > 0) {
            ob_end_clean();
        }
        // Responses are displayed as plain text by the uploader, never as HTML.
        $this->application->setHeader('Content-Type', 'text/plain; charset=utf-8', true);
        $this->application->sendHeaders();
        $input = $this->application->getInput();
        $uploadedFile = (array) $input->files->get('Filedata', [], 'array');
        $removal = $input->getInt('remove', 0) === 1;
        if (is_numeric($input->getString('form', '')) && ($uploadedFile !== [] || $removal) && $this->isUploadTarget($input)) {
            $formId = $input->getInt('form', -1);
            $itemName = $input->getString('itemName', '');
            $query = $db->createQuery()
            ->select(['form.id', 'form.name', 'form.bf_mode', 'form.published', 'form.catid', 'form.access', 'form.acl_rules', 'form.template_code_processed', 'form.template_code', 'element.data2'])
            ->from($db->quoteName('#__facileforms_forms', 'form'))
            ->from($db->quoteName('#__facileforms_elements', 'element'))
            ->where('form.id = :formId')
            ->where('form.published = 1')
            ->where('element.name = :itemName')
            ->where('element.form = :formId2')
            ->bind(':formId', $formId, ParameterType::INTEGER)
            ->bind(':itemName', $itemName, ParameterType::STRING)
            ->bind(':formId2', $formId, ParameterType::INTEGER);
            $db->setQuery($query);
            $objectList = $db->loadObjectList();
            $formIdCount = count($objectList);
            if ($formIdCount > 0) {
                \Vcmb\Component\BreezingformsNG\Site\Service\Security\FrontendMode::check(
                    $this->application,
                    new \Vcmb\Component\BreezingformsNG\Site\Service\Security\FormAccess($db),
                    $objectList[0],
                    '',
                    $input->getString('bfFlashUploadTicket', '')
                );
                (new \Vcmb\Component\BreezingformsNG\Site\Service\Security\FormAccess($db))
                    ->requireAction($objectList[0], $this->application->getIdentity(), \Vcmb\Component\BreezingformsNG\Site\Service\Security\FormAccess::UPLOAD);
                $name = \bf_sanitizeFilename($input->getString('name', 'unknown'));
                $allowedExtensions = array_values(array_filter(
                    explode(',', strtolower(str_replace(' ', '', trim((string) $objectList[0]->data2)))),
                    static fn(string $extension): bool => $extension !== ''
                ));
                if (!$removal && !(new UploadExtensionPolicy())->isAccepted($name, $allowedExtensions)) {
                    echo Text::sprintf(
                        'COM_BREEZINGFORMSNG_UPLOAD_EXTENSION_NOT_ALLOWED_DETAIL',
                        basename(str_replace('\\', '/', $input->getString('name', 'unknown'))),
                        $allowedExtensions !== []
                        ? implode(', ', $allowedExtensions)
                        : Text::_('COM_BREEZINGFORMSNG_UPLOAD_EXTENSION_EXECUTABLE_FILES')
                    );
                    $this->application->close();
                }

                $tempFile = Cast::string($uploadedFile['tmp_name'] ?? '');
                $temporaryUploads = new TemporaryUploadDirectory(Cast::string($this->application->get('tmp_path')));
                $targetPath = $temporaryUploads->path();
                if ($temporaryUploads->ensure()) {
                    UploadDirectoryProtection::ensureWithinWebRoot($targetPath, JPATH_SITE);
                    $secureTicket = $this->application->getSession()->get('secure_ticket', '');
                    if ($secureTicket == '') {
                        $secureTicket = bin2hex(random_bytes(16));
                        $this->application->getSession()->set('secure_ticket', $secureTicket);
                    }

                    // plupload sends the chunk number, not a byte offset: derive the offset from the announced chunk size.
                    $offset = $input->getInt('offset', -1);
                    if ($offset < 0) {
                        $offset = max(0, $input->getInt('chunk', 0)) * FlashUploadSizeValidator::CHUNK_BYTES;
                    }

                    $suffix = '_' . Cast::string($input->getString('itemName', '')) . '_' . Cast::string($input->getString('bfFlashUploadTicket', '')) . '_' . Cast::string($secureTicket);
                    $targetFile = str_replace('//', '/', $targetPath) . 'chunks/' . $offset . '_' . $name . $suffix . '_chunktmp';
                    $finaltargetFile = str_replace('//', '/', $targetPath) . $name . $suffix . '_flashtmp';

                    if ($removal) {
                        // The visitor took the file back: it must not join the submission.
                        if (!is_file($finaltargetFile) || File::delete($finaltargetFile)) {
                            $this->acknowledge();
                        }
                        $this->application->close();
                    }

                    $dataObject = json_decode(bf_b64dec($objectList[0]->template_code), true);
                    $dataObject = \is_array($dataObject) ? $dataObject : [];
                    $limit = $this->uploadSizeValidator->limitFor($dataObject, $itemName);

                    if (!File::upload($tempFile, $targetFile)) {
                        echo Text::_('COM_BREEZINGFORMSNG_PROCESS_UPLOADFAILED');
                    } else {
                        // The cumulative size and the offset are checked before the chunk is appended; a rejection deletes the partial file.
                        $status = $this->chunkAssembler()->appendAt($targetFile, $finaltargetFile, $targetPath, $offset, $limit['maxBytes']);

                        if ($status === FlashChunkAssembler::TOO_LARGE) {
                            $label = $limit['label'] !== '' ? $limit['label'] : $itemName;
                            echo htmlspecialchars(Cast::string($label), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . ': ' . Text::sprintf(
                                'COM_BREEZINGFORMSNG_UPLOAD_FILE_TOO_LARGE_DETAIL',
                                basename(str_replace('\\', '/', $input->getString('name', 'unknown'))),
                                (string) $limit['maxBytes']
                            );
                            $this->application->close();
                        } elseif ($status !== FlashChunkAssembler::OK) {
                            echo Text::_('COM_BREEZINGFORMSNG_PROCESS_UPLOADFAILED');
                            $this->application->close();
                        }

                        File::delete($targetFile);
                        $this->acknowledge();
                    }
                } else {
                    echo Text::_('COM_BREEZINGFORMSNG_PROCESS_UPLOADFAILED');
                }
            } else {
                echo Text::_('JERROR_AN_ERROR_HAS_OCCURRED');
            }
        }
        $this->application->close();
    }

    /**
     * The ticket and the element name go into file names: the ticket must be
     * one the form renderer issued to this session (32 hex digits), the
     * element name must hold no path.
     */
    private function isUploadTarget(Input $input): bool
    {
        $ticket = $input->getString('bfFlashUploadTicket', '');
        $tickets = (array) $this->application->getSession()->get('bfFlashUploadTickets', []);

        return preg_match('/^[0-9a-f]{32}$/', $ticket) === 1
            && array_key_exists($ticket, $tickets)
            && preg_match('#[/\\\\\x00]|\.\.#', $input->getString('itemName', '')) !== 1;
    }

    private function acknowledge(): void
    {
        $this->application->setHeader('X-BreezingForms-Upload', 'ok', true);
        $this->application->sendHeaders();
    }

    private function chunkAssembler(): FlashChunkAssembler
    {
        return $this->chunkAssemblerService ??= new FlashChunkAssembler();
    }
}
