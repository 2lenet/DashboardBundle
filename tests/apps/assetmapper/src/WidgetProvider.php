<?php

namespace App;

use App\Widget\BrokenWidget;
use App\Widget\FilterWidget;
use App\Widget\InlineChartWidget;
use App\Widget\SecretWidget;
use App\Widget\TextWidget;
use Lle\DashboardBundle\Contracts\StaticTabProviderInterface;
use Lle\DashboardBundle\Contracts\WidgetTypeInterface;
use Lle\DashboardBundle\Dto\StaticTab;
use Lle\DashboardBundle\Widgets\ChartWidget;

class WidgetProvider implements StaticTabProviderInterface
{
    /** @var array<string, WidgetTypeInterface> */
    private array $widgets;

    public function __construct(
        TextWidget $text,
        FilterWidget $filter,
        SecretWidget $secret,
        BrokenWidget $broken,
        ChartWidget $chart,
        InlineChartWidget $inlineChart,
    ) {
        $text->setConfig(['title' => 'Text <b>']);
        $filter->setConfig(['title' => 'Filter', 'level' => 1]);
        $chart->setConfig(['title' => 'Chart', 'chart' => 'kpi-SALES']);
        $this->widgets = [
            'text' => $text,
            'filter' => $filter,
            'secret' => $secret,
            'broken' => $broken,
            'chart' => $chart,
            'inline-chart' => $inlineChart,
        ];
    }

    public function getMyWidgets(): array
    {
        return $this->widgets;
    }

    public function getWidget(string $staticIndex): ?WidgetTypeInterface
    {
        return $this->widgets[$staticIndex] ?? null;
    }

    public function getTabs(): array
    {
        return [
            new StaticTab('activity', 'Activity', ['text', 'filter', 'secret', 'broken']),
            new StaticTab('charts', 'Charts', ['chart', 'inline-chart']),
        ];
    }
}
