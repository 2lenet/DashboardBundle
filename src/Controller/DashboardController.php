<?php

namespace Lle\DashboardBundle\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Lle\DashboardBundle\Contracts\WidgetTypeInterface;
use Lle\DashboardBundle\Entity\Widget;
use Lle\DashboardBundle\Service\WidgetCompacterService;
use Lle\DashboardBundle\Service\WidgetProvider;
use Lle\DashboardBundle\Widgets\AbstractWidget;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

#[IsGranted('IS_AUTHENTICATED')]
class DashboardController extends AbstractController
{
    /**
     * Id of the token protecting every action that changes something. The javascript sends it in
     * the X-CSRF-Token header, a plain html form in the _dashboard_token field.
     */
    public const string CSRF_TOKEN_ID = 'lle_dashboard';
    public const string CSRF_HEADER = 'X-CSRF-Token';
    public const string CSRF_FIELD = '_dashboard_token';

    // limits of a config without a form to validate it
    public const int CONFIG_MAX_DEPTH = 3;
    public const int CONFIG_MAX_SIZE = 65536;

    // limits of the position and the size of a widget (the grid has 12 columns), and of a title
    public const int LAYOUT_MAX_COLUMNS = 12;
    public const int LAYOUT_MAX_ROWS = 10000;
    public const int TITLE_MAX_LENGTH = 255;

    public function __construct(
        private EntityManagerInterface $em,
        private TokenStorageInterface $tokenStorage,
        private WidgetCompacterService $widgetCompacter,
        protected CacheInterface $cache,
        protected KernelInterface $kernel,
        #[Autowire(param: 'lle_dashboard.admin_role')]
        protected string $adminRole = 'ROLE_SUPER_ADMIN',
    ) {
    }

    #[Route('/dashboard/add_widget/{type}', name: 'add_widget', options: ['expose' => true], methods: ['POST'])]
    public function addWidget(Request $request, WidgetProvider $provider, string $type): Response
    {
        $this->denyUnlessValidCsrfToken($request);

        $widgetType = $this->getGrantedWidgetType($provider, $type);

        /** @var UserInterface $user */
        $user = $this->getUser();
        $userId = method_exists($user, 'getId') ? $user->getId() : null;

        $widget = new Widget();
        $widget->importConfig($widgetType);
        $widget->setUserId($userId);

        // We just put the new widget under the existing ones
        $bottomWidget = $this->em->getRepository(Widget::class)->getBottomWidget($userId);
        if ($bottomWidget) {
            $widget->setY($bottomWidget->getY() + $bottomWidget->getHeight());
        }

        $this->em->persist($widget);
        $this->em->flush();

        return $this->forward(self::class . '::renderWidget', ['id' => $widget->getId()]);
    }

    #[Route('/dashboard/remove_widget/{id}', name: 'remove_widget', requirements: ['id' => '\d+'], options: ['expose' => true], methods: ['POST'])]
    public function removeWidget(Request $request, int $id): JsonResponse
    {
        $this->denyUnlessValidCsrfToken($request);

        $widget = $this->getOwnedWidget($id);
        $this->em->remove($widget);

        /** @var UserInterface $user */
        $user = $this->getUser();

        $widgets = $this->em->getRepository(Widget::class)->getWidgetsOrderedByY($user);
        $this->widgetCompacter->compactY($widgets);

        $this->em->flush();

        return new JsonResponse(true);
    }

    #[Route('/dashboard/update_widget/{id}/{x}/{y}/{width}/{height}', name: 'update_widget', requirements: ['id' => '\d+', 'x' => '\d+', 'y' => '\d+', 'width' => '\d+', 'height' => '\d+'], options: ['expose' => true], methods: ['POST'])]
    public function updateWidget(Request $request, int $id, ?int $x, ?int $y, ?int $width, ?int $height): JsonResponse
    {
        $this->denyUnlessValidCsrfToken($request);

        if (
            $x === null || $x < 0 || $x >= self::LAYOUT_MAX_COLUMNS
            || $width === null || $x + $width > self::LAYOUT_MAX_COLUMNS
            || $y === null || $y < 0 || $y > self::LAYOUT_MAX_ROWS
            || $width === null || $width < 1 || $width > self::LAYOUT_MAX_COLUMNS
            || $height === null || $height < 1 || $height > self::LAYOUT_MAX_ROWS
        ) {
            throw new BadRequestHttpException('The position or the size of the widget is out of the grid.');
        }

        $widget = $this->getOwnedWidget($id);
        $widget
            ->setX($x)
            ->setY($y)
            ->setWidth($width)
            ->setHeight($height);

        $this->em->flush();

        return new JsonResponse(true);
    }

