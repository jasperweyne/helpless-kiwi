<?php

namespace App\Controller\Activity;

use App\Entity\Activity\Activity;
use App\Entity\Activity\PriceOption;
use App\Entity\Activity\Registration;
use App\Entity\Activity\WaitlistSpot;
use App\Entity\Security\LocalAccount;
use App\Event\RegistrationAddedEvent;
use App\Event\RegistrationOfferedEvent;
use App\Event\RegistrationRemovedEvent;
use App\Template\Attribute\MenuItem;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Event\SubmitEvent;
use Symfony\Component\Form\Exception\TransformationFailedException;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Activity controller.
 */
#[Route('/', name: 'activity_')]
class ActivityController extends AbstractController
{
    public function __construct(
        protected EventDispatcherInterface $events,
        protected EntityManagerInterface $em,
    ) {
    }

    /**
     * Lists all activities.
     */
    #[MenuItem(title: 'Terug naar frontend', menu: 'admin-profile', class: 'mobile')]
    #[MenuItem(title: 'Activiteiten')]
    #[Route('/', name: 'index', methods: ['GET'])]
    public function indexAction(): Response
    {
        $groups = [];
        if (null !== $user = $this->getUser()) {
            assert($user instanceof LocalAccount);
            $groups = $user->getRelations()->toArray();
        }

        $activities = $this->em->getRepository(Activity::class)->findVisibleUpcomingByGroup($groups);

        return $this->render('activity/index.html.twig', [
            'activities' => $activities,
        ]);
    }

    private function disengage(
        PriceOption $priceOption,
        LocalAccount $user,
    ): void {
        $activity = $priceOption->getActivity();
        assert(null !== $activity);
        if ($activity->getStart() < new \DateTime('now')) {
            $this->addFlash('error', 'Activiteit is al begonnen');

            return;
        }

        /** @var ?Registration $registration */
        $registration = $this->em->getRepository(Registration::class)->findOneBy([
            'activity' => $activity,
            'person' => $user,
            'deletedate' => null,
        ]);

        if (null !== $registration) {
            if ($activity->getDeadline() > new \DateTime('now')) {
                $this->events->dispatch(new RegistrationRemovedEvent($registration));

                return;
            }

            // After the deadline the registration is binding, but its ticket can be offered to others
            if (!$registration->isTransferable()) {
                $registration->setTransferable(true);
                $this->em->flush();
                $this->events->dispatch(new RegistrationOfferedEvent($registration));
            }

            return;
        }

        $spot = $this->em->getRepository(WaitlistSpot::class)->findOneBy([
            'option' => $priceOption,
            'person' => $user,
        ]);
        if (null !== $spot) {
            $this->em->remove($spot);
            $this->em->flush();
        }
    }

    private function engage(
        PriceOption $priceOption,
        LocalAccount $user,
    ): void {
        $activity = $priceOption->getActivity();
        assert(null !== $activity);
        if ($activity->getStart() < new \DateTime('now')) {
            $this->addFlash('error', 'Activiteit is al begonnen');

            return;
        }

        /** @var ?Registration $registration */
        $registration = $this->em->getRepository(Registration::class)->findOneBy([
            'activity' => $activity,
            'person' => $user,
            'deletedate' => null,
        ]);

        // Already registered, so withdraw the offer to transfer the ticket
        if (null !== $registration) {
            $registration->setTransferable(false);
            $this->em->flush();

            return;
        }

        // Before the deadline, register if the option isn't full. After the deadline, take over an offered ticket
        $beforeDeadline = $activity->getDeadline() > new \DateTime('now');
        $ticket = $beforeDeadline ? null : $this->em->getRepository(Registration::class)->findAvailableTickets($priceOption)[0] ?? null;
        if ($beforeDeadline ? !$priceOption->atCapacity() : null !== $ticket) {
            if (null !== $ticket) {
                $this->events->dispatch(new RegistrationRemovedEvent($ticket, true));
            }

            $registration = new Registration();
            $registration
                ->setActivity($activity)
                ->setOption($priceOption)
                ->setPerson($user);

            $this->events->dispatch(new RegistrationAddedEvent($registration));

            return;
        }

        // Otherwise, wait for a place or ticket for this option
        $spot = $this->em->getRepository(WaitlistSpot::class)->findOneBy([
            'option' => $priceOption,
            'person' => $user,
        ]);
        if (null === $spot) {
            $this->em->persist(new WaitlistSpot($user, $priceOption));
            $this->em->flush();
        }
    }

