<?php

namespace App\Widget;

use Lle\DashboardBundle\Widgets\AbstractWidget;

class InlineChartWidget extends AbstractWidget
{
    public function render(): string
    {
        return $this->twig('widget/inline_chart.html.twig');
    }
}
