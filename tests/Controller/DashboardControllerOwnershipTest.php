<?php

namespace Lle\Tests\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Lle\DashboardBundle\Controller\DashboardController;
use Lle\DashboardBundle\Entity\Widget;
use Lle\DashboardBundle\Repository\WidgetRepository;
use Lle\DashboardBundle\Service\WidgetCompacterService;
use Lle\DashboardBundle\Service\WidgetProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * A widget can only be read, changed or removed by the user it belongs to.
 */
class DashboardControllerOwnershipTest extends TestCase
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
