<?php

namespace App\Widget;

use Lle\DashboardBundle\Widgets\AbstractWidget;

class BrokenWidget extends AbstractWidget
{
    public function render(): string
    {
        throw new \RuntimeException('This widget always fails.');
    }
}
