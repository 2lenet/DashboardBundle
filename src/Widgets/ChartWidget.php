<?php

namespace Lle\DashboardBundle\Widgets;

use Lle\DashboardBundle\Form\ChartWidgetType;
use Symfony\Component\Form\FormInterface;

class ChartWidget extends AbstractWidget
{
    public function __construct(
        private iterable $chartProvider,
    ) {
    }

    public function render(): string
    {
        $chart = null;

        // a stored config is not trusted: anything but a "service-chart" string means no chart
        $config = $this->getConfig('chart', '');
        if (is_string($config) && str_contains($config, '-')) {
            [$serviceId, $chartKey] = explode('-', $config, 2);
            $provider = $this->getChartProviders()[$serviceId] ?? null;
            $chart = $provider?->getChart($chartKey);
        }

        return $this->twig('@LleDashboard/widget/chart_widget.html.twig', [
            'widget' => $this,
            'config_form' => $this->getConfigForm()->createView(),
            'chart' => $chart,
        ]);
    }

    /**
     * The form only accepts the charts the providers list.
     */
    public function getConfigForm(): FormInterface
    {
        $config = $this->getConfig('chart', '');

        return $this->createForm(ChartWidgetType::class, null, [
            'config' => is_string($config) ? $config : '',
            'chartList' => $this->getChartList(),
            'csrf_protection' => false,
        ]);
    }

    public function getName(): string
    {
        return 'widget.charts.title';
    }

    /**
     * @return array<string, string> the charts, by label, with the "service-chart" value to store
     */
    private function getChartList(): array
    {
        // Add this for a blank choice
        $chartList = ['' => ''];

        foreach ($this->getChartProviders() as $key => $provider) {
            foreach ($provider->getChartList() as $dataConf) {
                $chartList[$dataConf] = $key . '-' . $dataConf;
            }
        }

        return $chartList;
    }

    /**
     * @return array<string, \Lle\DashboardBundle\Contracts\ChartProviderInterface>
     */
    private function getChartProviders(): array
    {
        return $this->chartProvider instanceof \Traversable
            ? iterator_to_array($this->chartProvider)
            : $this->chartProvider;
    }
}
