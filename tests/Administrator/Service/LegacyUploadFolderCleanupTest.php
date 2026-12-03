<?php

/**
 * @package BreezingFormsNG
 * @copyright Copyright (C) 2026 by XDA+GIL
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Administrator\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Administrator\Service\LegacyUploadFolderCleanup;

final class LegacyUploadFolderCleanupTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/bfng-legacy-uploads-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/uploads/chunks', 0700, true);
    }

    protected function tearDown(): void
    {
        $this->delete($this->root);
    }

    public function testOnlyTheFragmentsAreRemovedAndASecondRunChangesNothing(): void
    {
        $uploads = $this->root . '/uploads';
        mkdir($uploads . '/kept');
        $this->write('uploads/index.html', '<html><body></body></html>');
        $this->write('uploads/1_a.pdf_x_y_z_flashtmp', 'fragment');
        $this->write('uploads/chunks/0_a.pdf_chunktmp', 'fragment');
        $this->write('uploads/photo.jpg', 'a file of the site');
        $this->write('uploads/kept/report.pdf', 'another one');
        $this->write('uploads/kept/2_b_flashtmp', 'fragment');
        $this->write('uploads/flashtmp.txt', 'not a fragment');

        self::assertSame(['removed' => 3, 'kept' => true, 'failed' => []], LegacyUploadFolderCleanup::clean($uploads));
        self::assertFileExists($uploads . '/photo.jpg');
        self::assertFileExists($uploads . '/kept/report.pdf');
        self::assertFileExists($uploads . '/flashtmp.txt');
        self::assertFileExists($uploads . '/index.html');
        self::assertDirectoryDoesNotExist($uploads . '/chunks');

        self::assertSame(['removed' => 0, 'kept' => true, 'failed' => []], LegacyUploadFolderCleanup::clean($uploads));
        self::assertFileExists($uploads . '/photo.jpg');
    }

    public function testAFolderHoldingNothingElseGoes(): void
    {
        $uploads = $this->root . '/uploads';
        $this->write('uploads/index.html', '<!DOCTYPE html><title></title>');
        $this->write('uploads/chunks/0_a_chunktmp', 'fragment');

        self::assertSame(['removed' => 1, 'kept' => false, 'failed' => []], LegacyUploadFolderCleanup::clean($uploads));
        self::assertDirectoryDoesNotExist($uploads);
        self::assertSame(['removed' => 0, 'kept' => false, 'failed' => []], LegacyUploadFolderCleanup::clean($uploads));
    }

    public function testAPageWithContentIsAFileOfTheSite(): void
    {
        $this->write('uploads/index.html', '<html><body>Welcome</body></html>');

        self::assertTrue(LegacyUploadFolderCleanup::clean($this->root . '/uploads')['kept']);
        self::assertFileExists($this->root . '/uploads/index.html');
    }

    public function testAnUnreadableNonEmptyPageIsNotTreatedAsBlank(): void
    {
        $index = $this->root . '/uploads/index.html';
        $contents = '<html><body>Site page</body></html>';
        $this->write('uploads/index.html', $contents);

        if (!chmod($index, 0200) || is_readable($index)) {
            chmod($index, 0600);
            self::markTestSkipped('This runtime cannot make a file unreadable by its current user.');
        }

        try {
            $result = LegacyUploadFolderCleanup::clean($this->root . '/uploads');
        } finally {
            chmod($index, 0600);
        }

        self::assertTrue($result['kept']);
        self::assertFileExists($index);
        self::assertSame($contents, file_get_contents($index));
    }

    /** @return iterable<string, array{string}> */
    public static function pagesOfTheSite(): iterable
    {
        yield 'redirection' => ['<meta http-equiv="refresh" content="0;url=/">'];
        yield 'image' => ['<html><body><img src="logo.png"></body></html>'];
        yield 'script on the body' => ['<html><body onload="location=\'/\'"></body></html>'];
        yield 'code' => ['<?php require "page.php"; ?>'];
        yield 'title' => ['<!DOCTYPE html><title>Private</title>'];
    }

    #[DataProvider('pagesOfTheSite')]
    public function testASmallPageOfTheSiteStays(string $contents): void
    {
        $this->write('uploads/index.html', $contents);

        self::assertTrue(LegacyUploadFolderCleanup::clean($this->root . '/uploads')['kept']);
        self::assertStringEqualsFile($this->root . '/uploads/index.html', $contents);
    }

    public function testTheBlankPagesOfEarlierReleasesAreRecognised(): void
    {
        $uploads = $this->root . '/uploads';
        $this->write('uploads/index.html', "<!doctype html><title></title>\n");
        $this->write('uploads/chunks/index.html', '<html><body bgcolor="#FFFFFF"></body></html>');

        self::assertFalse(LegacyUploadFolderCleanup::clean($uploads)['kept']);
    }

    public function testOnlyAManifestListingTheFolderAmongTheSiteFilesCounts(): void
    {
        $this->write('manifest.xml', '<extension><files folder="site"><folder>src</folder></files>'
            . '<administration><files><folder>uploads</folder></files></administration></extension>');
        $this->write('config.xml', '<config><files><folder>uploads</folder></files></config>');

        self::assertFalse(LegacyUploadFolderCleanup::isListedByInstalledManifest($this->root));

        $this->write('old.xml', '<extension><files folder="components/com_breezingformsng">'
            . '<folder>uploads</folder></files></extension>');

        self::assertTrue(LegacyUploadFolderCleanup::isListedByInstalledManifest($this->root));
    }

    public function testAFolderSetAsideComesBackWithItsFiles(): void
    {
        $uploads = $this->root . '/uploads';
        $aside = $this->root . '/aside';
        $this->write('uploads/photo.jpg', 'a file of the site');

        self::assertTrue(LegacyUploadFolderCleanup::setAside($uploads, $aside));
        self::assertDirectoryDoesNotExist($uploads);
        self::assertTrue(LegacyUploadFolderCleanup::restore($uploads, $aside));
        self::assertStringEqualsFile($uploads . '/photo.jpg', 'a file of the site');
        self::assertTrue(LegacyUploadFolderCleanup::restore($uploads, $aside));
    }

    public function testNothingIsOverwrittenWhenBothFoldersExist(): void
    {
        $uploads = $this->root . '/uploads';
        $aside = $this->root . '/aside';
        mkdir($aside);
        $this->write('aside/earlier.txt', 'left by an earlier update');
        $this->write('uploads/photo.jpg', 'a file of the site');

        self::assertFalse(LegacyUploadFolderCleanup::setAside($uploads, $aside));
        self::assertFalse(LegacyUploadFolderCleanup::restore($uploads, $aside));
        self::assertFileExists($uploads . '/photo.jpg');
        self::assertFileExists($aside . '/earlier.txt');
    }

    public function testLinksAreNeverFollowed(): void
    {
        mkdir($this->root . '/elsewhere');
        $this->write('elsewhere/3_c_flashtmp', 'outside the folder');
        symlink($this->root . '/elsewhere', $this->root . '/uploads/link');
        symlink($this->root . '/elsewhere', $this->root . '/linked-uploads');

        self::assertSame(0, LegacyUploadFolderCleanup::clean($this->root . '/uploads')['removed']);
        self::assertSame(0, LegacyUploadFolderCleanup::clean($this->root . '/linked-uploads')['removed']);
        self::assertFileExists($this->root . '/elsewhere/3_c_flashtmp');
        self::assertTrue(is_link($this->root . '/uploads/link'));
    }

    public function testAFragmentThatCannotBeRemovedIsReported(): void
    {
        if (\function_exists('posix_geteuid') && posix_geteuid() === 0) {
            self::markTestSkipped('The superuser removes files from a read-only folder.');
        }

        $this->write('uploads/chunks/0_a_chunktmp', 'fragment');
        chmod($this->root . '/uploads/chunks', 0500);

        $result = LegacyUploadFolderCleanup::clean($this->root . '/uploads');

        chmod($this->root . '/uploads/chunks', 0700);
        self::assertSame([$this->root . '/uploads/chunks/0_a_chunktmp'], $result['failed']);
        self::assertTrue($result['kept']);
    }

    private function write(string $path, string $content): void
    {
        file_put_contents($this->root . '/' . $path, $content);
    }

    private function delete(string $path): void
    {
        if (!is_link($path) && is_dir($path)) {
            foreach (array_diff((array) scandir($path), ['.', '..']) as $entry) {
                $this->delete($path . '/' . $entry);
            }

            rmdir($path);

            return;
        }

        unlink($path);
    }
}
