<?php

namespace Lle\Tests\Controller;

use Lle\DashboardBundle\Controller\StaticDashboardController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Attribute\Route;

class StaticDashboardControllerRouteTest extends TestCase
{
    /**
     * The applications link to "homepage": it must keep displaying the dashboard.
     */
    #[DataProvider('provideRoutes')]
    public function testTheRouteDisplaysTheDashboard(string $name, string $path): void
    {
        $paths = [];
        $method = new \ReflectionMethod(StaticDashboardController::class, 'staticDashboard');
        foreach ($method->getAttributes(Route::class) as $attribute) {
            $arguments = $attribute->getArguments();
            $paths[$arguments['name']] = $arguments[0];
        }

        $this->assertSame($path, $paths[$name] ?? null);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function provideRoutes(): iterable
    {
        yield 'home page' => ['homepage', '/'];
        yield 'dashboard' => ['static_dashboard', '/dashboard/static'];
    }
}
