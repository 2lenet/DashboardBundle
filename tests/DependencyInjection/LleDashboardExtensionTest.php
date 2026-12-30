<?php

namespace Lle\Tests\DependencyInjection;

use Lle\DashboardBundle\DependencyInjection\LleDashboardExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\DependencyInjection\FrameworkExtension;
use Symfony\Component\DependencyInjection\ContainerBuilder;

class LleDashboardExtensionTest extends TestCase
{
    public function testAssetMapperServesTheAssets(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new FrameworkExtension());

        (new LleDashboardExtension())->prepend($container);

        $paths = $container->getExtensionConfig('framework')[0]['asset_mapper']['paths'];
        $this->assertSame([LleDashboardExtension::ASSETS_PACKAGE], array_values($paths));
        $this->assertFileExists(array_key_first($paths) . '/dashboard.css');
    }

    public function testNothingIsAddedWithoutTheFrameworkBundle(): void
    {
        $container = new ContainerBuilder();

        (new LleDashboardExtension())->prepend($container);

        $this->assertSame([], $container->getExtensionConfig('framework'));
    }

    /**
     * Symfony UX finds the package by the name of the Composer package, and its controllers by their path.
     */
    public function testTheAssetsAreASymfonyUxPackage(): void
    {
        $root = __DIR__ . '/../../';
        $composer = $this->readJson($root . 'composer.json');
        $package = $this->readJson($root . 'assets/package.json');

        $this->assertContains('symfony-ux', $composer['keywords']);
        $this->assertSame('@' . $composer['name'], $package['name']);
        $this->assertSame(LleDashboardExtension::ASSETS_PACKAGE, $package['name']);
        foreach ($package['symfony']['controllers'] as $controller) {
            $this->assertFileExists($root . 'assets/' . $controller['main']);
        }
    }

    private function readJson(string $file): array
    {
        return json_decode((string) file_get_contents($file), true, flags: \JSON_THROW_ON_ERROR);
    }
}
