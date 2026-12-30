<?php

namespace Lle\Tests\Templates;

use Lle\Tests\Fixtures\PlainWidget;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Loader\ChainLoader;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;

class BaseWidgetTemplateTest extends TestCase
{
    private const string BASE = '@LleDashboard/widget/base_widget.html.twig';

    /**
     * The widgets of the applications override these blocks: none can disappear.
     */
    #[DataProvider('provideBlocks')]
    public function testTheBlockCanBeOverridden(string $block): void
    {
        $html = $this->render(sprintf('{%% block %s %%}overridden{%% endblock %%}', $block), new PlainWidget());

        $this->assertStringContainsString('overridden', $html);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideBlocks(): iterable
    {
        $blocks = [
            'widget_class',
            'card_header',
            'widget_title',
            'widget_buttons',
            'card_body',
            'widget_body',
            'widget_config',
            'card_footer',
        ];

        foreach ($blocks as $block) {
            yield $block => [$block];
        }
    }

    public function testTheTitleIsAnEscapedText(): void
    {
        $widget = new PlainWidget();
        $widget->setConfig(['title' => 'Planned <b>today</b>']);

        $html = $this->render('', $widget);

        $this->assertStringContainsString('Planned &lt;b&gt;today&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<input', $html);
    }

    public function testTheNameReplacesAMissingTitle(): void
    {
        $this->assertStringContainsString('PlainWidget', $this->render('', new PlainWidget()));
    }

    private function render(string $blocks, PlainWidget $widget): string
    {
        $files = new FilesystemLoader();
        $files->addPath(__DIR__ . '/../../src/Resources/views', 'LleDashboard');
        $twig = new Environment(new ChainLoader([
            new ArrayLoader(['widget.html.twig' => sprintf("{%% extends '%s' %%}%s", self::BASE, $blocks)]),
            $files,
        ]), ['strict_variables' => true]);
        $twig->addFilter(new TwigFilter('trans', static fn (string $message): string => $message));

        return $twig->render('widget.html.twig', ['widget' => $widget]);
    }
}
