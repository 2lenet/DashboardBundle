<?php

namespace Lle\Tests\Widgets;

use Lle\Tests\Fixtures\PlainWidget;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\User\InMemoryUser;

class AbstractWidgetCacheKeyTest extends TestCase
{
    private string $locale;

    protected function setUp(): void
    {
        $this->locale = class_exists(\Locale::class) ? \Locale::getDefault() : '';
    }

    protected function tearDown(): void
    {
        if (class_exists(\Locale::class)) {
            \Locale::setDefault($this->locale);
        }
    }

    public function testTheCacheKeyDiffersForTwoUsers(): void
    {
        $this->assertNotSame($this->keyFor('alice'), $this->keyFor('bob'));
    }

    public function testTheCacheKeyIsStableForTheSameUser(): void
    {
        $this->assertSame($this->keyFor('alice'), $this->keyFor('alice'));
    }

    public function testTheCacheKeyDiffersForTwoLanguages(): void
    {
        if (!class_exists(\Locale::class)) {
            $this->markTestSkipped('The intl extension is not available.');
        }

        \Locale::setDefault('fr_FR');
        $french = $this->keyFor('alice');
        \Locale::setDefault('en_GB');

        $this->assertNotSame($french, $this->keyFor('alice'));
    }

    private function keyFor(string $userIdentifier): string
    {
        $security = $this->createMock(Security::class);
        $security->method('getUser')->willReturn(new InMemoryUser($userIdentifier, null));

        $widget = new PlainWidget();
        $widget->setSecurity($security);

        return $widget->getCacheKey();
    }
}
