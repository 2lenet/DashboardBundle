<?php

namespace Lle\DashboardBundle\Service;

use Lle\DashboardBundle\Contracts\WidgetTypeInterface;

class WidgetProvider
{
    /** @var array<string, WidgetTypeInterface> */
    protected array $widgetTypes = [];

    /**
     * @param iterable<WidgetTypeInterface> $widgetTypes
     */
    public function __construct(iterable $widgetTypes)
    {
        foreach ($widgetTypes as $widgetType) {
            if ($widgetType->getType()) {
                $this->widgetTypes[$widgetType->getType()] = $widgetType;
            }
        }
    }

    /**
     * @return array<string, WidgetTypeInterface>
     */
    public function getWidgetTypes(): array
    {
        return $this->widgetTypes;
    }

    public function getWidgetType(string $widgetType): ?WidgetTypeInterface
    {
        return isset($this->widgetTypes[$widgetType]) ? clone $this->widgetTypes[$widgetType] : null;
    }
}
