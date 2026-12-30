<?php

namespace App;

use Lle\DashboardBundle\Contracts\ChartProviderInterface;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\UX\Chartjs\Model\Chart;

#[AsTaggedItem('kpi')]
class ChartProvider implements ChartProviderInterface
{
    public function getChart(string $confKey): Chart
    {
        return (new Chart(Chart::TYPE_BAR))->setData([
            'labels' => ['January', 'February'],
            'datasets' => [['label' => $confKey, 'data' => [3, 5]]],
        ]);
    }

    public function getChartList(): array
    {
        return ['SALES'];
    }
}
