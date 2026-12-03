<?php

namespace Tests\Functional\Controller\Activity;

use App\Entity\Activity\Activity;
use App\Entity\Activity\PriceOption;
use App\Entity\Activity\Registration;
use App\Entity\Activity\WaitlistSpot;
use App\Entity\Security\LocalAccount;
use App\Tests\AuthWebTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DomCrawler\Form;

/**
 * Class ActivityControllerTest.
 *
 * @covers \App\Controller\Activity\ActivityController
 */
class ActivityControllerTest extends AuthWebTestCase
{
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        parent::setUp();

        $this->login();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
    }

    public function testIndexAction(): void
    {
        // Arrange
        $crawler = $this->client->request('GET', '/');
        $activities = $this->em->getRepository(Activity::class)->findAll();

        // Act
        $node = $crawler->filter('main .grid a h2')->first();

        $exist = false;
        /** @var Activity $activity */
        foreach ($activities as $activity) {
            if ($activity->getName() == $node->html() && null !== $activity->getVisibleAfter() && $activity->getVisibleAfter() < new \DateTime()) {
                $exist = true;
            }
        }

        // Assert
        self::assertTrue($exist);
        self::assertEquals(200, $this->client->getResponse()->getStatusCode());
    }

    public function testShowAction(): void
    {
        // Arrange
        $activity = $this->em->getRepository(Activity::class)->findOneBy(['name' => 'Activity_2']);
        self::assertNotNull($activity);
        $activityId = $activity->getId();

        // Act
        $this->client->request('GET', "/activity/{$activityId}");

        // Assert
        self::assertEquals(200, $this->client->getResponse()->getStatusCode());
    }

    public function testShowActionAnonymous(): void
    {
        // Arrange
        $activity = $this->em->getRepository(Activity::class)->findOneBy(['name' => 'Activity_2']);
        self::assertNotNull($activity);
        $activityId = $activity->getId();

        // Act
        $this->client->getCookieJar()->clear();
        $this->client->request('GET', "/activity/{$activityId}");

        // Assert
        self::assertEquals(200, $this->client->getResponse()->getStatusCode());
        self::assertSelectorTextContains('main', 'Niet ingelogd');
    }

    public function testShowActionEngage(): void
    {
        // Arrange
        $activity = $this->em->getRepository(Activity::class)->findOneBy(['name' => 'Activity_2']);
        self::assertNotNull($activity);
        $activityId = $activity->getId();

        // Act
        $crawler = $this->client->request('GET', "/activity/{$activityId}");
        $form = $crawler->selectButton('Aanmelden')->form();
        $crawler = $this->client->submit($form);

        // Assert
        self::assertEquals(200, $this->client->getResponse()->getStatusCode());
        self::assertSelectorExists('.flash', 'Aanmelding gelukt!');
    }

    public function testShowActionDisengageWaitlist(): void
    {
        // Arrange
        $activity = $this->em->getRepository(Activity::class)->findOneBy(['name' => 'Activity_2']);
        self::assertNotNull($activity);
        $options = $activity->getOptions();
        self::assertGreaterThan(0, $options->count());
        /** @var PriceOption $option */
        $option = $options->first();
        $activityId = $activity->getId();

        /** @var ?LocalAccount $user */
        $user = $this->em->getRepository(LocalAccount::class)->findOneBy(['email' => 'admin@kiwi.nl']);
        self::assertNotNull($user);

        $waitlistSpot = new WaitlistSpot($user, $option);
        $option->getWaitlist()->add($waitlistSpot);
        $this->em->persist($waitlistSpot);
        $this->em->flush();

        // Act
        $crawler = $this->client->request('GET', "/activity/{$activityId}");
        $form = $crawler->selectButton('Afmelden wachtlijst')->form();
        $crawler = $this->client->submit($form);

        // Assert
        self::assertEquals(200, $this->client->getResponse()->getStatusCode());

        $this->em->clear();
        $waitlist = $this->em->getRepository(WaitlistSpot::class)->findOneBy([
            'person' => $user,
            'option' => $option,
        ]);
        self::assertNull($waitlist);
    }

    public function testShowActionEngageAtCapacity(): void
    {
        // Arrange
        $activity = $this->em->getRepository(Activity::class)->findOneBy(['name' => 'Activity_2']);
        self::assertNotNull($activity);
        /** @var PriceOption $option */
        $option = $activity->getOptions()->first();
        $user = $this->em->getRepository(LocalAccount::class)->findOneBy(['email' => 'admin@kiwi.nl']);
        self::assertNotNull($user);

        // Act
        $form = $this->getInteractionForm($activity, engage: $option);
        $activity->setCapacity(0);
        $this->em->flush();
        $this->client->submit($form);

        // Assert
        self::assertEquals(200, $this->client->getResponse()->getStatusCode());
        self::assertSelectorTextContains('main', 'Afmelden wachtlijst');

        $this->em->clear();
        $waitlist = $this->em->getRepository(WaitlistSpot::class)->findOneBy([
            'person' => $user,
            'option' => $option,
        ]);
        self::assertNotNull($waitlist);
    }

    public function testShowActionEngageAtCapacityOnWaitlist(): void
    {
        // Arrange
        $activity = $this->em->getRepository(Activity::class)->findOneBy(['name' => 'Activity_2']);
        self::assertNotNull($activity);
        /** @var PriceOption $option */
        $option = $activity->getOptions()->first();
        $user = $this->em->getRepository(LocalAccount::class)->findOneBy(['email' => 'admin@kiwi.nl']);
        self::assertNotNull($user);

        // Act
        $form = $this->getInteractionForm($activity, engage: $option);
        $activity->setCapacity(0);
        $this->em->persist(new WaitlistSpot($user, $option));
        $this->em->flush();
        $this->client->submit($form);

        // Assert
        self::assertEquals(200, $this->client->getResponse()->getStatusCode());

        $this->em->clear();
        $waitlist = $this->em->getRepository(WaitlistSpot::class)->findBy([
            'person' => $user,
            'option' => $option,
        ]);
        self::assertCount(1, $waitlist);
    }

    public function testShowActionEngageAfterDeadline(): void
    {
        // Arrange
        $activity = $this->em->getRepository(Activity::class)->findOneBy(['name' => 'Activity_2']);
        self::assertNotNull($activity);
        /** @var PriceOption $option */
        $option = $activity->getOptions()->first();
        $user = $this->em->getRepository(LocalAccount::class)->findOneBy(['email' => 'admin@kiwi.nl']);
        self::assertNotNull($user);

        // Act
        $form = $this->getInteractionForm($activity, engage: $option);
        $activity->setDeadline(new \DateTime('-1 hour'));
        $this->em->flush();
        $this->client->submit($form);

        // Assert
        self::assertEquals(200, $this->client->getResponse()->getStatusCode());
        self::assertSelectorTextContains('main', 'Aanmelden wachtlijst');

        $this->em->clear();
        $waitlist = $this->em->getRepository(WaitlistSpot::class)->findOneBy([
            'person' => $user,
            'option' => $option,
        ]);
        self::assertNotNull($waitlist);
    }

    public function testShowActionEngageTransferableTicket(): void
    {
        // Arrange
        $activity = $this->em->getRepository(Activity::class)->findOneBy(['name' => 'activity_1']);
        self::assertNotNull($activity);
        $user = $this->em->getRepository(LocalAccount::class)->findOneBy(['email' => 'admin@kiwi.nl']);
        $other = $this->em->getRepository(LocalAccount::class)->findOneBy(['email' => 'aangemeld@kiwi.nl']);
        self::assertNotNull($user);
        self::assertNotNull($other);

        $registration = $this->em->getRepository(Registration::class)->findOneBy(['activity' => $activity, 'person' => $user]);
        $transferable = $this->em->getRepository(Registration::class)->findOneBy(['activity' => $activity, 'person' => $other]);
        self::assertNotNull($registration);
        self::assertNotNull($transferable);
        $option = $transferable->getOption();
        self::assertNotNull($option);

        // Make sure the user isn't registered yet, such that they can take over the ticket
        $registration->setDeleteDate(new \DateTime('-1 day'));
        $this->em->flush();

        // Act
        $form = $this->getInteractionForm($activity, engage: $option);
        $activity->setDeadline(new \DateTime('-1 hour'));
        $transferable->setTransferable(true);
        $this->em->flush();
        $this->client->submit($form);

        // Assert
        self::assertEquals(200, $this->client->getResponse()->getStatusCode());
        self::assertSelectorTextContains('main', 'Ticket aanbieden');

        $this->em->clear();
        $transferable = $this->em->getRepository(Registration::class)->find($transferable->getId());
        self::assertNotNull($transferable);
        self::assertTrue($transferable->isDeleted());

        $registration = $this->em->getRepository(Registration::class)->findOneBy([
            'activity' => $activity,
            'person' => $user,
            'deletedate' => null,
        ]);
        self::assertNotNull($registration);
        self::assertFalse($registration->isTransferable());
    }

    public function testShowActionDisengage(): void
    {
        // Arrange
        $activity = $this->em->getRepository(Activity::class)->findOneBy(['name' => 'activity_1']);
        self::assertNotNull($activity);
        $user = $this->em->getRepository(LocalAccount::class)->findOneBy(['email' => 'admin@kiwi.nl']);
        self::assertNotNull($user);
        $registration = $this->em->getRepository(Registration::class)->findOneBy(['activity' => $activity, 'person' => $user]);
        self::assertNotNull($registration);
        $activityId = $activity->getId();

        // Act
        $crawler = $this->client->request('GET', "/activity/{$activityId}");
        $form = $crawler->selectButton('Afmelden')->form();
        $this->client->submit($form);

        // Assert
        self::assertEquals(200, $this->client->getResponse()->getStatusCode());
        self::assertSelectorTextContains('.container', 'Afmelding gelukt!');

        $this->em->clear();
        $registration = $this->em->getRepository(Registration::class)->find($registration->getId());
        self::assertNotNull($registration);
        self::assertTrue($registration->isDeleted());
    }

    public function testShowActionDisengageAfterDeadline(): void
    {
        // Arrange
        $activity = $this->em->getRepository(Activity::class)->findOneBy(['name' => 'activity_1']);
        self::assertNotNull($activity);
        $user = $this->em->getRepository(LocalAccount::class)->findOneBy(['email' => 'admin@kiwi.nl']);
        self::assertNotNull($user);
        $waiting = $this->em->getRepository(LocalAccount::class)->findOneBy(['email' => 'reserve1@kiwi.nl']);
        self::assertNotNull($waiting);
        $registration = $this->em->getRepository(Registration::class)->findOneBy(['activity' => $activity, 'person' => $user]);
        self::assertNotNull($registration);
        $option = $registration->getOption();
        self::assertNotNull($option);
        $activity->setDeadline(new \DateTime('-1 hour'));
        $this->em->persist(new WaitlistSpot($waiting, $option));
        $this->em->flush();
        $activityId = $activity->getId();

        // Act
        $crawler = $this->client->request('GET', "/activity/{$activityId}");
        $form = $crawler->selectButton('Ticket aanbieden')->form();
        $this->client->followRedirects(false);
        $this->client->submit($form);

        // Assert
        self::assertEmailCount(1); // the waitlist is notified of the offered ticket
        self::assertEmailAddressContains(self::getMailerMessage() ?? throw new \LogicException(), 'to', 'reserve1@kiwi.nl');
        $this->client->followRedirect();
        self::assertEquals(200, $this->client->getResponse()->getStatusCode());
        self::assertSelectorTextContains('main', 'Aanbod intrekken');

        $this->em->clear();
        $registration = $this->em->getRepository(Registration::class)->find($registration->getId());
        self::assertNotNull($registration);
        self::assertTrue($registration->isTransferable());
        self::assertFalse($registration->isDeleted());
    }

    public function testShowActionEngageRevokeTransfer(): void
    {
        // Arrange
        $activity = $this->em->getRepository(Activity::class)->findOneBy(['name' => 'activity_1']);
        self::assertNotNull($activity);
        $user = $this->em->getRepository(LocalAccount::class)->findOneBy(['email' => 'admin@kiwi.nl']);
        self::assertNotNull($user);
        $registration = $this->em->getRepository(Registration::class)->findOneBy(['activity' => $activity, 'person' => $user]);
        self::assertNotNull($registration);
        $activity->setDeadline(new \DateTime('-1 hour'));
        $registration->setTransferable(true);
        $this->em->flush();
        $activityId = $activity->getId();

        // Act
        $crawler = $this->client->request('GET', "/activity/{$activityId}");
        $form = $crawler->selectButton('Aanbod intrekken')->form();
        $this->client->submit($form);

        // Assert
        self::assertEquals(200, $this->client->getResponse()->getStatusCode());
        self::assertSelectorTextContains('main', 'Ticket aanbieden');

        $this->em->clear();
        $registration = $this->em->getRepository(Registration::class)->find($registration->getId());
        self::assertNotNull($registration);
        self::assertFalse($registration->isTransferable());
        self::assertFalse($registration->isDeleted());
    }

    public function testShowActionEngageStarted(): void
    {
        // Arrange
        $activity = $this->em->getRepository(Activity::class)->findOneBy(['name' => 'Activity_2']);
        self::assertNotNull($activity);
        /** @var PriceOption $option */
        $option = $activity->getOptions()->first();

        // Act
        $form = $this->getInteractionForm($activity, engage: $option);
        $activity->setStart(new \DateTime('-1 hour'));
        $this->em->flush();
        $this->client->submit($form);

        // Assert
        self::assertEquals(200, $this->client->getResponse()->getStatusCode());
        self::assertSelectorTextContains('main', 'Activiteit is al begonnen');
        self::assertSelectorTextContains('main', 'Inschrijvingen gesloten');

        $this->em->clear();
        $registrations = $this->em->getRepository(Registration::class)->findBy(['activity' => $activity]);
        self::assertCount(0, $registrations);
    }

    public function testShowActionDisengageStarted(): void
    {
        // Arrange
        $activity = $this->em->getRepository(Activity::class)->findOneBy(['name' => 'activity_1']);
        self::assertNotNull($activity);
        $user = $this->em->getRepository(LocalAccount::class)->findOneBy(['email' => 'admin@kiwi.nl']);
        self::assertNotNull($user);
        $registration = $this->em->getRepository(Registration::class)->findOneBy(['activity' => $activity, 'person' => $user]);
        self::assertNotNull($registration);
        $option = $registration->getOption();
        self::assertNotNull($option);

        // Act
        $form = $this->getInteractionForm($activity, disengage: $option);
        $activity->setStart(new \DateTime('-1 hour'));
        $this->em->flush();
        $this->client->submit($form);

        // Assert
        self::assertEquals(200, $this->client->getResponse()->getStatusCode());
        self::assertSelectorTextContains('main', 'Activiteit is al begonnen');
        self::assertSelectorTextContains('main', 'Uitschrijvingen gesloten');

        $this->em->clear();
        $registration = $this->em->getRepository(Registration::class)->find($registration->getId());
        self::assertNotNull($registration);
        self::assertFalse($registration->isDeleted());
        self::assertFalse($registration->isTransferable());
    }

    /**
     * Load the activity page and fill one of its interaction forms, such that
     * actions can be submitted that aren't available as a button.
     */
    private function getInteractionForm(Activity $activity, ?PriceOption $engage = null, ?PriceOption $disengage = null): Form
    {
        $crawler = $this->client->request('GET', "/activity/{$activity->getId()}");
        $form = $crawler->filter('form[name="form"]')->first()->form();
        $form->setValues([
            'form[engage_single]' => (string) $engage?->getId(),
            'form[disengage_single]' => (string) $disengage?->getId(),
        ]);

        return $form;
    }
}
