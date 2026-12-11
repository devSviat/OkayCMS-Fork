<?php

namespace Core;

use Okay\Core\Adapters\Resize\AbstractResize;
use Okay\Core\Adapters\Resize\AdapterManager;
use Okay\Core\Config;
use Okay\Core\Database;
use Okay\Core\EntityFactory;
use Okay\Core\Image;
use Okay\Core\QueryFactory;
use Okay\Core\Request;
use Okay\Core\Response;
use Okay\Core\Settings;
use PHPUnit\Framework\TestCase;
use WebPConvert\WebPConvert;

/**
 * WebP-копію нарізки робить GD. Без явного вибору webp-convert перебирає
 * cwebp, vips, imagick, ImageMagick, ffmpeg тощо — тобто результат залежить
 * від того, що випадково встановлено в образі.
 */
class ImageWebpTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        if (!function_exists('imagewebp')) {
            $this->markTestSkipped('GD без підтримки WebP');
        }

        $this->root = sys_get_temp_dir() . '/okay-webp-' . bin2hex(random_bytes(6));
        mkdir($this->root . '/orig', 0777, true);
        mkdir($this->root . '/resized', 0777, true);
        mkdir($this->root . '/expected', 0777, true);

        $img = imagecreatetruecolor(400, 300);
        for ($x = 0; $x < 400; $x++) {
            imageline($img, $x, 0, 399 - $x, 299, imagecolorallocate($img, $x % 256, (2 * $x) % 256, 255 - $x % 256));
        }
        imagejpeg($img, $this->root . '/orig/pic.jpg', 90);
    }

    protected function tearDown(): void
    {
        if (isset($this->root)) {
            foreach (['orig', 'resized', 'expected'] as $dir) {
                array_map('unlink', glob($this->root . '/' . $dir . '/*') ?: []);
                @rmdir($this->root . '/' . $dir);
            }
            @rmdir($this->root);
        }

        parent::tearDown();
    }

    public function testWebpCopyIsEncodedByGd(): void
    {
        $result = $this->image()->resize('pic.100x100.jpg.webp', ['100x100'], 'orig/', 'resized/');

        $this->assertSame($this->root . '/resized/pic.100x100.jpg.webp', $result);

        $expected = $this->root . '/expected/pic.webp';
        WebPConvert::convert($this->root . '/resized/pic.100x100.jpg', $expected, ['converters' => ['gd']]);

        $this->assertSame(md5_file($expected), md5_file($result));
    }

    private function image(): Image
    {
        $settings = $this->createStub(Settings::class);
        $settings->method('get')->willReturnCallback(static fn ($name) => $name === 'support_webp' ? 1 : null);

        $config = $this->createStub(Config::class);
        $config->method('get')->willReturn('orig/');

        $adapterManager = $this->createStub(AdapterManager::class);
        // Адаптер тут не предмет перевірки, тож простий GD без Gregwar і його deprecation.
        $adapterManager->method('getAdapter')->willReturn(new class extends AbstractResize {
            public function resize($srcFile, $dstFile, $maxW, $maxH, $setWatermark = false, $crop_params = [])
            {
                return imagejpeg(imagescale(imagecreatefromjpeg($srcFile), $maxW), $dstFile, 80);
            }
        });

        $request = new class extends Request {
            public function __construct()
            {
            }
        };

        $database = new class extends Database {
            public function __construct()
            {
            }

            public function __destruct()
            {
            }
        };

        return new Image(
            $settings,
            $config,
            $adapterManager,
            $request,
            $this->createStub(Response::class),
            $this->createStub(QueryFactory::class),
            $database,
            $this->createStub(EntityFactory::class),
            $this->root . '/'
        );
    }
}
