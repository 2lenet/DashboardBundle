<?php

namespace Lle\Tests\Services;

use Lle\DashboardBundle\Service\WidgetProvider;
use Lle\Tests\Fixtures\PlainWidget;
use PHPUnit\Framework\TestCase;

class WidgetProviderTest extends TestCase
{
    public function testTheWidgetsAreListedByType(): void
    {
        $widget = new PlainWidget();

        $this->assertSame([$widget->getType() => $widget], (new WidgetProvider([$widget]))->getWidgetTypes());
    }

    public function testAnApplicationCanHaveNoWidget(): void
    {
        $this->assertSame([], (new WidgetProvider([]))->getWidgetTypes());
    }

    public function testAWidgetIsReturnedAsACopy(): void
    {
        $widget = new PlainWidget();
        $provider = new WidgetProvider([$widget]);

        $copy = $provider->getWidgetType($widget->getType());

        $this->assertInstanceOf(PlainWidget::class, $copy);
        $this->assertNotSame($widget, $copy);
        $this->assertNull($provider->getWidgetType('unknown'));
    }
}
