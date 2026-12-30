<?php

namespace Lle\DashboardBundle\DependencyInjection;

use Lle\DashboardBundle\Contracts\ChartProviderInterface;
use Lle\DashboardBundle\Contracts\StaticWidgetProviderInterface;
use Lle\DashboardBundle\Contracts\WidgetTypeInterface;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader;

/**
 * This is the class that loads and manages your bundle configuration.
 *
 * To learn more see {@link http://symfony.com/doc/current/cookbook/bundles/extension.html}
 */
class LleDashboardExtension extends Extension implements PrependExtensionInterface
{
    /**
     * Name of the Symfony UX package of the bundle (assets/package.json): the Stimulus controllers and dashboard.css.
     */
    public const string ASSETS_PACKAGE = '@2lenet/dashboard2-bundle';

    /**
     * Under AssetMapper, assets/dist is served as @2lenet/dashboard2-bundle. Under Webpack Encore, the project declares
     * the package in its package.json.
     */
    public function prepend(ContainerBuilder $container): void
    {
        if (!interface_exists(AssetMapperInterface::class) || !$container->hasExtension('framework')) {
            return;
        }

        $container->prependExtensionConfig('framework', [
            'asset_mapper' => [
                'paths' => [
                    \dirname(__DIR__, 2) . '/assets/dist' => self::ASSETS_PACKAGE,
                ],
            ],
        ]);
    }

    /**
     * {@inheritdoc}
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        $configuration = new Configuration();
        $config = $this->processConfiguration($configuration, $configs);

        $loader = new Loader\YamlFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));
        $loader->load('services.yaml');

        $container->registerForAutoconfiguration(WidgetTypeInterface::class)
            ->addTag('lle_dashboard.widget');
        $container->registerForAutoconfiguration(ChartProviderInterface::class)
            ->addTag('lle_dashboard.chart_provider');

        $providerId = $config['static_widget_provider'];
        if ($providerId !== null && StaticWidgetProviderInterface::class !== $providerId) {
            $container->setAlias(StaticWidgetProviderInterface::class, $providerId)->setPublic(true);
        }
    }
}
