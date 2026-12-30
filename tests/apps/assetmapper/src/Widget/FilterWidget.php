<?php

namespace App\Widget;

use Lle\DashboardBundle\Widgets\AbstractWidget;

class FilterWidget extends AbstractWidget
{
    public function render(): string
    {
        return $this->twig('widget/filter.html.twig');
    }

    public function getConfigFormType(): string
    {
        return FilterWidgetType::class;
    }
}
