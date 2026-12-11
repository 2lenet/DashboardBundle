<?php

namespace Lle\Tests\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Lle\DashboardBundle\Contracts\WidgetTypeInterface;
use Lle\DashboardBundle\Controller\DashboardController;
use Lle\DashboardBundle\Entity\Widget;
use Lle\DashboardBundle\Repository\WidgetRepository;
use Lle\DashboardBundle\Service\WidgetCompacterService;
use Lle\DashboardBundle\Service\WidgetProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * A widget can only be read, changed or removed by the user it belongs to,
 * and only when the user is granted its type.
 */
class DashboardControllerAccessTest extends TestCase
{
    private const USER_ID = 1;
    private const FOREIGN_WIDGET_ID = 7;
    private const OWN_WIDGET_ID = 8;

    public function testAnotherUsersWidgetIsNotFoundForEveryAction(): void
    {
        $actions = [
            'remove' => fn (DashboardController $c) => $c->removeWidget(self::FOREIGN_WIDGET_ID),
            'update' => fn (DashboardController $c) => $c->updateWidget(self::FOREIGN_WIDGET_ID, 1, 1, 1, 1),
            'title' => fn (DashboardController $c) => $c->updateWidgetTitle(self::FOREIGN_WIDGET_ID, 'hacked'),
            'render' => fn (DashboardController $c) => $c->renderWidget($this->createMock(WidgetProvider::class), self::FOREIGN_WIDGET_ID),
            'print' => fn (DashboardController $c) => $c->printWidget($this->createMock(WidgetProvider::class), self::FOREIGN_WIDGET_ID),
            'reset' => fn (DashboardController $c) => $c->resetConfig(self::FOREIGN_WIDGET_ID),
            'config' => fn (DashboardController $c) => $c->saveConfig($this->createMock(WidgetProvider::class), new Request(), self::FOREIGN_WIDGET_ID, 'form'),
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
            ->updateWidgetTitle(self::FOREIGN_WIDGET_ID, 'hacked');
    }

    public function testADefaultWidgetIsNotReachableByAUserWithoutId(): void
    {
        $repository = $this->createMock(WidgetRepository::class);
        $repository->expects(self::never())->method('findOneBy');

        $this->expectException(NotFoundHttpException::class);

        $this->createController($this->createEntityManager($repository), null)
            ->updateWidgetTitle(self::FOREIGN_WIDGET_ID, 'hacked');
    }

    public function testTheOwnerCanChangeHisWidget(): void
    {
        $widget = (new Widget())->setUserId(self::USER_ID)->setTitle('before');
        $repository = $this->createRepository($widget);

        $em = $this->createEntityManager($repository);
        $em->expects(self::once())->method('flush');

        $this->createController($em, self::USER_ID)->updateWidgetTitle(self::OWN_WIDGET_ID, 'after');

        self::assertSame('after', $widget->getTitle());
    }

    public function testAWidgetTypeTheUserIsNotGrantedCannotBeAdded(): void
    {
        $em = $this->createEntityManager($this->createRepository(null));
        $em->expects(self::never())->method('persist');
        $em->expects(self::never())->method('flush');

        $this->expectException(AccessDeniedHttpException::class);

        $this->createController($em, self::USER_ID)->addWidget($this->createProvider(false), 'secret_widget');
    }

    public function testAnUnknownWidgetTypeCannotBeAdded(): void
    {
        $em = $this->createEntityManager($this->createRepository(null));
        $em->expects(self::never())->method('persist');

        $this->expectException(NotFoundHttpException::class);

        $this->createController($em, self::USER_ID)->addWidget($this->createProvider(null), 'unknown_widget');
    }

    public function testAnOwnedWidgetOfATypeTheUserIsNoLongerGrantedIsRefused(): void
    {
        $actions = [
            'render' => fn (DashboardController $c, WidgetProvider $p) => $c->renderWidget($p, self::OWN_WIDGET_ID),
            'print' => fn (DashboardController $c, WidgetProvider $p) => $c->printWidget($p, self::OWN_WIDGET_ID),
            'config' => fn (DashboardController $c, WidgetProvider $p) => $c->saveConfig($p, new Request(), self::OWN_WIDGET_ID, 'form'),
        ];

        foreach ($actions as $name => $action) {
            $widget = (new Widget())->setUserId(self::USER_ID)->setType('secret_widget')->setConfig(['a' => 1]);
            $em = $this->createEntityManager($this->createRepository($widget));
            $em->expects(self::never())->method('flush');

            try {
                $action($this->createController($em, self::USER_ID), $this->createProvider(false));
                self::fail(sprintf('The "%s" action must refuse a widget type that is not granted.', $name));
            } catch (AccessDeniedHttpException) {
                $this->addToAssertionCount(1);
            }

            self::assertSame(['a' => 1], $widget->getConfig());
        }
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

        return new DashboardController(
            $em,
            $tokenStorage,
            new WidgetCompacterService(),
            $this->createMock(CacheInterface::class),
            $this->createMock(KernelInterface::class),
        );
    }
}
