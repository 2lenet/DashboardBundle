<?php

namespace Lle\DashboardBundle\DependencyInjection;

use Lle\DashboardBundle\Contracts\ChartProviderInterface;
use Lle\DashboardBundle\Contracts\StaticWidgetProviderInterface;
use Lle\DashboardBundle\Contracts\WidgetTypeInterface;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader;

/**
 * This is the class that loads and manages your bundle configuration.
 *
 * To learn more see {@link http://symfony.com/doc/current/cookbook/bundles/extension.html}
 */
class LleDashboardExtension extends Extension
{
    /**
     * {@inheritdoc}
     */
    public function load(array $configs, ContainerBuilder $container): void
    {
        $configuration = new Configuration();
        $config = $this->processConfiguration($configuration, $configs);

        $container->setParameter('lle_dashboard.admin_role', $config['admin_role']);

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
