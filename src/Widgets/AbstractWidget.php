<?php

namespace Lle\DashboardBundle\Widgets;

use Lle\DashboardBundle\Contracts\WidgetTypeInterface;
use Lle\DashboardBundle\Entity\Widget;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormRegistryInterface;
use Symfony\Component\Form\FormTypeInterface;
use Symfony\Contracts\Service\Attribute\Required;
use Twig\Environment;

abstract class AbstractWidget implements WidgetTypeInterface
{
    protected ?int $id = 0;

    // x position
    protected ?int $x = 0;

    // y position
    protected ?int $y = 0;

    // widget width
    protected ?int $width = 4;

    // widget height
    protected ?int $height = 5;

    // json config
    protected ?array $config = null;

    // widget title
    protected ?string $title = null;

    protected Security $security;

    protected Environment $twig;

    protected FormFactoryInterface $formFactory;
    protected ?FormRegistryInterface $formRegistry = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(?int $id): self
    {
        $this->id = $id;

        return $this;
    }

    /**
     * @inheritdoc
     */
    public function getWidth(): ?int
    {
        return $this->width;
    }

    /**
     * @inheritdoc
     */
    public function getHeight(): ?int
    {
        return $this->height;
    }

    /**
     * @inheritdoc
     */
    public function getX(): ?int
    {
        return $this->x;
    }

    /**
     * @inheritdoc
     */
    public function getY(): ?int
    {
        return $this->y;
    }

    /**
     * @inheritdoc
     */
    public function render(): string
    {
        return "You should implement the render method in " . get_class($this);
    }

    public function renderStatic(): string
    {
        return $this->render();
    }

    public function getStaticCssClass(): string
    {
        $colMd = min($this->getWidth() ?? 4, 12);

        return 'col-12 col-md-' . $colMd;
    }

    /**
     * @inheritdoc
     */
    public function getType(): string
    {
        return str_replace("\\", "_", get_class($this)) . "_widget";
    }

    /**
     * @inheritdoc
     */
    public function getName(): string
    {
        return get_class($this);
    }

    /**
     * Returns the configuration, can be a specific key or the entire configuration
     * @param $key the name of the configuration field
     * @param $default default value when the key doesn't exist
     */
    public function getConfig(mixed $key = null, mixed $default = null): mixed
    {
        if ($key) {
            return $this->config[$key] ?? $default;
        }

        return $this->config;
    }

    /**
     * @inheritdoc
     */
    public function getTitle(): ?string
    {
        return $this->title;
    }

    /**
     * @inheritdoc
     */
    public function setParams(Widget $widget): self
    {
        $this->id = $widget->getId();
        $this->x = $widget->getX();
        $this->y = $widget->getY();
        $this->width = $widget->getWidth();
        $this->height = $widget->getHeight();
        $this->config = $widget->getConfig();
        $this->title = $widget->getTitle();

        return $this;
    }
    public function setConfig(array $config): self
    {
        $this->config = $config;
        $this->title = $config["title"] ?? null;

        return $this;
    }

    public function __toString(): string
    {
        return $this->getName() . "(" . $this->getType() . ")";
    }

    /**
     * The form that configures the widget, if it has one: when it returns a form, the config posted
     * by the dashboard is submitted to it and only saved when it is valid.
     *
     * The form must be the one displayed in the widget (same name: createForm() names it after the
     * widget id) and be created with createForm(), which disables the csrf protection of the form: the request is
     * already protected by the token of the dashboard (and the html of a widget can be cached). A widget that returns null has its config checked for its
     * shape only (scalars, 3 levels of arrays, 64 KB).
     */
    public function getConfigForm(): ?FormInterface
    {
        return null;
    }

    /**
     * Static dashboard only. No data_class: the form's array data is merged into the widget config.
     *
     * @return class-string<FormTypeInterface<mixed>>|null
     */
    public function getConfigFormType(): ?string
    {
        return null;
    }

    public function getConfigFormOptions(): array
    {
        return [];
    }

    /**
     * @inheritdoc
     */
    public function supports(): bool
    {
        $role = $this->getRole();

        return $this->security->isGranted($role);
    }

    /**
     * @inheritdoc
     */
    public function supportsAjax(): bool
    {
        return true;
    }

    /**
     * @inheritdoc
     */
    public function getCacheKey(): string
    {
        /** @var non-empty-string $uniqueKey */
        // the user and the language are part of the key: the same widget does not look the same for everyone
        $uniqueKey = json_encode([
            $this->config,
            $this->width,
            $this->height,
            $this->title,
            $this->x,
            $this->y,
            $this->security->getUser()?->getUserIdentifier(),
            class_exists(\Locale::class) ? \Locale::getDefault() : null,
        ]);

        return $this->getId() . "_" . md5($uniqueKey);
    }

    /**
     * @inheritdoc
     */
    public function getCacheTimeout(): int
    {
        return 300;
    }

    /**
     * Helper functions
     */
    public function createForm(string $type, mixed $data = null, array $options = []): FormInterface
    {
        // say thank you to PHPStan
        /** @var class-string<FormTypeInterface<mixed>> $type */

        // no csrf token in the form by default: the html of a widget can be cached, and the requests
        // are protected by the token of the dashboard
        // the option only exists with the csrf extension of the form component (csrf disabled in the
        // application, or no security-csrf: it does not)
        if (!isset($options['csrf_protection']) && $this->isCsrfProtectionDefined($type)) {
            $options['csrf_protection'] = false;
        }

        return $this->formFactory->createNamed("form_widget_" . $this->getId(), $type, $data, $options);
    }

    private function isCsrfProtectionDefined(string $type): bool
    {
        /** @var class-string<FormTypeInterface<mixed>> $type */
        return $this->formRegistry?->getType($type)->getOptionsResolver()->isDefined('csrf_protection') ?? true;
    }

    public function twig(string $template, array $context = []): string
    {
        return $this->twig->render($template, array_merge(
            [
                "widget" => $this,
            ],
            $context
        ));
    }

    /**
     * Services injection
     */

    #[Required]
    public function setSecurity(Security $security): self
    {
        $this->security = $security;

        return $this;
    }

    #[Required]
    public function setTwig(Environment $twig): self
    {
        $this->twig = $twig;

        return $this;
    }

    #[Required]
    public function setFormRegistry(FormRegistryInterface $formRegistry): self
    {
        $this->formRegistry = $formRegistry;

        return $this;
    }

    #[Required]
    public function setFormFactory(FormFactoryInterface $formFactory): self
    {
        $this->formFactory = $formFactory;

        return $this;
    }

    #[Required]
    public function getRole(): string
    {
        $widgetName = (new \ReflectionClass($this))->getShortName();
        /** @var string $widgetName */
        $widgetName = preg_replace("/(?<!\ )[A-Z]/", "_$0", $widgetName);
        $widgetName = strtoupper($widgetName);
        $role = "ROLE_DASHBOARD" . $widgetName;

        return $role;
    }

    public function isStaticPrintable(): bool
    {
        return true;
    }

    public function getTemplateForPrint(): string
    {
        return '@LleDashboard/widget/print_widget.html.twig';
    }

    public function getDataForPrint(): array
    {
        return [];
    }

    public function getCssTagsForPrint(): array
    {
        return [];
    }

    public function getJsTagsForPrint(): array
    {
        return [];
    }
}