    #[Route('/dashboard/update_title/{id}', name: 'update_title', requirements: ['id' => '\d+'], options: ['expose' => true], methods: ['POST'])]
    public function updateWidgetTitle(Request $request, int $id): JsonResponse
    {
        $this->denyUnlessValidCsrfToken($request);

        // an empty title gives back the default one
        $title = trim($request->request->getString('title'));
        if (mb_strlen($title) > self::TITLE_MAX_LENGTH) {
            throw new BadRequestHttpException('The title is too long.');
        }

        $widget = $this->getOwnedWidget($id);
        $widget->setTitle($title !== '' ? $title : null);
        $this->em->flush();

        return new JsonResponse(true);
    }

    #[Route('/dashboard/render_widget/{id}', name: 'render_widget', requirements: ['id' => '\d+'], options: ['expose' => true])]
    public function renderWidget(WidgetProvider $provider, int $id): Response
    {
        $widget = $this->getOwnedWidget($id);

        $widgetType = $this->getGrantedWidgetType($provider, (string)$widget->getType(), $widget);

        return new Response($this->getWidgetContent($widgetType));
    }

    #[Route('/dashboard/widget_save_config/{id}/{form}', name: 'widget_save_config', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function saveConfig(WidgetProvider $provider, Request $request, int $id, string $form): Response
    {
        $this->denyUnlessValidCsrfToken($request);

        $widget = $this->getOwnedWidget($id);
        $widgetType = $this->getGrantedWidgetType($provider, (string)$widget->getType(), $widget);

        // the name of a form created by a widget always ends with the id of the widget
        if (!str_ends_with($form, '_' . $widget->getId())) {
            throw $this->createNotFoundException(sprintf('The form "%s" is not a form of the widget.', $form));
        }

        /** @var array<string, mixed>|null $config */
        $config = $request->request->has($form) ? $request->request->all($form) : null;

        $configForm = $widgetType instanceof AbstractWidget ? $widgetType->getConfigForm() : null;
        if ($configForm) {
            if ($configForm->getName() !== $form) {
                throw $this->createNotFoundException(sprintf('The form "%s" is not the form of the widget.', $form));
            }

            // the config is stored as it was posted, the form only says whether it is acceptable
            // the token of the form (if the form has one) is not part of the config
            unset($config[$configForm->getConfig()->getOption('csrf_field_name', '_token')]);
            $configForm->submit($config ?? []);
            // the validator is what reports the fields the form does not know: do not depend on it
            if ($configForm->getExtraData()) {
                $configForm->addError(new FormError('This form should not contain extra fields.'));
            }
            if (!$configForm->isValid()) {
                return $this->createInvalidConfigResponse($request, $configForm);
            }
        }

        if ($config !== null && !$this->isStorableConfig($config)) {
            throw new BadRequestHttpException('The widget config is too deep or too big.');
        }

        $widget->setConfig($config);
        $this->em->flush();

        if ($request->isXmlHttpRequest()) {
            return new JsonResponse("OK");
        }

        return $this->redirectToRoute("homepage");
    }

    /**
     * Reset config and title of widget.
     */
    #[Route('/dashboard/widget_reset_config/{id}', name: 'widget_reset_config', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function resetConfig(Request $request, int $id): Response
    {
        $this->denyUnlessValidCsrfToken($request);

        $widget = $this->getOwnedWidget($id);
        $widget->setTitle(null);
        $widget->setConfig(null);
        $this->em->flush();

        return $this->redirectToRoute("homepage");
    }

