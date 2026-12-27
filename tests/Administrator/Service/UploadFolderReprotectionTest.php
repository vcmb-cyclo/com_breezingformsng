<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator\Service;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Administrator\Service\UploadFolderReprotection;

#[RunTestsInSeparateProcesses]
final class UploadFolderReprotectionTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        if (!class_exists(\Joomla\Filesystem\File::class)) {
            eval('namespace Joomla\\Filesystem; class File {'
                . 'public static function write($path, $content) {'
                . 'return file_put_contents($path, $content) !== false; }'
                . '}');
        }

        $this->root = sys_get_temp_dir() . '/bfng-reprotect-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/site/media/sent', 0700, true);
        mkdir($this->root . '/site/media/kept', 0700, true);
        file_put_contents($this->root . '/site/media/kept/.htaccess', 'administrator rules');
        mkdir($this->root . '/outside', 0700, true);
    }

    protected function tearDown(): void
    {
        $this->delete($this->root);
    }

    public function testExistingFoldersGetTheGuardFilesAndASecondRunChangesNothing(): void
    {
        $site = $this->root . '/site';
        $destinations = ['{mospath}/media/sent', $site . '/media/kept', $site . '/media/sent/', '{mospath}/media/{ff_name}', 'relative/path', ''];

        $result = UploadFolderReprotection::protect($destinations, $site);

        self::assertSame(['protected' => 2, 'tokenized' => 1], $result);
        self::assertFileExists($site . '/media/sent/.htaccess');
        self::assertFileExists($site . '/media/sent/index.html');
        self::assertSame('administrator rules', file_get_contents($site . '/media/kept/.htaccess'));
        self::assertSame($result, UploadFolderReprotection::protect($destinations, $site));
    }

    public function testTheSiteRootAndFoldersOutsideItAreLeftAlone(): void
    {
        $site = $this->root . '/site';

        UploadFolderReprotection::protect(['{mospath}', $site, $this->root . '/outside', $site . '/missing'], $site);

        self::assertFileDoesNotExist($site . '/.htaccess');
        self::assertFileDoesNotExist($this->root . '/outside/.htaccess');
        self::assertDirectoryDoesNotExist($site . '/missing');
    }

    public function testAFileMaskNamesTheFilesNotTheFolder(): void
    {
        $site = $this->root . '/site';

        UploadFolderReprotection::protect(['{mospath}/media/sent/{filemask:name}'], $site);

        self::assertFileExists($site . '/media/sent/.htaccess');
    }

    public function testTheConfiguredUploadsFolderStandsForItsToken(): void
    {
        $site = $this->root . '/site';
        mkdir($site . '/media/configured', 0700, true);

        $result = UploadFolderReprotection::protect(
            ['{ff_uploads}', '{ff_uploads}/{ff_name}'],
            $site,
            '{mospath}/media/configured'
        );

        self::assertSame(['protected' => 1, 'tokenized' => 1], $result);
        self::assertFileExists($site . '/media/configured/.htaccess');
    }

    public function testTheUploadsTokenIsLeftAloneWithoutAConfiguredFolder(): void
    {
        $site = $this->root . '/site';

        self::assertSame(['protected' => 0, 'tokenized' => 1], UploadFolderReprotection::protect(['{ff_uploads}'], $site));
    }

    public function testAPrefixedFileMaskStillNamesOnlyTheFiles(): void
    {
        $site = $this->root . '/site';
        mkdir($site . '/documents', 0700, true);

        UploadFolderReprotection::protect(['{mospath}/documents/recu_{filemask:_filename}'], $site);

        self::assertFileExists($site . '/documents/.htaccess');
    }

    private function delete(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            foreach (scandir($path) ?: [] as $entry) {
                if ($entry !== '.' && $entry !== '..') {
                    $this->delete($path . '/' . $entry);
                }
            }
            rmdir($path);

            return;
        }

        if (file_exists($path)) {
            unlink($path);
        }
    }
}
