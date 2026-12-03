<?php

namespace Tests\Unit\EventSubscriber;

use App\Entity\Activity\Activity;
use App\Entity\Activity\PriceOption;
use App\Entity\Activity\Registration;
use App\Entity\Activity\WaitlistSpot;
use App\Entity\Security\LocalAccount;
use App\Event\RegistrationAddedEvent;
use App\Event\RegistrationOfferedEvent;
use App\Event\RegistrationRemovedEvent;
use App\EventSubscriber\WaitlistSubscriber;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\MockObject\MockObject;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Mailer\MailerInterface;

/**
 * Class WaitlistSubscriberTest.
 *
 * @covers \App\EventSubscriber\WaitlistSubscriber
 */
final class WaitlistSubscriberTest extends KernelTestCase
{
    private WaitlistSubscriber $waitlistSubscriber;
    private EntityManagerInterface&MockObject $em;
    private EventDispatcherInterface&MockObject $dispatcher;
    private MailerInterface&MockObject $mailer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->em = self::createMock(EntityManagerInterface::class);
        $this->dispatcher = self::createMock(EventDispatcherInterface::class);
        $this->mailer = self::createMock(MailerInterface::class);

        $this->waitlistSubscriber = new WaitlistSubscriber($this->em, $this->dispatcher, $this->mailer);
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        unset($this->em);
        unset($this->dispatcher);
        unset($this->mailer);

        unset($this->waitlistSubscriber);
    }

    public function testGetSubscribedEvents(): void
    {
        // extract all method names
        $handlers = [];
        foreach (WaitlistSubscriber::getSubscribedEvents() as $value) {
            if (is_string($value)) {
                $handlers[] = $value;
            } elseif (is_string($value[0])) {
                $handlers[] = $value[0];
            } else {
                foreach ($value as $nested) {
                    assert(is_array($nested));
                    $handlers[] = $nested[0];
                }
            }
        }

        // check if all methods exist
        foreach ($handlers as $handler) {
            self::assertTrue(method_exists($this->waitlistSubscriber, $handler), "Method $handler does not exist");
        }
    }

    public function testRemoveWaitlistSpots(): void
    {
        $person = new LocalAccount();
        $activity = $this->activity('+1 day', '+2 days');
        $optionA = $this->option($activity);
        $optionB = $this->option($activity);
        $registration = (new Registration())->setPerson($person)->setOption($optionA)->setActivity($activity);

        $spotA = new WaitlistSpot($person, $optionA);
        $spotB = new WaitlistSpot($person, $optionB);

        // The spots for all options of the activity are removed
        $repository = $this->createMock(EntityRepository::class);
        $repository->expects(self::once())
            ->method('findBy')
            ->with(['option' => [$optionA, $optionB], 'person' => $person])
            ->willReturn([$spotA, $spotB]);
        $this->em->method('getRepository')->with(WaitlistSpot::class)->willReturn($repository);

        $removed = [];
        $this->em->expects(self::exactly(2))
            ->method('remove')
            ->willReturnCallback(function (object $spot) use (&$removed): void {
                $removed[] = $spot;
            });

        $this->waitlistSubscriber->removeWaitlistSpots(new RegistrationAddedEvent($registration));

        self::assertSame([$spotA, $spotB], $removed);
    }

    public function testCheckWaitlistBeforeDeadlineAddsFirstFromWaitlist(): void
    {
        $activity = $this->activity('+1 day', '+2 days');
        $option = $this->option($activity);
        $first = new LocalAccount();
        $option->getWaitlist()->add(new WaitlistSpot($first, $option));
        $option->getWaitlist()->add(new WaitlistSpot(new LocalAccount(), $option));

        $dispatched = null;
        $this->dispatcher->expects(self::once())
            ->method('dispatch')
            ->willReturnCallback(function (object $event) use (&$dispatched): object {
                $dispatched = $event;

                return $event;
            });

        $registration = (new Registration())->setOption($option)->setActivity($activity);
        $this->waitlistSubscriber->checkWaitlist(new RegistrationRemovedEvent($registration));

        self::assertInstanceOf(RegistrationAddedEvent::class, $dispatched);
        self::assertTrue($dispatched->generated);
        $added = $dispatched->getRegistration();
        self::assertSame($first, $added->getPerson());
        self::assertSame($option, $added->getOption());
        self::assertSame($activity, $added->getActivity());
    }

    public function testCheckWaitlistAfterDeadlineDoesNothing(): void
    {
        $activity = $this->activity('-1 day', '+1 day');
        $option = $this->option($activity);
        $option->getWaitlist()->add(new WaitlistSpot(new LocalAccount(), $option));

        $this->dispatcher->expects(self::never())->method('dispatch');

        $registration = (new Registration())->setOption($option)->setActivity($activity);
        $this->waitlistSubscriber->checkWaitlist(new RegistrationRemovedEvent($registration));
    }

    public function testNotifyWaitlist(): void
    {
        $activity = $this->activity('-1 day', '+1 day');
        $activity->setName('Borrel');
        $option = $this->option($activity);

        // Named accounts, to ensure the mail is addressed to the email address instead of the name
        $personA = (new LocalAccount())->setEmail('a@kiwi.nl')->setName('Person A');
        $personB = (new LocalAccount())->setEmail('b@kiwi.nl')->setName('Person B');
        $option->getWaitlist()->add(new WaitlistSpot($personA, $option));
        $option->getWaitlist()->add(new WaitlistSpot($personB, $option));

        /** @var TemplatedEmail[] $sent */
        $sent = [];
        $this->mailer->expects(self::exactly(2))
            ->method('send')
            ->willReturnCallback(function (TemplatedEmail $email) use (&$sent): void {
                $sent[] = $email;
            });

        $registration = (new Registration())->setOption($option)->setActivity($activity);
        $this->waitlistSubscriber->notifyWaitlist(new RegistrationOfferedEvent($registration));

        self::assertCount(2, $sent);
        foreach ([$personA, $personB] as $i => $person) {
            self::assertSame('Er is een ticket aangeboden voor Borrel', $sent[$i]->getSubject());
            self::assertSame('email/waitlist_notify.html.twig', $sent[$i]->getHtmlTemplate());
            self::assertSame($option, $sent[$i]->getContext()['option']);
            self::assertSame($person, $sent[$i]->getContext()['person']);
            self::assertSame($person->getEmail(), $sent[$i]->getTo()[0]->getAddress());
        }
    }

    private function activity(string $deadline, string $start): Activity
    {
        return (new Activity())
            ->setDeadline(new \DateTime($deadline))
            ->setStart(new \DateTime($start))
        ;
    }

    private function option(Activity $activity): PriceOption
    {
        $option = new PriceOption();
        $activity->addOption($option);

        return $option;
    }
}
