<?php

namespace App\Widget;

use Lle\DashboardBundle\Widgets\AbstractWidget;

class SecretWidget extends AbstractWidget
{
    public function render(): string
    {
        return 'SECRET';
    }
}