    /**
     * Delete current user's widgets.
     */
    #[Route('/dashboard/delete_my_widgets', name: 'delete_my_widgets', methods: ['POST'])]
    public function deleteMyWidgets(Request $request): Response
    {
        $this->denyUnlessValidCsrfToken($request);

        $user = $this->getUser();

        if ($user && method_exists($user, 'getId')) {
            $this->em->getRepository(Widget::class)->deleteMyWidgets($user->getId());
        }

        return $this->redirectToRoute("homepage");
    }

    #[Route('/', name: 'homepage', methods: ['GET'])]
    public function dashboard(WidgetProvider $provider): Response
    {
        $widgets = [];
        $widgetTypes = $provider->getWidgetTypes();

        $user = $this->getUser();
        if ($user) {
            // l'utilisateur n'a pas de widgets, on met ceux par défaut.
            $widgets = $provider->getMyWidgets();
            if (!$widgets && method_exists($user, 'getId')) {
                $provider->setDefaultWidgetsForUser($user->getId());
                $widgets = $provider->getMyWidgets();
            }
        }

        $widgetsView = [];
        /** @var AbstractWidget $widget */
        foreach ($widgets as $widget) {
            if ($widget->supports()) {
                if ($widget->supportsAjax()) {
                    $widgetsView[] = $this->renderView("@LleDashboard/widget/empty_widget.html.twig", [
                        "widget" => $widget,
                    ]);
                } else {
                    $widgetsView[] = $this->getWidgetContent($widget);
                }
            }
        }

        return $this->render("@LleDashboard/dashboard/dashboard.html.twig", array(
            "widgets_data" => $widgetsView,
            "widgets" => $widgets,
            "widget_types" => $widgetTypes,
            "is_admin" => $this->isGranted($this->adminRole),
        ));
    }

    /**
     * Sets the current user's dashboard as default dashboard
     */
    #[Route('/dashboard/admin/default', methods: ['POST'])]
    public function setMyDashboardAsDefault(Request $request): Response
    {
        $this->denyAccessUnlessGranted($this->adminRole);
        $this->denyUnlessValidCsrfToken($request);

        $user = $this->getUser();

        if ($user && method_exists($user, 'getId')) {
            $repo = $this->em->getRepository(Widget::class);

            // all or nothing: a failure between the two queries would leave no default dashboard
            $this->em->wrapInTransaction(static function () use ($repo, $user): void {
                $repo->deleteDefaultDashboard()->getQuery()->execute();
                $repo->setDashboardAsDefault($user->getId())->getQuery()->execute();
            });
        }

        return $this->redirectToRoute("homepage");
    }

    /**
     * Delete all dashboards (not the default one)
     */
    #[Route('/dashboard/admin/reset-all', methods: ['POST'])]
    public function deleteAllUserDashboards(Request $request): Response
    {
        $this->denyAccessUnlessGranted($this->adminRole);
        $this->denyUnlessValidCsrfToken($request);

        $repo = $this->em->getRepository(Widget::class);

        $repo->deleteAllUserDashboards()->getQuery()->execute();

        return $this->redirectToRoute("homepage");
    }

    #[Route('/dashboard/print_widget/{id}', name: 'print_widget', requirements: ['id' => '\d+'], options: ['expose' => true])]
    public function printWidget(WidgetProvider $provider, int $id): Response
    {
        $widget = $this->getOwnedWidget($id);

        $widgetType = $this->getGrantedWidgetType($provider, (string)$widget->getType(), $widget);
        $widgetContent = $widgetType->render();

        $crawler = new Crawler($widgetContent);
        $htmlContent = $crawler->filter('#widget_body_' . $widget->getId())->first()->html();

        return $this->render($widgetType->getTemplateForPrint(), [
            'title' => $widget->getTitle() ?? $widgetType->getName(),
            'html' => $htmlContent,
            'data' => $widgetType->getDataForPrint(),
            'cssTags' => $widgetType->getCssTagsForPrint(),
            'jsTags' => $widgetType->getJsTagsForPrint(),
        ]);
    }

