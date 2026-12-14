<?php

namespace Lle\Tests\Widgets;

use Lle\Tests\Fixtures\PlainWidget;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\CoreExtension;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Extension\Csrf\CsrfExtension;
use Symfony\Component\Form\FormExtensionInterface;
use Symfony\Component\Form\FormFactory;
use Symfony\Component\Form\FormRegistry;
use Symfony\Component\Form\ResolvedFormTypeFactory;
use Symfony\Component\Security\Csrf\CsrfTokenManager;

class AbstractWidgetCreateFormTest extends TestCase
{
    public function testTheFormHasNoCsrfProtectionByDefault(): void
    {
        if (!class_exists(CsrfExtension::class) || !class_exists(CsrfTokenManager::class)) {
            $this->markTestSkipped('The security-csrf component is not available.');
        }

        $form = $this->widget([new CoreExtension(), new CsrfExtension(new CsrfTokenManager())])->createForm(FormType::class);

        $this->assertFalse($form->getConfig()->getOption('csrf_protection'));
    }

    public function testTheFormCanTurnTheCsrfProtectionBackOn(): void
    {
        if (!class_exists(CsrfExtension::class) || !class_exists(CsrfTokenManager::class)) {
            $this->markTestSkipped('The security-csrf component is not available.');
        }

        $widget = $this->widget([new CoreExtension(), new CsrfExtension(new CsrfTokenManager())]);
        $form = $widget->createForm(FormType::class, null, ['csrf_protection' => true]);

        $this->assertTrue($form->getConfig()->getOption('csrf_protection'));
    }

    public function testTheFormIsCreatedWithoutTheCsrfExtension(): void
    {
        $form = $this->widget([new CoreExtension()])->createForm(FormType::class);

        $this->assertSame('form_widget_', substr($form->getName(), 0, 12));
    }

    /**
     * @param list<FormExtensionInterface> $extensions
     */
    private function widget(array $extensions): PlainWidget
    {
        $registry = new FormRegistry($extensions, new ResolvedFormTypeFactory());

        $widget = new PlainWidget();
        $widget->setFormFactory(new FormFactory($registry));
        $widget->setFormRegistry($registry);

        return $widget;
    }
}
