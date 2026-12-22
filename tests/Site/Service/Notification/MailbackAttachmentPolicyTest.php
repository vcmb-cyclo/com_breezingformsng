<?php

declare(strict_types=1);

namespace Vcmb\Component\BreezingformsNG\Tests\Site\Service\Notification;

use PHPUnit\Framework\TestCase;
use Vcmb\Component\BreezingformsNG\Site\Service\Notification\MailbackAttachmentPolicy;

final class MailbackAttachmentPolicyTest extends TestCase
{
    public function testOnlyReadableDocumentsInsideMediaAreAccepted(): void
    {
        $base = sys_get_temp_dir() . '/bfng-mailback-' . bin2hex(random_bytes(6));
        mkdir($base . '/media/.private', 0777, true);
        mkdir($base . '/media-other');
        $files = ['media/guide.pdf', 'media/code.php', 'media/code.php.pdf', 'media/.env',
            'media/noextension', 'media/.private/secret.txt', 'media-other/guide.pdf', 'configuration.php', 'outside.txt'];
        foreach ($files as $file) {
            file_put_contents($base . '/' . $file, 'non-sensitive fixture');
        }
        $link = $base . '/media/linked.txt';
        try {
            $policy = new MailbackAttachmentPolicy($base . '/media');
            self::assertSame(realpath($base . '/media/guide.pdf'), $policy->resolve($base . '/media/guide.pdf'));
            foreach (array_slice($files, 1) as $file) {
                self::assertNull($policy->resolve($base . '/' . $file), $file);
            }
            self::assertNull($policy->resolve($base . '/media/../outside.txt'));
            self::assertNull($policy->resolve($base . '/media/missing.pdf'));
            self::assertNull($policy->resolve($base . '/media'));
            self::assertNull($policy->resolve('/etc/os-release'));
            self::assertNull($policy->resolve(''));
            if (PHP_OS_FAMILY !== 'Windows') {
                symlink($base . '/outside.txt', $link);
                self::assertNull($policy->resolve($link));
            }
        } finally {
            if (is_link($link)) {
                unlink($link);
            }
            foreach ($files as $file) {
                unlink($base . '/' . $file);
            }
            rmdir($base . '/media/.private');
            rmdir($base . '/media');
            rmdir($base . '/media-other');
            rmdir($base);
        }
    }
}