    /**
     * Without a form to validate it, the config is only checked for its shape: scalars in a few
     * levels of arrays, in a reasonable size.
     */
    protected function isStorableConfig(mixed $value, int $depth = 0): bool
    {
        if ($depth === 0) {
            // invalid UTF-8 cannot be stored as json either
            $json = json_encode($value);
            if ($json === false || strlen($json) > self::CONFIG_MAX_SIZE) {
                return false;
            }
        }

        if (is_array($value)) {
            if ($depth >= self::CONFIG_MAX_DEPTH) {
                return false;
            }

            foreach ($value as $item) {
                if (!$this->isStorableConfig($item, $depth + 1)) {
                    return false;
                }
            }

            return true;
        }

        return $value === null || is_scalar($value);
    }

    protected function createInvalidConfigResponse(Request $request, FormInterface $form): Response
    {
        $errors = [];
        foreach ($form->getErrors(true) as $error) {
            $errors[] = $error->getMessage();
        }

        if ($request->isXmlHttpRequest()) {
            return new JsonResponse(['errors' => $errors], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        foreach ($errors as $error) {
            $this->addFlash('danger', $error);
        }

        return $this->redirectToRoute("homepage");
    }

    protected function denyUnlessValidCsrfToken(Request $request): void
    {
        $token = $request->headers->get(self::CSRF_HEADER) ?? $request->request->get(self::CSRF_FIELD);

        if (!is_string($token) || !$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $token)) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
    }

    /**
     * Loads a widget of the current user. A widget of someone else, a default widget (no user)
     * and an unknown id are all answered with a 404, so that ids cannot be probed.
     */
    protected function getOwnedWidget(int $id): Widget
    {
        $user = $this->getUser();
        $userId = $user !== null && method_exists($user, 'getId') ? $user->getId() : null;

        $widget = $userId === null
            ? null
            : $this->em->getRepository(Widget::class)->findOneBy(['id' => $id, 'userId' => $userId]);

        if (!$widget instanceof Widget) {
            throw $this->createNotFoundException(sprintf('There is no widget "%d".', $id));
        }

        return $widget;
    }

    /**
     * Returns the widget type, or fails when it does not exist (404) or when the current user
     * is not granted it (403): the menu hides such widgets, but the routes must refuse them too.
     * The widget is the stored one when there is one, because supports() may depend on its params.
     */
    protected function getGrantedWidgetType(
        WidgetProvider $provider,
        string $type,
        ?Widget $widget = null,
    ): WidgetTypeInterface {
        $widgetType = $provider->getWidgetType($type);
        if (!$widgetType) {
            throw $this->createNotFoundException(sprintf('There is no widget type "%s".', $type));
        }

        if ($widget) {
            $widgetType->setParams($widget);
        }

        if (!$widgetType->supports()) {
            throw $this->createAccessDeniedException(sprintf('The widget type "%s" is not granted.', $type));
        }

        return $widgetType;
    }

    protected function getUser(): ?UserInterface
    {
        if ($this->tokenStorage->getToken() && is_object($this->tokenStorage->getToken()->getUser())) {
            return $this->tokenStorage->getToken()->getUser();
        }

        return null;
    }

    protected function serializeWidget(WidgetTypeInterface $widget): array
    {
        return [
            "id" => $widget->getId(),
            "x" => $widget->getX(),
            "y" => $widget->getY(),
            "w" => $widget->getWidth(),
            "h" => $widget->getHeight(),
            "content" => $widget->render(),
        ];
    }

    protected function getWidgetContent(?WidgetTypeInterface $widgetType): string
    {
        $content = "";
        if ($widgetType) {
            if ($widgetType->getCacheTimeout() && !$this->kernel->isDebug()) {
                $uniqueKey = "widget_cache_" . $widgetType->getCacheKey();
                $content = $this->cache->get($uniqueKey, function (ItemInterface $item) use ($widgetType) {
                    $item->expiresAfter($widgetType->getCacheTimeout());

                    return (string)$widgetType->render();
                });
            } else {
                $content = $widgetType->render();
            }
        }

        return (string)$content;
    }
}
