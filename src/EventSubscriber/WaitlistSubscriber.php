<?php

namespace App\EventSubscriber;

use App\Entity\Activity\Registration;
use App\Entity\Activity\WaitlistSpot;
use App\Entity\Security\LocalAccount;
use App\Event\RegistrationAddedEvent;
use App\Event\RegistrationOfferedEvent;
use App\Event\RegistrationRemovedEvent;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Mailer\MailerInterface;

class WaitlistSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private EntityManagerInterface $em,
        private EventDispatcherInterface $dispatcher,
        private MailerInterface $mailer,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // return the subscribed events, their methods and priorities
        return [
            RegistrationAddedEvent::class => [
                ['removeWaitlistSpots', 10],
            ],
            RegistrationRemovedEvent::class => [
                ['checkWaitlist', 10],
            ],
            RegistrationOfferedEvent::class => [
                ['notifyWaitlist', 0],
            ],
        ];
    }

    public function removeWaitlistSpots(RegistrationAddedEvent $event): void
    {
        $registration = $event->getRegistration();
        $person = $registration->getPerson();

        if (!$person instanceof LocalAccount) {
            return;
        }

        // Once registered, the person no longer waits for any option of the activity
        $activity = $registration->getActivity();
        assert(null !== $activity);
        $removals = $this->em->getRepository(WaitlistSpot::class)->findBy([
            'option' => $activity->getOptions()->toArray(),
            'person' => $person,
        ]);

        foreach ($removals as $spot) {
            $this->em->remove($spot);
        }
    }

    public function checkWaitlist(RegistrationRemovedEvent $event): void
    {
        // Before the deadline, the freed place goes to the first person waiting for the same option
        $option = $event->getRegistration()->getOption();
        $activity = $option?->getActivity();
        if (null === $activity || $activity->getDeadline() < new \DateTime('now')) {
            return;
        }

        if (false === $spot = $option->getWaitlist()->first()) {
            return; // no one on the waitlist
        }

        $registration = new Registration();
        $registration
            ->setOption($option)
            ->setPerson($spot->person)
            ->setActivity($activity)
        ;

        $this->dispatcher->dispatch(new RegistrationAddedEvent($registration, true));
    }

    public function notifyWaitlist(RegistrationOfferedEvent $event): void
    {
        $option = $event->getRegistration()->getOption();
        if (null === $option) {
            return;
        }

        foreach ($option->getWaitlist() as $spot) {
            assert(is_string($spot->person->getEmail()));
            $this->mailer->send((new TemplatedEmail())
                ->to($spot->person->getEmail())
                ->subject('Er is een ticket aangeboden voor '.($option->getActivity()?->getName() ?? ''))
                ->htmlTemplate('email/waitlist_notify.html.twig')
                ->context([
                    'option' => $option,
                    'person' => $spot->person,
                ])
            );
        }
    }
}