    /**
     * Finds and displays a activity entity.
     */
    #[Route('/activity/{activity}', name: 'show', methods: ['GET', 'POST'])]
    public function showAction(Request $request, Activity $activity): Response
    {
        $user = $this->getUser();
        assert(null === $user || $user instanceof LocalAccount);

        $form = $this->createInteractionForm();
        $form->handleRequest($request);
        if ($form->isSubmitted()) {
            if (!$form->isValid() || null === $user) {
                $this->addFlash('error', 'Verzoek kon niet verwerkt worden, probeer het opnieuw');

                return $this->redirectToRoute('activity_show', ['activity' => $activity->getId()]);
            }

            $engage = $form->get('engage_single')->getData();
            $disengage = $form->get('disengage_single')->getData();

            assert(null === $engage || $engage instanceof PriceOption);
            assert(null === $disengage || $disengage instanceof PriceOption);

            if (null !== $engage) {
                $this->engage($engage, $user);
            } else {
                assert(null !== $disengage);
                $this->disengage($disengage, $user);
            }

            return $this->redirectToRoute('activity_show', ['activity' => $activity->getId()]);
        }

        $optionData = null;
        $registrationData = null;
        if (null !== $user) {
            // Find all price options for the groups that this user is in
            $groups = $user->getRelations()->toArray();
            $options = $this->em->getRepository(PriceOption::class)->findUpcomingByGroup($activity, $groups);

            $optionData = array_map(fn (PriceOption $option) => [
                'data' => $option,
                'engage' => $this->interactionForm('engage_single', $option),
                'disengage' => $this->interactionForm('disengage_single', $option),
                'waitlist' => $option->getWaitlist()->exists(fn ($key, WaitlistSpot $spot) => $spot->person === $user),
            ], $options);

            // Find the current registration of the user, and its interactions
            $registration = $this->em->getRepository(Registration::class)->findOneBy([
                'activity' => $activity,
                'person' => $user,
                'deletedate' => null,
            ]);
            if (null !== $registration && null !== $option = $registration->getOption()) {
                $registrationData = [
                    'data' => $registration,
                    'engage' => $this->interactionForm('engage_single', $option),
                    'disengage' => $this->interactionForm('disengage_single', $option),
                ];
            }
        }

        return $this->render('activity/show.html.twig', [
            'activity' => $activity,
            'options' => $optionData,
            'registration' => $registrationData,
        ]);
    }

    private function createInteractionForm(): FormInterface
    {
        $priceOptionTransformer = new CallbackTransformer(
            fn (?PriceOption $option) => null !== $option ? $option->getId() : '',
            fn (?string $id) => null !== $id ? $this->em->getRepository(PriceOption::class)->find($id) ?? throw new TransformationFailedException('Option could not be found') : null
        );

        $builder = $this->createFormBuilder();

        return $builder
            ->add($builder->create('engage_single', HiddenType::class)->addModelTransformer($priceOptionTransformer))
            ->add($builder->create('disengage_single', HiddenType::class)->addModelTransformer($priceOptionTransformer))
            ->addEventListener(FormEvents::SUBMIT, function (SubmitEvent $event): void {
                $data = $event->getData();
                assert(is_array($data));
                if (is_null($data['engage_single']) === is_null($data['disengage_single'])) {
                    $event->getForm()->addError(new FormError('Either one of the fields should be empty.'));
                }
            })
            ->getForm();
    }

    /**
     * @param 'engage_single'|'disengage_single' $field
     */
    private function interactionForm(string $field, PriceOption $priceOption): FormView
    {
        $form = $this->createInteractionForm();
        $form->get($field)->setData($priceOption);

        return $form->createView();
    }
}
