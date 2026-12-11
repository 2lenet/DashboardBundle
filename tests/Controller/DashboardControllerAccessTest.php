<?php

namespace Lle\Tests\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Lle\DashboardBundle\Contracts\WidgetTypeInterface;
use Lle\DashboardBundle\Controller\DashboardController;
use Lle\DashboardBundle\Entity\Widget;
use Lle\DashboardBundle\Repository\WidgetRepository;
use Lle\DashboardBundle\Service\WidgetCompacterService;
use Lle\DashboardBundle\Service\WidgetProvider;
use Lle\DashboardBundle\Widgets\AbstractWidget;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Forms;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * A widget can only be read, changed or removed by the user it belongs to, only when the user is
 * granted its type, and only with the csrf token of the page.
 */
class DashboardControllerAccessTest extends TestCase
{
    private const USER_ID = 1;
    private const FOREIGN_WIDGET_ID = 7;
    private const OWN_WIDGET_ID = 8;
    private const FORM_NAME = 'form_widget_8';

    public function testAnotherUsersWidgetIsNotFoundForEveryAction(): void
    {
        $actions = [
            'remove' => fn (DashboardController $c) => $c->removeWidget($this->request(), self::FOREIGN_WIDGET_ID),
            'update' => fn (DashboardController $c) => $c->updateWidget($this->request(), self::FOREIGN_WIDGET_ID, 1, 1, 1, 1),
            'title' => fn (DashboardController $c) => $c->updateWidgetTitle($this->titleRequest('hacked'), self::FOREIGN_WIDGET_ID),
            'render' => fn (DashboardController $c) => $c->renderWidget($this->createMock(WidgetProvider::class), self::FOREIGN_WIDGET_ID),
            'print' => fn (DashboardController $c) => $c->printWidget($this->createMock(WidgetProvider::class), self::FOREIGN_WIDGET_ID),
            'reset' => fn (DashboardController $c) => $c->resetConfig($this->request(), self::FOREIGN_WIDGET_ID),
            'config' => fn (DashboardController $c) => $c->saveConfig($this->createMock(WidgetProvider::class), $this->request(), self::FOREIGN_WIDGET_ID, 'form'),
        ];

        foreach ($actions as $name => $action) {
            $em = $this->createEntityManager($this->createRepository(null));
            $em->expects(self::never())->method('remove');
            $em->expects(self::never())->method('flush');

            try {
                $action($this->createController($em, self::USER_ID));
                self::fail(sprintf('The "%s" action must not accept a widget of another user.', $name));
            } catch (NotFoundHttpException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testTheLookupIsScopedToTheCurrentUser(): void
    {
        $repository = $this->createMock(WidgetRepository::class);
        $repository->expects(self::once())
            ->method('findOneBy')
            ->with(['id' => self::FOREIGN_WIDGET_ID, 'userId' => self::USER_ID])
            ->willReturn(null);

        $this->expectException(NotFoundHttpException::class);

        $this->createController($this->createEntityManager($repository), self::USER_ID)
            ->updateWidgetTitle($this->titleRequest('hacked'), self::FOREIGN_WIDGET_ID);
    }

    public function testADefaultWidgetIsNotReachableByAUserWithoutId(): void
    {
        $repository = $this->createMock(WidgetRepository::class);
        $repository->expects(self::never())->method('findOneBy');

        $this->expectException(NotFoundHttpException::class);

        $this->createController($this->createEntityManager($repository), null)
            ->updateWidgetTitle($this->titleRequest('hacked'), self::FOREIGN_WIDGET_ID);
    }

    public function testTheOwnerCanChangeHisWidget(): void
    {
        $widget = (new Widget())->setUserId(self::USER_ID)->setTitle('before');
        $repository = $this->createRepository($widget);

        $em = $this->createEntityManager($repository);
        $em->expects(self::once())->method('flush');

        $this->createController($em, self::USER_ID)->updateWidgetTitle($this->titleRequest('after'), self::OWN_WIDGET_ID);

        self::assertSame('after', $widget->getTitle());
    }

    public function testAWidgetTypeTheUserIsNotGrantedCannotBeAdded(): void
    {
        $em = $this->createEntityManager($this->createRepository(null));
        $em->expects(self::never())->method('persist');
        $em->expects(self::never())->method('flush');

        $this->expectException(AccessDeniedException::class);

        $this->createController($em, self::USER_ID)->addWidget($this->request(), $this->createProvider(false), 'secret_widget');
    }

    public function testAnUnknownWidgetTypeCannotBeAdded(): void
    {
        $em = $this->createEntityManager($this->createRepository(null));
        $em->expects(self::never())->method('persist');

        $this->expectException(NotFoundHttpException::class);

        $this->createController($em, self::USER_ID)->addWidget($this->request(), $this->createProvider(null), 'unknown_widget');
    }

    public function testAnOwnedWidgetOfATypeTheUserIsNoLongerGrantedIsRefused(): void
    {
        $actions = [
            'render' => fn (DashboardController $c, WidgetProvider $p) => $c->renderWidget($p, self::OWN_WIDGET_ID),
            'print' => fn (DashboardController $c, WidgetProvider $p) => $c->printWidget($p, self::OWN_WIDGET_ID),
            'config' => fn (DashboardController $c, WidgetProvider $p) => $c->saveConfig($p, $this->request(), self::OWN_WIDGET_ID, 'form'),
        ];

        foreach ($actions as $name => $action) {
            $widget = (new Widget())->setUserId(self::USER_ID)->setType('secret_widget')->setConfig(['a' => 1]);
            $em = $this->createEntityManager($this->createRepository($widget));
            $em->expects(self::never())->method('flush');

            try {
                $action($this->createController($em, self::USER_ID), $this->createProvider(false));
                self::fail(sprintf('The "%s" action must refuse a widget type that is not granted.', $name));
            } catch (AccessDeniedException) {
                $this->addToAssertionCount(1);
            }

            self::assertSame(['a' => 1], $widget->getConfig());
        }
    }

    public function testEveryActionThatChangesSomethingRefusesAMissingOrWrongToken(): void
    {
        $provider = $this->createMock(WidgetProvider::class);
        $actions = [
            'add' => fn (DashboardController $c, Request $r) => $c->addWidget($r, $provider, 'a_widget'),
            'remove' => fn (DashboardController $c, Request $r) => $c->removeWidget($r, self::OWN_WIDGET_ID),
            'update' => fn (DashboardController $c, Request $r) => $c->updateWidget($r, self::OWN_WIDGET_ID, 1, 1, 1, 1),
            'title' => fn (DashboardController $c, Request $r) => $c->updateWidgetTitle($r, self::OWN_WIDGET_ID),
            'config' => fn (DashboardController $c, Request $r) => $c->saveConfig($provider, $r, self::OWN_WIDGET_ID, 'form'),
            'reset' => fn (DashboardController $c, Request $r) => $c->resetConfig($r, self::OWN_WIDGET_ID),
            'delete' => fn (DashboardController $c, Request $r) => $c->deleteMyWidgets($r),
        ];
        $requests = ['no token' => new Request(), 'wrong token' => $this->request('wrong')];

        foreach ($actions as $name => $action) {
            foreach ($requests as $case => $request) {
                $widget = (new Widget())->setUserId(self::USER_ID)->setTitle('before');
                $em = $this->createEntityManager($this->createRepository($widget));
                $em->expects(self::never())->method('persist');
                $em->expects(self::never())->method('remove');
                $em->expects(self::never())->method('flush');

                try {
                    $action($this->createController($em, self::USER_ID), $request);
                    self::fail(sprintf('The "%s" action must refuse a request with %s.', $name, $case));
                } catch (AccessDeniedException) {
                    self::assertSame('before', $widget->getTitle());
                }
            }
        }
    }

    public function testTheTokenCanAlsoBeSentInAFormField(): void
    {
        $widget = (new Widget())->setUserId(self::USER_ID)->setTitle('before');
        $repository = $this->createRepository($widget);
        $em = $this->createEntityManager($repository);

        $request = new Request([], [DashboardController::CSRF_FIELD => 'valid', 'title' => 'after']);

        $this->createController($em, self::USER_ID)->updateWidgetTitle($request, self::OWN_WIDGET_ID);

        self::assertSame('after', $widget->getTitle());
    }

    private function titleRequest(string $title): Request
    {
        $request = $this->request();
        $request->request->set('title', $title);

        return $request;
    }

    private function request(string $token = 'valid'): Request
    {
        $request = new Request();
        $request->headers->set(DashboardController::CSRF_HEADER, $token);

        return $request;
    }

    public function testAConfigThatTheWidgetFormRejectsIsNotSaved(): void
    {
        foreach ([['chart' => 'not_a_choice'], ['chart' => 'a', 'extra' => 'x'], ['chart' => ['a']]] as $posted) {
            $widget = $this->createStoredWidget();
            $em = $this->createEntityManager($this->createRepository($widget));
            $em->expects(self::never())->method('flush');

            $response = $this->createController($em, self::USER_ID)->saveConfig(
                $this->createProviderOf($this->createConfigurableWidget()),
                $this->xhrRequest([self::FORM_NAME => $posted]),
                self::OWN_WIDGET_ID,
                self::FORM_NAME,
            );

            self::assertInstanceOf(JsonResponse::class, $response);
            self::assertSame(422, $response->getStatusCode());
            self::assertSame(['chart' => 'old'], $widget->getConfig());
        }
    }

    public function testAConfigThatTheWidgetFormAcceptsIsSavedAsPosted(): void
    {
        $widget = $this->createStoredWidget();
        $em = $this->createEntityManager($this->createRepository($widget));
        $em->expects(self::once())->method('flush');

        $response = $this->createController($em, self::USER_ID)->saveConfig(
            $this->createProviderOf($this->createConfigurableWidget()),
            $this->xhrRequest([self::FORM_NAME => ['chart' => 'a', '_token' => 'stale']]),
            self::OWN_WIDGET_ID,
            self::FORM_NAME,
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['chart' => 'a'], $widget->getConfig());
    }

    public function testTheConfigOfAnotherFormIsNotSaved(): void
    {
        $em = $this->createEntityManager($this->createRepository($this->createStoredWidget()));
        $em->expects(self::never())->method('flush');

        $this->expectException(NotFoundHttpException::class);

        // ends with the id of another widget
        $this->createController($em, self::USER_ID)->saveConfig(
            $this->createProviderOf($this->createConfigurableWidget()),
            $this->xhrRequest(['form_widget_99' => ['chart' => 'a']]),
            self::OWN_WIDGET_ID,
            'form_widget_99',
        );
    }

    public function testAWidgetWithoutFormOnlyGetsItsConfigCheckedForItsShape(): void
    {
        $plain = $this->createMock(WidgetTypeInterface::class);
        $plain->method('supports')->willReturn(true);
        $postIt = ['message' => 'hello', 'nested' => ['a' => [1, 'b']]];

        $widget = $this->createStoredWidget();
        $em = $this->createEntityManager($this->createRepository($widget));
        $this->createController($em, self::USER_ID)->saveConfig(
            $this->createProviderOf($plain),
            $this->xhrRequest(['widget_form_8' => $postIt]),
            self::OWN_WIDGET_ID,
            'widget_form_8',
        );
        self::assertSame($postIt, $widget->getConfig());

        $tooDeep = ['a' => ['b' => ['c' => ['d' => 1]]]];
        $tooBig = ['message' => str_repeat('x', DashboardController::CONFIG_MAX_SIZE + 1)];
        foreach ([$tooDeep, $tooBig] as $config) {
            $widget = $this->createStoredWidget();
            $em = $this->createEntityManager($this->createRepository($widget));

            try {
                $this->createController($em, self::USER_ID)->saveConfig(
                    $this->createProviderOf($plain),
                    $this->xhrRequest(['widget_form_8' => $config]),
                    self::OWN_WIDGET_ID,
                    'widget_form_8',
                );
                self::fail('A config that is too deep or too big must be refused.');
            } catch (BadRequestHttpException) {
                self::assertSame(['chart' => 'old'], $widget->getConfig());
            }
        }
    }

    public function testTheDashboardRoutesRequireAnAuthenticatedUser(): void
    {
        $attributes = (new \ReflectionClass(DashboardController::class))->getAttributes(IsGranted::class);

        self::assertCount(1, $attributes);
        self::assertSame('IS_AUTHENTICATED', $attributes[0]->newInstance()->attribute);
    }

    public function testAWidgetOutsideOfTheGridIsRefused(): void
    {
        $outside = [[12, 0, 4, 4], [-1, 0, 4, 4], [0, -1, 4, 4], [0, 0, 0, 4], [0, 0, 13, 4], [0, 0, 4, 0], [0, 0, 4, 10001], [0, 20000, 4, 4]];

        foreach ($outside as [$x, $y, $width, $height]) {
            $em = $this->createEntityManager($this->createRepository($this->createStoredWidget()));
            $em->expects(self::never())->method('flush');

            try {
                $this->createController($em, self::USER_ID)
                    ->updateWidget($this->request(), self::OWN_WIDGET_ID, $x, $y, $width, $height);
                self::fail(sprintf('The position %d,%d and the size %dx%d must be refused.', $x, $y, $width, $height));
            } catch (BadRequestHttpException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testAWidgetInsideOfTheGridIsMoved(): void
    {
        $widget = $this->createStoredWidget();
        $em = $this->createEntityManager($this->createRepository($widget));
        $em->expects(self::once())->method('flush');

        $this->createController($em, self::USER_ID)->updateWidget($this->request(), self::OWN_WIDGET_ID, 11, 0, 1, 12);

        self::assertSame([11, 0, 1, 12], [$widget->getX(), $widget->getY(), $widget->getWidth(), $widget->getHeight()]);
    }

    public function testTheTitleIsTrimmedBoundedAndCanBeEmptied(): void
    {
        $widget = $this->createStoredWidget()->setTitle('before');
        $em = $this->createEntityManager($this->createRepository($widget));
        $controller = $this->createController($em, self::USER_ID);

        $controller->updateWidgetTitle($this->titleRequest('  after  '), self::OWN_WIDGET_ID);
        self::assertSame('after', $widget->getTitle());

        $controller->updateWidgetTitle($this->titleRequest('   '), self::OWN_WIDGET_ID);
        self::assertNull($widget->getTitle());

        $this->expectException(BadRequestHttpException::class);
        $controller->updateWidgetTitle($this->titleRequest(str_repeat('x', DashboardController::TITLE_MAX_LENGTH + 1)), self::OWN_WIDGET_ID);
    }

    private function createStoredWidget(): Widget
    {
        return (new Widget())->setId(self::OWN_WIDGET_ID)->setUserId(self::USER_ID)->setConfig(['chart' => 'old']);
    }

    /**
     * @param array<string, mixed> $post
     */
    private function xhrRequest(array $post): Request
    {
        $request = $this->request();
        $request->request->replace($post);
        $request->headers->set('X-Requested-With', 'XMLHttpRequest');

        return $request;
    }

    private function createProviderOf(WidgetTypeInterface $widgetType): WidgetProvider
    {
        $provider = $this->createMock(WidgetProvider::class);
        $provider->method('getWidgetType')->willReturn($widgetType);

        return $provider;
    }

    private function createConfigurableWidget(): AbstractWidget
    {
        $form = Forms::createFormFactory()
            ->createNamedBuilder(self::FORM_NAME, FormType::class, null, ['csrf_protection' => false])
            ->add('chart', ChoiceType::class, ['choices' => ['A' => 'a'], 'required' => false])
            ->getForm();

        return new class ($form) extends AbstractWidget {
            public function __construct(private FormInterface $form)
            {
            }

            public function supports(): bool
            {
                return true;
            }

            public function getConfigForm(): FormInterface
            {
                return $this->form;
            }
        };
    }

    private function createProvider(?bool $supports): WidgetProvider
    {
        $widgetType = null;
        if ($supports !== null) {
            $widgetType = $this->createMock(WidgetTypeInterface::class);
            $widgetType->method('supports')->willReturn($supports);
        }

        $provider = $this->createMock(WidgetProvider::class);
        $provider->method('getWidgetType')->willReturn($widgetType);

        return $provider;
    }

    private function createRepository(?Widget $widget): WidgetRepository
    {
        $repository = $this->createMock(WidgetRepository::class);
        $repository->method('findOneBy')->willReturn($widget);

        return $repository;
    }

    /**
     * @return EntityManagerInterface&\PHPUnit\Framework\MockObject\MockObject
     */
    private function createEntityManager(WidgetRepository $repository): EntityManagerInterface
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->with(Widget::class)->willReturn($repository);

        return $em;
    }

    private function createController(EntityManagerInterface $em, ?int $userId): DashboardController
    {
        $user = new class ($userId) implements UserInterface {
            public function __construct(private ?int $id)
            {
            }

            public function getId(): ?int
            {
                return $this->id;
            }

            public function getRoles(): array
            {
                return ['ROLE_USER'];
            }

            public function eraseCredentials(): void
            {
            }

            public function getUserIdentifier(): string
            {
                return 'user';
            }
        };

        $tokenStorage = new TokenStorage();
        $tokenStorage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        $tokenManager = $this->createMock(CsrfTokenManagerInterface::class);
        $tokenManager->method('isTokenValid')->willReturnCallback(
            static fn (CsrfToken $token): bool => $token->getId() === DashboardController::CSRF_TOKEN_ID
                && $token->getValue() === 'valid',
        );
        $container = new Container();
        $container->set('security.csrf.token_manager', $tokenManager);

        $controller = new DashboardController(
            $em,
            $tokenStorage,
            new WidgetCompacterService(),
            $this->createMock(CacheInterface::class),
            $this->createMock(KernelInterface::class),
        );
        $controller->setContainer($container);

        return $controller;
    }
}
