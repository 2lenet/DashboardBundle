<?php

namespace App\Widget;

use Lle\DashboardBundle\Widgets\AbstractWidget;

class TextWidget extends AbstractWidget
{
    public function render(): string
    {
        return $this->twig('widget/text.html.twig');
    }

    /**
     * Entries of Encore: ignored under AssetMapper
     */
    public function getCssTagsForPrint(): array
    {
        return ['app'];
    }

    public function getJsTagsForPrint(): array
    {
        return ['app'];
    }
}
